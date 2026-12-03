<?php

namespace App\Services\Inventory;

use App\Enums\Auth\StaffPermission;
use App\Enums\Inventory\IngredientStatus;
use App\Enums\Inventory\InventoryTransactionType;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\IngredientCategory;
use App\Models\Inventory\IngredientCostHistory;
use App\Models\Inventory\InventoryBalance;
use App\Models\Inventory\InventoryLocation;
use App\Models\Inventory\InventoryTransaction;
use App\Models\Inventory\MeasurementUnit;
use App\Models\Inventory\RecipeItem;
use App\Models\Inventory\Supplier;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class IngredientService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly UnitConversionService $units,
        private readonly InventoryLedgerService $ledger,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @return Collection<int, IngredientCategory>
     */
    public function ensureDefaultCategories(Restaurant $restaurant): Collection
    {
        $existing = IngredientCategory::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($existing->isNotEmpty()) {
            return $existing;
        }

        $defaults = [
            ['code' => 'meat', 'name' => 'Meat', 'name_km' => 'សាច់', 'sort_order' => 0],
            ['code' => 'seafood', 'name' => 'Seafood', 'name_km' => 'គ្រឿងសមុទ្រ', 'sort_order' => 1],
            ['code' => 'vegetables', 'name' => 'Vegetables', 'name_km' => 'បន្លែ', 'sort_order' => 2],
            ['code' => 'fruits', 'name' => 'Fruits', 'name_km' => 'ផ្លែឈើ', 'sort_order' => 3],
            ['code' => 'dairy', 'name' => 'Dairy & Eggs', 'name_km' => 'ទឹកដោះគោ និងស៊ុត', 'sort_order' => 4],
            ['code' => 'dry-goods', 'name' => 'Dry Goods', 'name_km' => 'គ្រឿងស្ងួត និងអង្ករ', 'sort_order' => 5],
            ['code' => 'seasonings', 'name' => 'Seasonings & Sauces', 'name_km' => 'គ្រឿងទេស និងទឹកជ្រលក់', 'sort_order' => 6],
            ['code' => 'beverages', 'name' => 'Beverages & Coffee', 'name_km' => 'កាហ្វេ តែ និងភេសជ្ជៈ', 'sort_order' => 7],
            ['code' => 'packaging', 'name' => 'Packaging', 'name_km' => 'សម្ភារៈវេចខ្ចប់', 'sort_order' => 8],
            ['code' => 'cleaning', 'name' => 'Cleaning Supplies', 'name_km' => 'សម្ភារៈសម្អាត', 'sort_order' => 9],
            ['code' => 'other', 'name' => 'Other', 'name_km' => 'ផ្សេងៗ', 'sort_order' => 10],
        ];

        foreach ($defaults as $spec) {
            IngredientCategory::query()->firstOrCreate(
                ['restaurant_id' => $restaurant->id, 'code' => $spec['code']],
                array_merge($spec, ['is_active' => true])
            );
        }

        return IngredientCategory::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function listCategories(User $actor, array $filters = []): Collection
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryView, StaffPermission::RecipeView);
        $this->ensureDefaultCategories($restaurant);

        return IngredientCategory::query()
            ->where('restaurant_id', $restaurant->id)
            ->when(filter_var($filters['active_only'] ?? false, FILTER_VALIDATE_BOOLEAN), fn ($q) => $q->where('is_active', true))
            ->withCount('ingredients')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createCategory(User $actor, array $payload): IngredientCategory
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryCreate);

        $name = trim((string) $payload['name']);
        $code = filled($payload['code'] ?? null)
            ? Str::slug((string) $payload['code'])
            : (Str::slug($name) ?: 'cat-'.Str::lower(Str::random(4)));

        $dup = IngredientCategory::query()
            ->where('restaurant_id', $restaurant->id)
            ->where(function ($q) use ($code, $name): void {
                $q->whereRaw('LOWER(code) = ?', [strtolower($code)])
                    ->orWhereRaw('LOWER(name) = ?', [strtolower($name)]);
            })
            ->exists();

        if ($dup) {
            throw ValidationException::withMessages([
                'name' => ['An ingredient category with this name or code already exists.'],
            ]);
        }

        return IngredientCategory::query()->create([
            'restaurant_id' => $restaurant->id,
            'code' => $code,
            'name' => $name,
            'name_km' => filled($payload['name_km'] ?? null) ? trim((string) $payload['name_km']) : null,
            'description' => filled($payload['description'] ?? null) ? trim((string) $payload['description']) : null,
            'sort_order' => (int) ($payload['sort_order'] ?? 20),
            'is_active' => (bool) ($payload['is_active'] ?? true),
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ])->loadCount('ingredients');
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateCategory(User $actor, IngredientCategory $category, array $payload): IngredientCategory
    {
        $category->loadMissing('restaurant');
        $this->permissions->authorize($actor, $category->restaurant, StaffPermission::InventoryUpdate);

        $name = filled($payload['name'] ?? null) ? trim((string) $payload['name']) : $category->name;
        $dup = IngredientCategory::query()
            ->where('restaurant_id', $category->restaurant_id)
            ->where('id', '!=', $category->id)
            ->whereRaw('LOWER(name) = ?', [strtolower($name)])
            ->exists();

        if ($dup) {
            throw ValidationException::withMessages([
                'name' => ['Another category already uses this name.'],
            ]);
        }

        $category->update([
            'name' => $name,
            'name_km' => array_key_exists('name_km', $payload) ? (filled($payload['name_km']) ? trim((string) $payload['name_km']) : null) : $category->name_km,
            'description' => array_key_exists('description', $payload) ? (filled($payload['description']) ? trim((string) $payload['description']) : null) : $category->description,
            'sort_order' => isset($payload['sort_order']) ? (int) $payload['sort_order'] : $category->sort_order,
            'is_active' => array_key_exists('is_active', $payload) ? (bool) $payload['is_active'] : $category->is_active,
            'updated_by_user_id' => $actor->id,
        ]);

        return $category->refresh()->loadCount('ingredients');
    }

    /**
     * @return Collection<int, InventoryLocation>
     *
     * @throws AuthorizationException
     */
    public function listLocations(User $actor, ?string $restaurantSlug = null): Collection
    {
        $restaurant = $this->scope->resolveForActor($actor, $restaurantSlug);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryView, StaffPermission::PurchaseView, StaffPermission::InventoryTransfer);
        $this->ledger->ensureDefaultLocation($restaurant);

        return InventoryLocation::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function paginateIngredients(User $actor, array $filters = []): LengthAwarePaginator
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryView, StaffPermission::RecipeView, StaffPermission::PurchaseView);
        $this->units->ensureSystemDefaults();
        $this->ensureDefaultCategories($restaurant);
        $this->ledger->ensureDefaultLocation($restaurant);

        $query = Ingredient::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['category', 'baseUnit', 'purchaseUnit', 'preferredSupplier', 'defaultLocation', 'conversions.fromUnit', 'conversions.toUnit'])
            ->orderBy('name')
            ->orderBy('id');

        $status = strtoupper((string) ($filters['status'] ?? IngredientStatus::Active->value));
        if ($status !== 'ALL' && in_array($status, [IngredientStatus::Active->value, IngredientStatus::Archived->value], true)) {
            $query->where('status', $status);
        }

        if (! empty($filters['category_id'])) {
            $query->where('ingredient_category_id', (int) $filters['category_id']);
        }

        if (! empty($filters['supplier_id'])) {
            $supId = (int) $filters['supplier_id'];
            $query->where(function ($q) use ($supId): void {
                $q->where('preferred_supplier_id', $supId)
                    ->orWhereHas('supplierLinks', fn ($sq) => $sq->where('supplier_id', $supId));
            });
        }

        if (! empty($filters['stock_state'])) {
            $state = (string) $filters['stock_state'];
            if ($state === 'out_of_stock') {
                $query->whereRaw('(current_stock - reserved_stock) <= 0');
            } elseif ($state === 'low_stock') {
                $query->whereRaw('(current_stock - reserved_stock) > 0')
                    ->whereRaw('(current_stock - reserved_stock) <= (CASE WHEN reorder_level > minimum_stock THEN reorder_level ELSE minimum_stock END)')
                    ->whereRaw('(CASE WHEN reorder_level > minimum_stock THEN reorder_level ELSE minimum_stock END) > 0');
            } elseif ($state === 'low_or_out') {
                $query->whereRaw('((current_stock - reserved_stock) <= 0 OR ((current_stock - reserved_stock) <= (CASE WHEN reorder_level > minimum_stock THEN reorder_level ELSE minimum_stock END) AND (CASE WHEN reorder_level > minimum_stock THEN reorder_level ELSE minimum_stock END) > 0))');
            } elseif ($state === 'missing_cost') {
                $query->whereNull('average_unit_cost');
            }
        }

        if (! empty($filters['q'])) {
            $escaped = addcslashes(trim((string) $filters['q']), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function ($builder) use ($operator, $pattern): void {
                $builder
                    ->where('name', $operator, $pattern)
                    ->orWhere('name_en', $operator, $pattern)
                    ->orWhere('name_km', $operator, $pattern)
                    ->orWhere('sku', $operator, $pattern);
            });
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 24), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        return $query->paginate(perPage: $perPage, page: $page);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createIngredient(User $actor, array $payload): Ingredient
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryCreate);
        $this->units->ensureSystemDefaults();
        $this->ensureDefaultCategories($restaurant);
        $defaultLocation = $this->ledger->ensureDefaultLocation($restaurant);

        $category = IngredientCategory::query()
            ->where('restaurant_id', $restaurant->id)
            ->find((int) $payload['ingredient_category_id']);
        if ($category === null) {
            throw ValidationException::withMessages([
                'ingredient_category_id' => ['Selected ingredient category does not belong to this restaurant.'],
            ]);
        }

        $baseUnit = $this->resolveOwnedOrSystemUnit($restaurant, (int) $payload['base_unit_id'], 'base_unit_id');
        $purchaseUnit = ! empty($payload['purchase_unit_id'])
            ? $this->resolveOwnedOrSystemUnit($restaurant, (int) $payload['purchase_unit_id'], 'purchase_unit_id')
            : $baseUnit;

        $supplierId = null;
        if (! empty($payload['preferred_supplier_id'])) {
            $supplier = Supplier::query()
                ->where('restaurant_id', $restaurant->id)
                ->find((int) $payload['preferred_supplier_id']);
            if ($supplier === null) {
                throw ValidationException::withMessages([
                    'preferred_supplier_id' => ['Selected supplier does not belong to this restaurant.'],
                ]);
            }
            $supplierId = $supplier->id;
        }

        $locationId = $defaultLocation->id;
        if (! empty($payload['default_location_id'])) {
            $loc = InventoryLocation::query()
                ->where('restaurant_id', $restaurant->id)
                ->find((int) $payload['default_location_id']);
            if ($loc === null) {
                throw ValidationException::withMessages([
                    'default_location_id' => ['Selected inventory location does not belong to this restaurant.'],
                ]);
            }
            $locationId = $loc->id;
        }

        $sku = filled($payload['sku'] ?? null)
            ? strtoupper(trim((string) $payload['sku']))
            : 'ING-'.strtoupper(Str::random(6));

        if (Ingredient::query()->where('restaurant_id', $restaurant->id)->whereRaw('LOWER(sku) = ?', [strtolower($sku)])->exists()) {
            throw ValidationException::withMessages([
                'sku' => ["Ingredient SKU '{$sku}' already exists."],
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $restaurant,
            $category,
            $baseUnit,
            $purchaseUnit,
            $supplierId,
            $locationId,
            $sku,
            $payload
        ): Ingredient {
            $initialCost = isset($payload['average_unit_cost']) && $payload['average_unit_cost'] !== '' && $payload['average_unit_cost'] !== null
                ? round((float) $payload['average_unit_cost'], 4)
                : null;

            $nameEn = filled($payload['name_en'] ?? null) ? trim((string) $payload['name_en']) : null;
            $nameKm = filled($payload['name_km'] ?? null) ? trim((string) $payload['name_km']) : null;
            $name = filled($payload['name'] ?? null)
                ? trim((string) $payload['name'])
                : ($nameEn ?? $nameKm ?? $sku);

            $ingredient = Ingredient::query()->create([
                'restaurant_id' => $restaurant->id,
                'ingredient_category_id' => $category->id,
                'sku' => $sku,
                'name' => $name,
                'name_en' => $nameEn ?? $name,
                'name_km' => $nameKm,
                'image_url' => filled($payload['image_url'] ?? null) ? trim((string) $payload['image_url']) : null,
                'description' => filled($payload['description'] ?? null) ? trim((string) $payload['description']) : null,
                'base_unit_id' => $baseUnit->id,
                'purchase_unit_id' => $purchaseUnit->id,
                'preferred_supplier_id' => $supplierId,
                'default_location_id' => $locationId,
                'storage_location' => filled($payload['storage_location'] ?? null) ? trim((string) $payload['storage_location']) : null,
                'minimum_stock' => round((float) ($payload['minimum_stock'] ?? 0), 6),
                'reorder_level' => round((float) ($payload['reorder_level'] ?? 0), 6),
                'current_stock' => 0,
                'reserved_stock' => 0,
                'average_unit_cost' => $initialCost,
                'last_purchase_cost' => $initialCost,
                'track_expiry' => (bool) ($payload['track_expiry'] ?? false),
                'track_batch' => (bool) ($payload['track_batch'] ?? false),
                'status' => IngredientStatus::Active->value,
                'created_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);

            InventoryBalance::query()->firstOrCreate(
                [
                    'restaurant_id' => $restaurant->id,
                    'inventory_location_id' => $locationId,
                    'ingredient_id' => $ingredient->id,
                ],
                [
                    'on_hand_qty' => 0,
                    'reserved_qty' => 0,
                ]
            );

            // Optional inline purchase-to-base conversion
            if (! empty($payload['purchase_conversion_factor']) && $purchaseUnit->id !== $baseUnit->id) {
                $this->units->upsertIngredientConversion($actor, $ingredient, [
                    'from_unit_id' => $purchaseUnit->id,
                    'to_unit_id' => $baseUnit->id,
                    'factor' => $payload['purchase_conversion_factor'],
                    'notes' => 'Configured on ingredient creation',
                ]);
            }

            if ($initialCost !== null && empty($payload['initial_stock'])) {
                IngredientCostHistory::query()->create([
                    'restaurant_id' => $restaurant->id,
                    'ingredient_id' => $ingredient->id,
                    'previous_average_cost' => null,
                    'new_average_cost' => $initialCost,
                    'unit_cost_source' => $initialCost,
                    'quantity_delta' => 0,
                    'stock_after' => 0,
                    'source_type' => 'MANUAL_UPDATE',
                    'notes' => 'Initial cost set on creation',
                    'created_by_user_id' => $actor->id,
                    'recorded_at' => now(),
                ]);
            }

            $initialStock = isset($payload['initial_stock']) ? (float) $payload['initial_stock'] : 0.0;
            if ($initialStock > 0) {
                $initialStockUnitId = ! empty($payload['initial_stock_unit_id'])
                    ? (int) $payload['initial_stock_unit_id']
                    : $baseUnit->id;

                $this->ledger->recordMovement($actor, [
                    'restaurant_id' => $restaurant->id,
                    'ingredient_id' => $ingredient->id,
                    'inventory_location_id' => $locationId,
                    'transaction_type' => InventoryTransactionType::OpeningStock,
                    'input_quantity' => $initialStock,
                    'input_unit_id' => $initialStockUnitId,
                    'unit_cost_per_base' => $initialCost,
                    'reference_type' => 'opening_stock',
                    'reference_id' => $ingredient->id,
                    'reference_number' => $ingredient->sku,
                    'idempotency_key' => "opening_stock:{$ingredient->id}",
                    'batch_number' => $payload['initial_batch_number'] ?? null,
                    'expiry_date' => $payload['initial_expiry_date'] ?? null,
                    'notes' => 'Opening stock recorded on ingredient creation',
                ]);
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'ingredient.created',
                entityType: 'ingredient',
                entityId: $ingredient->id,
                previousState: null,
                newState: [
                    'sku' => $ingredient->sku,
                    'name' => $ingredient->name,
                    'baseUnit' => $baseUnit->code,
                    'initialStock' => $initialStock,
                    'averageUnitCost' => $initialCost,
                ],
                requestReference: $ingredient->sku,
            );

            return $ingredient->refresh()->load(['category', 'baseUnit', 'purchaseUnit', 'preferredSupplier', 'defaultLocation', 'conversions.fromUnit', 'conversions.toUnit']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateIngredient(User $actor, Ingredient $ingredient, array $payload): Ingredient
    {
        $ingredient->loadMissing('restaurant');
        $this->permissions->authorize($actor, $ingredient->restaurant, StaffPermission::InventoryUpdate);

        return DB::transaction(function () use ($actor, $ingredient, $payload): Ingredient {
            /** @var Ingredient $locked */
            $locked = Ingredient::query()->whereKey($ingredient->id)->lockForUpdate()->firstOrFail();

            if (! empty($payload['ingredient_category_id'])) {
                $cat = IngredientCategory::query()
                    ->where('restaurant_id', $locked->restaurant_id)
                    ->find((int) $payload['ingredient_category_id']);
                if ($cat === null) {
                    throw ValidationException::withMessages([
                        'ingredient_category_id' => ['Selected ingredient category does not belong to this restaurant.'],
                    ]);
                }
            }

            if (! empty($payload['base_unit_id']) && (int) $payload['base_unit_id'] !== (int) $locked->base_unit_id) {
                $hasHistory = InventoryTransaction::query()->where('ingredient_id', $locked->id)->exists()
                    || RecipeItem::query()->where('ingredient_id', $locked->id)->exists();
                if ($hasHistory) {
                    throw ValidationException::withMessages([
                        'base_unit_id' => ['Cannot change base inventory unit once transactions or recipes exist for this ingredient.'],
                    ]);
                }
                $this->resolveOwnedOrSystemUnit($ingredient->restaurant, (int) $payload['base_unit_id'], 'base_unit_id');
            }

            if (! empty($payload['purchase_unit_id'])) {
                $this->resolveOwnedOrSystemUnit($ingredient->restaurant, (int) $payload['purchase_unit_id'], 'purchase_unit_id');
            }

            if (! empty($payload['preferred_supplier_id'])) {
                $supExists = Supplier::query()
                    ->where('restaurant_id', $locked->restaurant_id)
                    ->where('id', (int) $payload['preferred_supplier_id'])
                    ->exists();
                if (! $supExists) {
                    throw ValidationException::withMessages([
                        'preferred_supplier_id' => ['Selected supplier does not belong to this restaurant.'],
                    ]);
                }
            }

            if (! empty($payload['sku'])) {
                $sku = strtoupper(trim((string) $payload['sku']));
                $dupSku = Ingredient::query()
                    ->where('restaurant_id', $locked->restaurant_id)
                    ->where('id', '!=', $locked->id)
                    ->whereRaw('LOWER(sku) = ?', [strtolower($sku)])
                    ->exists();
                if ($dupSku) {
                    throw ValidationException::withMessages([
                        'sku' => ["Ingredient SKU '{$sku}' is already in use."],
                    ]);
                }
                $payload['sku'] = $sku;
            }

            $prevCost = $locked->average_unit_cost;
            $updates = [
                'updated_by_user_id' => $actor->id,
            ];

            foreach ([
                'ingredient_category_id',
                'sku',
                'name',
                'name_en',
                'name_km',
                'image_url',
                'description',
                'base_unit_id',
                'purchase_unit_id',
                'preferred_supplier_id',
                'default_location_id',
                'storage_location',
                'minimum_stock',
                'reorder_level',
                'track_expiry',
                'track_batch',
            ] as $col) {
                if (array_key_exists($col, $payload)) {
                    $updates[$col] = $payload[$col];
                }
            }

            $costUpdated = false;
            if (array_key_exists('average_unit_cost', $payload) && $payload['average_unit_cost'] !== null && $payload['average_unit_cost'] !== '') {
                $nextCost = round((float) $payload['average_unit_cost'], 4);
                if ($prevCost === null || abs($nextCost - (float) $prevCost) >= 0.0001) {
                    $updates['average_unit_cost'] = $nextCost;
                    $costUpdated = true;
                }
            }

            $locked->update($updates);

            if ($costUpdated) {
                IngredientCostHistory::query()->create([
                    'restaurant_id' => $locked->restaurant_id,
                    'ingredient_id' => $locked->id,
                    'previous_average_cost' => $prevCost,
                    'new_average_cost' => $locked->average_unit_cost,
                    'unit_cost_source' => $locked->average_unit_cost,
                    'quantity_delta' => 0,
                    'stock_after' => (float) $locked->current_stock,
                    'source_type' => 'MANUAL_UPDATE',
                    'notes' => filled($payload['cost_change_note'] ?? null) ? trim((string) $payload['cost_change_note']) : 'Manual cost update',
                    'created_by_user_id' => $actor->id,
                    'recorded_at' => now(),
                ]);

                $this->units->refreshRecipesForIngredient($locked->id);
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'ingredient.updated',
                entityType: 'ingredient',
                entityId: $locked->id,
                previousState: ['averageUnitCost' => $prevCost, 'name' => $ingredient->name],
                newState: ['averageUnitCost' => $locked->average_unit_cost, 'name' => $locked->name],
                requestReference: $locked->sku,
            );

            return $locked->refresh()->load(['category', 'baseUnit', 'purchaseUnit', 'preferredSupplier', 'defaultLocation', 'conversions.fromUnit', 'conversions.toUnit']);
        });
    }

    /**
     * Archive or restore an ingredient (historical records remain intact).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function archiveIngredient(User $actor, Ingredient $ingredient): Ingredient
    {
        $ingredient->loadMissing('restaurant');
        $this->permissions->authorize($actor, $ingredient->restaurant, StaffPermission::InventoryArchive);

        if ((float) $ingredient->reserved_stock > 0.000001) {
            throw ValidationException::withMessages([
                'status' => ['Cannot archive an ingredient that currently has active order reservations.'],
            ]);
        }

        $isArchived = $ingredient->status === IngredientStatus::Archived;
        $ingredient->update([
            'status' => $isArchived ? IngredientStatus::Active->value : IngredientStatus::Archived->value,
            'archived_at' => $isArchived ? null : now(),
            'updated_by_user_id' => $actor->id,
        ]);

        $this->audit->log(
            actor: $actor,
            restaurantId: $ingredient->restaurant_id,
            action: $isArchived ? 'ingredient.restored' : 'ingredient.archived',
            entityType: 'ingredient',
            entityId: $ingredient->id,
            previousState: ['status' => $isArchived ? 'ARCHIVED' : 'ACTIVE'],
            newState: ['status' => $isArchived ? 'ACTIVE' : 'ARCHIVED'],
            requestReference: $ingredient->sku,
        );

        return $ingredient->refresh()->load(['category', 'baseUnit', 'purchaseUnit', 'preferredSupplier', 'defaultLocation', 'conversions.fromUnit', 'conversions.toUnit']);
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function deleteIngredient(User $actor, Ingredient $ingredient): void
    {
        $ingredient->loadMissing('restaurant');
        $this->permissions->authorize($actor, $ingredient->restaurant, StaffPermission::InventoryArchive);

        $hasTx = InventoryTransaction::query()->where('ingredient_id', $ingredient->id)->exists();
        $hasRecipes = RecipeItem::query()->where('ingredient_id', $ingredient->id)->exists();

        if ($hasTx || $hasRecipes) {
            throw ValidationException::withMessages([
                'ingredient' => ['Cannot permanently delete an ingredient that has inventory transactions or recipe history. Archive it instead.'],
            ]);
        }

        $ingredient->delete();
    }

    /**
     * @throws AuthorizationException
     */
    public function getDetail(User $actor, Ingredient $ingredient): Ingredient
    {
        $ingredient->loadMissing('restaurant');
        $this->permissions->authorize($actor, $ingredient->restaurant, StaffPermission::InventoryView, StaffPermission::RecipeView);

        return $ingredient->load([
            'category',
            'baseUnit',
            'purchaseUnit',
            'preferredSupplier',
            'defaultLocation',
            'conversions.fromUnit',
            'conversions.toUnit',
            'balances.location',
            'batches' => fn ($q) => $q->where('remaining_qty', '>', 0)->orderBy('expiry_date'),
            'supplierLinks.supplier',
            'supplierLinks.purchaseUnit',
            'costHistories.createdBy:id,name',
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function paginateTransactions(User $actor, array $filters = []): LengthAwarePaginator
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryView);

        $query = InventoryTransaction::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['ingredient.baseUnit', 'unit', 'inputUnit', 'location', 'createdBy:id,name'])
            ->latest('transaction_date')
            ->latest('id');

        if (! empty($filters['ingredient_id'])) {
            $query->where('ingredient_id', (int) $filters['ingredient_id']);
        }
        if (! empty($filters['location_id'])) {
            $query->where('inventory_location_id', (int) $filters['location_id']);
        }
        if (! empty($filters['transaction_type'])) {
            $query->where('transaction_type', strtoupper((string) $filters['transaction_type']));
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('transaction_date', '>=', (string) $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('transaction_date', '<=', (string) $filters['date_to']);
        }
        if (! empty($filters['q'])) {
            $escaped = addcslashes(trim((string) $filters['q']), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
            $query->where(function ($b) use ($operator, $pattern): void {
                $b->where('transaction_number', $operator, $pattern)
                    ->orWhere('reference_number', $operator, $pattern)
                    ->orWhere('notes', $operator, $pattern)
                    ->orWhereHas('ingredient', fn ($iq) => $iq->where('name', $operator, $pattern)->orWhere('sku', $operator, $pattern));
            });
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 25), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        return $query->paginate(perPage: $perPage, page: $page);
    }

    /**
     * @throws ValidationException
     */
    private function resolveOwnedOrSystemUnit(Restaurant $restaurant, int $unitId, string $field): MeasurementUnit
    {
        $unit = MeasurementUnit::query()
            ->where(function ($q) use ($restaurant): void {
                $q->whereNull('restaurant_id')->orWhere('restaurant_id', $restaurant->id);
            })
            ->find($unitId);

        if ($unit === null) {
            throw ValidationException::withMessages([
                $field => ['Selected measurement unit is invalid or does not belong to this restaurant.'],
            ]);
        }

        return $unit;
    }
}
