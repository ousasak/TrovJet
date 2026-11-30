<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ListRestaurantsRequest;
use App\Http\Resources\Catalog\RestaurantDetailResource;
use App\Http\Resources\Catalog\RestaurantResource;
use App\Services\Catalog\RestaurantQueryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RestaurantController extends Controller
{
    public function index(ListRestaurantsRequest $request, RestaurantQueryService $restaurants): JsonResponse
    {
        $paginator = $restaurants->paginateApprovedRestaurants(
            page: $request->page(),
            perPage: $request->perPage(),
            kind: $request->restaurantKind(),
            search: $request->filled('q') ? $request->string('q')->toString() : null,
            tag: $request->filled('tag') ? $request->string('tag')->toString() : null,
        );

        return ApiResponse::success(
            data: RestaurantResource::collection($paginator->getCollection())->resolve($request),
            message: 'Restaurants loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }

    public function show(Request $request, string $slug, RestaurantQueryService $restaurants): JsonResponse
    {
        $restaurant = $restaurants->findApprovedBySlug($slug);

        if ($restaurant === null) {
            return ApiResponse::error(message: 'Restaurant not found', status: 404);
        }

        return ApiResponse::success(
            data: (new RestaurantDetailResource($restaurant))->resolve($request),
            message: 'Restaurant loaded',
        );
    }
}
