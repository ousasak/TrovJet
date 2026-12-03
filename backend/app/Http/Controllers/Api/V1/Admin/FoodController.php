<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveFoodRequest;
use App\Http\Resources\Catalog\FoodResource;
use App\Models\Catalog\Food;
use App\Models\Catalog\FoodAddon;
use App\Models\Catalog\FoodOptionChoice;
use App\Models\Catalog\FoodOptionGroup;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use App\Models\Kds\KitchenStation;
use App\Services\Catalog\CurrentShopService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FoodController extends Controller
{
    public function index(Request $request, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolveForAdmin();
        $perPage = min(max((int) $request->input('per_page', 24), 1), 60);
        $page = max((int) $request->input('page', 1), 1);

        $query = Food::query()
            ->where('restaurant_id', $shop->id)
            ->with(['restaurant', 'menuCategory', 'kitchenStation', 'optionGroups.choices', 'addons'])
            ->orderByDesc('popular')
            ->orderBy('position')
            ->orderBy('id');

        if ($categoryId = $request->input('menu_category_id')) {
            $query->where('menu_category_id', (int) $categoryId);
        }

        if ($request->has('available') && $request->input('available') !== '' && $request->input('available') !== null) {
            $available = filter_var($request->input('available'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($available !== null) {
                $query->where('available', $available);
            }
        }

        if ($request->has('popular') && $request->input('popular') !== '' && $request->input('popular') !== null) {
            $popular = filter_var($request->input('popular'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($popular !== null) {
                $query->where('popular', $popular);
            }
        }

        if (filled($request->input('q'))) {
            $escaped = addcslashes(trim((string) $request->input('q')), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function (Builder $builder) use ($operator, $pattern): void {
                $builder
                    ->where('name', $operator, $pattern)
                    ->orWhere('description', $operator, $pattern)
                    ->orWhere('sku', $operator, $pattern);
            });
        }

        $paginator = $query->paginate(perPage: $perPage, page: $page);

        return ApiResponse::success(
            data: FoodResource::collection($paginator->getCollection())->resolve($request),
            message: 'Admin products loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }

    public function show(Request $request, string $id, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolveForAdmin();
        $food = $this->findForShop($shop, $id);
        if ($food === null) {
            return ApiResponse::error(message: 'Product not found', status: 404);
        }

        $food->load(['restaurant', 'menuCategory', 'optionGroups.choices', 'addons']);

        return ApiResponse::success(
            data: (new FoodResource($food))->resolve($request),
            message: 'Product loaded',
        );
    }

    public function store(SaveFoodRequest $request, CurrentShopService $currentShop): JsonResponse
    {
        $shop = $currentShop->resolveForAdmin();
        $validated = $request->validated();
        $this->ensureCategoryBelongsToShop($shop, (int) $validated['menu_category_id']);
        $this->ensureStationBelongsToShop($shop, $validated['kitchen_station_id'] ?? null);

        $food = DB::transaction(function () use ($shop, $validated): Food {
            $slug = $this->generateUniqueSlug($shop, (string) $validated['name']);
            $nextPosition = $validated['position'] ?? ((int) Food::query()->where('restaurant_id', $shop->id)->max('position') + 1);

            $food = Food::query()->create([
                'restaurant_id' => $shop->id,
                'menu_category_id' => (int) $validated['menu_category_id'],
                'kitchen_station_id' => $validated['kitchen_station_id'] ?? null,
                'slug' => $slug,
                'sku' => filled($validated['sku'] ?? null) ? strtoupper(trim((string) $validated['sku'])) : null,
                'name' => trim((string) $validated['name']),
                'description' => $validated['description'] ?? null,
                'price' => round((float) $validated['price'], 2),
                'discount_price' => isset($validated['discount_price']) && $validated['discount_price'] !== null
                    ? round((float) $validated['discount_price'], 2)
                    : null,
                'emoji' => $validated['emoji'] ?? '🍽️',
                'image_url' => $validated['image_url'] ?? null,
                'popular' => (bool) ($validated['popular'] ?? false),
                'available' => (bool) ($validated['available'] ?? true),
                'is_combo' => (bool) ($validated['is_combo'] ?? false),
                'prep_minutes' => (int) ($validated['prep_minutes'] ?? 15),
                'position' => (int) $nextPosition,
            ]);

            $this->syncRelations($food, $validated);

            return $food->load(['restaurant', 'menuCategory', 'kitchenStation', 'optionGroups.choices', 'addons']);
        });

        return ApiResponse::success(
            data: (new FoodResource($food))->resolve($request),
            message: 'Product created',
            status: 201,
        );
    }

    public function update(SaveFoodRequest $request, string $id, CurrentShopService $currentShop): JsonResponse
    {
        $shop = $currentShop->resolveForAdmin();
        $food = $this->findForShop($shop, $id);
        if ($food === null) {
            return ApiResponse::error(message: 'Product not found', status: 404);
        }

        $validated = $request->validated();
        $this->ensureCategoryBelongsToShop($shop, (int) $validated['menu_category_id']);
        $this->ensureStationBelongsToShop($shop, $validated['kitchen_station_id'] ?? null);

        $updated = DB::transaction(function () use ($food, $validated): Food {
            $food->update([
                'menu_category_id' => (int) $validated['menu_category_id'],
                'kitchen_station_id' => array_key_exists('kitchen_station_id', $validated) ? $validated['kitchen_station_id'] : $food->kitchen_station_id,
                'sku' => filled($validated['sku'] ?? null) ? strtoupper(trim((string) $validated['sku'])) : null,
                'name' => trim((string) $validated['name']),
                'description' => $validated['description'] ?? null,
                'price' => round((float) $validated['price'], 2),
                'discount_price' => isset($validated['discount_price']) && $validated['discount_price'] !== null
                    ? round((float) $validated['discount_price'], 2)
                    : null,
                'emoji' => $validated['emoji'] ?? $food->emoji,
                'image_url' => array_key_exists('image_url', $validated) ? $validated['image_url'] : $food->image_url,
                'popular' => array_key_exists('popular', $validated) ? (bool) $validated['popular'] : $food->popular,
                'available' => array_key_exists('available', $validated) ? (bool) $validated['available'] : $food->available,
                'is_combo' => array_key_exists('is_combo', $validated) ? (bool) $validated['is_combo'] : ($food->is_combo ?? false),
                'prep_minutes' => isset($validated['prep_minutes']) ? (int) $validated['prep_minutes'] : $food->prep_minutes,
                'position' => isset($validated['position']) ? (int) $validated['position'] : $food->position,
            ]);

            if (array_key_exists('option_groups', $validated) || array_key_exists('addons', $validated)) {
                $this->syncRelations($food, $validated);
            }

            return $food->refresh()->load(['restaurant', 'menuCategory', 'kitchenStation', 'optionGroups.choices', 'addons']);
        });

        return ApiResponse::success(
            data: (new FoodResource($updated))->resolve($request),
            message: 'Product updated',
        );
    }

    public function toggleAvailable(Request $request, string $id, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolveForAdmin();
        $food = $this->findForShop($shop, $id);
        if ($food === null) {
            return ApiResponse::error(message: 'Product not found', status: 404);
        }

        $food->update(['available' => ! $food->available]);
        $food->refresh()->load(['restaurant', 'menuCategory', 'optionGroups.choices', 'addons']);

        return ApiResponse::success(
            data: (new FoodResource($food))->resolve($request),
            message: 'Product availability updated',
        );
    }

    public function togglePopular(Request $request, string $id, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolveForAdmin();
        $food = $this->findForShop($shop, $id);
        if ($food === null) {
            return ApiResponse::error(message: 'Product not found', status: 404);
        }

        $food->update(['popular' => ! $food->popular]);
        $food->refresh()->load(['restaurant', 'menuCategory', 'optionGroups.choices', 'addons']);

        return ApiResponse::success(
            data: (new FoodResource($food))->resolve($request),
            message: 'Product featured status updated',
        );
    }

    public function destroy(Request $request, string $id, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolveForAdmin();
        $food = $this->findForShop($shop, $id);
        if ($food === null) {
            return ApiResponse::error(message: 'Product not found', status: 404);
        }

        $food->delete();

        return ApiResponse::success(
            data: null,
            message: 'Product deleted',
        );
    }

    private function findForShop(Restaurant $shop, string $identifier): ?Food
    {
        $query = Food::query()->where('restaurant_id', $shop->id);

        if (ctype_digit($identifier)) {
            return $query->where('id', (int) $identifier)->first();
        }

        return $query->where('slug', $identifier)->first();
    }

    private function ensureCategoryBelongsToShop(Restaurant $shop, int $categoryId): void
    {
        $exists = MenuCategory::query()
            ->where('id', $categoryId)
            ->where('restaurant_id', $shop->id)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'menu_category_id' => ['Selected category does not belong to the primary shop.'],
            ]);
        }
    }

    private function ensureStationBelongsToShop(Restaurant $shop, mixed $stationId): void
    {
        if ($stationId === null || $stationId === '') {
            return;
        }

        $exists = KitchenStation::query()
            ->where('id', (int) $stationId)
            ->where('restaurant_id', $shop->id)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'kitchen_station_id' => ['Selected kitchen station does not belong to the primary shop.'],
            ]);
        }
    }

    private function generateUniqueSlug(Restaurant $shop, string $name): string
    {
        $base = $shop->slug.'--'.(Str::slug($name) ?: 'item');
        $slug = $base;
        $counter = 2;

        while (Food::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncRelations(Food $food, array $validated): void
    {
        if (array_key_exists('option_groups', $validated)) {
            $food->optionGroups()->delete();
            foreach (($validated['option_groups'] ?? []) as $gIndex => $groupSpec) {
                $groupKey = filled($groupSpec['key'] ?? null)
                    ? Str::slug((string) $groupSpec['key'])
                    : (Str::slug((string) $groupSpec['name']) ?: 'group-'.($gIndex + 1));

                $group = FoodOptionGroup::query()->create([
                    'food_id' => $food->id,
                    'key' => $groupKey,
                    'name' => trim((string) $groupSpec['name']),
                    'required' => (bool) ($groupSpec['required'] ?? true),
                    'position' => $gIndex,
                ]);

                foreach (($groupSpec['choices'] ?? []) as $cIndex => $choiceSpec) {
                    $choiceKey = filled($choiceSpec['key'] ?? null)
                        ? Str::slug((string) $choiceSpec['key'])
                        : (Str::slug((string) $choiceSpec['name']) ?: 'choice-'.($cIndex + 1));

                    FoodOptionChoice::query()->create([
                        'food_option_group_id' => $group->id,
                        'key' => $choiceKey,
                        'name' => trim((string) $choiceSpec['name']),
                        'price_delta' => round((float) ($choiceSpec['price_delta'] ?? 0), 2),
                        'position' => $cIndex,
                    ]);
                }
            }
        }

        if (array_key_exists('addons', $validated)) {
            $food->addons()->delete();
            foreach (($validated['addons'] ?? []) as $aIndex => $addonSpec) {
                $addonKey = filled($addonSpec['key'] ?? null)
                    ? Str::slug((string) $addonSpec['key'])
                    : (Str::slug((string) $addonSpec['name']) ?: 'addon-'.($aIndex + 1));

                FoodAddon::query()->create([
                    'food_id' => $food->id,
                    'key' => $addonKey,
                    'name' => trim((string) $addonSpec['name']),
                    'price' => round((float) $addonSpec['price'], 2),
                    'position' => $aIndex,
                ]);
            }
        }
    }
}
