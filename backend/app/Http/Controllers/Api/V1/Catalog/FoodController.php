<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ListFoodsRequest;
use App\Http\Resources\Catalog\FoodCardResource;
use App\Http\Resources\Catalog\FoodResource;
use App\Services\Catalog\FoodQueryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FoodController extends Controller
{
    public function index(ListFoodsRequest $request, FoodQueryService $foods): JsonResponse
    {
        $paginator = $foods->paginateApprovedFoods(
            page: $request->page(),
            perPage: $request->perPage(),
            popularOnly: $request->popularOnly(),
            restaurantSlug: $request->input('restaurant_slug'),
            search: $request->input('q'),
            menuCategoryId: $request->menuCategoryId(),
            available: $request->availableFilter(),
            categoryName: $request->categoryName(),
        );

        return ApiResponse::success(
            data: FoodCardResource::collection($paginator->getCollection())->resolve($request),
            message: 'Foods loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }

    public function show(Request $request, string $id, FoodQueryService $foods): JsonResponse
    {
        $food = $foods->findApprovedBySlug($id);

        if ($food === null) {
            return ApiResponse::error(message: 'Food not found', status: 404);
        }

        return ApiResponse::success(
            data: (new FoodResource($food))->resolve($request),
            message: 'Food loaded',
        );
    }
}
