<?php

namespace App\Http\Resources\Inventory;

use App\Enums\Inventory\ApprovalStatus;
use App\Enums\Inventory\WasteCategory;
use App\Models\Inventory\InventoryWaste;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin InventoryWaste
 */
class InventoryWasteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'wasteNumber' => $this->waste_number,
            'restaurantId' => (int) $this->restaurant_id,
            'inventoryLocationId' => (int) $this->inventory_location_id,
            'locationName' => $this->whenLoaded('location', fn () => $this->location?->name),
            'ingredientId' => (int) $this->ingredient_id,
            'ingredientSku' => $this->whenLoaded('ingredient', fn () => $this->ingredient?->sku),
            'ingredientName' => $this->whenLoaded('ingredient', fn () => $this->ingredient?->name),
            'baseUnitCode' => $this->whenLoaded('ingredient', fn () => $this->ingredient?->baseUnit?->code),
            'unitId' => (int) $this->unit_id,
            'unitCode' => $this->whenLoaded('unit', fn () => $this->unit?->code),
            'quantity' => (float) $this->quantity,
            'baseQuantity' => (float) $this->base_quantity,
            'unitCostSnapshot' => $this->unit_cost_snapshot !== null ? (float) $this->unit_cost_snapshot : null,
            'totalCost' => (float) $this->total_cost,
            'wasteCategory' => $this->waste_category instanceof WasteCategory ? $this->waste_category->value : (string) $this->waste_category,
            'reason' => $this->reason,
            'notes' => $this->notes,
            'attachmentUrl' => $this->attachment_url,
            'batchNumber' => $this->batch_number,
            'wasteDate' => $this->waste_date?->toDateString(),
            'status' => $this->status instanceof ApprovalStatus ? $this->status->value : (string) $this->status,
            'rejectionReason' => $this->rejection_reason,
            'reportedByName' => $this->whenLoaded('reportedBy', fn () => $this->reportedBy?->name),
            'approvedByName' => $this->whenLoaded('approvedBy', fn () => $this->approvedBy?->name),
            'approvedAt' => $this->approved_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
