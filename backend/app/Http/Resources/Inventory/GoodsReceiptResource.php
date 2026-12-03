<?php

namespace App\Http\Resources\Inventory;

use App\Enums\Inventory\DiscrepancyType;
use App\Models\Inventory\GoodsReceipt;
use App\Models\Inventory\GoodsReceiptItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GoodsReceipt
 */
class GoodsReceiptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'receiptNumber' => $this->receipt_number,
            'restaurantId' => (int) $this->restaurant_id,
            'purchaseOrderId' => (int) $this->purchase_order_id,
            'poNumber' => $this->whenLoaded('purchaseOrder', fn () => $this->purchaseOrder?->po_number),
            'supplierId' => (int) $this->supplier_id,
            'supplierName' => $this->whenLoaded('supplier', fn () => $this->supplier?->name),
            'inventoryLocationId' => (int) $this->inventory_location_id,
            'locationName' => $this->whenLoaded('location', fn () => $this->location?->name),
            'receivedAt' => $this->received_at?->toIso8601String(),
            'supplierInvoiceNumber' => $this->supplier_invoice_number,
            'totalReceivedCost' => (float) $this->total_received_cost,
            'hasDiscrepancy' => (bool) $this->has_discrepancy,
            'discrepancyNotes' => $this->discrepancy_notes,
            'notes' => $this->notes,
            'receivedByName' => $this->whenLoaded('receivedBy', fn () => $this->receivedBy?->name),
            'items' => $this->whenLoaded('items', fn (): array => $this->items->map(static fn (GoodsReceiptItem $item): array => [
                'id' => $item->id,
                'purchaseOrderItemId' => (int) $item->purchase_order_item_id,
                'ingredientId' => (int) $item->ingredient_id,
                'ingredientSku' => $item->ingredient?->sku,
                'ingredientName' => $item->ingredient?->name,
                'baseUnitCode' => $item->ingredient?->baseUnit?->code,
                'purchaseUnitCode' => $item->purchaseUnit?->code,
                'receivedQty' => (float) $item->received_qty,
                'rejectedQty' => (float) $item->rejected_qty,
                'damagedQty' => (float) $item->damaged_qty,
                'conversionFactor' => (float) $item->conversion_factor,
                'baseReceivedQty' => (float) $item->base_received_qty,
                'actualUnitCost' => (float) $item->actual_unit_cost,
                'baseUnitCost' => (float) $item->base_unit_cost,
                'totalCost' => (float) $item->total_cost,
                'batchNumber' => $item->batch_number,
                'expiryDate' => $item->expiry_date?->toDateString(),
                'discrepancyType' => $item->discrepancy_type instanceof DiscrepancyType ? $item->discrepancy_type->value : (string) $item->discrepancy_type,
                'discrepancyNote' => $item->discrepancy_note,
            ])->values()->all()),
        ];
    }
}
