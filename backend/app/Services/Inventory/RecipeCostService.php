<?php

namespace App\Services\Inventory;

use App\Enums\Inventory\ModifierAdjustmentType;
use App\Enums\Inventory\RecipeStatus;
use App\Models\Catalog\Food;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\Recipe;
use App\Models\Inventory\RecipeModifier;

class RecipeCostService
{
    public function __construct(
        private readonly UnitConversionService $units,
    ) {}

    /**
     * Authoritative cost breakdown for a stored Recipe record.
     *
     * @return array{
     *     recipeId: int,
     *     foodId: int,
     *     foodOptionChoiceId: ?int,
     *     yieldQuantity: float,
     *     totalCost: float,
     *     costPerServing: float,
     *     costComplete: bool,
     *     missingCostIngredients: list<array{ingredientId: int, sku: string, name: string}>,
     *     sellingPrice: float,
     *     foodCostPercent: ?float,
     *     estimatedGrossProfit: ?float,
     *     grossMarginPercent: ?float,
     *     items: list<array<string, mixed>>,
     * }
     */
    public function calculateRecipeCost(Recipe $recipe, bool $persistCache = false): array
    {
        $recipe->loadMissing([
            'food',
            'optionChoice',
            'items.ingredient.baseUnit',
            'items.unit',
        ]);

        $yieldQty = max((float) ($recipe->yield_quantity ?: 1), 0.0001);
        $totalCostStr = '0.000000';
        $costComplete = true;
        $missing = [];
        $lineBreakdowns = [];

        foreach ($recipe->items as $item) {
            /** @var ?Ingredient $ingredient */
            $ingredient = $item->ingredient;
            if ($ingredient === null) {
                continue;
            }

            $wastageFactor = 1.0 + ((float) $item->wastage_percent / 100.0);
            $grossInputQty = (float) $item->quantity * $wastageFactor;

            $baseQtyStr = $this->units->convertQuantity(
                quantity: $grossInputQty,
                fromUnitId: (int) $item->unit_id,
                toUnitId: (int) $ingredient->base_unit_id,
                ingredient: $ingredient,
                scale: 6,
            );
            $perServingBaseQtyStr = bcdiv($baseQtyStr, number_format($yieldQty, 6, '.', ''), 6);

            $unitCost = $ingredient->average_unit_cost;
            $lineCost = null;
            $perServingLineCost = null;

            if ($unitCost === null) {
                $costComplete = false;
                $missing[] = [
                    'ingredientId' => $ingredient->id,
                    'sku' => $ingredient->sku,
                    'name' => $ingredient->name,
                ];
            } else {
                $unitCostStr = number_format((float) $unitCost, 4, '.', '');
                $lineCostStr = bcmul($baseQtyStr, $unitCostStr, 6);
                $totalCostStr = bcadd($totalCostStr, $lineCostStr, 6);
                $lineCost = round((float) $lineCostStr, 4);
                $perServingLineCost = round((float) bcdiv($lineCostStr, number_format($yieldQty, 6, '.', ''), 6), 4);
            }

            $lineBreakdowns[] = [
                'id' => $item->id,
                'ingredientId' => $ingredient->id,
                'sku' => $ingredient->sku,
                'ingredientName' => $ingredient->name,
                'ingredientNameKm' => $ingredient->name_km,
                'unitId' => $item->unit_id,
                'unitCode' => $item->unit?->code,
                'baseUnitId' => $ingredient->base_unit_id,
                'baseUnitCode' => $ingredient->baseUnit?->code,
                'quantity' => (float) $item->quantity,
                'wastagePercent' => (float) $item->wastage_percent,
                'baseQuantityForYield' => (float) $baseQtyStr,
                'baseQuantityPerServing' => (float) $perServingBaseQtyStr,
                'averageUnitCost' => $unitCost !== null ? round((float) $unitCost, 4) : null,
                'lineCost' => $lineCost,
                'costPerServing' => $perServingLineCost,
                'hasCost' => $unitCost !== null,
            ];
        }

        $totalCost = round((float) $totalCostStr, 4);
        $costPerServing = round((float) bcdiv($totalCostStr, number_format($yieldQty, 6, '.', ''), 6), 4);

        $food = $recipe->food;
        $baseSelling = $food !== null ? (float) ($food->discount_price ?? $food->price) : 0.0;
        $optionDelta = $recipe->optionChoice !== null ? (float) $recipe->optionChoice->price_delta : 0.0;
        $sellingPrice = round($baseSelling + $optionDelta, 2);

        $foodCostPercent = null;
        $estimatedGrossProfit = null;
        $grossMarginPercent = null;

        if ($costComplete && $sellingPrice > 0) {
            $foodCostPercent = round(($costPerServing / $sellingPrice) * 100, 2);
            $estimatedGrossProfit = round($sellingPrice - $costPerServing, 2);
            $grossMarginPercent = round(($estimatedGrossProfit / $sellingPrice) * 100, 2);
        } elseif ($costComplete) {
            $estimatedGrossProfit = round($sellingPrice - $costPerServing, 2);
        }

        if ($persistCache) {
            $recipe->update([
                'cached_total_cost' => $totalCost,
                'cached_unit_cost' => $costPerServing,
                'cost_complete' => $costComplete,
                'cost_calculated_at' => now(),
            ]);
        }

        return [
            'recipeId' => $recipe->id,
            'foodId' => $recipe->food_id,
            'foodOptionChoiceId' => $recipe->food_option_choice_id,
            'yieldQuantity' => $yieldQty,
            'totalCost' => $totalCost,
            'costPerServing' => $costPerServing,
            'costComplete' => $costComplete,
            'missingCostIngredients' => $missing,
            'sellingPrice' => $sellingPrice,
            'foodCostPercent' => $foodCostPercent,
            'estimatedGrossProfit' => $estimatedGrossProfit,
            'grossMarginPercent' => $grossMarginPercent,
            'items' => $lineBreakdowns,
        ];
    }

