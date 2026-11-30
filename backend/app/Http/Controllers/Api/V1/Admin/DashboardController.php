<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\UserRole;
use App\Enums\Catalog\RestaurantStatus;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Catalog\RestaurantResource;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\Food;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Services\Catalog\CurrentShopService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolve(requireApproved: false);
        $todayStart = now()->startOfDay();
        $weekStart = now()->subDays(6)->startOfDay();

        $orderBase = Order::query();
        $shopFoods = Food::query();
        $menuCategoryCount = MenuCategory::query()->count();

        if ($shop !== null) {
            $shop->loadCount('foods');
            $orderBase->where('restaurant_id', $shop->id);
            $shopFoods->where('restaurant_id', $shop->id);
            $menuCategoryCount = MenuCategory::query()->where('restaurant_id', $shop->id)->count();
        }

        $todayOrdersQuery = (clone $orderBase)->where('placed_at', '>=', $todayStart);
        $recentSeriesOrders = (clone $orderBase)
            ->where('placed_at', '>=', $weekStart)
            ->get(['placed_at', 'total', 'status', 'channel']);

        $seriesMap = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = now()->subDays($i)->format('Y-m-d');
            $seriesMap[$day] = [
                'date' => $day,
                'revenue' => 0.0,
                'orders' => 0,
            ];
        }

        foreach ($recentSeriesOrders as $entry) {
            $dayKey = $entry->placed_at?->format('Y-m-d');
            if ($dayKey === null || ! isset($seriesMap[$dayKey])) {
                continue;
            }
            $seriesMap[$dayKey]['orders']++;
            if ($entry->status !== OrderStatus::Cancelled) {
                $seriesMap[$dayKey]['revenue'] = round($seriesMap[$dayKey]['revenue'] + (float) $entry->total, 2);
            }
        }

        $topFoodsQuery = OrderItem::query()
            ->selectRaw('order_items.food_slug, order_items.food_name, MAX(order_items.emoji) as emoji, MAX(order_items.image_url) as image_url, SUM(order_items.quantity) as total_qty, SUM(order_items.line_total) as total_revenue')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', '!=', OrderStatus::Cancelled->value);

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

        return ApiResponse::success(
            data: [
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
                    'total' => (clone $orderBase)->count(),
                    'pending' => (clone $orderBase)->where('status', OrderStatus::Pending->value)->count(),
                    'active' => (clone $orderBase)->whereIn('status', [
                        OrderStatus::Pending->value,
                        OrderStatus::Confirmed->value,
                        OrderStatus::Preparing->value,
                        OrderStatus::Ready->value,
                        OrderStatus::OutForDelivery->value,
                    ])->count(),
                    'delivered' => (clone $orderBase)->where('status', OrderStatus::Delivered->value)->count(),
                    'cancelled' => (clone $orderBase)->where('status', OrderStatus::Cancelled->value)->count(),
                    'revenue' => round((float) (clone $orderBase)->where('status', '!=', OrderStatus::Cancelled->value)->sum('total'), 2),
                ],
                'today' => [
                    'orders' => (clone $todayOrdersQuery)->count(),
                    'revenue' => round((float) (clone $todayOrdersQuery)->where('status', '!=', OrderStatus::Cancelled->value)->sum('total'), 2),
                    'onlineOrders' => (clone $todayOrdersQuery)->where('channel', OrderChannel::Storefront->value)->count(),
                    'posOrders' => (clone $todayOrdersQuery)->where('channel', OrderChannel::Pos->value)->count(),
                ],
                'ordersByStatus' => $ordersByStatus,
                'ordersByChannel' => [
                    'storefront' => (clone $orderBase)->where('channel', OrderChannel::Storefront->value)->count(),
                    'pos' => (clone $orderBase)->where('channel', OrderChannel::Pos->value)->count(),
                ],
                'revenueSeries' => array_values($seriesMap),
                'topFoods' => $topFoods,
                'categories' => $menuCategoryCount,
                'coupons' => Coupon::query()->active()->count(),
                'users' => User::query()->count(),
                'customers' => User::query()->where('role', UserRole::Customer->value)->count(),
            ],
            message: 'Admin dashboard overview loaded',
        );
    }
}
