<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\UserRole;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Services\Catalog\CurrentShopService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ReportController extends Controller
{
    public function __invoke(Request $request, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolve(requireApproved: false);

        $from = filled($request->input('date_from'))
            ? Carbon::parse((string) $request->input('date_from'))->startOfDay()
            : now()->subDays(29)->startOfDay();
        $to = filled($request->input('date_to'))
            ? Carbon::parse((string) $request->input('date_to'))->endOfDay()
            : now()->endOfDay();

        $ordersQuery = Order::query()
            ->whereBetween('placed_at', [$from, $to]);

        if ($shop !== null) {
            $ordersQuery->where('restaurant_id', $shop->id);
        }

        $orders = $ordersQuery->get([
            'id',
            'channel',
            'payment_method',
            'status',
            'subtotal',
            'discount',
            'delivery_fee',
            'service_fee',
            'total',
            'placed_at',
        ]);

        $nonCancelled = $orders->where('status', '!=', OrderStatus::Cancelled);
        $deliveredCount = $orders->where('status', OrderStatus::Delivered)->count();
        $cancelledCount = $orders->where('status', OrderStatus::Cancelled)->count();
        $netRevenue = round((float) $nonCancelled->sum('total'), 2);
        $validCount = $nonCancelled->count();

        $byChannel = [];
        foreach ([OrderChannel::Storefront, OrderChannel::Pos] as $channel) {
            $subset = $nonCancelled->where('channel', $channel);
            $byChannel[$channel->value] = [
                'orders' => $subset->count(),
                'revenue' => round((float) $subset->sum('total'), 2),
            ];
        }

        $byPaymentMethod = [];
        foreach (PaymentMethod::cases() as $method) {
            $subset = $nonCancelled->where('payment_method', $method);
            if ($subset->isEmpty()) {
                continue;
            }
            $byPaymentMethod[] = [
                'method' => $method->value,
                'orders' => $subset->count(),
                'revenue' => round((float) $subset->sum('total'), 2),
            ];
        }

        $dailyMap = [];
        $cursor = $from->copy()->startOfDay();
        while ($cursor->lte($to)) {
            $key = $cursor->format('Y-m-d');
            $dailyMap[$key] = [
                'date' => $key,
                'orders' => 0,
                'revenue' => 0.0,
            ];
            $cursor->addDay();
        }

        foreach ($orders as $order) {
            $key = $order->placed_at?->format('Y-m-d');
            if ($key === null || ! isset($dailyMap[$key])) {
                continue;
            }
            $dailyMap[$key]['orders']++;
            if ($order->status !== OrderStatus::Cancelled) {
                $dailyMap[$key]['revenue'] = round($dailyMap[$key]['revenue'] + (float) $order->total, 2);
            }
        }

        $topProductsQuery = OrderItem::query()
            ->selectRaw('order_items.food_slug, order_items.food_name, MAX(order_items.emoji) as emoji, SUM(order_items.quantity) as quantity_sold, SUM(order_items.line_total) as revenue')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereBetween('orders.placed_at', [$from, $to])
            ->where('orders.status', '!=', OrderStatus::Cancelled->value);

        if ($shop !== null) {
            $topProductsQuery->where('orders.restaurant_id', $shop->id);
        }

        $topProducts = $topProductsQuery
            ->groupBy('order_items.food_slug', 'order_items.food_name')
            ->orderByDesc('quantity_sold')
            ->limit(15)
            ->get()
            ->map(static fn ($row): array => [
                'foodId' => $row->food_slug,
                'name' => $row->food_name,
                'emoji' => $row->emoji,
                'quantitySold' => (int) $row->quantity_sold,
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->values()
            ->all();

        return ApiResponse::success(
            data: [
                'range' => [
                    'from' => $from->toDateString(),
                    'to' => $to->toDateString(),
                ],
                'summary' => [
                    'totalOrders' => $orders->count(),
                    'deliveredOrders' => $deliveredCount,
                    'cancelledOrders' => $cancelledCount,
                    'grossSales' => round((float) $nonCancelled->sum('subtotal'), 2),
                    'discounts' => round((float) $nonCancelled->sum('discount'), 2),
                    'deliveryFees' => round((float) $nonCancelled->sum('delivery_fee'), 2),
                    'serviceFees' => round((float) $nonCancelled->sum('service_fee'), 2),
                    'netRevenue' => $netRevenue,
                    'averageOrderValue' => $validCount > 0 ? round($netRevenue / $validCount, 2) : 0.0,
                ],
                'byChannel' => $byChannel,
                'byPaymentMethod' => $byPaymentMethod,
                'dailySeries' => array_values($dailyMap),
                'topProducts' => $topProducts,
            ],
            message: 'Sales report loaded',
        );
    }
}
