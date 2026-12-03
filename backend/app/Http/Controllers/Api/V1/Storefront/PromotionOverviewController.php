<?php

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Resources\Delivery\DeliveryZoneResource;
use App\Http\Resources\Loyalty\LoyaltyRewardResource;
use App\Http\Resources\Promotion\PromotionResource;
use App\Models\Catalog\Food;
use App\Models\Delivery\DeliveryZone;
use App\Models\Loyalty\LoyaltyReward;
use App\Services\Catalog\CurrentShopService;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Promotion\ComboService;
use App\Services\Promotion\PromotionPricingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PromotionOverviewController extends Controller
{
    public function activePromotions(
        Request $request,
        CurrentShopService $currentShop,
        PromotionPricingService $promos,
        LoyaltyService $loyalty,
    ): JsonResponse {
        $restaurant = $currentShop->resolve($request->query('restaurant_slug'), requireApproved: true);
        $active = $promos->activeStorefrontPromotions($restaurant);
        $program = $loyalty->ensureProgramForRestaurant($restaurant);
        $rewards = LoyaltyReward::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->orderBy('points_cost')
            ->get();

        return ApiResponse::success(
            data: [
                'restaurantSlug' => $restaurant->slug,
                'promotions' => PromotionResource::collection($active)->resolve($request),
                'loyaltyEnabled' => (bool) ($restaurant->loyalty_enabled ?? true) && $program->is_active,
                'pointsPerUsd' => (float) $program->points_per_usd,
                'rewardsPreview' => LoyaltyRewardResource::collection($rewards)->resolve($request),
            ],
            message: 'Active storefront promotions loaded',
        );
    }

    public function activeCombos(
        Request $request,
        CurrentShopService $currentShop,
        ComboService $combos,
    ): JsonResponse {
        $restaurant = $currentShop->resolve($request->query('restaurant_slug'), requireApproved: true);
        $list = $combos->activeStorefrontCombos($restaurant);

        $data = $list->map(static fn (Food $f): array => [
            'id' => $f->id,
            'slug' => $f->slug,
            'name' => $f->name,
            'description' => $f->description,
            'comboDescription' => $f->combo_description,
            'price' => (float) $f->price,
            'discountPrice' => $f->discount_price,
            'effectivePrice' => (float) ($f->discount_price ?? $f->price),
            'emoji' => $f->emoji,
            'imageUrl' => $f->image_url,
            'components' => $f->comboItems->map(static fn ($c): array => [
                'id' => $c->id,
                'componentFoodId' => $c->component_food_id,
                'componentFoodSlug' => $c->componentFood?->slug,
                'componentFoodName' => $c->componentFood?->name,
                'componentFoodPrice' => (float) ($c->componentFood?->price ?? 0),
                'quantity' => (float) $c->quantity,
            ])->values()->all(),
        ])->values()->all();

        return ApiResponse::success(data: $data, message: 'Active combo meals loaded');
    }

    public function deliveryZones(Request $request, CurrentShopService $currentShop): JsonResponse
    {
        $restaurant = $currentShop->resolve($request->query('restaurant_slug'), requireApproved: true);
        $zones = DeliveryZone::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        return ApiResponse::success(
            data: DeliveryZoneResource::collection($zones)->resolve($request),
            message: 'Active delivery zones loaded',
        );
    }
}
