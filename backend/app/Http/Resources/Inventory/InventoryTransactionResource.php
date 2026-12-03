<?php

namespace App\Http\Resources\Inventory;

use App\Enums\Inventory\InventoryTransactionType;
use App\Models\Inventory\InventoryTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin InventoryTransaction
 */
class InventoryTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'transactionNumber' => $this->transaction_number,
            'restaurantId' => (int) $this->restaurant_id,
            'inventoryLocationId' => (int) $this->inventory_location_id,
            'locationName' => $this->whenLoaded('location', fn () => $this->location?->name),
            'ingredientId' => (int) $this->ingredient_id,
            'ingredientName' => $this->whenLoaded('ingredient', fn () => $this->ingredient?->name),
            'ingredientSku' => $this->whenLoaded('ingredient', fn () => $this->ingredient?->sku),
            'transactionType' => $this->transaction_type instanceof InventoryTransactionType ? $this->transaction_type->value : (string) $this->transaction_type,
            'quantity' => (float) $this->quantity,
            'unitCode' => $this->whenLoaded('unit', fn () => $this->unit?->code),
            'inputQuantity' => (float) $this->input_quantity,
            'inputUnitCode' => $this->whenLoaded('inputUnit', fn () => $this->inputUnit?->code),
            'onHandDelta' => (float) $this->on_hand_delta,
            'reservedDelta' => (float) $this->reserved_delta,
            'onHandAfter' => (float) $this->on_hand_after,
            'reservedAfter' => (float) $this->reserved_after,
            'unitCost' => $this->unit_cost !== null ? (float) $this->unit_cost : null,
            'totalCost' => $this->total_cost !== null ? (float) $this->total_cost : null,
            'referenceType' => $this->reference_type,
            'referenceId' => $this->reference_id !== null ? (int) $this->reference_id : null,
            'referenceNumber' => $this->reference_number,
            'batchNumber' => $this->batch_number,
            'expiryDate' => $this->expiry_date?->toDateString(),
            'notes' => $this->notes,
            'isOverride' => (bool) $this->is_override,
            'createdByName' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->name),
            'transactionDate' => $this->transaction_date?->toIso8601String(),
        ];
    }
}
