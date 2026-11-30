<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\Catalog\MenuCategoryResource;
use App\Http\Resources\Catalog\RestaurantDetailResource;
use App\Services\Catalog\CurrentShopService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function show(Request $request, CurrentShopService $currentShop): JsonResponse
    {
        $shop = $currentShop->resolve();

        if ($shop === null) {
            return ApiResponse::error(message: 'Primary shop not configured', status: 404);
        }

        $shop->load([
            'city',
            'categories',
            'menuCategories' => fn ($q) => $q->where('active', true)->withCount('foods'),
            'foods' => fn ($q) => $q->where('available', true)->orderBy('position')->orderBy('id'),
            'foods.menuCategory',
            'foods.addons',
            'foods.optionGroups.choices',
            'foods.restaurant',
        ])->loadCount('foods');

        return ApiResponse::success(
            data: (new RestaurantDetailResource($shop))->resolve($request),
            message: 'Shop loaded',
        );
    }

    public function categories(Request $request, CurrentShopService $currentShop): JsonResponse
    {
        $shop = $currentShop->resolve();

        if ($shop === null) {
            return ApiResponse::success(data: [], message: 'Categories loaded');
        }

        $categories = $shop->menuCategories()
            ->where('active', true)
            ->withCount(['foods' => fn ($q) => $q->where('available', true)])
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        return ApiResponse::success(
            data: MenuCategoryResource::collection($categories)->resolve($request),
            message: 'Categories loaded',
        );
    }
}
