<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\UserRole;
use App\Enums\Catalog\RestaurantStatus;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Catalog\RestaurantResource;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\Food;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\PurchaseOrder;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Services\Catalog\CurrentShopService;
use App\Services\Inventory\InventoryReportingService;
use App\Services\Order\RevenueMetricsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentShopService $currentShop,
        RevenueMetricsService $metrics,
    ): JsonResponse {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $tz = $metrics->timezone();
        $now = now($tz);
        $todayStart = $now->copy()->startOfDay();
        $todayEnd = $now->copy()->endOfDay();
        $weekStart = $now->copy()->subDays(6)->startOfDay();

        $shop = $currentShop->resolve(requireApproved: false);

        $orderBase = Order::query();
        $shopFoods = Food::query();
        $menuCategoryCount = MenuCategory::query()->count();

        if ($shop !== null) {
            $shop->loadCount('foods');
            $orderBase->where('restaurant_id', $shop->id);
            $shopFoods->where('restaurant_id', $shop->id);
            $menuCategoryCount = MenuCategory::query()->where('restaurant_id', $shop->id)->count();
        }

        $allOrderSummary = $metrics->summarizeQuery(clone $orderBase);

        $todayOrdersQuery = (clone $orderBase)->whereBetween('placed_at', [$todayStart, $todayEnd]);
        $todaySummary = $metrics->summarizeQuery(clone $todayOrdersQuery);

        $recentSeriesOrders = (clone $orderBase)
            ->whereBetween('placed_at', [$weekStart, $todayEnd])
            ->get(['placed_at', 'total', 'status', 'payment_status', 'refunded_amount']);

        $revenueSeries = $metrics->buildDailySeries($recentSeriesOrders, $weekStart, $todayEnd);

        $topFoodsQuery = OrderItem::query()
            ->selectRaw('order_items.food_slug, order_items.food_name, MAX(order_items.emoji) as emoji, MAX(order_items.image_url) as image_url, SUM(order_items.quantity) as total_qty, SUM(order_items.line_total) as total_revenue')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->where('orders.payment_status', '!=', PaymentStatus::Refunded->value);

        if ($shop !== null) {
            $topFoodsQuery->where('orders.restaurant_id', $shop->id);
        }

        $topFoods = $topFoodsQuery
            ->groupBy('order_items.food_slug', 'order_items.food_name')
            ->orderByDesc('total_qty')
            ->limit(5)
            ->get()
            ->map(static fn ($row): array => [
                'foodId' => $row->food_slug,
                'name' => $row->food_name,
                'emoji' => $row->emoji,
                'imageUrl' => $row->image_url,
                'quantitySold' => (int) $row->total_qty,
                'revenue' => round((float) $row->total_revenue, 2),
            ])
            ->values()
            ->all();

        $ordersByStatus = [];
        foreach (OrderStatus::cases() as $case) {
            $ordersByStatus[$case->value] = (clone $orderBase)->where('status', $case->value)->count();
        }

        $inventorySummary = [
            'totalIngredients' => 0,
            'lowStockIngredients' => 0,
            'outOfStockIngredients' => 0,
            'inventoryValuationUsd' => 0.0,
            'pendingPurchaseOrders' => 0,
        ];
        if ($shop !== null) {
            $activeIngs = Ingredient::query()
                ->where('restaurant_id', $shop->id)
                ->where('status', 'ACTIVE')
                ->get(['current_stock', 'reserved_stock', 'minimum_stock', 'reorder_level', 'average_unit_cost']);
            $inventorySummary['totalIngredients'] = $activeIngs->count();
            foreach ($activeIngs as $ing) {
                $avail = $ing->availableStock();
                if ($avail <= 0) {
                    $inventorySummary['outOfStockIngredients']++;
                } elseif (max((float) $ing->minimum_stock, (float) $ing->reorder_level) > 0 && $avail <= max((float) $ing->minimum_stock, (float) $ing->reorder_level)) {
                    $inventorySummary['lowStockIngredients']++;
                }
                if ((float) $ing->current_stock > 0 && $ing->average_unit_cost !== null) {
                    $inventorySummary['inventoryValuationUsd'] = round($inventorySummary['inventoryValuationUsd'] + ((float) $ing->current_stock * (float) $ing->average_unit_cost), 2);
                }
            }
            $inventorySummary['pendingPurchaseOrders'] = PurchaseOrder::query()
                ->where('restaurant_id', $shop->id)
                ->whereIn('status', ['DRAFT', 'SUBMITTED'])
                ->count();
        }

        $profitSummary = $shop !== null && $request->user() !== null
            ? app(InventoryReportingService::class)->getProfitReport($request->user(), ['restaurant_slug' => $shop->slug])['summary']
            : null;

        return ApiResponse::success(
            data: [
                'timezone' => $tz,
                'shop' => $shop !== null ? (new RestaurantResource($shop))->resolve($request) : null,
                'restaurants' => [
                    'total' => Restaurant::query()->count(),
                    'approved' => Restaurant::query()->where('status', RestaurantStatus::Approved->value)->count(),
                    'pending' => Restaurant::query()->where('status', RestaurantStatus::Pending->value)->count(),
                    'rejected' => Restaurant::query()->where('status', RestaurantStatus::Rejected->value)->count(),
                    'suspended' => Restaurant::query()->where('status', RestaurantStatus::Suspended->value)->count(),
                ],
                'foods' => [
                    'total' => (clone $shopFoods)->count(),
                    'available' => (clone $shopFoods)->where('available', true)->count(),
                    'popular' => (clone $shopFoods)->where('popular', true)->count(),
                ],
                'orders' => [
                    'total' => $allOrderSummary['totalOrders'],
                    'pending' => $allOrderSummary['pendingOrders'],
                    'active' => $allOrderSummary['activeOrders'],
                    'delivered' => $allOrderSummary['deliveredOrders'],
                    'cancelled' => $allOrderSummary['cancelledOrders'],
                    'refunded' => $allOrderSummary['refundedOrders'],
                    'revenue' => $allOrderSummary['bookedRevenue'],
                    'bookedRevenue' => $allOrderSummary['bookedRevenue'],
                    'collectedRevenue' => $allOrderSummary['collectedRevenue'],
                    'outstandingBalance' => $allOrderSummary['outstandingBalance'],
                    'refundedAmount' => $allOrderSummary['refundedAmount'],
                ],
                'today' => [
                    'date' => $now->toDateString(),
                    'orders' => $todaySummary['totalOrders'],
                    'revenue' => $todaySummary['bookedRevenue'],
                    'bookedRevenue' => $todaySummary['bookedRevenue'],
                    'collectedRevenue' => $todaySummary['collectedRevenue'],
                    'outstandingBalance' => $todaySummary['outstandingBalance'],
                    'refundedAmount' => $todaySummary['refundedAmount'],
                    'onlineOrders' => (clone $todayOrdersQuery)->where('channel', OrderChannel::Storefront->value)->count(),
                    'posOrders' => (clone $todayOrdersQuery)->where('channel', OrderChannel::Pos->value)->count(),
                ],
                'ordersByStatus' => $ordersByStatus,
                'ordersByChannel' => [
                    'storefront' => (clone $orderBase)->where('channel', OrderChannel::Storefront->value)->count(),
                    'pos' => (clone $orderBase)->where('channel', OrderChannel::Pos->value)->count(),
                ],
                'revenueSeries' => $revenueSeries,
                'topFoods' => $topFoods,
                'categories' => $menuCategoryCount,
                'coupons' => Coupon::query()->active()->count(),
                'users' => User::query()->count(),
                'customers' => User::query()->where('role', UserRole::Customer->value)->count(),
                'inventory' => $inventorySummary,
                'profitSummary' => $profitSummary,
            ],
            message: 'Admin dashboard overview loaded',
        );
    }
}
