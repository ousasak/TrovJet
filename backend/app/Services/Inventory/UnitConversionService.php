<?php

namespace App\Services\Inventory;

use App\Enums\Auth\StaffPermission;
use App\Enums\Inventory\UnitDimension;
use App\Models\Auth\User;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\IngredientConversion;
use App\Models\Inventory\MeasurementUnit;
use App\Models\Inventory\Recipe;
use App\Models\Inventory\UnitConversion;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UnitConversionService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * Ensure standard system units and intra-dimension conversions exist.
     *
     * @return Collection<int, MeasurementUnit>
     */
    public function ensureSystemDefaults(): Collection
    {
        $unitDefs = [
            ['code' => 'kg', 'name' => 'Kilogram', 'name_km' => 'គីឡូក្រាម', 'dimension' => UnitDimension::Weight->value, 'symbol' => 'kg', 'is_base' => true, 'decimal_places' => 4],
            ['code' => 'g', 'name' => 'Gram', 'name_km' => 'ក្រាម', 'dimension' => UnitDimension::Weight->value, 'symbol' => 'g', 'is_base' => false, 'decimal_places' => 2],
            ['code' => 'mg', 'name' => 'Milligram', 'name_km' => 'មីលីក្រាម', 'dimension' => UnitDimension::Weight->value, 'symbol' => 'mg', 'is_base' => false, 'decimal_places' => 2],
            ['code' => 'L', 'name' => 'Liter', 'name_km' => 'លីត្រ', 'dimension' => UnitDimension::Volume->value, 'symbol' => 'L', 'is_base' => true, 'decimal_places' => 4],
            ['code' => 'ml', 'name' => 'Milliliter', 'name_km' => 'មីលីលីត្រ', 'dimension' => UnitDimension::Volume->value, 'symbol' => 'ml', 'is_base' => false, 'decimal_places' => 2],
            ['code' => 'pcs', 'name' => 'Piece', 'name_km' => 'គ្រាប់ / ដុំ', 'dimension' => UnitDimension::Count->value, 'symbol' => 'pcs', 'is_base' => true, 'decimal_places' => 2],
            ['code' => 'bottle', 'name' => 'Bottle', 'name_km' => 'ដប', 'dimension' => UnitDimension::Packaging->value, 'symbol' => 'btl', 'is_base' => false, 'decimal_places' => 2],
            ['code' => 'box', 'name' => 'Box', 'name_km' => 'ប្រអប់', 'dimension' => UnitDimension::Packaging->value, 'symbol' => 'box', 'is_base' => false, 'decimal_places' => 2],
            ['code' => 'bag', 'name' => 'Bag', 'name_km' => 'បាវ / ថង់', 'dimension' => UnitDimension::Packaging->value, 'symbol' => 'bag', 'is_base' => false, 'decimal_places' => 2],
            ['code' => 'pack', 'name' => 'Pack', 'name_km' => 'កញ្ចប់', 'dimension' => UnitDimension::Packaging->value, 'symbol' => 'pack', 'is_base' => false, 'decimal_places' => 2],
            ['code' => 'tray', 'name' => 'Tray', 'name_km' => 'សំបុក / ថាស', 'dimension' => UnitDimension::Packaging->value, 'symbol' => 'tray', 'is_base' => false, 'decimal_places' => 2],
            ['code' => 'carton', 'name' => 'Carton', 'name_km' => 'កេស', 'dimension' => UnitDimension::Packaging->value, 'symbol' => 'ctn', 'is_base' => false, 'decimal_places' => 2],
        ];

        $byCode = [];
        foreach ($unitDefs as $def) {
            $unit = MeasurementUnit::query()
                ->whereNull('restaurant_id')
                ->whereRaw('LOWER(code) = ?', [strtolower($def['code'])])
                ->first();

            if ($unit === null) {
                $unit = MeasurementUnit::query()->create(array_merge($def, [
                    'restaurant_id' => null,
                    'is_system' => true,
                    'is_active' => true,
                ]));
            }
            $byCode[strtolower($def['code'])] = $unit;
        }

        $conversionPairs = [
            ['from' => 'kg', 'to' => 'g', 'factor' => '1000.000000'],
            ['from' => 'g', 'to' => 'mg', 'factor' => '1000.000000'],
            ['from' => 'l', 'to' => 'ml', 'factor' => '1000.000000'],
        ];

        foreach ($conversionPairs as $pair) {
            $from = $byCode[$pair['from']] ?? null;
            $to = $byCode[$pair['to']] ?? null;
            if ($from === null || $to === null) {
                continue;
            }
            UnitConversion::query()->firstOrCreate(
                [
                    'restaurant_id' => null,
                    'from_unit_id' => $from->id,
                    'to_unit_id' => $to->id,
                ],
                [
                    'factor' => $pair['factor'],
                    'is_active' => true,
                    'notes' => 'System metric standard',
                ]
            );
        }

        return MeasurementUnit::query()
            ->whereNull('restaurant_id')
            ->orderBy('dimension')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, MeasurementUnit>
     *
     * @throws AuthorizationException
     */
    public function listUnits(User $actor, array $filters = []): Collection
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryView, StaffPermission::RecipeView, StaffPermission::PurchaseView);
        $this->ensureSystemDefaults();

        $query = MeasurementUnit::query()
            ->where(function ($q) use ($restaurant): void {
                $q->whereNull('restaurant_id')->orWhere('restaurant_id', $restaurant->id);
            })
            ->orderBy('dimension')
            ->orderBy('is_system', 'desc')
            ->orderBy('name');

        if (! empty($filters['dimension'])) {
            $query->where('dimension', strtoupper((string) $filters['dimension']));
        }
        if (array_key_exists('active_only', $filters) && filter_var($filters['active_only'], FILTER_VALIDATE_BOOLEAN)) {
            $query->where('is_active', true);
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createUnit(User $actor, array $payload): MeasurementUnit
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryCreate, StaffPermission::InventoryUpdate);
        $this->ensureSystemDefaults();

        $code = trim((string) $payload['code']);
        $exists = MeasurementUnit::query()
            ->where(function ($q) use ($restaurant): void {
                $q->whereNull('restaurant_id')->orWhere('restaurant_id', $restaurant->id);
            })
            ->whereRaw('LOWER(code) = ?', [strtolower($code)])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'code' => ["Measurement unit code '{$code}' already exists."],
            ]);
        }

        return MeasurementUnit::query()->create([
            'restaurant_id' => $restaurant->id,
            'code' => $code,
            'name' => trim((string) $payload['name']),
            'name_km' => filled($payload['name_km'] ?? null) ? trim((string) $payload['name_km']) : null,
            'dimension' => UnitDimension::from(strtoupper((string) $payload['dimension']))->value,
            'symbol' => trim((string) ($payload['symbol'] ?? $code)),
            'is_base' => (bool) ($payload['is_base'] ?? false),
            'decimal_places' => min(6, max(0, (int) ($payload['decimal_places'] ?? 3))),
            'is_system' => false,
            'is_active' => (bool) ($payload['is_active'] ?? true),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateUnit(User $actor, MeasurementUnit $unit, array $payload): MeasurementUnit
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryUpdate);

        if ($unit->is_system || $unit->restaurant_id === null || (int) $unit->restaurant_id !== (int) $restaurant->id) {
            throw new AuthorizationException('System standard units cannot be modified directly.');
        }

        $unit->update([
            'name' => filled($payload['name'] ?? null) ? trim((string) $payload['name']) : $unit->name,
            'name_km' => array_key_exists('name_km', $payload) ? (filled($payload['name_km']) ? trim((string) $payload['name_km']) : null) : $unit->name_km,
            'symbol' => filled($payload['symbol'] ?? null) ? trim((string) $payload['symbol']) : $unit->symbol,
            'decimal_places' => isset($payload['decimal_places']) ? min(6, max(0, (int) $payload['decimal_places'])) : $unit->decimal_places,
            'is_active' => array_key_exists('is_active', $payload) ? (bool) $payload['is_active'] : $unit->is_active,
        ]);

        return $unit->refresh();
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function listConversions(User $actor, ?string $restaurantSlug = null, ?int $ingredientId = null): array
    {
        $restaurant = $this->scope->resolveForActor($actor, $restaurantSlug);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryView, StaffPermission::RecipeView);
        $this->ensureSystemDefaults();

        $generic = UnitConversion::query()
            ->where(function ($q) use ($restaurant): void {
                $q->whereNull('restaurant_id')->orWhere('restaurant_id', $restaurant->id);
            })
            ->with(['fromUnit', 'toUnit'])
            ->orderBy('id')
            ->get();

        $ingredientConversions = IngredientConversion::query()
            ->where('restaurant_id', $restaurant->id)
            ->when($ingredientId !== null, fn ($q) => $q->where('ingredient_id', $ingredientId))
            ->with(['ingredient:id,name,sku,base_unit_id', 'fromUnit', 'toUnit'])
            ->orderBy('ingredient_id')
            ->orderBy('id')
            ->get();

        return [
            'genericConversions' => $generic,
            'ingredientConversions' => $ingredientConversions,
        ];
    }

    /**
     * Create a generic unit conversion within the same compatible measurement dimension.
     * Rejects cross-dimension conversions (e.g., kg <-> L) and packaging conversions.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createGenericConversion(User $actor, array $payload): UnitConversion
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryCreate, StaffPermission::InventoryUpdate);
        $this->ensureSystemDefaults();

        $fromUnit = MeasurementUnit::query()->findOrFail((int) $payload['from_unit_id']);
        $toUnit = MeasurementUnit::query()->findOrFail((int) $payload['to_unit_id']);

        if ($fromUnit->id === $toUnit->id) {
            throw ValidationException::withMessages([
                'to_unit_id' => ['Source and target measurement units must be different.'],
            ]);
        }

        foreach ([$fromUnit, $toUnit] as $unit) {
            if ($unit->restaurant_id !== null && (int) $unit->restaurant_id !== (int) $restaurant->id) {
                throw new AuthorizationException('Unit does not belong to this restaurant.');
            }
        }

        $fromDim = $fromUnit->dimension instanceof UnitDimension ? $fromUnit->dimension : UnitDimension::from((string) $fromUnit->dimension);
        $toDim = $toUnit->dimension instanceof UnitDimension ? $toUnit->dimension : UnitDimension::from((string) $toUnit->dimension);

        if ($fromDim !== $toDim) {
            throw ValidationException::withMessages([
                'to_unit_id' => ["Cannot create a generic conversion between {$fromDim->value} ({$fromUnit->code}) and {$toDim->value} ({$toUnit->code}). Configure an ingredient-specific conversion instead."],
            ]);
        }

        if (! $fromDim->supportsGenericConversion()) {
            throw ValidationException::withMessages([
                'from_unit_id' => ["{$fromDim->value} units (such as {$fromUnit->code}) depend on the specific ingredient and must be configured per ingredient."],
            ]);
        }

        $factor = $this->normalizePositiveDecimal($payload['factor'] ?? 0, 'factor', 6);

        return UnitConversion::query()->updateOrCreate(
            [
                'restaurant_id' => $restaurant->id,
                'from_unit_id' => $fromUnit->id,
                'to_unit_id' => $toUnit->id,
            ],
            [
                'factor' => $factor,
                'is_active' => true,
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                'created_by_user_id' => $actor->id,
            ]
        )->load(['fromUnit', 'toUnit']);
    }

    /**
     * Configure an ingredient-specific conversion (packaging or density).
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function upsertIngredientConversion(User $actor, Ingredient $ingredient, array $payload): IngredientConversion
    {
        $ingredient->loadMissing('restaurant');
        $this->permissions->authorize($actor, $ingredient->restaurant, StaffPermission::InventoryUpdate, StaffPermission::InventoryCreate);

        $fromUnit = MeasurementUnit::query()->findOrFail((int) $payload['from_unit_id']);
        $toUnit = MeasurementUnit::query()->findOrFail((int) $payload['to_unit_id']);

        if ($fromUnit->id === $toUnit->id) {
            throw ValidationException::withMessages([
                'to_unit_id' => ['Source and target measurement units must be different.'],
            ]);
        }

        foreach ([$fromUnit, $toUnit] as $unit) {
            if ($unit->restaurant_id !== null && (int) $unit->restaurant_id !== (int) $ingredient->restaurant_id) {
                throw new AuthorizationException('Unit does not belong to this restaurant.');
            }
        }

        $factor = $this->normalizePositiveDecimal($payload['factor'] ?? 0, 'factor', 6);

        return DB::transaction(function () use ($actor, $ingredient, $fromUnit, $toUnit, $factor, $payload): IngredientConversion {
            $existing = IngredientConversion::query()
                ->where('ingredient_id', $ingredient->id)
                ->where('from_unit_id', $fromUnit->id)
                ->where('to_unit_id', $toUnit->id)
                ->first();

            $prevFactor = $existing?->factor;

            $conversion = IngredientConversion::query()->updateOrCreate(
                [
                    'ingredient_id' => $ingredient->id,
                    'from_unit_id' => $fromUnit->id,
                    'to_unit_id' => $toUnit->id,
                ],
                [
                    'restaurant_id' => $ingredient->restaurant_id,
                    'factor' => $factor,
                    'is_active' => (bool) ($payload['is_active'] ?? true),
                    'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                    'created_by_user_id' => $existing?->created_by_user_id ?? $actor->id,
                    'updated_by_user_id' => $actor->id,
                ]
            );

            $this->audit->log(
                actor: $actor,
                restaurantId: $ingredient->restaurant_id,
                action: 'ingredient_conversion.saved',
                entityType: 'ingredient_conversion',
                entityId: $conversion->id,
                previousState: $prevFactor !== null ? ['factor' => $prevFactor] : null,
                newState: [
                    'ingredientId' => $ingredient->id,
                    'fromUnit' => $fromUnit->code,
                    'toUnit' => $toUnit->code,
                    'factor' => $factor,
                ],
                reason: $conversion->notes,
                requestReference: $ingredient->sku,
            );

            return $conversion->load(['ingredient', 'fromUnit', 'toUnit']);
        });
    }

    /**
     * @throws AuthorizationException
     */
    public function deleteIngredientConversion(User $actor, Ingredient $ingredient, IngredientConversion $conversion): void
    {
        $ingredient->loadMissing('restaurant');
        $this->permissions->authorize($actor, $ingredient->restaurant, StaffPermission::InventoryUpdate);

        if ((int) $conversion->ingredient_id !== (int) $ingredient->id) {
            throw new AuthorizationException('Conversion does not belong to this ingredient.');
        }

        $conversion->delete();
    }

    /**
     * Resolve multiplier F such that 1 fromUnit = F * toUnit (returned with 8 decimal places).
     *
     * @throws ValidationException
     */
    public function resolveConversionFactor(int $fromUnitId, int $toUnitId, ?Ingredient $ingredient = null): string
    {
        if ($fromUnitId === $toUnitId) {
            return '1.00000000';
        }

        $this->ensureSystemDefaults();

        $fromUnit = MeasurementUnit::query()->find($fromUnitId);
        $toUnit = MeasurementUnit::query()->find($toUnitId);

        if ($fromUnit === null || $toUnit === null) {
            throw ValidationException::withMessages([
                'unit_id' => ['Selected measurement unit does not exist.'],
            ]);
        }

        // Build adjacency graph using high precision bcmath strings
        $edges = [];
        $addEdge = static function (int $u, int $v, string $factor) use (&$edges): void {
            if (bccomp($factor, '0', 10) <= 0) {
                return;
            }
            $edges[$u][$v] = $factor;
            $edges[$v][$u] = bcdiv('1', $factor, 12);
        };

        // 1. Generic conversions within same dimension
        $genericRows = UnitConversion::query()
            ->where('is_active', true)
            ->where(function ($q) use ($ingredient): void {
                $q->whereNull('restaurant_id');
                if ($ingredient !== null) {
                    $q->orWhere('restaurant_id', $ingredient->restaurant_id);
                }
            })
            ->with(['fromUnit:id,dimension', 'toUnit:id,dimension'])
            ->orderByRaw('CASE WHEN restaurant_id IS NULL THEN 0 ELSE 1 END')
            ->get();

        foreach ($genericRows as $row) {
            $d1 = $row->fromUnit?->dimension instanceof UnitDimension ? $row->fromUnit->dimension : UnitDimension::tryFrom((string) $row->fromUnit?->dimension);
            $d2 = $row->toUnit?->dimension instanceof UnitDimension ? $row->toUnit->dimension : UnitDimension::tryFrom((string) $row->toUnit?->dimension);
            if ($d1 === null || $d1 !== $d2 || ! $d1->supportsGenericConversion()) {
                continue;
            }
            $addEdge((int) $row->from_unit_id, (int) $row->to_unit_id, (string) $row->factor);
        }

        // 2. Ingredient-specific conversions (override or bridge packaging / density)
        if ($ingredient !== null) {
            $ingRows = IngredientConversion::query()
                ->where('ingredient_id', $ingredient->id)
                ->where('is_active', true)
                ->get();

            foreach ($ingRows as $row) {
                $addEdge((int) $row->from_unit_id, (int) $row->to_unit_id, (string) $row->factor);
            }
        }

        // BFS to find conversion path
        $queue = [[$fromUnitId, '1.000000000000']];
        $visited = [$fromUnitId => true];

        while ($queue !== []) {
            [$current, $accFactor] = array_shift($queue);
            foreach (($edges[$current] ?? []) as $next => $stepFactor) {
                if (isset($visited[$next])) {
                    continue;
                }
                $nextFactor = bcmul($accFactor, $stepFactor, 12);
                if ($next === $toUnitId) {
                    return bcadd($nextFactor, '0', 8);
                }
                $visited[$next] = true;
                $queue[] = [$next, $nextFactor];
            }
        }

        $ingLabel = $ingredient !== null ? " for {$ingredient->name}" : '';
        throw ValidationException::withMessages([
            'unit_id' => ["No valid unit conversion exists from '{$fromUnit->code}' to '{$toUnit->code}'{$ingLabel}. Configure an ingredient conversion if converting across packaging or weight/volume."],
        ]);
    }

    /**
     * Convert a quantity from one unit to another using bcmath precision.
     *
     * @throws ValidationException
     */
    public function convertQuantity(string|float|int $quantity, int $fromUnitId, int $toUnitId, ?Ingredient $ingredient = null, int $scale = 6): string
    {
        $qtyStr = number_format((float) $quantity, 8, '.', '');
        if ($fromUnitId === $toUnitId) {
            return bcadd($qtyStr, '0', $scale);
        }

        $factor = $this->resolveConversionFactor($fromUnitId, $toUnitId, $ingredient);
        $result = bcmul($qtyStr, $factor, $scale + 2);

        return $this->roundDecimalString($result, $scale);
    }

    /**
     * Convert unit cost from source unit to target unit (e.g., $30/bag -> $1.20/kg when 1 bag = 25 kg).
     *
     * @throws ValidationException
     */
    public function convertUnitCost(string|float|int $unitCostInFromUnit, int $fromUnitId, int $toUnitId, ?Ingredient $ingredient = null, int $scale = 4): string
    {
        $costStr = number_format((float) $unitCostInFromUnit, 6, '.', '');
        if ($fromUnitId === $toUnitId) {
            return bcadd($costStr, '0', $scale);
        }

        $factor = $this->resolveConversionFactor($fromUnitId, $toUnitId, $ingredient);
        if (bccomp($factor, '0', 8) <= 0) {
            throw ValidationException::withMessages([
                'unit_id' => ['Invalid zero conversion factor encountered.'],
            ]);
        }

        $result = bcdiv($costStr, $factor, $scale + 4);

        return $this->roundDecimalString($result, $scale);
    }

    public function refreshRecipesForIngredient(int $ingredientId): void
    {
        $recipeIds = DB::table('recipe_items')
            ->where('ingredient_id', $ingredientId)
            ->pluck('recipe_id')
            ->unique()
            ->all();

        if ($recipeIds === []) {
            return;
        }

        $recipes = Recipe::query()->whereIn('id', $recipeIds)->get();
        $costService = app(RecipeCostService::class);
        foreach ($recipes as $recipe) {
            $costService->calculateRecipeCost($recipe, persistCache: true);
        }
    }

    private function normalizePositiveDecimal(mixed $raw, string $field, int $scale): string
    {
        if (! is_numeric($raw) || (float) $raw <= 0) {
            throw ValidationException::withMessages([
                $field => ['Conversion factor must be greater than zero.'],
            ]);
        }

        return $this->roundDecimalString(number_format((float) $raw, $scale + 2, '.', ''), $scale);
    }

    private function roundDecimalString(string $value, int $scale): string
    {
        $floatVal = (float) $value;

        return number_format(round($floatVal, $scale), $scale, '.', '');
    }
}
