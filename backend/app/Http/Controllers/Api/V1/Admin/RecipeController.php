<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\StaffPermission;
use App\Enums\Inventory\ModifierAdjustmentType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Inventory\RecipeResource;
use App\Models\Catalog\Food;
use App\Models\Inventory\FoodComboItem;
use App\Models\Inventory\Recipe;
use App\Models\Inventory\RecipeModifier;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Inventory\RecipeCostService;
use App\Services\Inventory\RecipeService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RecipeController extends Controller
{
    public function __construct(
        private readonly RecipeService $recipes,
        private readonly RecipeCostService $costing,
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->recipes->paginateRecipes(
            $request->user(),
            $request->only(['restaurant_slug', 'status', 'food_id', 'q', 'per_page', 'page'])
        );

        return ApiResponse::success(
            data: RecipeResource::collection($paginator->getCollection())->resolve($request),
            message: 'Recipes retrieved',
            meta: ApiResponse::paginationMeta($paginator)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'food_id' => ['required', 'integer', 'exists:foods,id'],
            'food_option_choice_id' => ['sometimes', 'nullable', 'integer', 'exists:food_option_choices,id'],
            'name' => ['sometimes', 'nullable', 'string', 'max:180'],
            'serving_size' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'yield_quantity' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'yield_unit' => ['sometimes', 'nullable', 'string', 'max:40'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'change_note' => ['sometimes', 'nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'items.*.unit_id' => ['required', 'integer', 'exists:measurement_units,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.wastage_percent' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $recipe = $this->recipes->createRecipe($request->user(), $validated);

        return ApiResponse::success(
            data: (new RecipeResource($recipe))->resolve($request),
            message: 'Recipe created',
            status: 201
        );
    }

    public function show(Request $request, Recipe $recipe): JsonResponse
    {
        $detail = $this->recipes->getDetail($request->user(), $recipe);
        /** @var Recipe $loaded */
        $loaded = $detail['recipe'];

        return ApiResponse::success(
            data: [
                'recipe' => (new RecipeResource($loaded))->resolve($request),
                'costBreakdown' => $detail['costBreakdown'],
                'modifiers' => $loaded->food?->recipeModifiers?->map(fn (RecipeModifier $m): array => $this->serializeModifier($m))->values()->all() ?? [],
                'comboItems' => $loaded->food?->comboItems?->map(fn (FoodComboItem $c): array => $this->serializeComboItem($c))->values()->all() ?? [],
            ],
            message: 'Recipe detail retrieved'
        );
    }

    public function update(Request $request, Recipe $recipe): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:180'],
            'serving_size' => ['sometimes', 'numeric', 'gt:0'],
            'yield_quantity' => ['sometimes', 'numeric', 'gt:0'],
            'yield_unit' => ['sometimes', 'string', 'max:40'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'change_note' => ['sometimes', 'nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'items.*.unit_id' => ['required', 'integer', 'exists:measurement_units,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.wastage_percent' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $updated = $this->recipes->updateRecipe($request->user(), $recipe, $validated);

        return ApiResponse::success(
            data: (new RecipeResource($updated))->resolve($request),
            message: 'Recipe updated'
        );
    }

    public function duplicate(Request $request, Recipe $recipe): JsonResponse
    {
        $validated = $request->validate([
            'food_id' => ['sometimes', 'nullable', 'integer', 'exists:foods,id'],
            'food_option_choice_id' => ['sometimes', 'nullable', 'integer', 'exists:food_option_choices,id'],
            'name' => ['sometimes', 'nullable', 'string', 'max:180'],
        ]);

        $copy = $this->recipes->duplicateRecipe($request->user(), $recipe, $validated);

        return ApiResponse::success(
            data: (new RecipeResource($copy))->resolve($request),
            message: 'Recipe duplicated',
            status: 201
        );
    }

    public function archive(Request $request, Recipe $recipe): JsonResponse
    {
        $updated = $this->recipes->archiveRecipe($request->user(), $recipe);

        return ApiResponse::success(
            data: (new RecipeResource($updated))->resolve($request),
            message: 'Recipe status updated'
        );
    }

    public function recalculate(Request $request, Recipe $recipe): JsonResponse
    {
        $recipe->loadMissing('restaurant');
        $this->permissions->authorize($request->user(), $recipe->restaurant, StaffPermission::RecipeView);

        $breakdown = $this->costing->calculateRecipeCost($recipe, persistCache: true);
        $detail = $this->recipes->getDetail($request->user(), $recipe->refresh());

        return ApiResponse::success(
            data: [
                'recipe' => (new RecipeResource($detail['recipe']))->resolve($request),
                'costBreakdown' => $breakdown,
            ],
            message: 'Recipe cost recalculated'
        );
    }

    public function foodSetup(Request $request, string $food): JsonResponse
    {
        $foodModel = $this->resolveFoodForActor($request, $food, StaffPermission::RecipeView);
        $foodModel->load([
            'optionGroups.choices',
            'addons',
            'recipeModifiers.ingredient.baseUnit',
            'recipeModifiers.unit',
            'recipeModifiers.optionChoice',
            'recipeModifiers.addon',
            'comboItems.componentFood',
            'comboItems.componentOptionChoice',
        ]);

        return ApiResponse::success(
            data: [
                'foodId' => $foodModel->id,
                'foodSlug' => $foodModel->slug,
                'foodName' => $foodModel->name,
                'isCombo' => (bool) $foodModel->is_combo,
                'optionGroups' => $foodModel->optionGroups->map(static fn ($g): array => [
                    'dbId' => $g->id,
                    'name' => $g->name,
                    'choices' => $g->choices->map(static fn ($c): array => [
                        'dbId' => $c->id,
                        'name' => $c->name,
                        'priceDelta' => (float) $c->price_delta,
                    ])->values()->all(),
                ])->values()->all(),
                'addons' => $foodModel->addons->map(static fn ($a): array => [
                    'dbId' => $a->id,
                    'name' => $a->name,
                    'price' => (float) $a->price,
                ])->values()->all(),
                'modifiers' => $foodModel->recipeModifiers->map(fn (RecipeModifier $m): array => $this->serializeModifier($m))->values()->all(),
                'comboItems' => $foodModel->comboItems->map(fn (FoodComboItem $c): array => $this->serializeComboItem($c))->values()->all(),
            ],
            message: 'Food recipe configuration retrieved'
        );
    }

    public function syncModifiers(Request $request, string $food): JsonResponse
    {
        $foodModel = $this->resolveFoodForActor($request, $food, StaffPermission::RecipeUpdate);

        $validated = $request->validate([
            'modifiers' => ['present', 'array'],
            'modifiers.*.food_option_choice_id' => ['sometimes', 'nullable', 'integer', 'exists:food_option_choices,id'],
            'modifiers.*.food_addon_id' => ['sometimes', 'nullable', 'integer', 'exists:food_addons,id'],
            'modifiers.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'modifiers.*.unit_id' => ['sometimes', 'nullable', 'integer', 'exists:measurement_units,id'],
            'modifiers.*.adjustment_type' => ['required', Rule::in(array_map(static fn (ModifierAdjustmentType $t): string => $t->value, ModifierAdjustmentType::cases()))],
            'modifiers.*.quantity' => ['required', 'numeric', 'min:0'],
            'modifiers.*.notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $modifiers = $this->recipes->syncModifiersForFood($request->user(), $foodModel, $validated['modifiers']);

        return ApiResponse::success(
            data: $modifiers->map(fn (RecipeModifier $m): array => $this->serializeModifier($m))->values()->all(),
            message: 'Recipe modifiers updated'
        );
    }

    public function syncComboItems(Request $request, string $food): JsonResponse
    {
        $foodModel = $this->resolveFoodForActor($request, $food, StaffPermission::RecipeUpdate);

        $validated = $request->validate([
            'components' => ['present', 'array'],
            'components.*.component_food_id' => ['required', 'integer', 'exists:foods,id'],
            'components.*.component_option_choice_id' => ['sometimes', 'nullable', 'integer', 'exists:food_option_choices,id'],
            'components.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $items = $this->recipes->syncComboItemsForFood($request->user(), $foodModel, $validated['components']);

        return ApiResponse::success(
            data: $items->map(fn (FoodComboItem $c): array => $this->serializeComboItem($c))->values()->all(),
            message: 'Combo items updated'
        );
    }

    private function resolveFoodForActor(Request $request, string $foodParam, StaffPermission $permission): Food
    {
        $restaurant = $this->scope->resolveForActor($request->user(), $request->input('restaurant_slug'));
        $this->permissions->authorize($request->user(), $restaurant, $permission);

        $query = Food::query()->where('restaurant_id', $restaurant->id);
        $model = ctype_digit($foodParam)
            ? $query->where('id', (int) $foodParam)->first()
            : $query->where('slug', $foodParam)->first();

        if ($model === null) {
            throw (new ModelNotFoundException)->setModel(Food::class, [$foodParam]);
        }

        return $model;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeModifier(RecipeModifier $modifier): array
    {
        return [
            'id' => $modifier->id,
            'foodId' => (int) $modifier->food_id,
            'foodOptionChoiceId' => $modifier->food_option_choice_id !== null ? (int) $modifier->food_option_choice_id : null,
            'optionChoiceName' => $modifier->optionChoice?->name,
            'foodAddonId' => $modifier->food_addon_id !== null ? (int) $modifier->food_addon_id : null,
            'addonName' => $modifier->addon?->name,
            'ingredientId' => (int) $modifier->ingredient_id,
            'ingredientSku' => $modifier->ingredient?->sku,
            'ingredientName' => $modifier->ingredient?->name,
            'unitId' => $modifier->unit_id !== null ? (int) $modifier->unit_id : null,
            'unitCode' => $modifier->unit?->code ?? $modifier->ingredient?->baseUnit?->code,
            'adjustmentType' => $modifier->adjustment_type instanceof ModifierAdjustmentType
                ? $modifier->adjustment_type->value
                : (string) $modifier->adjustment_type,
            'quantity' => (float) $modifier->quantity,
            'notes' => $modifier->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeComboItem(FoodComboItem $item): array
    {
        return [
            'id' => $item->id,
            'comboFoodId' => (int) $item->combo_food_id,
            'componentFoodId' => (int) $item->component_food_id,
            'componentFoodName' => $item->componentFood?->name,
            'componentFoodSlug' => $item->componentFood?->slug,
            'componentOptionChoiceId' => $item->component_option_choice_id !== null ? (int) $item->component_option_choice_id : null,
            'componentOptionChoiceName' => $item->componentOptionChoice?->name,
            'quantity' => (float) $item->quantity,
        ];
    }
}
