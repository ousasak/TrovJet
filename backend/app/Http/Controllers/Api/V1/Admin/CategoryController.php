<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\Catalog\MenuCategoryResource;
use App\Models\Catalog\MenuCategory;
use App\Models\Kds\KitchenStation;
use App\Services\Catalog\CurrentShopService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(Request $request, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolveForAdmin();
        $query = MenuCategory::query()
            ->where('restaurant_id', $shop->id)
            ->with('kitchenStation')
            ->withCount('foods')
            ->orderBy('position')
            ->orderBy('id');

        if ($request->has('active') && $request->input('active') !== '' && $request->input('active') !== null) {
            $active = filter_var($request->input('active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($active !== null) {
                $query->where('active', $active);
            }
        }

        if (filled($request->input('q'))) {
            $escaped = addcslashes(trim((string) $request->input('q')), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
            $query->where('name', $operator, $pattern);
        }

        if ($request->has('per_page') || $request->has('page')) {
            $perPage = min(max((int) $request->input('per_page', 24), 1), 60);
            $page = max((int) $request->input('page', 1), 1);
            $paginator = $query->paginate(perPage: $perPage, page: $page);

            return ApiResponse::success(
                data: MenuCategoryResource::collection($paginator->getCollection())->resolve($request),
                message: 'Categories loaded',
                meta: ApiResponse::paginationMeta($paginator),
            );
        }

        $categories = $query->get();

        return ApiResponse::success(
            data: MenuCategoryResource::collection($categories)->resolve($request),
            message: 'Categories loaded',
        );
    }

    public function store(Request $request, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolveForAdmin();
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'min:2',
                'max:100',
                Rule::unique('menu_categories', 'name')->where('restaurant_id', $shop->id),
            ],
            'image_url' => ['nullable', 'string', 'max:500'],
            'kitchen_station_id' => ['nullable', 'integer', 'exists:kitchen_stations,id'],
            'active' => ['sometimes', 'boolean'],
            'position' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        if (! empty($validated['kitchen_station_id'])) {
            $stationOk = KitchenStation::query()
                ->where('id', (int) $validated['kitchen_station_id'])
                ->where('restaurant_id', $shop->id)
                ->exists();
            if (! $stationOk) {
                return ApiResponse::error(message: 'Selected kitchen station does not belong to this shop.', status: 422);
            }
        }

        $nextPosition = $validated['position'] ?? ((int) MenuCategory::query()->where('restaurant_id', $shop->id)->max('position') + 1);

        $category = MenuCategory::query()->create([
            'restaurant_id' => $shop->id,
            'kitchen_station_id' => $validated['kitchen_station_id'] ?? null,
            'name' => trim($validated['name']),
            'image_url' => $validated['image_url'] ?? null,
            'active' => $validated['active'] ?? true,
            'position' => $nextPosition,
        ]);

        $category->load('kitchenStation')->loadCount('foods');

        return ApiResponse::success(
            data: (new MenuCategoryResource($category))->resolve($request),
            message: 'Category created',
            status: 201,
        );
    }

    public function update(Request $request, MenuCategory $category, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolveForAdmin();
        if ($category->restaurant_id !== $shop->id) {
            return ApiResponse::error(message: 'Category not found in primary shop', status: 404);
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'min:2',
                'max:100',
                Rule::unique('menu_categories', 'name')
                    ->where('restaurant_id', $shop->id)
                    ->ignore($category->id),
            ],
            'image_url' => ['nullable', 'string', 'max:500'],
            'kitchen_station_id' => ['nullable', 'integer', 'exists:kitchen_stations,id'],
            'active' => ['sometimes', 'boolean'],
            'position' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        if (! empty($validated['kitchen_station_id'])) {
            $stationOk = KitchenStation::query()
                ->where('id', (int) $validated['kitchen_station_id'])
                ->where('restaurant_id', $shop->id)
                ->exists();
            if (! $stationOk) {
                return ApiResponse::error(message: 'Selected kitchen station does not belong to this shop.', status: 422);
            }
        }

        $category->update([
            'name' => trim($validated['name']),
            'kitchen_station_id' => array_key_exists('kitchen_station_id', $validated) ? $validated['kitchen_station_id'] : $category->kitchen_station_id,
            'image_url' => array_key_exists('image_url', $validated) ? $validated['image_url'] : $category->image_url,
            'active' => $validated['active'] ?? $category->active,
            'position' => $validated['position'] ?? $category->position,
        ]);

        $category->refresh()->load('kitchenStation')->loadCount('foods');

        return ApiResponse::success(
            data: (new MenuCategoryResource($category))->resolve($request),
            message: 'Category updated',
        );
    }

    public function toggle(Request $request, MenuCategory $category, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolveForAdmin();
        if ($category->restaurant_id !== $shop->id) {
            return ApiResponse::error(message: 'Category not found in primary shop', status: 404);
        }

        $category->update(['active' => ! $category->active]);
        $category->refresh()->loadCount('foods');

        return ApiResponse::success(
            data: (new MenuCategoryResource($category))->resolve($request),
            message: 'Category status updated',
        );
    }

    public function destroy(Request $request, MenuCategory $category, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolveForAdmin();
        if ($category->restaurant_id !== $shop->id) {
            return ApiResponse::error(message: 'Category not found in primary shop', status: 404);
        }

        if ($category->foods()->exists()) {
            return ApiResponse::error(
                message: 'Cannot delete a category that still has products. Reassign or remove its products first.',
                status: 422,
            );
        }

        $category->delete();

        return ApiResponse::success(
            data: null,
            message: 'Category deleted',
        );
    }
}
