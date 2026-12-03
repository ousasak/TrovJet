<?php

namespace App\Http\Resources\Order;

use App\Enums\Order\PaymentMethod;
use App\Enums\Order\RefundRequestStatus;
use App\Enums\Order\RefundTransactionStatus;
use App\Enums\Order\RefundType;
use App\Models\Order\RefundRequest;
use App\Models\Order\RefundTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RefundRequest
 */
class RefundRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'refundNumber' => $this->refund_number,
            'orderId' => $this->order_id,
            'orderNumber' => $this->relationLoaded('order') ? $this->order?->order_number : null,
            'orderTotal' => $this->relationLoaded('order') && $this->order !== null ? (float) $this->order->total : null,
            'orderPaymentStatus' => $this->relationLoaded('order') && $this->order !== null
                ? (is_object($this->order->payment_status) ? $this->order->payment_status->value : (string) $this->order->payment_status)
                : null,
            'restaurantId' => $this->restaurant_id,
            'orderPaymentId' => $this->order_payment_id,
            'originalPaymentNumber' => $this->relationLoaded('orderPayment') ? $this->orderPayment?->payment_number : null,
            'refundType' => $this->refund_type instanceof RefundType ? $this->refund_type->value : (string) $this->refund_type,
            'refundMethod' => $this->refund_method instanceof PaymentMethod ? $this->refund_method->value : (string) $this->refund_method,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'exchangeRate' => (float) $this->exchange_rate_snapshot,
            'reason' => $this->reason,
            'notes' => $this->notes,
            'supportingReference' => $this->supporting_reference,
            'refundItems' => $this->refund_items ?? [],
            'status' => $this->status instanceof RefundRequestStatus ? $this->status->value : (string) $this->status,
            'requestedByUserId' => $this->requested_by_user_id,
            'requestedByName' => $this->relationLoaded('requestedBy') ? $this->requestedBy?->name : null,
            'approvedByUserId' => $this->approved_by_user_id,
            'approvedByName' => $this->relationLoaded('approvedBy') ? $this->approvedBy?->name : null,
            'approvedAt' => $this->approved_at?->toIso8601String(),
            'rejectedByName' => $this->relationLoaded('rejectedBy') ? $this->rejectedBy?->name : null,
            'rejectedAt' => $this->rejected_at?->toIso8601String(),
            'rejectionReason' => $this->rejection_reason,
            'processedByName' => $this->relationLoaded('processedBy') ? $this->processedBy?->name : null,
            'processedAt' => $this->processed_at?->toIso8601String(),
            'couponRestored' => (bool) $this->coupon_restored,
            'createdAt' => $this->created_at?->toIso8601String(),
            'transactions' => $this->whenLoaded('transactions', fn (): array => $this->transactions->map(static fn (RefundTransaction $tx): array => [
                'id' => $tx->id,
                'orderPaymentId' => $tx->order_payment_id,
                'cashShiftId' => $tx->cash_shift_id,
                'refundMethod' => $tx->refund_method instanceof PaymentMethod ? $tx->refund_method->value : (string) $tx->refund_method,
                'provider' => $tx->provider,
                'providerRefundId' => $tx->provider_refund_id,
                'amount' => (float) $tx->amount,
                'currency' => $tx->currency,
                'amountKhr' => $tx->amount_khr !== null ? (float) $tx->amount_khr : null,
                'status' => $tx->status instanceof RefundTransactionStatus ? $tx->status->value : (string) $tx->status,
                'failureReason' => $tx->failure_reason,
                'processedAt' => $tx->processed_at?->toIso8601String(),
            ])->values()->all()),
        ];
    }
}
