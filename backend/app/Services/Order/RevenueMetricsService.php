<?php

namespace App\Services\Order;

use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentStatus;
use App\Models\Order\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class RevenueMetricsService
{
    public function timezone(): string
    {
        return (string) config('app.timezone', 'Asia/Phnom_Penh');
    }

    /**
     * Summarize revenue, collection, outstanding balance, and refunds for an order query.
     *
     * @param  Builder<Order>  $query
     * @return array{
     *     totalOrders: int,
     *     pendingOrders: int,
     *     activeOrders: int,
     *     deliveredOrders: int,
     *     cancelledOrders: int,
     *     refundedOrders: int,
     *     grossSales: float,
     *     discounts: float,
     *     deliveryFees: float,
     *     serviceFees: float,
     *     bookedRevenue: float,
     *     collectedRevenue: float,
     *     outstandingBalance: float,
     *     refundedAmount: float,
     * }
     */
    public function summarizeQuery(Builder $query): array
    {
        $cancelled = OrderStatus::Cancelled->value;
        $pending = OrderStatus::Pending->value;
        $delivered = OrderStatus::Delivered->value;
        $paid = PaymentStatus::Paid->value;
        $partiallyPaid = PaymentStatus::PartiallyPaid->value;
        $partiallyRefunded = PaymentStatus::PartiallyRefunded->value;
        $refunded = PaymentStatus::Refunded->value;

        $activeStatuses = sprintf(
            "'%s','%s','%s','%s','%s'",
            OrderStatus::Pending->value,
            OrderStatus::Confirmed->value,
            OrderStatus::Preparing->value,
            OrderStatus::Ready->value,
            OrderStatus::OutForDelivery->value,
        );

        $row = (clone $query)
            ->selectRaw("
                COUNT(*) as total_orders,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_orders,
                SUM(CASE WHEN status IN ({$activeStatuses}) THEN 1 ELSE 0 END) as active_orders,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as delivered_orders,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled_orders,
                SUM(CASE WHEN payment_status IN (?, ?) THEN 1 ELSE 0 END) as refunded_orders,
                COALESCE(SUM(CASE WHEN status != ? AND payment_status != ? THEN subtotal ELSE 0 END), 0) as gross_sales,
                COALESCE(SUM(CASE WHEN status != ? AND payment_status != ? THEN discount ELSE 0 END), 0) as total_discounts,
                COALESCE(SUM(CASE WHEN status != ? AND payment_status != ? THEN delivery_fee ELSE 0 END), 0) as total_delivery_fees,
                COALESCE(SUM(CASE WHEN status != ? AND payment_status != ? THEN service_fee ELSE 0 END), 0) as total_service_fees,
                COALESCE(SUM(CASE WHEN status != ? AND payment_status != ? THEN total ELSE 0 END), 0) as booked_revenue,
                COALESCE(SUM(CASE
                    WHEN status != ? AND payment_status IN (?, ?) THEN total
                    WHEN status != ? AND payment_status = ? THEN (CASE WHEN COALESCE(paid_amount, 0) < total THEN COALESCE(paid_amount, 0) ELSE total END)
                    ELSE 0 END), 0) as collected_revenue,
                COALESCE(SUM(CASE
                    WHEN payment_status = ? THEN COALESCE(refunded_amount, total)
                    WHEN payment_status = ? THEN COALESCE(refunded_amount, 0)
                    ELSE 0 END), 0) as refunded_amount
            ", [
                $pending,
                $delivered,
                $cancelled,
                $refunded, $partiallyRefunded,
                $cancelled, $refunded,
                $cancelled, $refunded,
                $cancelled, $refunded,
                $cancelled, $refunded,
                $cancelled, $refunded,
                $cancelled, $paid, $partiallyRefunded,
                $cancelled, $partiallyPaid,
                $refunded,
                $partiallyRefunded,
            ])
            ->first();

        $bookedRevenue = round((float) ($row?->booked_revenue ?? 0), 2);
        $collectedRevenue = round((float) ($row?->collected_revenue ?? 0), 2);
        $outstandingBalance = round(max($bookedRevenue - $collectedRevenue, 0.0), 2);

        return [
            'totalOrders' => (int) ($row?->total_orders ?? 0),
            'pendingOrders' => (int) ($row?->pending_orders ?? 0),
            'activeOrders' => (int) ($row?->active_orders ?? 0),
            'deliveredOrders' => (int) ($row?->delivered_orders ?? 0),
            'cancelledOrders' => (int) ($row?->cancelled_orders ?? 0),
            'refundedOrders' => (int) ($row?->refunded_orders ?? 0),
            'grossSales' => round((float) ($row?->gross_sales ?? 0), 2),
            'discounts' => round((float) ($row?->total_discounts ?? 0), 2),
            'deliveryFees' => round((float) ($row?->total_delivery_fees ?? 0), 2),
            'serviceFees' => round((float) ($row?->total_service_fees ?? 0), 2),
            'bookedRevenue' => $bookedRevenue,
            'collectedRevenue' => $collectedRevenue,
            'outstandingBalance' => $outstandingBalance,
            'refundedAmount' => round((float) ($row?->refunded_amount ?? 0), 2),
        ];
    }

    /**
     * Build a daily series in the configured local business timezone.
     *
     * @param  Collection<int, Order>  $orders
     * @return list<array{date: string, orders: int, revenue: float, bookedRevenue: float, collectedRevenue: float}>
     */
    public function buildDailySeries(Collection $orders, Carbon $from, Carbon $to): array
    {
        $tz = $this->timezone();
        $seriesMap = [];
        $cursor = $from->copy()->timezone($tz)->startOfDay();
        $end = $to->copy()->timezone($tz)->startOfDay();

        while ($cursor->lte($end)) {
            $key = $cursor->format('Y-m-d');
            $seriesMap[$key] = [
                'date' => $key,
                'orders' => 0,
                'revenue' => 0.0,
                'bookedRevenue' => 0.0,
                'collectedRevenue' => 0.0,
            ];
            $cursor->addDay();
        }

        foreach ($orders as $order) {
            if ($order->placed_at === null) {
                continue;
            }
            $dayKey = $order->placed_at->copy()->timezone($tz)->format('Y-m-d');
            if (! isset($seriesMap[$dayKey])) {
                continue;
            }

            $seriesMap[$dayKey]['orders']++;
            $booked = $order->bookedAmount();
            $collected = $order->collectedAmount();

            $seriesMap[$dayKey]['bookedRevenue'] = round($seriesMap[$dayKey]['bookedRevenue'] + $booked, 2);
            $seriesMap[$dayKey]['collectedRevenue'] = round($seriesMap[$dayKey]['collectedRevenue'] + $collected, 2);
            $seriesMap[$dayKey]['revenue'] = $seriesMap[$dayKey]['bookedRevenue'];
        }

        return array_values($seriesMap);
    }
}
