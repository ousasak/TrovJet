<?php

namespace App\Services\Inventory;

use App\Enums\Auth\StaffPermission;
use App\Enums\Inventory\ModifierAdjustmentType;
use App\Enums\Inventory\RecipeStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Food;
use App\Models\Catalog\FoodAddon;
use App\Models\Catalog\FoodOptionChoice;
use App\Models\Inventory\FoodComboItem;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\MeasurementUnit;
use App\Models\Inventory\Recipe;
use App\Models\Inventory\RecipeItem;
use App\Models\Inventory\RecipeModifier;
use App\Models\Inventory\RecipeVersion;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecipeService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly UnitConversionService $units,
        private readonly RecipeCostService $costing,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function paginateRecipes(User $actor, array $filters = []): LengthAwarePaginator
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::RecipeView);

        $query = Recipe::query()
            ->where('restaurant_id', $restaurant->id)
            ->with([
                'food.menuCategory',
                'optionChoice.optionGroup',
                'items.ingredient.baseUnit',
                'items.unit',
            ])
            ->orderBy('food_id')
            ->orderByRaw('CASE WHEN food_option_choice_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('id');

        $status = strtoupper((string) ($filters['status'] ?? RecipeStatus::Active->value));
        if ($status !== 'ALL' && in_array($status, [RecipeStatus::Active->value, RecipeStatus::Archived->value], true)) {
            $query->where('status', $status);
        }

        if (! empty($filters['food_id'])) {
            $query->where('food_id', (int) $filters['food_id']);
        }
        if (! empty($filters['q'])) {
            $escaped = addcslashes(trim((string) $filters['q']), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
            $query->where(function ($b) use ($operator, $pattern): void {
                $b->where('name', $operator, $pattern)
                    ->orWhereHas('food', fn ($fq) => $fq->where('name', $operator, $pattern)->orWhere('sku', $operator, $pattern));
            });
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 24), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        return $query->paginate(perPage: $perPage, page: $page);
    }

    /**
     * @throws AuthorizationException
     */
    public function getDetail(User $actor, Recipe $recipe): array
    {
        $recipe->loadMissing('restaurant');
        $this->permissions->authorize($actor, $recipe->restaurant, StaffPermission::RecipeView);

        $recipe->load([
            'food.menuCategory',
            'food.optionGroups.choices',
            'food.addons',
            'food.recipeModifiers.ingredient.baseUnit',
            'food.recipeModifiers.unit',
            'food.recipeModifiers.optionChoice',
            'food.recipeModifiers.addon',
            'food.comboItems.componentFood',
            'food.comboItems.componentOptionChoice',
            'optionChoice.optionGroup',
            'items.ingredient.baseUnit',
            'items.unit',
            'versions.createdBy:id,name',
            'createdBy:id,name',
            'updatedBy:id,name',
        ]);

        $costBreakdown = $this->costing->calculateRecipeCost($recipe, persistCache: false);

        return [
            'recipe' => $recipe,
            'costBreakdown' => $costBreakdown,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createRecipe(User $actor, array $payload): Recipe
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::RecipeCreate);

        /** @var ?Food $food */
        $food = Food::query()
            ->where('restaurant_id', $restaurant->id)
            ->find((int) $payload['food_id']);

        if ($food === null) {
            throw ValidationException::withMessages([
                'food_id' => ['Selected menu product does not belong to this restaurant.'],
            ]);
        }

        $optionChoiceId = ! empty($payload['food_option_choice_id']) ? (int) $payload['food_option_choice_id'] : null;
        $choice = null;
        if ($optionChoiceId !== null) {
            $choice = FoodOptionChoice::query()
                ->whereHas('optionGroup', fn ($q) => $q->where('food_id', $food->id))
                ->find($optionChoiceId);
            if ($choice === null) {
                throw ValidationException::withMessages([
                    'food_option_choice_id' => ['Selected product variation does not belong to this menu product.'],
                ]);
            }
        }

        $duplicateActive = Recipe::query()
            ->where('food_id', $food->id)
            ->where('status', RecipeStatus::Active->value)
            ->when($optionChoiceId === null, fn ($q) => $q->whereNull('food_option_choice_id'))
            ->when($optionChoiceId !== null, fn ($q) => $q->where('food_option_choice_id', $optionChoiceId))
            ->exists();

        if ($duplicateActive) {
            throw ValidationException::withMessages([
                'food_id' => ['An active recipe already exists for this product/variation. Update or archive the existing recipe instead.'],
            ]);
        }

        $itemsInput = $payload['items'] ?? [];
        if (! is_array($itemsInput) || $itemsInput === []) {
            throw ValidationException::withMessages([
                'items' => ['At least one ingredient item is required for a recipe.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $restaurant, $food, $choice, $optionChoiceId, $payload, $itemsInput): Recipe {
            $defaultName = $choice !== null ? "{$food->name} ({$choice->name})" : $food->name;
            $recipe = Recipe::query()->create([
                'restaurant_id' => $restaurant->id,
                'food_id' => $food->id,
                'food_option_choice_id' => $optionChoiceId,
                'name' => filled($payload['name'] ?? null) ? trim((string) $payload['name']) : $defaultName,
                'version' => 1,
                'serving_size' => round((float) ($payload['serving_size'] ?? 1), 3),
                'yield_quantity' => round((float) ($payload['yield_quantity'] ?? 1), 3),
                'yield_unit' => filled($payload['yield_unit'] ?? null) ? trim((string) $payload['yield_unit']) : 'serving',
                'instructions' => filled($payload['instructions'] ?? null) ? trim((string) $payload['instructions']) : null,
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                'status' => RecipeStatus::Active->value,
                'created_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);

            $this->syncRecipeItems($recipe, $itemsInput);
            $cost = $this->costing->calculateRecipeCost($recipe->refresh(), persistCache: true);
            $this->createVersionSnapshot($recipe, $cost, $actor, 'Initial recipe version');

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'recipe.created',
                entityType: 'recipe',
                entityId: $recipe->id,
                previousState: null,
                newState: [
                    'foodId' => $food->id,
                    'foodName' => $food->name,
                    'version' => 1,
                    'costPerServing' => $cost['costPerServing'],
                    'costComplete' => $cost['costComplete'],
                ],
                requestReference: $food->sku ?: $food->slug,
            );

            return $recipe->refresh()->load(['food.menuCategory', 'optionChoice.optionGroup', 'items.ingredient.baseUnit', 'items.unit', 'versions']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateRecipe(User $actor, Recipe $recipe, array $payload): Recipe
    {
        $recipe->loadMissing('restaurant');
        $this->permissions->authorize($actor, $recipe->restaurant, StaffPermission::RecipeUpdate);

        return DB::transaction(function () use ($actor, $recipe, $payload): Recipe {
            /** @var Recipe $locked */
            $locked = Recipe::query()->whereKey($recipe->id)->lockForUpdate()->firstOrFail();

            $nextVersion = (int) $locked->version + 1;
            $locked->update([
                'name' => filled($payload['name'] ?? null) ? trim((string) $payload['name']) : $locked->name,
                'version' => $nextVersion,
                'serving_size' => isset($payload['serving_size']) ? round((float) $payload['serving_size'], 3) : $locked->serving_size,
                'yield_quantity' => isset($payload['yield_quantity']) ? round((float) $payload['yield_quantity'], 3) : $locked->yield_quantity,
                'yield_unit' => filled($payload['yield_unit'] ?? null) ? trim((string) $payload['yield_unit']) : $locked->yield_unit,
                'instructions' => array_key_exists('instructions', $payload) ? (filled($payload['instructions']) ? trim((string) $payload['instructions']) : null) : $locked->instructions,
                'notes' => array_key_exists('notes', $payload) ? (filled($payload['notes']) ? trim((string) $payload['notes']) : null) : $locked->notes,
                'updated_by_user_id' => $actor->id,
            ]);

            if (isset($payload['items']) && is_array($payload['items'])) {
                if ($payload['items'] === []) {
                    throw ValidationException::withMessages([
                        'items' => ['At least one ingredient item is required for a recipe.'],
                    ]);
                }
                $locked->items()->delete();
                $this->syncRecipeItems($locked, $payload['items']);
            }

            $cost = $this->costing->calculateRecipeCost($locked->refresh(), persistCache: true);
            $changeNote = filled($payload['change_note'] ?? null) ? trim((string) $payload['change_note']) : 'Recipe updated';
            $this->createVersionSnapshot($locked, $cost, $actor, $changeNote);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'recipe.updated',
                entityType: 'recipe',
                entityId: $locked->id,
                previousState: ['version' => $nextVersion - 1],
                newState: ['version' => $nextVersion, 'costPerServing' => $cost['costPerServing'], 'costComplete' => $cost['costComplete']],
                reason: $changeNote,
            );

            return $locked->refresh()->load(['food.menuCategory', 'optionChoice.optionGroup', 'items.ingredient.baseUnit', 'items.unit', 'versions']);
        });
    }

    /**
     * Duplicate an existing recipe onto another food or variation.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function duplicateRecipe(User $actor, Recipe $source, array $payload): Recipe
    {
        $source->loadMissing(['restaurant', 'items']);
        $this->permissions->authorize($actor, $source->restaurant, StaffPermission::RecipeCreate);

        $targetFoodId = ! empty($payload['food_id']) ? (int) $payload['food_id'] : $source->food_id;
        $targetChoiceId = array_key_exists('food_option_choice_id', $payload)
            ? (! empty($payload['food_option_choice_id']) ? (int) $payload['food_option_choice_id'] : null)
            : null;

        return $this->createRecipe($actor, [
            'restaurant_slug' => $source->restaurant->slug,
            'food_id' => $targetFoodId,
            'food_option_choice_id' => $targetChoiceId,
            'name' => $payload['name'] ?? ($source->name.' (Copy)'),
            'serving_size' => $source->serving_size,
            'yield_quantity' => $source->yield_quantity,
            'yield_unit' => $source->yield_unit,
            'instructions' => $source->instructions,
            'notes' => $source->notes,
            'items' => $source->items->map(static fn (RecipeItem $item): array => [
                'ingredient_id' => $item->ingredient_id,
                'unit_id' => $item->unit_id,
                'quantity' => $item->quantity,
                'wastage_percent' => $item->wastage_percent,
                'notes' => $item->notes,
            ])->all(),
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function archiveRecipe(User $actor, Recipe $recipe): Recipe
    {
        $recipe->loadMissing('restaurant');
        $this->permissions->authorize($actor, $recipe->restaurant, StaffPermission::RecipeUpdate);

        $isArchived = $recipe->status === RecipeStatus::Archived;
        $recipe->update([
            'status' => $isArchived ? RecipeStatus::Active->value : RecipeStatus::Archived->value,
            'updated_by_user_id' => $actor->id,
        ]);

        return $recipe->refresh()->load(['food.menuCategory', 'optionChoice.optionGroup', 'items.ingredient.baseUnit', 'items.unit']);
    }

    /**
     * Configure recipe modifiers for a Food's option choices or addons.
     *
     * @param  array<int, array<string, mixed>>  $modifiersInput
     * @return Collection<int, RecipeModifier>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function syncModifiersForFood(User $actor, Food $food, array $modifiersInput): Collection
    {
        $food->loadMissing('restaurant');
        $this->permissions->authorize($actor, $food->restaurant, StaffPermission::RecipeUpdate);

        return DB::transaction(function () use ($food, $modifiersInput): Collection {
            RecipeModifier::query()->where('food_id', $food->id)->delete();

            foreach ($modifiersInput as $index => $spec) {
                $choiceId = ! empty($spec['food_option_choice_id']) ? (int) $spec['food_option_choice_id'] : null;
                $addonId = ! empty($spec['food_addon_id']) ? (int) $spec['food_addon_id'] : null;

                if (($choiceId === null && $addonId === null) || ($choiceId !== null && $addonId !== null)) {
                    throw ValidationException::withMessages([
                        "modifiers.{$index}" => ['Each modifier rule must link to either a product option choice OR an add-on.'],
                    ]);
                }

                if ($choiceId !== null) {
                    $validChoice = FoodOptionChoice::query()
                        ->whereHas('optionGroup', fn ($q) => $q->where('food_id', $food->id))
                        ->where('id', $choiceId)
                        ->exists();
                    if (! $validChoice) {
                        throw ValidationException::withMessages([
                            "modifiers.{$index}.food_option_choice_id" => ['Option choice does not belong to this food.'],
                        ]);
                    }
                }

                if ($addonId !== null) {
                    $validAddon = FoodAddon::query()->where('food_id', $food->id)->where('id', $addonId)->exists();
                    if (! $validAddon) {
                        throw ValidationException::withMessages([
                            "modifiers.{$index}.food_addon_id" => ['Add-on does not belong to this food.'],
                        ]);
                    }
                }

                $ingredient = Ingredient::query()->where('restaurant_id', $food->restaurant_id)->find((int) $spec['ingredient_id']);
                if ($ingredient === null) {
                    throw ValidationException::withMessages([
                        "modifiers.{$index}.ingredient_id" => ['Ingredient does not belong to this restaurant.'],
                    ]);
                }

                $adjType = ModifierAdjustmentType::from(strtoupper((string) ($spec['adjustment_type'] ?? 'ADD')));
                $unitId = ! empty($spec['unit_id']) ? (int) $spec['unit_id'] : $ingredient->base_unit_id;

                if (in_array($adjType, [ModifierAdjustmentType::Add, ModifierAdjustmentType::Replace], true)) {
                    $this->units->resolveConversionFactor($unitId, (int) $ingredient->base_unit_id, $ingredient);
                }

                RecipeModifier::query()->create([
                    'restaurant_id' => $food->restaurant_id,
                    'food_id' => $food->id,
                    'food_option_choice_id' => $choiceId,
                    'food_addon_id' => $addonId,
                    'ingredient_id' => $ingredient->id,
                    'unit_id' => $unitId,
                    'adjustment_type' => $adjType->value,
                    'quantity' => round((float) ($spec['quantity'] ?? 0), 6),
                    'notes' => filled($spec['notes'] ?? null) ? trim((string) $spec['notes']) : null,
                ]);
            }

            return RecipeModifier::query()
                ->where('food_id', $food->id)
                ->with(['ingredient.baseUnit', 'unit', 'optionChoice.optionGroup', 'addon'])
                ->get();
        });
    }

    /**
     * Configure component foods for a Combo / Set Meal without double deduction.
     *
     * @param  array<int, array<string, mixed>>  $componentsInput
     * @return Collection<int, FoodComboItem>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function syncComboItemsForFood(User $actor, Food $comboFood, array $componentsInput): Collection
    {
        $comboFood->loadMissing('restaurant');
        $this->permissions->authorize($actor, $comboFood->restaurant, StaffPermission::RecipeUpdate);

        return DB::transaction(function () use ($comboFood, $componentsInput): Collection {
            $comboFood->update(['is_combo' => $componentsInput !== []]);
            FoodComboItem::query()->where('combo_food_id', $comboFood->id)->delete();

            foreach ($componentsInput as $index => $spec) {
                $compFoodId = (int) ($spec['component_food_id'] ?? 0);
                if ($compFoodId === (int) $comboFood->id) {
                    throw ValidationException::withMessages([
                        "components.{$index}.component_food_id" => ['A combo meal cannot contain itself.'],
                    ]);
                }

                $compFood = Food::query()->where('restaurant_id', $comboFood->restaurant_id)->find($compFoodId);
                if ($compFood === null) {
                    throw ValidationException::withMessages([
                        "components.{$index}.component_food_id" => ['Component food does not belong to this restaurant.'],
                    ]);
                }

                $choiceId = ! empty($spec['component_option_choice_id']) ? (int) $spec['component_option_choice_id'] : null;
                if ($choiceId !== null) {
                    $valid = FoodOptionChoice::query()
                        ->whereHas('optionGroup', fn ($q) => $q->where('food_id', $compFood->id))
                        ->where('id', $choiceId)
                        ->exists();
                    if (! $valid) {
                        throw ValidationException::withMessages([
                            "components.{$index}.component_option_choice_id" => ['Selected option choice does not belong to component food.'],
                        ]);
                    }
                }

                $qty = round((float) ($spec['quantity'] ?? 1), 3);
                if ($qty <= 0) {
                    throw ValidationException::withMessages([
                        "components.{$index}.quantity" => ['Component quantity must be greater than zero.'],
                    ]);
                }

                FoodComboItem::query()->create([
                    'restaurant_id' => $comboFood->restaurant_id,
                    'combo_food_id' => $comboFood->id,
                    'component_food_id' => $compFood->id,
                    'component_option_choice_id' => $choiceId,
                    'quantity' => $qty,
                    'sort_order' => $index,
                ]);
            }

            return FoodComboItem::query()
                ->where('combo_food_id', $comboFood->id)
                ->with(['componentFood', 'componentOptionChoice'])
                ->orderBy('sort_order')
                ->get();
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $itemsInput
     *
     * @throws ValidationException
     */
    private function syncRecipeItems(Recipe $recipe, array $itemsInput): void
    {
        $seenIngredients = [];

        foreach ($itemsInput as $index => $line) {
            $ingredient = Ingredient::query()
                ->where('restaurant_id', $recipe->restaurant_id)
                ->find((int) ($line['ingredient_id'] ?? 0));

            if ($ingredient === null) {
                throw ValidationException::withMessages([
                    "items.{$index}.ingredient_id" => ['Ingredient does not belong to this restaurant.'],
                ]);
            }

            if (isset($seenIngredients[$ingredient->id])) {
                throw ValidationException::withMessages([
                    "items.{$index}.ingredient_id" => ["Duplicate ingredient '{$ingredient->name}' in recipe."],
                ]);
            }
            $seenIngredients[$ingredient->id] = true;

            $unitId = ! empty($line['unit_id']) ? (int) $line['unit_id'] : (int) $ingredient->base_unit_id;
            $unit = MeasurementUnit::query()
                ->where(function ($q) use ($recipe): void {
                    $q->whereNull('restaurant_id')->orWhere('restaurant_id', $recipe->restaurant_id);
                })
                ->find($unitId);

            if ($unit === null) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_id" => ['Invalid measurement unit selected.'],
                ]);
            }

            // Validate conversion compatibility upfront
            $this->units->resolveConversionFactor($unit->id, (int) $ingredient->base_unit_id, $ingredient);

            $qty = round((float) ($line['quantity'] ?? 0), 6);
            $wastage = round((float) ($line['wastage_percent'] ?? 0), 2);
            if ($qty <= 0) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => ['Ingredient quantity must be greater than zero.'],
                ]);
            }
            if ($wastage < 0 || $wastage >= 100) {
                throw ValidationException::withMessages([
                    "items.{$index}.wastage_percent" => ['Wastage percentage must be between 0 and 99.99%.'],
                ]);
            }

            RecipeItem::query()->create([
                'recipe_id' => $recipe->id,
                'ingredient_id' => $ingredient->id,
                'unit_id' => $unit->id,
                'quantity' => $qty,
                'wastage_percent' => $wastage,
                'sort_order' => $index,
                'notes' => filled($line['notes'] ?? null) ? trim((string) $line['notes']) : null,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $cost
     */
    private function createVersionSnapshot(Recipe $recipe, array $cost, User $actor, string $note): void
    {
        RecipeVersion::query()->create([
            'recipe_id' => $recipe->id,
            'version' => $recipe->version,
            'serving_size' => $recipe->serving_size,
            'yield_quantity' => $recipe->yield_quantity,
            'items_snapshot' => $cost['items'],
            'total_cost_snapshot' => $cost['totalCost'],
            'cost_per_serving_snapshot' => $cost['costPerServing'],
            'change_note' => $note,
            'created_by_user_id' => $actor->id,
            'effective_from' => now(),
        ]);
    }
}
