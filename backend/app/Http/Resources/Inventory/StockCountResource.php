<?php

namespace App\Http\Resources\Inventory;

use App\Enums\Inventory\StockCountStatus;
use App\Models\Inventory\StockCount;
use App\Models\Inventory\StockCountItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockCount
 */
class StockCountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'countNumber' => $this->count_number,
            'restaurantId' => (int) $this->restaurant_id,
            'inventoryLocationId' => (int) $this->inventory_location_id,
            'locationName' => $this->whenLoaded('location', fn () => $this->location?->name),
            'title' => $this->title,
            'countDate' => $this->count_date?->toDateString(),
            'status' => $this->status instanceof StockCountStatus ? $this->status->value : (string) $this->status,
            'notes' => $this->notes,
            'rejectionReason' => $this->rejection_reason,
            'itemsCount' => $this->whenCounted('items', (int) ($this->items_count ?? 0)),
            'items' => $this->whenLoaded('items', fn (): array => $this->items->map(static fn (StockCountItem $item): array => [
                'id' => $item->id,
                'ingredientId' => (int) $item->ingredient_id,
                'ingredientSku' => $item->ingredient?->sku,
                'ingredientName' => $item->ingredient?->name,
                'unitCode' => $item->unit?->code ?? $item->ingredient?->baseUnit?->code,
                'systemQty' => (float) $item->system_qty,
                'countedQty' => $item->counted_qty !== null ? (float) $item->counted_qty : null,
                'varianceQty' => $item->variance_qty !== null ? (float) $item->variance_qty : null,
                'unitCostSnapshot' => $item->unit_cost_snapshot !== null ? (float) $item->unit_cost_snapshot : null,
                'varianceCost' => $item->variance_cost !== null ? (float) $item->variance_cost : null,
                'notes' => $item->notes,
            ])->values()->all()),
            'createdByName' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->name),
            'approvedByName' => $this->whenLoaded('approvedBy', fn () => $this->approvedBy?->name),
            'appliedByName' => $this->whenLoaded('appliedBy', fn () => $this->appliedBy?->name),
            'submittedAt' => $this->submitted_at?->toIso8601String(),
            'approvedAt' => $this->approved_at?->toIso8601String(),
            'appliedAt' => $this->applied_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
