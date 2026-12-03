<?php

namespace App\Http\Resources\Order;

use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentTransactionStatus;
use App\Models\Order\OrderPayment;
use App\Models\Order\PaymentVerificationEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrderPayment
 */
class OrderPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $method = $this->payment_method instanceof PaymentMethod
            ? $this->payment_method->value
            : (string) $this->payment_method;
        $status = $this->status instanceof PaymentTransactionStatus
            ? $this->status->value
            : (string) $this->status;

        $orderTotal = $this->relationLoaded('order') && $this->order !== null ? (float) $this->order->total : null;
        $hasAmountDiscrepancy = $orderTotal !== null
            && $status === PaymentTransactionStatus::Pending->value
            && (float) $this->amount > $orderTotal;

        return [
            'id' => $this->id,
            'paymentNumber' => $this->payment_number,
            'orderId' => $this->order_id,
            'orderNumber' => $this->relationLoaded('order') ? $this->order?->order_number : null,
            'orderTotal' => $orderTotal,
            'orderPaymentStatus' => $this->relationLoaded('order') && $this->order !== null
                ? (is_object($this->order->payment_status) ? $this->order->payment_status->value : (string) $this->order->payment_status)
                : null,
            'restaurantId' => $this->restaurant_id,
            'cashShiftId' => $this->cash_shift_id,
            'shiftNumber' => $this->relationLoaded('shift') ? $this->shift?->shift_number : null,
            'cashierUserId' => $this->cashier_user_id,
            'cashierName' => $this->relationLoaded('cashier') ? $this->cashier?->name : null,
            'paymentMethod' => $method,
            'provider' => $this->provider,
            'providerTransactionId' => $this->provider_transaction_id,
            'paymentReference' => $this->payment_reference,
            'amount' => (float) $this->amount,
            'tenderedAmount' => $this->tendered_amount !== null ? (float) $this->tendered_amount : null,
            'changeAmount' => $this->change_amount !== null ? (float) $this->change_amount : null,
            'currency' => $this->currency,
            'exchangeRate' => (float) $this->exchange_rate_snapshot,
            'amountKhr' => $this->amount_khr !== null ? (float) $this->amount_khr : null,
            'status' => $status,
            'refundedAmount' => (float) $this->refunded_amount,
            'remainingRefundable' => $this->remainingRefundableAmount(),
            'qrPayload' => $this->qr_payload,
            'providerExpiresAt' => $this->provider_expires_at?->toIso8601String(),
            'paidAt' => $this->paid_at?->toIso8601String(),
            'verifiedAt' => $this->verified_at?->toIso8601String(),
            'verifiedByUserId' => $this->verified_by_user_id,
            'verifiedByName' => $this->relationLoaded('verifiedBy') ? $this->verifiedBy?->name : null,
            'verificationNote' => $this->verification_note,
            'metadata' => $this->metadata ?? [],
            'hasDiscrepancy' => $hasAmountDiscrepancy || ($this->relationLoaded('verificationEvents') && $this->verificationEvents->contains(fn (PaymentVerificationEvent $e): bool => str_starts_with($e->event_type, 'DISCREPANCY'))),
            'createdAt' => $this->created_at?->toIso8601String(),
            'events' => $this->whenLoaded('verificationEvents', fn (): array => $this->verificationEvents->map(static fn (PaymentVerificationEvent $event): array => [
                'id' => $event->id,
                'eventType' => $event->event_type,
                'previousStatus' => $event->previous_status,
                'newStatus' => $event->new_status,
                'provider' => $event->provider,
                'providerTransactionId' => $event->provider_transaction_id,
                'actorName' => $event->relationLoaded('actor') ? $event->actor?->name : null,
                'note' => $event->note,
                'occurredAt' => $event->occurred_at?->toIso8601String(),
            ])->values()->all()),
        ];
    }
}
