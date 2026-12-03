<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\UserRole;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Enums\Order\PaymentTransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderPayment;
use App\Models\Order\RefundTransaction;
use App\Services\Catalog\CurrentShopService;
use App\Services\Inventory\InventoryReportingService;
use App\Services\Order\RevenueMetricsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ReportController extends Controller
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
        $shop = $currentShop->resolve(requireApproved: false);

        try {
            $from = filled($request->input('date_from'))
                ? Carbon::parse((string) $request->input('date_from'), $tz)->timezone($tz)->startOfDay()
                : $now->copy()->subDays(29)->startOfDay();
            $to = filled($request->input('date_to'))
                ? Carbon::parse((string) $request->input('date_to'), $tz)->timezone($tz)->endOfDay()
                : $now->copy()->endOfDay();
        } catch (\Throwable) {
            return ApiResponse::error(
                message: 'Invalid date range supplied.',
                status: 422,
                errors: ['date_from' => ['Provide valid YYYY-MM-DD dates.']],
            );
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $baseQuery = Order::query();
        if ($shop !== null) {
            $baseQuery->where('restaurant_id', $shop->id);
        }

        $rangeQuery = (clone $baseQuery)->whereBetween('placed_at', [$from, $to]);
        $summary = $metrics->summarizeQuery(clone $rangeQuery);

        $orders = (clone $rangeQuery)->get([
            'id',
            'channel',
            'payment_method',
            'payment_status',
            'status',
            'subtotal',
            'discount',
            'delivery_fee',
            'service_fee',
            'total',
            'refunded_amount',
            'placed_at',
        ]);

        $qualifying = $orders->filter(
            static fn (Order $o): bool => $o->status !== OrderStatus::Cancelled && $o->payment_status !== PaymentStatus::Refunded
        );
        $qualifyingCount = $qualifying->count();

        $byChannel = [];
        foreach ([OrderChannel::Storefront, OrderChannel::Pos] as $channel) {
            $subset = $qualifying->where('channel', $channel);
            $booked = round((float) $subset->sum(static fn (Order $o): float => $o->bookedAmount()), 2);
            $collected = round((float) $subset->sum(static fn (Order $o): float => $o->collectedAmount()), 2);
            $byChannel[$channel->value] = [
                'orders' => $subset->count(),
                'revenue' => $booked,
                'bookedRevenue' => $booked,
                'collectedRevenue' => $collected,
                'outstandingBalance' => round(max($booked - $collected, 0.0), 2),
            ];
        }

        $byPaymentMethod = [];
        foreach (PaymentMethod::cases() as $method) {
            $subset = $qualifying->where('payment_method', $method);
            if ($subset->isEmpty()) {
                continue;
            }
            $booked = round((float) $subset->sum(static fn (Order $o): float => $o->bookedAmount()), 2);
            $collected = round((float) $subset->sum(static fn (Order $o): float => $o->collectedAmount()), 2);
            $byPaymentMethod[] = [
                'method' => $method->value,
                'orders' => $subset->count(),
                'revenue' => $booked,
                'bookedRevenue' => $booked,
                'collectedRevenue' => $collected,
                'outstandingBalance' => round(max($booked - $collected, 0.0), 2),
            ];
        }

        $dailySeries = $metrics->buildDailySeries($orders, $from, $to);

        $topProductsQuery = OrderItem::query()
            ->selectRaw('order_items.food_slug, order_items.food_name, MAX(order_items.emoji) as emoji, SUM(order_items.quantity) as quantity_sold, SUM(order_items.line_total) as revenue')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereBetween('orders.placed_at', [$from, $to])
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->where('orders.payment_status', '!=', PaymentStatus::Refunded->value);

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

        $todayPeriod = $metrics->summarizeQuery(
            (clone $baseQuery)->whereBetween('placed_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])
        );
        $weekPeriod = $metrics->summarizeQuery(
            (clone $baseQuery)->whereBetween('placed_at', [$now->copy()->startOfWeek(), $now->copy()->endOfDay()])
        );
        $monthPeriod = $metrics->summarizeQuery(
            (clone $baseQuery)->whereBetween('placed_at', [$now->copy()->startOfMonth(), $now->copy()->endOfDay()])
        );

        // Payment ledger reconciliation totals (matched directly against order_payments & refund_transactions)
        $ledgerPayments = OrderPayment::query()
            ->when($shop !== null, fn ($q) => $q->where('restaurant_id', $shop->id))
            ->whereBetween('created_at', [$from, $to])
            ->with('cashier:id,name')
            ->get();

        $settledTx = $ledgerPayments->filter(static fn (OrderPayment $p): bool => ($p->status instanceof PaymentTransactionStatus ? $p->status : PaymentTransactionStatus::from((string) $p->status))->isSettled());
        $pendingTx = $ledgerPayments->filter(static fn (OrderPayment $p): bool => in_array($p->status instanceof PaymentTransactionStatus ? $p->status->value : (string) $p->status, ['PENDING', 'PROCESSING'], true));

        $byCashier = [];
        foreach ($settledTx->groupBy('cashier_user_id') as $cashierId => $txGroup) {
            $first = $txGroup->first();
            $byCashier[] = [
                'cashierUserId' => $cashierId !== '' ? (int) $cashierId : null,
                'cashierName' => $first?->cashier?->name ?? 'System / Online',
                'transactions' => $txGroup->count(),
                'collectedUsd' => round((float) $txGroup->sum('amount'), 2),
                'refundedUsd' => round((float) $txGroup->sum('refunded_amount'), 2),
            ];
        }

        $confirmedRefundsTotal = (float) RefundTransaction::query()
            ->when($shop !== null, fn ($q) => $q->where('restaurant_id', $shop->id))
            ->where('status', 'SUCCESS')
            ->whereBetween('processed_at', [$from, $to])
            ->sum('amount');

        $profitability = $shop !== null && $request->user() !== null
            ? app(InventoryReportingService::class)->getProfitReport($request->user(), [
                'restaurant_slug' => $shop->slug,
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
            ])
            : null;

        return ApiResponse::success(
            data: [
                'timezone' => $tz,
                'range' => [
                    'from' => $from->toDateString(),
                    'to' => $to->toDateString(),
                ],
                'summary' => [
                    'totalOrders' => $summary['totalOrders'],
                    'deliveredOrders' => $summary['deliveredOrders'],
                    'cancelledOrders' => $summary['cancelledOrders'],
                    'refundedOrders' => $summary['refundedOrders'],
                    'grossSales' => $summary['grossSales'],
                    'discounts' => $summary['discounts'],
                    'deliveryFees' => $summary['deliveryFees'],
                    'serviceFees' => $summary['serviceFees'],
                    'netRevenue' => $summary['bookedRevenue'],
                    'bookedRevenue' => $summary['bookedRevenue'],
                    'collectedRevenue' => $summary['collectedRevenue'],
                    'outstandingBalance' => $summary['outstandingBalance'],
                    'refundedAmount' => $summary['refundedAmount'],
                    'averageOrderValue' => $qualifyingCount > 0 ? round($summary['bookedRevenue'] / $qualifyingCount, 2) : 0.0,
                ],
                'periods' => [
                    'today' => $todayPeriod,
                    'week' => $weekPeriod,
                    'month' => $monthPeriod,
                ],
                'byChannel' => $byChannel,
                'byPaymentMethod' => $byPaymentMethod,
                'dailySeries' => $dailySeries,
                'topProducts' => $topProducts,
                'paymentsLedger' => [
                    'settledTransactionsCount' => $settledTx->count(),
                    'settledTotalUsd' => round((float) $settledTx->sum('amount'), 2),
                    'pendingTransactionsCount' => $pendingTx->count(),
                    'pendingTotalUsd' => round((float) $pendingTx->sum('amount'), 2),
                    'confirmedRefundsUsd' => round($confirmedRefundsTotal, 2),
                    'byCashier' => $byCashier,
                ],
                'profitability' => $profitability,
            ],
            message: 'Sales report loaded',
        );
    }
}
