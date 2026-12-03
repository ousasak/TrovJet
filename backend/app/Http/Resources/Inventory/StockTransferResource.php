<?php

namespace App\Http\Resources\Inventory;

use App\Enums\Inventory\StockTransferStatus;
use App\Models\Inventory\StockTransfer;
use App\Models\Inventory\StockTransferItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockTransfer
 */
class StockTransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'transferNumber' => $this->transfer_number,
            'fromRestaurantId' => (int) $this->from_restaurant_id,
            'fromRestaurantName' => $this->whenLoaded('fromRestaurant', fn () => $this->fromRestaurant?->name),
            'toRestaurantId' => (int) $this->to_restaurant_id,
            'toRestaurantName' => $this->whenLoaded('toRestaurant', fn () => $this->toRestaurant?->name),
            'fromLocationId' => (int) $this->from_location_id,
            'fromLocationName' => $this->whenLoaded('fromLocation', fn () => $this->fromLocation?->name),
            'toLocationId' => (int) $this->to_location_id,
            'toLocationName' => $this->whenLoaded('toLocation', fn () => $this->toLocation?->name),
            'status' => $this->status instanceof StockTransferStatus ? $this->status->value : (string) $this->status,
            'notes' => $this->notes,
            'discrepancyNotes' => $this->discrepancy_notes,
            'items' => $this->whenLoaded('items', fn (): array => $this->items->map(static fn (StockTransferItem $item): array => [
                'id' => $item->id,
                'fromIngredientId' => (int) $item->from_ingredient_id,
                'fromIngredientSku' => $item->fromIngredient?->sku,
                'fromIngredientName' => $item->fromIngredient?->name,
                'toIngredientId' => $item->to_ingredient_id !== null ? (int) $item->to_ingredient_id : null,
                'unitId' => (int) $item->unit_id,
                'unitCode' => $item->unit?->code,
                'requestedQty' => (float) $item->requested_qty,
                'dispatchedQty' => (float) $item->dispatched_qty,
                'receivedQty' => (float) $item->received_qty,
                'unitCostSnapshot' => $item->unit_cost_snapshot !== null ? (float) $item->unit_cost_snapshot : null,
                'discrepancyNote' => $item->discrepancy_note,
            ])->values()->all()),
            'createdByName' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->name),
            'approvedByName' => $this->whenLoaded('approvedBy', fn () => $this->approvedBy?->name),
            'dispatchedAt' => $this->dispatched_at?->toIso8601String(),
            'receivedAt' => $this->received_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
