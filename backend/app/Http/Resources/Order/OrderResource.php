<?php

namespace App\Http\Resources\Order;

use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderStatusHistory;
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
        $customerName = $this->customer_name
            ?? ($this->relationLoaded('user') ? $this->user?->name : null)
            ?? (is_array($this->delivery_address) ? ($this->delivery_address['recipientName'] ?? null) : null);

        $customerPhone = $this->customer_phone
            ?? ($this->relationLoaded('user') ? $this->user?->phone : null)
            ?? (is_array($this->delivery_address) ? ($this->delivery_address['phone'] ?? null) : null);

        return [
            'id' => (string) $this->id,
            'number' => $this->order_number,
            'restaurantSlug' => $this->restaurant->slug,
            'restaurantName' => $this->restaurant->name,
            'restaurantEmoji' => $this->restaurant->emoji,
            'channel' => $this->channel instanceof OrderChannel ? $this->channel->value : (string) $this->channel,
            'customerName' => $customerName,
            'customerPhone' => $customerPhone,
            'customer' => $this->whenLoaded('user', fn (): ?array => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'phone' => $this->user->phone,
            ] : null),
            'lines' => $this->items->map(static fn (OrderItem $item): array => [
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
            ])->values()->all(),
            'summary' => [
                'subtotal' => (float) $this->subtotal,
                'discount' => (float) $this->discount,
                'deliveryFee' => (float) $this->delivery_fee,
                'serviceFee' => (float) $this->service_fee,
                'total' => (float) $this->total,
            ],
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
            'createdByUserId' => $this->created_by_user_id !== null ? (int) $this->created_by_user_id : null,
            'status' => $this->status instanceof OrderStatus ? $this->status->value : (string) $this->status,
            'address' => $this->delivery_address,
            'specialInstructions' => (string) ($this->special_instructions ?? ''),
            'createdAt' => ($this->placed_at ?? $this->created_at)?->toIso8601String(),
            'timeline' => $this->statusHistories->map(static fn (OrderStatusHistory $history): array => [
                'status' => $history->status instanceof OrderStatus ? $history->status->value : (string) $history->status,
                'note' => $history->note,
                'at' => $history->occurred_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
