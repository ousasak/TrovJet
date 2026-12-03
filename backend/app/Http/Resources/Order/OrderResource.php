<?php

namespace App\Http\Resources\Order;

use App\Enums\Auth\UserRole;
use App\Enums\Delivery\DeliveryCodStatus;
use App\Enums\Delivery\DeliveryStatus;
use App\Enums\Kds\KitchenTicketStatus;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Enums\Order\PaymentTransactionStatus;
use App\Enums\Order\RefundRequestStatus;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderPayment;
use App\Models\Order\OrderStatusHistory;
use App\Models\Order\RefundRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $actorRole = $request->user()?->role;
        $isConsole = in_array($actorRole, [
            UserRole::Admin,
            UserRole::RestaurantOwner,
            UserRole::RestaurantStaff,
        ], true);

        $customerName = $this->customer_name
            ?? ($this->relationLoaded('user') ? $this->user?->name : null)
            ?? (is_array($this->delivery_address) ? ($this->delivery_address['recipientName'] ?? null) : null);

        $customerPhone = $this->customer_phone
            ?? ($this->relationLoaded('user') ? $this->user?->phone : null)
            ?? (is_array($this->delivery_address) ? ($this->delivery_address['phone'] ?? null) : null);

        $kitchenStatus = null;
        if ($this->relationLoaded('kitchenTicket') && $this->kitchenTicket !== null) {
            $ktStatus = $this->kitchenTicket->status;
            $kitchenStatus = $ktStatus instanceof KitchenTicketStatus ? $ktStatus->value : (string) $ktStatus;
        }

        $currentTable = $this->relationLoaded('diningSession') && $this->diningSession !== null
            ? $this->diningSession->primaryTable
            : ($this->relationLoaded('diningTable') ? $this->diningTable : null);
        $originTable = $this->relationLoaded('originTable') ? $this->originTable : null;

        $base = [
            'id' => (string) $this->id,
            'number' => $this->order_number,
            'restaurantSlug' => $this->restaurant->slug,
            'restaurantName' => $this->restaurant->name,
            'restaurantEmoji' => $this->restaurant->emoji,
            'channel' => $this->channel instanceof OrderChannel ? $this->channel->value : (string) $this->channel,
            'diningSessionId' => $this->dining_session_id !== null ? (int) $this->dining_session_id : null,
            'sessionNumber' => $this->relationLoaded('diningSession') ? $this->diningSession?->session_number : null,
            'diningTableId' => $currentTable?->id ?? ($this->dining_table_id !== null ? (int) $this->dining_table_id : null),
            'tableNumber' => $currentTable?->table_number,
            'originTableId' => $this->origin_table_id !== null ? (int) $this->origin_table_id : null,
            'originTableNumber' => $originTable?->table_number,
            'orderRound' => (int) ($this->order_round ?? 1),
            'customerName' => $customerName,
            'customerPhone' => $customerPhone,
            'customer' => $this->whenLoaded('user', fn (): ?array => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'phone' => $this->user->phone,
            ] : null),
            'lines' => $this->items->map(static fn (OrderItem $item): array => [
                'id' => $item->id,
                'key' => $item->food_slug.'|'.$item->id,
                'foodId' => $item->food_slug,
                'name' => $item->food_name,
                'emoji' => $item->emoji,
                'imageUrl' => $item->image_url,
                'unitPrice' => (float) $item->unit_price,
                'quantity' => (int) $item->quantity,
                'lineTotal' => (float) $item->line_total,
                'selections' => $item->selections ?? [],
                'addons' => $item->addons ?? [],
                'note' => (string) ($item->note ?? ''),
                'isCancelled' => (bool) $item->is_cancelled,
                'cancelledAt' => $item->cancelled_at?->toIso8601String(),
                'cancellationReason' => $item->cancellation_reason,
            ])->values()->all(),
            'summary' => [
                'subtotal' => (float) $this->subtotal,
                'discount' => (float) $this->discount,
                'promotionDiscount' => (float) ($this->promotion_discount ?? 0),
                'loyaltyDiscount' => (float) ($this->loyalty_discount ?? 0),
                'tierDiscount' => (float) ($this->tier_discount ?? 0),
                'deliveryFee' => (float) $this->delivery_fee,
                'serviceFee' => (float) $this->service_fee,
                'total' => (float) $this->total,
            ],
            'discountBreakdown' => $this->applied_discounts_breakdown,
            'deliveryZoneName' => $this->delivery_zone_name,
            'estimatedDeliveryMinutes' => $this->estimated_delivery_minutes !== null ? (int) $this->estimated_delivery_minutes : null,
            'delivery' => $this->whenLoaded('delivery', fn (): ?array => $this->delivery ? [
                'id' => $this->delivery->id,
                'trackingCode' => $this->delivery->tracking_code,
                'status' => $this->delivery->status instanceof DeliveryStatus ? $this->delivery->status->value : (string) $this->delivery->status,
                'statusLabel' => $this->delivery->status instanceof DeliveryStatus ? $this->delivery->status->label() : (string) $this->delivery->status,
                'estimatedMinutes' => $this->delivery->estimated_minutes !== null ? (int) $this->delivery->estimated_minutes : null,
                'estimatedDeliveryAt' => $this->delivery->estimated_delivery_at?->toIso8601String(),
                'driverName' => $this->delivery->relationLoaded('driver') ? $this->delivery->driver?->name : null,
                'driverPhone' => ($this->delivery->relationLoaded('driver') && in_array(
                    $this->delivery->status instanceof DeliveryStatus ? $this->delivery->status->value : (string) $this->delivery->status,
                    ['ASSIGNED', 'DRIVER_ACCEPTED', 'PREPARING_FOR_PICKUP', 'READY_FOR_PICKUP', 'PICKED_UP', 'ON_THE_WAY'],
                    true
                )) ? $this->delivery->driver?->phone : null,
                'deliveredAt' => $this->delivery->delivered_at?->toIso8601String(),
                'failureReason' => $this->delivery->failure_reason,
                'codStatus' => $this->delivery->relationLoaded('codCollection') && $this->delivery->codCollection
                    ? ($this->delivery->codCollection->status instanceof DeliveryCodStatus
                        ? $this->delivery->codCollection->status->value
                        : (string) $this->delivery->codCollection->status)
                    : null,
            ] : null),
            'paidAmount' => $this->paid_amount !== null ? (float) $this->paid_amount : null,
            'changeAmount' => $this->change_amount !== null ? (float) $this->change_amount : null,
            'refundedAmount' => $this->refunded_amount !== null ? (float) $this->refunded_amount : null,
            'outstandingBalance' => $this->outstandingAmount(),
            'couponCode' => $this->coupon_code,
            'fulfilment' => $this->fulfilment instanceof FulfilmentType ? $this->fulfilment->value : (string) $this->fulfilment,
            'paymentMethod' => $this->payment_method instanceof PaymentMethod ? $this->payment_method->value : (string) $this->payment_method,
            'paymentStatus' => $this->payment_status instanceof PaymentStatus ? $this->payment_status->value : (string) $this->payment_status,
            'paymentReference' => $this->payment_reference,
            'paymentVerifiedAt' => $this->payment_verified_at?->toIso8601String(),
            'status' => $this->status instanceof OrderStatus ? $this->status->value : (string) $this->status,
            'kitchenStatus' => $kitchenStatus,
            'address' => $this->delivery_address,
            'specialInstructions' => (string) ($this->special_instructions ?? ''),
            'cancellationReason' => $this->cancellation_reason,
            'createdAt' => ($this->placed_at ?? $this->created_at)?->toIso8601String(),
            'timeline' => $this->statusHistories->map(static fn (OrderStatusHistory $history): array => [
                'status' => $history->status instanceof OrderStatus ? $history->status->value : (string) $history->status,
                'note' => $history->note,
                'at' => $history->occurred_at?->toIso8601String(),
            ])->values()->all(),
        ];

        // Internal cashier, shift, kitchen ticket, and payment ledger details are ONLY for restaurant staff/admin
        if ($isConsole) {
            $base['createdByUserId'] = $this->created_by_user_id !== null ? (int) $this->created_by_user_id : null;
            $base['cashierId'] = $this->cashier_id !== null ? (int) $this->cashier_id : null;
            $base['cashShiftId'] = $this->cash_shift_id !== null ? (int) $this->cash_shift_id : null;
            $base['kitchenTicket'] = $this->whenLoaded('kitchenTicket', fn (): ?array => $this->kitchenTicket ? [
                'id' => $this->kitchenTicket->id,
                'ticketNumber' => $this->kitchenTicket->ticket_number,
                'status' => $kitchenStatus,
                'priority' => (int) $this->kitchenTicket->priority,
                'expectedPrepMinutes' => (int) $this->kitchenTicket->expected_prep_minutes,
                'startedAt' => $this->kitchenTicket->started_at?->toIso8601String(),
                'readyAt' => $this->kitchenTicket->ready_at?->toIso8601String(),
            ] : null);
            $base['payments'] = $this->whenLoaded('payments', fn (): array => $this->payments->map(static fn (OrderPayment $p): array => [
                'id' => $p->id,
                'paymentNumber' => $p->payment_number,
                'method' => $p->payment_method instanceof PaymentMethod ? $p->payment_method->value : (string) $p->payment_method,
                'provider' => $p->provider,
                'providerTransactionId' => $p->provider_transaction_id,
                'paymentReference' => $p->payment_reference,
                'amount' => (float) $p->amount,
                'tenderedAmount' => $p->tendered_amount !== null ? (float) $p->tendered_amount : null,
                'changeAmount' => $p->change_amount !== null ? (float) $p->change_amount : null,
                'currency' => $p->currency,
                'amountKhr' => $p->amount_khr !== null ? (float) $p->amount_khr : null,
                'exchangeRate' => (float) $p->exchange_rate_snapshot,
                'status' => $p->status instanceof PaymentTransactionStatus ? $p->status->value : (string) $p->status,
                'refundedAmount' => (float) $p->refunded_amount,
                'remainingRefundable' => $p->remainingRefundableAmount(),
                'cashShiftId' => $p->cash_shift_id,
                'cashierUserId' => $p->cashier_user_id,
                'paidAt' => $p->paid_at?->toIso8601String(),
                'verifiedAt' => $p->verified_at?->toIso8601String(),
            ])->values()->all());
            $base['refundRequests'] = $this->whenLoaded('refundRequests', fn (): array => $this->refundRequests->map(static fn (RefundRequest $r): array => [
                'id' => $r->id,
                'refundNumber' => $r->refund_number,
                'type' => is_object($r->refund_type) ? $r->refund_type->value : (string) $r->refund_type,
                'method' => is_object($r->refund_method) ? $r->refund_method->value : (string) $r->refund_method,
                'amount' => (float) $r->amount,
                'status' => $r->status instanceof RefundRequestStatus ? $r->status->value : (string) $r->status,
                'reason' => $r->reason,
                'createdAt' => $r->created_at?->toIso8601String(),
            ])->values()->all());
        }

        return $base;
    }
}
