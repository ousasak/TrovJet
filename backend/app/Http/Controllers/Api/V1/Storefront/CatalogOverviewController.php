<?php

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Resources\Catalog\CategoryResource;
use App\Http\Resources\Catalog\DealResource;
use App\Http\Resources\Catalog\MenuCategoryResource;
use App\Http\Resources\Catalog\RestaurantResource;
use App\Services\Catalog\StorefrontOverviewService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogOverviewController extends Controller
{
    public function __invoke(Request $request, StorefrontOverviewService $overview): JsonResponse
    {
        $data = $overview->bootstrap();

        return ApiResponse::success(
            data: [
                'shop' => $data['shop'] !== null ? (new RestaurantResource($data['shop']))->resolve($request) : null,
                'menuCategories' => MenuCategoryResource::collection($data['menuCategories'])->resolve($request),
                'cities' => $data['cities'],
                'cuisines' => CategoryResource::collection($data['cuisines'])->resolve($request),
                'shopTypes' => CategoryResource::collection($data['shopTypes'])->resolve($request),
                'deals' => DealResource::collection($data['deals'])->resolve($request),
                'shopDeals' => DealResource::collection($data['shopDeals'])->resolve($request),
                'exchangeRate' => $data['exchangeRate'],
            ],
            message: 'Storefront catalog overview loaded',
        );
    }
}
