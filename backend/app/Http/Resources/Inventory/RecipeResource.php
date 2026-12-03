<?php

namespace App\Http\Resources\Inventory;

use App\Enums\Inventory\RecipeStatus;
use App\Models\Inventory\Recipe;
use App\Models\Inventory\RecipeItem;
use App\Models\Inventory\RecipeVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Recipe
 */
class RecipeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $food = $this->relationLoaded('food') ? $this->food : null;
        $baseSelling = $food !== null ? (float) ($food->discount_price ?? $food->price) : 0.0;
        $choiceDelta = ($this->relationLoaded('optionChoice') && $this->optionChoice !== null)
            ? (float) $this->optionChoice->price_delta
            : 0.0;
        $sellingPrice = round($baseSelling + $choiceDelta, 2);
        $unitCost = $this->cached_unit_cost !== null ? (float) $this->cached_unit_cost : null;
        $costComplete = (bool) $this->cost_complete;

        $foodCostPct = ($costComplete && $unitCost !== null && $sellingPrice > 0)
            ? round(($unitCost / $sellingPrice) * 100, 2)
            : null;
        $estGrossProfit = ($costComplete && $unitCost !== null)
            ? round($sellingPrice - $unitCost, 2)
            : null;

        return [
            'id' => $this->id,
            'restaurantId' => (int) $this->restaurant_id,
            'foodId' => (int) $this->food_id,
            'foodSlug' => $food?->slug,
            'foodName' => $food?->name,
            'foodCategory' => $food?->relationLoaded('menuCategory') ? $food->menuCategory?->name : null,
            'foodSellingPrice' => $sellingPrice,
            'foodOptionChoiceId' => $this->food_option_choice_id !== null ? (int) $this->food_option_choice_id : null,
            'variationName' => $this->whenLoaded('optionChoice', fn () => $this->optionChoice?->name),
            'name' => $this->name,
            'version' => (int) $this->version,
            'servingSize' => (float) $this->serving_size,
            'yieldQuantity' => (float) $this->yield_quantity,
            'yieldUnit' => $this->yield_unit,
            'instructions' => $this->instructions,
            'notes' => $this->notes,
            'status' => $this->status instanceof RecipeStatus ? $this->status->value : (string) $this->status,
            'cachedTotalCost' => $this->cached_total_cost !== null ? round((float) $this->cached_total_cost, 4) : null,
            'cachedUnitCost' => $unitCost !== null ? round($unitCost, 4) : null,
            'costComplete' => $costComplete,
            'foodCostPercent' => $foodCostPct,
            'estimatedGrossProfit' => $estGrossProfit,
            'costCalculatedAt' => $this->cost_calculated_at?->toIso8601String(),
            'items' => $this->whenLoaded('items', fn (): array => $this->items->map(static fn (RecipeItem $item): array => [
                'id' => $item->id,
                'ingredientId' => (int) $item->ingredient_id,
                'ingredientSku' => $item->ingredient?->sku,
                'ingredientName' => $item->ingredient?->name,
                'ingredientNameKm' => $item->ingredient?->name_km,
                'baseUnitId' => $item->ingredient?->base_unit_id,
                'baseUnitCode' => $item->ingredient?->baseUnit?->code,
                'averageUnitCost' => $item->ingredient?->average_unit_cost !== null ? (float) $item->ingredient->average_unit_cost : null,
                'unitId' => (int) $item->unit_id,
                'unitCode' => $item->unit?->code,
                'quantity' => (float) $item->quantity,
                'wastagePercent' => (float) $item->wastage_percent,
                'notes' => $item->notes,
            ])->values()->all()),
            'versions' => $this->whenLoaded('versions', fn (): array => $this->versions->map(static fn (RecipeVersion $v): array => [
                'id' => $v->id,
                'version' => (int) $v->version,
                'servingSize' => (float) $v->serving_size,
                'yieldQuantity' => (float) $v->yield_quantity,
                'totalCostSnapshot' => $v->total_cost_snapshot !== null ? (float) $v->total_cost_snapshot : null,
                'costPerServingSnapshot' => $v->cost_per_serving_snapshot !== null ? (float) $v->cost_per_serving_snapshot : null,
                'changeNote' => $v->change_note,
                'createdByName' => $v->createdBy?->name,
                'effectiveFrom' => $v->effective_from?->toIso8601String(),
                'itemsSnapshot' => $v->items_snapshot,
            ])->values()->all()),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
