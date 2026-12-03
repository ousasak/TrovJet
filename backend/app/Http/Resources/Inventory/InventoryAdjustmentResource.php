<?php

namespace App\Http\Resources\Inventory;

use App\Enums\Inventory\ApprovalStatus;
use App\Models\Inventory\InventoryAdjustment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin InventoryAdjustment
 */
class InventoryAdjustmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'adjustmentNumber' => $this->adjustment_number,
            'restaurantId' => (int) $this->restaurant_id,
            'inventoryLocationId' => (int) $this->inventory_location_id,
            'locationName' => $this->whenLoaded('location', fn () => $this->location?->name),
            'ingredientId' => (int) $this->ingredient_id,
            'ingredientSku' => $this->whenLoaded('ingredient', fn () => $this->ingredient?->sku),
            'ingredientName' => $this->whenLoaded('ingredient', fn () => $this->ingredient?->name),
            'baseUnitCode' => $this->whenLoaded('ingredient', fn () => $this->ingredient?->baseUnit?->code),
            'unitId' => (int) $this->unit_id,
            'unitCode' => $this->whenLoaded('unit', fn () => $this->unit?->code),
            'adjustmentType' => $this->adjustment_type,
            'reason' => $this->reason,
            'notes' => $this->notes,
            'attachmentUrl' => $this->attachment_url,
            'beforeQty' => (float) $this->before_qty,
            'adjustedQty' => (float) $this->adjusted_qty,
            'baseAdjustedQty' => (float) $this->base_adjusted_qty,
            'afterQty' => (float) $this->after_qty,
            'unitCost' => $this->unit_cost !== null ? (float) $this->unit_cost : null,
            'totalCost' => (float) $this->total_cost,
            'status' => $this->status instanceof ApprovalStatus ? $this->status->value : (string) $this->status,
            'createdByName' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->name),
            'approvedByName' => $this->whenLoaded('approvedBy', fn () => $this->approvedBy?->name),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
