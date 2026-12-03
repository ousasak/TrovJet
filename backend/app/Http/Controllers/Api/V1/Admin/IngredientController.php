<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Inventory\IngredientCategoryResource;
use App\Http\Resources\Inventory\IngredientResource;
use App\Http\Resources\Inventory\InventoryTransactionResource;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\IngredientCategory;
use App\Models\Inventory\IngredientCostHistory;
use App\Models\Inventory\InventoryLocation;
use App\Services\Auth\StaffPermissionService;
use App\Services\Inventory\IngredientService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IngredientController extends Controller
{
    public function __construct(
        private readonly IngredientService $ingredients,
        private readonly StaffPermissionService $permissions,
    ) {}

    public function categories(Request $request): JsonResponse
    {
        $categories = $this->ingredients->listCategories(
            $request->user(),
            $request->only(['restaurant_slug', 'active_only'])
        );

        return ApiResponse::success(
            data: IngredientCategoryResource::collection($categories)->resolve($request),
            message: 'Ingredient categories retrieved'
        );
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:100'],
            'name_km' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $category = $this->ingredients->createCategory($request->user(), $validated);

        return ApiResponse::success(
            data: (new IngredientCategoryResource($category))->resolve($request),
            message: 'Ingredient category created',
            status: 201
        );
    }

    public function updateCategory(Request $request, IngredientCategory $category): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'name_km' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $updated = $this->ingredients->updateCategory($request->user(), $category, $validated);

        return ApiResponse::success(
            data: (new IngredientCategoryResource($updated))->resolve($request),
            message: 'Ingredient category updated'
        );
    }

    public function locations(Request $request): JsonResponse
    {
        $locations = $this->ingredients->listLocations($request->user(), $request->input('restaurant_slug'));

        return ApiResponse::success(
            data: $locations->map(static fn (InventoryLocation $loc): array => [
                'id' => $loc->id,
                'restaurantId' => (int) $loc->restaurant_id,
                'code' => $loc->code,
                'name' => $loc->name,
                'nameKm' => $loc->name_km,
                'locationType' => $loc->type->value ?? (string) $loc->type,
                'isDefault' => (bool) $loc->is_default,
                'isActive' => (bool) $loc->is_active,
            ])->values()->all(),
            message: 'Inventory locations retrieved'
        );
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->ingredients->paginateIngredients(
            $request->user(),
            $request->only([
                'restaurant_slug',
                'status',
                'category_id',
                'supplier_id',
                'stock_state',
                'q',
                'per_page',
                'page',
            ])
        );

        return ApiResponse::success(
            data: IngredientResource::collection($paginator->getCollection())->resolve($request),
            message: 'Ingredients retrieved',
            meta: ApiResponse::paginationMeta($paginator)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'ingredient_category_id' => ['required', 'integer', 'exists:ingredient_categories,id'],
            'sku' => ['sometimes', 'nullable', 'string', 'max:60'],
            'name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'name_en' => ['sometimes', 'nullable', 'string', 'max:160'],
            'name_km' => ['sometimes', 'nullable', 'string', 'max:160'],
            'image_url' => ['sometimes', 'nullable', 'string', 'max:500'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'base_unit_id' => ['required', 'integer', 'exists:measurement_units,id'],
            'purchase_unit_id' => ['sometimes', 'nullable', 'integer', 'exists:measurement_units,id'],
            'purchase_conversion_factor' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'preferred_supplier_id' => ['sometimes', 'nullable', 'integer', 'exists:suppliers,id'],
            'default_location_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_locations,id'],
            'storage_location' => ['sometimes', 'nullable', 'string', 'max:120'],
            'minimum_stock' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'reorder_level' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'average_unit_cost' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'initial_stock' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'initial_stock_unit_id' => ['sometimes', 'nullable', 'integer', 'exists:measurement_units,id'],
            'initial_batch_number' => ['sometimes', 'nullable', 'string', 'max:80'],
            'initial_expiry_date' => ['sometimes', 'nullable', 'date'],
            'track_expiry' => ['sometimes', 'boolean'],
            'track_batch' => ['sometimes', 'boolean'],
        ]);

        if (empty($validated['name']) && empty($validated['name_en']) && empty($validated['name_km'])) {
            $request->validate(['name' => ['required', 'string', 'max:160']]);
        }

        $ingredient = $this->ingredients->createIngredient($request->user(), $validated);

        return ApiResponse::success(
            data: (new IngredientResource($ingredient))->resolve($request),
            message: 'Ingredient created',
            status: 201
        );
    }

    public function show(Request $request, Ingredient $ingredient): JsonResponse
    {
        $detail = $this->ingredients->getDetail($request->user(), $ingredient);

        return ApiResponse::success(
            data: (new IngredientResource($detail))->resolve($request),
            message: 'Ingredient detail retrieved'
        );
    }

    public function update(Request $request, Ingredient $ingredient): JsonResponse
    {
        $validated = $request->validate([
            'ingredient_category_id' => ['sometimes', 'integer', 'exists:ingredient_categories,id'],
            'sku' => ['sometimes', 'string', 'max:60'],
            'name' => ['sometimes', 'string', 'max:160'],
            'name_en' => ['sometimes', 'nullable', 'string', 'max:160'],
            'name_km' => ['sometimes', 'nullable', 'string', 'max:160'],
            'image_url' => ['sometimes', 'nullable', 'string', 'max:500'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'base_unit_id' => ['sometimes', 'integer', 'exists:measurement_units,id'],
            'purchase_unit_id' => ['sometimes', 'nullable', 'integer', 'exists:measurement_units,id'],
            'purchase_conversion_factor' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'preferred_supplier_id' => ['sometimes', 'nullable', 'integer', 'exists:suppliers,id'],
            'default_location_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_locations,id'],
            'storage_location' => ['sometimes', 'nullable', 'string', 'max:120'],
            'minimum_stock' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'reorder_level' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'average_unit_cost' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'cost_change_note' => ['sometimes', 'nullable', 'string', 'max:255'],
            'track_expiry' => ['sometimes', 'boolean'],
            'track_batch' => ['sometimes', 'boolean'],
        ]);

        $updated = $this->ingredients->updateIngredient($request->user(), $ingredient, $validated);

        return ApiResponse::success(
            data: (new IngredientResource($updated))->resolve($request),
            message: 'Ingredient updated'
        );
    }

    public function archive(Request $request, Ingredient $ingredient): JsonResponse
    {
        $updated = $this->ingredients->archiveIngredient($request->user(), $ingredient);

        return ApiResponse::success(
            data: (new IngredientResource($updated))->resolve($request),
            message: 'Ingredient status updated'
        );
    }

    public function destroy(Request $request, Ingredient $ingredient): JsonResponse
    {
        $this->ingredients->deleteIngredient($request->user(), $ingredient);

        return ApiResponse::success(
            data: null,
            message: 'Ingredient deleted'
        );
    }

    public function transactions(Request $request): JsonResponse
    {
        $paginator = $this->ingredients->paginateTransactions(
            $request->user(),
            $request->only([
                'restaurant_slug',
                'ingredient_id',
                'location_id',
                'transaction_type',
                'date_from',
                'date_to',
                'q',
                'per_page',
                'page',
            ])
        );

        return ApiResponse::success(
            data: InventoryTransactionResource::collection($paginator->getCollection())->resolve($request),
            message: 'Inventory transactions retrieved',
            meta: ApiResponse::paginationMeta($paginator)
        );
    }

    public function costHistory(Request $request, Ingredient $ingredient): JsonResponse
    {
        $ingredient->loadMissing('restaurant');
        $this->permissions->authorize(
            $request->user(),
            $ingredient->restaurant,
            StaffPermission::InventoryView,
            StaffPermission::RecipeView
        );

        $histories = IngredientCostHistory::query()
            ->where('ingredient_id', $ingredient->id)
            ->with('createdBy:id,name')
            ->latest('effective_at')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(static fn (IngredientCostHistory $h): array => [
                'id' => $h->id,
                'ingredientId' => (int) $h->ingredient_id,
                'sourceType' => $h->source_type,
                'sourceId' => $h->source_id !== null ? (int) $h->source_id : null,
                'referenceNumber' => $h->reference_number,
                'previousCost' => $h->previous_cost !== null ? round((float) $h->previous_cost, 4) : null,
                'newCost' => round((float) $h->new_cost, 4),
                'quantityAffected' => $h->quantity_affected !== null ? (float) $h->quantity_affected : null,
                'note' => $h->note,
                'createdByName' => $h->createdBy?->name,
                'effectiveAt' => $h->effective_at?->toIso8601String(),
            ])->values()->all();

        return ApiResponse::success(
            data: $histories,
            message: 'Ingredient cost history retrieved'
        );
    }
}
