<?php

namespace App\Http\Resources\Promotion;

use App\Enums\Promotion\PromotionDiscountUnit;
use App\Enums\Promotion\PromotionTargetScope;
use App\Enums\Promotion\PromotionType;
use App\Models\Promotion\Promotion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Promotion
 */
class PromotionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'restaurantId' => $this->restaurant_id,
            'restaurantSlug' => $this->whenLoaded('restaurant', fn () => $this->restaurant?->slug),
            'restaurantName' => $this->whenLoaded('restaurant', fn () => $this->restaurant?->name),
            'code' => $this->code,
            'name' => $this->name,
            'nameKm' => $this->name_km,
            'description' => $this->description,
            'descriptionKm' => $this->description_km,
            'type' => $this->type instanceof PromotionType ? $this->type->value : (string) $this->type,
            'targetScope' => $this->target_scope instanceof PromotionTargetScope ? $this->target_scope->value : (string) $this->target_scope,
            'discountUnit' => $this->discount_unit instanceof PromotionDiscountUnit ? $this->discount_unit->value : (string) $this->discount_unit,
            'discountValue' => (float) $this->discount_value,
            'maxDiscountUsd' => $this->max_discount_usd,
            'minimumOrderAmount' => (float) $this->minimum_order_amount,
            'buyQuantity' => $this->buy_quantity,
            'getQuantity' => $this->get_quantity,
            'getDiscountPercent' => (float) $this->get_discount_percent,
            'applicableFoodIds' => $this->applicable_food_ids ?? [],
            'applicableCategoryIds' => $this->applicable_category_ids ?? [],
            'rewardFoodIds' => $this->reward_food_ids ?? [],
            'applicableChannels' => $this->applicable_channels ?? [],
            'applicableFulfilments' => $this->applicable_fulfilments ?? [],
            'minLoyaltyTierId' => $this->min_loyalty_tier_id,
            'minTier' => $this->whenLoaded('minTier', fn () => $this->minTier ? [
                'id' => $this->minTier->id,
                'code' => $this->minTier->code,
                'name' => $this->minTier->name,
                'nameKm' => $this->minTier->name_km,
            ] : null),
            'requiresLoyaltyMember' => (bool) $this->requires_loyalty_member,
            'newCustomerOnly' => (bool) $this->new_customer_only,
            'isHappyHour' => (bool) $this->is_happy_hour,
            'activeWeekdays' => $this->active_weekdays ?? [],
            'happyHourStartTime' => $this->happy_hour_start_time,
            'happyHourEndTime' => $this->happy_hour_end_time,
            'startsAt' => $this->starts_at?->toIso8601String(),
            'endsAt' => $this->ends_at?->toIso8601String(),
            'priority' => (int) $this->priority,
            'isStackable' => (bool) $this->is_stackable,
            'usageLimit' => $this->usage_limit,
            'usageLimitPerCustomer' => $this->usage_limit_per_customer,
            'usageCount' => (int) $this->usage_count,
            'isActive' => (bool) $this->is_active,
            'showBanner' => (bool) $this->show_banner,
            'bannerImageUrl' => $this->banner_image_url,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
