<?php

namespace App\Services\Promotion;

use App\Enums\Auth\StaffPermission;
use App\Models\Auth\User;
use App\Models\Catalog\Food;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use App\Models\Inventory\FoodComboItem;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Inventory\RecipeCostService;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ComboService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly RecipeCostService $costing,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @return Collection<int, Food>
     *
     * @throws AuthorizationException
     */
    public function listCombos(User $actor, ?string $restaurantSlug = null): Collection
    {
        if ($restaurantSlug !== null && $restaurantSlug !== '') {
            $restaurant = $this->scope->resolveForActor($actor, $restaurantSlug);
            $this->permissions->authorize($actor, $restaurant, StaffPermission::PromotionsView, StaffPermission::RecipeView);
            $restaurantIds = [$restaurant->id];
        } else {
            $this->permissions->authorizeAction($actor, StaffPermission::PromotionsView, StaffPermission::RecipeView);
            $restaurantIds = $this->scope->accessibleRestaurantIds($actor);
        }

        return Food::query()
            ->where('is_combo', true)
            ->when($restaurantIds !== null, fn ($q) => $q->whereIn('restaurant_id', $restaurantIds))
            ->with(['restaurant:id,slug,name', 'menuCategory:id,name', 'comboItems.componentFood:id,slug,name,price,image_url', 'comboItems.componentOptionChoice:id,label,price_delta'])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Storefront currently active combo deals for a restaurant.
     *
     * @return Collection<int, Food>
     */
    public function activeStorefrontCombos(Restaurant $restaurant, ?CarbonInterface $now = null): Collection
    {
        $nowTz = ($now ?? now())->copy()->timezone(config('app.timezone', 'Asia/Phnom_Penh'));

        return Food::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_combo', true)
            ->where('available', true)
            ->with(['menuCategory:id,name', 'comboItems.componentFood:id,slug,name,price,image_url,available', 'comboItems.componentOptionChoice:id,label,price_delta'])
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->filter(fn (Food $f): bool => $this->isComboActiveNow($f, $nowTz))
            ->values();
    }

    /**
     * Create a Combo Meal food + component items atomically so POS, storefront, KDS, and Phase 4 BOM deduction work seamlessly.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createCombo(User $actor, array $payload): Food
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::PromotionsManage);

        return DB::transaction(function () use ($actor, $restaurant, $payload): Food {
            $categoryId = filled($payload['menu_category_id'] ?? null)
                ? (int) $payload['menu_category_id']
                : MenuCategory::query()->where('restaurant_id', $restaurant->id)->orderBy('id')->value('id');

            if ($categoryId === null) {
                $categoryId = MenuCategory::query()->create([
                    'restaurant_id' => $restaurant->id,
                    'name' => 'Combo Meals',
                    'position' => 99,
                ])->id;
            }

            $baseSlug = Str::slug((string) $payload['name']) ?: 'combo-meal';
            $slug = $baseSlug.'-'.strtolower(Str::random(4));

            $combo = Food::query()->create([
                'restaurant_id' => $restaurant->id,
                'menu_category_id' => $categoryId,
                'slug' => $slug,
                'sku' => filled($payload['sku'] ?? null) ? strtoupper(trim((string) $payload['sku'])) : 'CMB-'.strtoupper(Str::random(5)),
                'name' => trim((string) $payload['name']),
                'description' => filled($payload['description'] ?? null) ? trim((string) $payload['description']) : null,
                'combo_description' => filled($payload['combo_description'] ?? null) ? trim((string) $payload['combo_description']) : null,
                'price' => round((float) $payload['price'], 2),
                'discount_price' => isset($payload['discount_price']) && $payload['discount_price'] !== '' ? round((float) $payload['discount_price'], 2) : null,
                'emoji' => (string) ($payload['emoji'] ?? '🍱'),
                'image_url' => filled($payload['image_url'] ?? null) ? trim((string) $payload['image_url']) : null,
                'popular' => (bool) ($payload['popular'] ?? true),
                'available' => (bool) ($payload['available'] ?? true),
                'is_combo' => true,
                'combo_start_at' => $payload['combo_start_at'] ?? null,
                'combo_end_at' => $payload['combo_end_at'] ?? null,
                'combo_active_days' => $payload['combo_active_days'] ?? null,
                'combo_start_time' => $payload['combo_start_time'] ?? null,
                'combo_end_time' => $payload['combo_end_time'] ?? null,
                'prep_minutes' => max((int) ($payload['prep_minutes'] ?? 15), 1),
                'position' => (int) ($payload['position'] ?? 0),
            ]);

            $this->syncComponents($restaurant->id, $combo, $payload['components'] ?? []);

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'combo.created',
                entityType: 'food',
                entityId: $combo->id,
                previousState: null,
                newState: ['name' => $combo->name, 'price' => $combo->price, 'componentsCount' => count($payload['components'] ?? [])],
                requestReference: $combo->slug,
            );

            return $combo->refresh()->load(['menuCategory', 'comboItems.componentFood', 'comboItems.componentOptionChoice']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateCombo(User $actor, Food $combo, array $payload): Food
    {
        $combo->loadMissing('restaurant');
        $this->permissions->authorize($actor, $combo->restaurant, StaffPermission::PromotionsManage);

        return DB::transaction(function () use ($actor, $combo, $payload): Food {
            $updates = ['is_combo' => true];
            foreach ([
                'menu_category_id', 'sku', 'name', 'description', 'combo_description', 'price', 'discount_price',
                'emoji', 'image_url', 'popular', 'available', 'combo_start_at', 'combo_end_at', 'combo_active_days',
                'combo_start_time', 'combo_end_time', 'prep_minutes', 'position',
            ] as $field) {
                if (array_key_exists($field, $payload)) {
                    $updates[$field] = $payload[$field] === '' ? null : $payload[$field];
                }
            }

            $combo->update($updates);

            if (array_key_exists('components', $payload) && is_array($payload['components'])) {
                $this->syncComponents($combo->restaurant_id, $combo, $payload['components']);
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $combo->restaurant_id,
                action: 'combo.updated',
                entityType: 'food',
                entityId: $combo->id,
                previousState: null,
                newState: ['name' => $combo->name, 'price' => $combo->price, 'available' => $combo->available],
                requestReference: $combo->slug,
            );

            return $combo->refresh()->load(['menuCategory', 'comboItems.componentFood', 'comboItems.componentOptionChoice']);
        });
    }

    public function calculateComboCostSummary(Food $combo): array
    {
        return $this->costing->calculateComboCost($combo);
    }

    public function isComboActiveNow(Food $combo, CarbonInterface $nowTz): bool
    {
        if (! $combo->available || ! $combo->is_combo) {
            return false;
        }
        if ($combo->combo_start_at !== null && $nowTz->lt($combo->combo_start_at)) {
            return false;
        }
        if ($combo->combo_end_at !== null && $nowTz->gt($combo->combo_end_at)) {
            return false;
        }

        $days = (array) ($combo->combo_active_days ?? []);
        if ($days !== []) {
            $isoDay = (int) $nowTz->dayOfWeekIso;
            $norm = array_map(static fn ($d): int => ((int) $d === 0) ? 7 : (int) $d, $days);
            if (! in_array($isoDay, $norm, true)) {
                return false;
            }
        }

        if (filled($combo->combo_start_time) && filled($combo->combo_end_time)) {
            $hhmm = $nowTz->format('H:i');
            $start = (string) $combo->combo_start_time;
            $end = (string) $combo->combo_end_time;
            if ($start <= $end) {
                if ($hhmm < $start || $hhmm > $end) {
                    return false;
                }
            } elseif ($hhmm < $start && $hhmm > $end) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array<string, mixed>>  $components
     */
    private function syncComponents(int $restaurantId, Food $combo, array $components): void
    {
        if ($components === []) {
            throw ValidationException::withMessages(['components' => ['A combo meal requires at least one component food item.']]);
        }

        FoodComboItem::query()->where('combo_food_id', $combo->id)->delete();

        foreach ($components as $idx => $comp) {
            $componentFoodId = (int) ($comp['component_food_id'] ?? 0);
            if ($componentFoodId <= 0 || $componentFoodId === (int) $combo->id) {
                throw ValidationException::withMessages(['components' => ['Invalid component food selected for combo meal.']]);
            }

            $exists = Food::query()
                ->where('restaurant_id', $restaurantId)
                ->whereKey($componentFoodId)
                ->exists();

            if (! $exists) {
                throw ValidationException::withMessages(['components' => ['All combo components must belong to the same restaurant branch.']]);
            }

            FoodComboItem::query()->create([
                'restaurant_id' => $restaurantId,
                'combo_food_id' => $combo->id,
                'component_food_id' => $componentFoodId,
                'component_option_choice_id' => filled($comp['component_option_choice_id'] ?? null) ? (int) $comp['component_option_choice_id'] : null,
                'quantity' => max((float) ($comp['quantity'] ?? 1), 0.001),
                'sort_order' => (int) ($comp['sort_order'] ?? $idx),
            ]);
        }
    }
}