    /**
     * Resolve effective per-portion & total ingredient requirements for an order line item,
     * supporting variation recipes, option/addon modifiers, and combo meals without double deduction.
     *
     * @param  list<array<string, mixed>>  $selections
     * @param  list<array<string, mixed>>  $addons
     * @return array{
     *     hasRecipe: bool,
     *     recipeId: ?int,
     *     recipeVersion: ?int,
     *     theoreticalUnitCost: ?float,
     *     theoreticalTotalCost: ?float,
     *     costComplete: bool,
     *     missingCostIngredients: list<array{ingredientId: int, sku: string, name: string}>,
     *     requirements: list<array{
     *         ingredientId: int,
     *         sku: string,
     *         name: string,
     *         baseUnitId: int,
     *         baseUnitCode: string,
     *         quantityPerPortion: float,
     *         totalQuantity: float,
     *         unitCost: ?float,
     *         totalCost: ?float,
     *     }>,
     * }
     */
    public function resolveEffectiveRecipeForOrderItem(
        Food $food,
        int $orderItemQuantity,
        array $selections = [],
        array $addons = [],
        array $visitedFoodIds = [],
    ): array {
        if (in_array($food->id, $visitedFoodIds, true)) {
            return $this->emptyResolution();
        }
        $visitedFoodIds[] = $food->id;

        $food->loadMissing([
            'optionGroups.choices',
            'addons',
            'comboItems.componentFood',
            'comboItems.componentOptionChoice',
        ]);

        // Map selected choice keys -> choice IDs
        $selectedChoiceIds = [];
        foreach ($selections as $sel) {
            $groupKey = $sel['groupId'] ?? $sel['group_id'] ?? null;
            $choiceKey = $sel['choiceId'] ?? $sel['choice_id'] ?? null;
            if (! $groupKey || ! $choiceKey) {
                continue;
            }
            $group = $food->optionGroups->firstWhere('key', $groupKey);
            $choice = $group?->choices->firstWhere('key', $choiceKey);
            if ($choice !== null) {
                $selectedChoiceIds[] = $choice->id;
            }
        }

        // Map selected addon keys -> addon IDs
        $selectedAddonIds = [];
        foreach ($addons as $addonItem) {
            $addonKey = is_array($addonItem) ? ($addonItem['id'] ?? $addonItem['key'] ?? null) : (string) $addonItem;
            if (! $addonKey) {
                continue;
            }
            $addon = $food->addons->firstWhere('key', $addonKey);
            if ($addon !== null) {
                $selectedAddonIds[] = $addon->id;
            }
        }

        /** @var array<int, string> $perPortionByIngredientId keyed by ingredient_id => bcmath decimal string in base unit */
        $perPortionByIngredientId = [];
        $matchedRecipe = null;
        $hasRecipe = false;

        // Combo meals: expand component foods rather than double-deducting combo wrapper
        if (($food->is_combo ?? false) && $food->comboItems->isNotEmpty()) {
            foreach ($food->comboItems as $component) {
                if ($component->componentFood === null) {
                    continue;
                }
                $componentSelections = [];
                if ($component->componentOptionChoice !== null) {
                    $component->componentOptionChoice->loadMissing('optionGroup');
                    $componentSelections[] = [
                        'groupId' => $component->componentOptionChoice->optionGroup?->key,
                        'choiceId' => $component->componentOptionChoice->key,
                    ];
                }
                $sub = $this->resolveEffectiveRecipeForOrderItem(
                    food: $component->componentFood,
                    orderItemQuantity: 1,
                    selections: $componentSelections,
                    addons: [],
                    visitedFoodIds: $visitedFoodIds,
                );
                if ($sub['hasRecipe']) {
                    $hasRecipe = true;
                }
                $compQtyStr = number_format((float) $component->quantity, 6, '.', '');
                foreach ($sub['requirements'] as $req) {
                    $ingId = $req['ingredientId'];
                    $scaled = bcmul(number_format((float) $req['quantityPerPortion'], 6, '.', ''), $compQtyStr, 6);
                    $perPortionByIngredientId[$ingId] = bcadd($perPortionByIngredientId[$ingId] ?? '0.000000', $scaled, 6);
                }
            }
        } else {
            // Standard or variation recipe
            $variationRecipe = null;
            if ($selectedChoiceIds !== []) {
                $variationRecipe = Recipe::query()
                    ->where('food_id', $food->id)
                    ->where('status', RecipeStatus::Active->value)
                    ->whereIn('food_option_choice_id', $selectedChoiceIds)
                    ->with(['items.ingredient.baseUnit', 'items.unit'])
                    ->first();
            }

            $baseRecipe = Recipe::query()
                ->where('food_id', $food->id)
                ->where('status', RecipeStatus::Active->value)
                ->whereNull('food_option_choice_id')
                ->with(['items.ingredient.baseUnit', 'items.unit'])
                ->first();

            $matchedRecipe = $variationRecipe ?? $baseRecipe;

            if ($matchedRecipe !== null) {
                $hasRecipe = true;
                $yieldQty = max((float) ($matchedRecipe->yield_quantity ?: 1), 0.0001);
                $yieldStr = number_format($yieldQty, 6, '.', '');

                foreach ($matchedRecipe->items as $item) {
                    $ing = $item->ingredient;
                    if ($ing === null) {
                        continue;
                    }
                    $grossInput = (float) $item->quantity * (1.0 + ((float) $item->wastage_percent / 100.0));
                    $baseQtyStr = $this->units->convertQuantity($grossInput, (int) $item->unit_id, (int) $ing->base_unit_id, $ing, 6);
                    $perPortionStr = bcdiv($baseQtyStr, $yieldStr, 6);
                    $perPortionByIngredientId[$ing->id] = bcadd($perPortionByIngredientId[$ing->id] ?? '0.000000', $perPortionStr, 6);
                }
            }
        }

        // Apply recipe modifiers from option choices (skipping the choice that already owns the selected variation recipe) and addons
        $choiceIdsForModifiers = array_values(array_filter(
            $selectedChoiceIds,
            static fn (int $cid): bool => $matchedRecipe === null || (int) $matchedRecipe->food_option_choice_id !== $cid
        ));

        if ($choiceIdsForModifiers !== [] || $selectedAddonIds !== []) {
            $modifiers = RecipeModifier::query()
                ->where('food_id', $food->id)
                ->where(function ($q) use ($choiceIdsForModifiers, $selectedAddonIds): void {
                    if ($choiceIdsForModifiers !== [] && $selectedAddonIds !== []) {
                        $q->whereIn('food_option_choice_id', $choiceIdsForModifiers)
                            ->orWhereIn('food_addon_id', $selectedAddonIds);
                    } elseif ($choiceIdsForModifiers !== []) {
                        $q->whereIn('food_option_choice_id', $choiceIdsForModifiers);
                    } else {
                        $q->whereIn('food_addon_id', $selectedAddonIds);
                    }
                })
                ->with(['ingredient.baseUnit', 'unit'])
                ->orderBy('id')
                ->get();

            if ($modifiers->isNotEmpty()) {
                $hasRecipe = true;
            }

            foreach ($modifiers as $mod) {
                $ing = $mod->ingredient;
                if ($ing === null) {
                    continue;
                }
                $adjType = $mod->adjustment_type instanceof ModifierAdjustmentType
                    ? $mod->adjustment_type
                    : ModifierAdjustmentType::from((string) $mod->adjustment_type);

                if ($adjType === ModifierAdjustmentType::Remove) {
                    unset($perPortionByIngredientId[$ing->id]);

                    continue;
                }

                if ($adjType === ModifierAdjustmentType::Multiply) {
                    if (isset($perPortionByIngredientId[$ing->id])) {
                        $factor = number_format((float) $mod->quantity, 6, '.', '');
                        $perPortionByIngredientId[$ing->id] = bcmul($perPortionByIngredientId[$ing->id], $factor, 6);
                        if (bccomp($perPortionByIngredientId[$ing->id], '0', 6) <= 0) {
                            unset($perPortionByIngredientId[$ing->id]);
                        }
                    }

                    continue;
                }

                $unitId = $mod->unit_id ?: $ing->base_unit_id;
                $modBaseQty = $this->units->convertQuantity((float) $mod->quantity, (int) $unitId, (int) $ing->base_unit_id, $ing, 6);

                if ($adjType === ModifierAdjustmentType::Replace) {
                    $perPortionByIngredientId[$ing->id] = $modBaseQty;
                } else {
                    // ADD
                    $perPortionByIngredientId[$ing->id] = bcadd($perPortionByIngredientId[$ing->id] ?? '0.000000', $modBaseQty, 6);
                }
            }
        }

        if (! $hasRecipe || $perPortionByIngredientId === []) {
            return [
                'hasRecipe' => $hasRecipe,
                'recipeId' => $matchedRecipe?->id,
                'recipeVersion' => $matchedRecipe?->version,
                'theoreticalUnitCost' => $hasRecipe ? 0.0 : null,
                'theoreticalTotalCost' => $hasRecipe ? 0.0 : null,
                'costComplete' => true,
                'missingCostIngredients' => [],
                'requirements' => [],
            ];
        }

        $ingredientsMap = Ingredient::query()
            ->whereIn('id', array_keys($perPortionByIngredientId))
            ->with('baseUnit')
            ->get()
            ->keyBy('id');

        $requirements = [];
        $missing = [];
        $costComplete = true;
        $unitCostSumStr = '0.000000';
        $orderQtyStr = number_format(max($orderItemQuantity, 1), 6, '.', '');

        foreach ($perPortionByIngredientId as $ingId => $perPortionQtyStr) {
            if (bccomp($perPortionQtyStr, '0', 6) <= 0) {
                continue;
            }
            /** @var ?Ingredient $ing */
            $ing = $ingredientsMap->get($ingId);
            if ($ing === null) {
                continue;
            }

            $totalQtyStr = bcmul($perPortionQtyStr, $orderQtyStr, 6);
            $ingUnitCost = $ing->average_unit_cost;
            $totalLineCost = null;

            if ($ingUnitCost === null) {
                $costComplete = false;
                $missing[] = [
                    'ingredientId' => $ing->id,
                    'sku' => $ing->sku,
                    'name' => $ing->name,
                ];
            } else {
                $ingUnitCostStr = number_format((float) $ingUnitCost, 4, '.', '');
                $perPortionCostStr = bcmul($perPortionQtyStr, $ingUnitCostStr, 6);
                $unitCostSumStr = bcadd($unitCostSumStr, $perPortionCostStr, 6);
                $totalLineCost = round((float) bcmul($totalQtyStr, $ingUnitCostStr, 6), 4);
            }

            $requirements[] = [
                'ingredientId' => $ing->id,
                'sku' => $ing->sku,
                'name' => $ing->name,
                'baseUnitId' => $ing->base_unit_id,
                'baseUnitCode' => $ing->baseUnit?->code ?? '',
                'quantityPerPortion' => round((float) $perPortionQtyStr, 6),
                'totalQuantity' => round((float) $totalQtyStr, 6),
                'unitCost' => $ingUnitCost !== null ? round((float) $ingUnitCost, 4) : null,
                'totalCost' => $totalLineCost,
            ];
        }

        $theoreticalUnitCost = round((float) $unitCostSumStr, 4);
        $theoreticalTotalCost = round((float) bcmul($unitCostSumStr, $orderQtyStr, 6), 4);

        return [
            'hasRecipe' => true,
            'recipeId' => $matchedRecipe?->id,
            'recipeVersion' => $matchedRecipe?->version,
            'theoreticalUnitCost' => $theoreticalUnitCost,
            'theoreticalTotalCost' => $theoreticalTotalCost,
            'costComplete' => $costComplete,
            'missingCostIngredients' => $missing,
            'requirements' => $requirements,
        ];
    }

    /**
     * @return array{
     *     hasRecipe: bool,
     *     recipeId: ?int,
     *     recipeVersion: ?int,
     *     theoreticalUnitCost: ?float,
     *     theoreticalTotalCost: ?float,
     *     costComplete: bool,
     *     missingCostIngredients: list<array{ingredientId: int, sku: string, name: string}>,
     *     requirements: list<array<string, mixed>>,
     * }
     */
    private function emptyResolution(): array
    {
        return [
            'hasRecipe' => false,
            'recipeId' => null,
            'recipeVersion' => null,
            'theoreticalUnitCost' => null,
            'theoreticalTotalCost' => null,
            'costComplete' => true,
            'missingCostIngredients' => [],
            'requirements' => [],
        ];
    }
}
