<?php

namespace App\Http\Resources\Table;

use App\Enums\Table\SplitBillStatus;
use App\Enums\Table\SplitBillType;
use App\Http\Resources\Order\OrderPaymentResource;
use App\Models\Table\SplitBill;
use App\Models\Table\SplitBillItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SplitBill
 */
class SplitBillResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'billNumber' => $this->bill_number,
            'restaurantId' => $this->restaurant_id,
            'diningSessionId' => $this->dining_session_id,
            'sessionNumber' => $this->relationLoaded('session') ? $this->session?->session_number : null,
            'tableNumber' => $this->relationLoaded('session') ? $this->session?->primaryTable?->table_number : null,
            'splitType' => $this->split_type instanceof SplitBillType ? $this->split_type->value : (string) $this->split_type,
            'splitIndex' => (int) $this->split_index,
            'label' => $this->label,
            'guestName' => $this->guest_name,
            'subtotal' => (float) $this->subtotal,
            'discount' => (float) $this->discount,
            'taxAmount' => (float) $this->tax_amount,
            'serviceCharge' => (float) $this->service_charge,
            'totalAmount' => (float) $this->total_amount,
            'paidAmount' => (float) $this->paid_amount,
            'remainingBalance' => $this->remainingBalance(),
            'status' => $this->status instanceof SplitBillStatus ? $this->status->value : (string) $this->status,
            'notes' => $this->notes,
            'paidAt' => $this->paid_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
            'items' => $this->whenLoaded('items', fn (): array => $this->items->map(static fn (SplitBillItem $item): array => [
                'id' => $item->id,
                'orderId' => $item->order_id,
                'orderItemId' => $item->order_item_id,
                'foodName' => $item->relationLoaded('orderItem') ? $item->orderItem?->food_name : null,
                'quantity' => (int) $item->quantity,
                'unitPrice' => (float) $item->unit_price,
                'grossAmount' => (float) $item->gross_amount,
                'discountAmount' => (float) $item->discount_amount,
                'taxAmount' => (float) $item->tax_amount,
                'netAmount' => (float) $item->net_amount,
            ])->values()->all()),
            'payments' => $this->whenLoaded('payments', fn (): array => OrderPaymentResource::collection($this->payments)->resolve($request)),
        ];
    }
}
