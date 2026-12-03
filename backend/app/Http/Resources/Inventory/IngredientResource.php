<?php

namespace App\Http\Resources\Inventory;

use App\Enums\Inventory\IngredientStatus;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\IngredientCostHistory;
use App\Models\Inventory\InventoryBalance;
use App\Models\Inventory\InventoryBatch;
use App\Models\Inventory\SupplierIngredient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ingredient
 */
class IngredientResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $available = $this->availableStock();
        $threshold = max((float) $this->minimum_stock, (float) $this->reorder_level);
        $stockState = $available <= 0
            ? 'OUT_OF_STOCK'
            : (($threshold > 0 && $available <= $threshold) ? 'LOW_STOCK' : 'IN_STOCK');

        return [
            'id' => $this->id,
            'restaurantId' => (int) $this->restaurant_id,
            'ingredientCategoryId' => (int) $this->ingredient_category_id,
            'category' => $this->whenLoaded('category', fn (): ?array => $this->category ? (new IngredientCategoryResource($this->category))->resolve($request) : null),
            'sku' => $this->sku,
            'name' => $this->name,
            'nameEn' => $this->name_en,
            'nameKm' => $this->name_km,
            'imageUrl' => $this->image_url,
            'description' => $this->description,
            'baseUnitId' => (int) $this->base_unit_id,
            'baseUnit' => $this->whenLoaded('baseUnit', fn (): ?array => $this->baseUnit ? (new MeasurementUnitResource($this->baseUnit))->resolve($request) : null),
            'purchaseUnitId' => $this->purchase_unit_id !== null ? (int) $this->purchase_unit_id : null,
            'purchaseUnit' => $this->whenLoaded('purchaseUnit', fn (): ?array => $this->purchaseUnit ? (new MeasurementUnitResource($this->purchaseUnit))->resolve($request) : null),
            'preferredSupplierId' => $this->preferred_supplier_id !== null ? (int) $this->preferred_supplier_id : null,
            'preferredSupplier' => $this->whenLoaded('preferredSupplier', fn (): ?array => $this->preferredSupplier ? [
                'id' => $this->preferredSupplier->id,
                'code' => $this->preferredSupplier->code,
                'name' => $this->preferredSupplier->name,
            ] : null),
            'defaultLocationId' => $this->default_location_id !== null ? (int) $this->default_location_id : null,
            'defaultLocation' => $this->whenLoaded('defaultLocation', fn (): ?array => $this->defaultLocation ? [
                'id' => $this->defaultLocation->id,
                'code' => $this->defaultLocation->code,
                'name' => $this->defaultLocation->name,
                'nameKm' => $this->defaultLocation->name_km,
            ] : null),
            'storageLocation' => $this->storage_location,
            'minimumStock' => (float) $this->minimum_stock,
            'reorderLevel' => (float) $this->reorder_level,
            'currentStock' => (float) $this->current_stock,
            'reservedStock' => (float) $this->reserved_stock,
            'availableStock' => $available,
            'stockState' => $stockState,
            'averageUnitCost' => $this->average_unit_cost !== null ? round((float) $this->average_unit_cost, 4) : null,
            'lastPurchaseCost' => $this->last_purchase_cost !== null ? round((float) $this->last_purchase_cost, 4) : null,
            'stockValuationUsd' => ($this->current_stock > 0 && $this->average_unit_cost !== null)
                ? round((float) $this->current_stock * (float) $this->average_unit_cost, 2)
                : 0.0,
            'trackExpiry' => (bool) $this->track_expiry,
            'trackBatch' => (bool) $this->track_batch,
            'status' => $this->status instanceof IngredientStatus ? $this->status->value : (string) $this->status,
            'archivedAt' => $this->archived_at?->toIso8601String(),
            'conversions' => $this->whenLoaded('conversions', fn (): array => IngredientConversionResource::collection($this->conversions)->resolve($request)),
            'balances' => $this->whenLoaded('balances', fn (): array => $this->balances->map(static fn (InventoryBalance $b): array => [
                'id' => $b->id,
                'locationId' => $b->inventory_location_id,
                'locationName' => $b->location?->name,
                'onHandQty' => (float) $b->on_hand_qty,
                'reservedQty' => (float) $b->reserved_qty,
                'availableQty' => $b->availableQty(),
                'lastTransactionAt' => $b->last_transaction_at?->toIso8601String(),
            ])->values()->all()),
            'batches' => $this->whenLoaded('batches', fn (): array => $this->batches->map(static fn (InventoryBatch $b): array => [
                'id' => $b->id,
                'batchNumber' => $b->batch_number,
                'expiryDate' => $b->expiry_date?->toDateString(),
                'initialQty' => (float) $b->initial_qty,
                'remainingQty' => (float) $b->remaining_qty,
                'unitCost' => $b->unit_cost !== null ? (float) $b->unit_cost : null,
                'status' => $b->status,
                'receivedAt' => $b->received_at?->toIso8601String(),
            ])->values()->all()),
            'supplierLinks' => $this->whenLoaded('supplierLinks', fn (): array => $this->supplierLinks->map(static fn (SupplierIngredient $link): array => [
                'id' => $link->id,
                'supplierId' => $link->supplier_id,
                'supplierName' => $link->supplier?->name,
                'supplierSku' => $link->supplier_sku,
                'purchaseUnitId' => $link->purchase_unit_id,
                'purchaseUnitCode' => $link->purchaseUnit?->code,
                'lastUnitPrice' => $link->last_unit_price !== null ? (float) $link->last_unit_price : null,
                'leadTimeDays' => $link->lead_time_days,
                'isPreferred' => (bool) $link->is_preferred,
            ])->values()->all()),
            'costHistories' => $this->whenLoaded('costHistories', fn (): array => $this->costHistories->map(static fn (IngredientCostHistory $h): array => [
                'id' => $h->id,
                'previousAverageCost' => $h->previous_average_cost !== null ? (float) $h->previous_average_cost : null,
                'newAverageCost' => (float) $h->new_average_cost,
                'unitCostSource' => (float) $h->unit_cost_source,
                'quantityDelta' => (float) $h->quantity_delta,
                'stockAfter' => (float) $h->stock_after,
                'sourceType' => $h->source_type,
                'notes' => $h->notes,
                'createdByName' => $h->createdBy?->name,
                'recordedAt' => $h->recorded_at?->toIso8601String(),
            ])->values()->all()),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
