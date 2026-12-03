<?php

namespace App\Http\Resources\Inventory;

use App\Enums\Inventory\PurchaseOrderStatus;
use App\Models\Inventory\PurchaseOrder;
use App\Models\Inventory\PurchaseOrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PurchaseOrder
 */
class PurchaseOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'poNumber' => $this->po_number,
            'restaurantId' => (int) $this->restaurant_id,
            'supplierId' => (int) $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn (): ?array => $this->supplier ? [
                'id' => $this->supplier->id,
                'code' => $this->supplier->code,
                'name' => $this->supplier->name,
                'phone' => $this->supplier->phone,
            ] : null),
            'inventoryLocationId' => (int) $this->inventory_location_id,
            'locationName' => $this->whenLoaded('location', fn () => $this->location?->name),
            'status' => $this->status instanceof PurchaseOrderStatus ? $this->status->value : (string) $this->status,
            'orderDate' => $this->order_date?->toDateString(),
            'expectedDate' => $this->expected_date?->toDateString(),
            'subtotal' => (float) $this->subtotal,
            'discountAmount' => (float) $this->discount_amount,
            'additionalCharges' => (float) $this->additional_charges,
            'totalAmount' => (float) $this->total_amount,
            'notes' => $this->notes,
            'rejectionReason' => $this->rejection_reason,
            'cancellationReason' => $this->cancellation_reason,
            'itemsCount' => $this->whenCounted('items', (int) ($this->items_count ?? 0)),
            'receiptsCount' => $this->whenCounted('receipts', (int) ($this->receipts_count ?? 0)),
            'items' => $this->whenLoaded('items', fn (): array => $this->items->map(static fn (PurchaseOrderItem $item): array => [
                'id' => $item->id,
                'ingredientId' => (int) $item->ingredient_id,
                'ingredientSku' => $item->ingredient?->sku,
                'ingredientName' => $item->ingredient?->name,
                'baseUnitCode' => $item->ingredient?->baseUnit?->code,
                'purchaseUnitId' => (int) $item->purchase_unit_id,
                'purchaseUnitCode' => $item->purchaseUnit?->code,
                'orderedQty' => (float) $item->ordered_qty,
                'receivedQty' => (float) $item->received_qty,
                'rejectedQty' => (float) $item->rejected_qty,
                'remainingQty' => $item->remainingQty(),
                'unitCost' => (float) $item->unit_cost,
                'lineTotal' => (float) $item->line_total,
                'conversionFactor' => $item->conversion_factor_snapshot !== null ? (float) $item->conversion_factor_snapshot : null,
                'notes' => $item->notes,
            ])->values()->all()),
            'receipts' => $this->whenLoaded('receipts', fn (): array => GoodsReceiptResource::collection($this->receipts)->resolve($request)),
            'createdByName' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->name),
            'approvedByName' => $this->whenLoaded('approvedBy', fn () => $this->approvedBy?->name),
            'submittedAt' => $this->submitted_at?->toIso8601String(),
            'approvedAt' => $this->approved_at?->toIso8601String(),
            'rejectedAt' => $this->rejected_at?->toIso8601String(),
            'cancelledAt' => $this->cancelled_at?->toIso8601String(),
            'closedAt' => $this->closed_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
