<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\StaffPermission;
use App\Enums\Promotion\PromotionDiscountUnit;
use App\Enums\Promotion\PromotionTargetScope;
use App\Enums\Promotion\PromotionType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Promotion\PromotionResource;
use App\Models\Auth\User;
use App\Models\Promotion\Promotion;
use App\Services\Auth\StaffPermissionService;
use App\Services\Promotion\PromotionPricingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PromotionController extends Controller
{
    public function index(Request $request, PromotionPricingService $promos): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $list = $promos->listForAdmin($actor, $request->only(['restaurant_slug', 'type', 'is_happy_hour', 'is_active']));

        return ApiResponse::success(
            data: PromotionResource::collection($list)->resolve($request),
            message: 'Promotions loaded',
        );
    }

    public function store(Request $request, PromotionPricingService $promos): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:60'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'name_km' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'description_km' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', 'string', Rule::enum(PromotionType::class)],
            'target_scope' => ['nullable', 'string', Rule::enum(PromotionTargetScope::class)],
            'discount_unit' => ['nullable', 'string', Rule::enum(PromotionDiscountUnit::class)],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'max_discount_usd' => ['nullable', 'numeric', 'min:0'],
            'minimum_order_amount' => ['nullable', 'numeric', 'min:0'],
            'buy_quantity' => ['nullable', 'integer', 'min:1'],
            'get_quantity' => ['nullable', 'integer', 'min:1'],
            'get_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'applicable_food_ids' => ['nullable', 'array'],
            'applicable_category_ids' => ['nullable', 'array'],
            'reward_food_ids' => ['nullable', 'array'],
            'applicable_channels' => ['nullable', 'array'],
            'applicable_fulfilments' => ['nullable', 'array'],
            'min_loyalty_tier_id' => ['nullable', 'integer', 'min:1'],
            'requires_loyalty_member' => ['nullable', 'boolean'],
            'new_customer_only' => ['nullable', 'boolean'],
            'is_happy_hour' => ['nullable', 'boolean'],
            'active_weekdays' => ['nullable', 'array'],
            'happy_hour_start_time' => ['nullable', 'string', 'max:10'],
            'happy_hour_end_time' => ['nullable', 'string', 'max:10'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:999'],
            'is_stackable' => ['nullable', 'boolean'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_customer' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
            'show_banner' => ['nullable', 'boolean'],
            'banner_image_url' => ['nullable', 'string', 'max:255'],
        ]);

        $promo = $promos->create($actor, $validated);

        return ApiResponse::success(
            data: (new PromotionResource($promo))->resolve($request),
            message: 'Promotion created',
            status: 201,
        );
    }

    public function update(Request $request, Promotion $promotion, PromotionPricingService $promos): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:60'],
            'name' => ['sometimes', 'string', 'min:2', 'max:150'],
            'name_km' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'description_km' => ['nullable', 'string', 'max:1000'],
            'type' => ['sometimes', 'string', Rule::enum(PromotionType::class)],
            'target_scope' => ['nullable', 'string', Rule::enum(PromotionTargetScope::class)],
            'discount_unit' => ['nullable', 'string', Rule::enum(PromotionDiscountUnit::class)],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'max_discount_usd' => ['nullable', 'numeric', 'min:0'],
            'minimum_order_amount' => ['nullable', 'numeric', 'min:0'],
            'buy_quantity' => ['nullable', 'integer', 'min:1'],
            'get_quantity' => ['nullable', 'integer', 'min:1'],
            'get_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'applicable_food_ids' => ['nullable', 'array'],
            'applicable_category_ids' => ['nullable', 'array'],
            'reward_food_ids' => ['nullable', 'array'],
            'applicable_channels' => ['nullable', 'array'],
            'applicable_fulfilments' => ['nullable', 'array'],
            'min_loyalty_tier_id' => ['nullable', 'integer', 'min:1'],
            'requires_loyalty_member' => ['nullable', 'boolean'],
            'new_customer_only' => ['nullable', 'boolean'],
            'is_happy_hour' => ['nullable', 'boolean'],
            'active_weekdays' => ['nullable', 'array'],
            'happy_hour_start_time' => ['nullable', 'string', 'max:10'],
            'happy_hour_end_time' => ['nullable', 'string', 'max:10'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:999'],
            'is_stackable' => ['nullable', 'boolean'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_customer' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
            'show_banner' => ['nullable', 'boolean'],
            'banner_image_url' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $promos->update($actor, $promotion, $validated);

        return ApiResponse::success(
            data: (new PromotionResource($updated))->resolve($request),
            message: 'Promotion updated',
        );
    }

    public function destroy(Request $request, Promotion $promotion, StaffPermissionService $permissions): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $promotion->loadMissing('restaurant');
        $permissions->authorize($actor, $promotion->restaurant, StaffPermission::PromotionsManage);

        if ($promotion->usages()->exists()) {
            $promotion->update(['is_active' => false]);

            return ApiResponse::success(
                data: ['deleted' => false, 'deactivated' => true, 'promotion' => (new PromotionResource($promotion->refresh()))->resolve($request)],
                message: 'Promotion deactivated because historical orders reference it',
            );
        }

        $promotion->delete();

        return ApiResponse::success(
            data: ['deleted' => true, 'deactivated' => false],
            message: 'Promotion deleted',
        );
    }
}
