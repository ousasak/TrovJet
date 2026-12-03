<?php

namespace App\Http\Resources\Loyalty;

use App\Enums\Loyalty\LoyaltyRewardType;
use App\Models\Loyalty\LoyaltyReward;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LoyaltyReward
 */
class LoyaltyRewardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'restaurantId' => $this->restaurant_id,
            'code' => $this->code,
            'title' => $this->title,
            'titleKm' => $this->title_km,
            'description' => $this->description,
            'descriptionKm' => $this->description_km,
            'rewardType' => $this->reward_type instanceof LoyaltyRewardType ? $this->reward_type->value : (string) $this->reward_type,
            'pointsCost' => (int) $this->points_cost,
            'discountValue' => (float) $this->discount_value,
            'maxDiscountUsd' => $this->max_discount_usd,
            'freeFoodId' => $this->free_food_id,
            'freeFood' => $this->whenLoaded('freeFood', fn () => $this->freeFood ? [
                'id' => $this->freeFood->id,
                'slug' => $this->freeFood->slug,
                'name' => $this->freeFood->name,
                'price' => (float) $this->freeFood->price,
                'imageUrl' => $this->freeFood->image_url,
            ] : null),
            'minimumOrderAmount' => (float) $this->minimum_order_amount,
            'minLoyaltyTierId' => $this->min_loyalty_tier_id,
            'minTier' => $this->whenLoaded('minTier', fn () => $this->minTier ? [
                'id' => $this->minTier->id,
                'code' => $this->minTier->code,
                'name' => $this->minTier->name,
                'nameKm' => $this->minTier->name_km,
                'priority' => (int) $this->minTier->priority,
            ] : null),
            'maxRedemptionsTotal' => $this->max_redemptions_total,
            'maxRedemptionsPerCustomer' => $this->max_redemptions_per_customer,
            'redeemedCount' => (int) $this->redeemed_count,
            'validFrom' => $this->valid_from?->toIso8601String(),
            'validUntil' => $this->valid_until?->toIso8601String(),
            'imageUrl' => $this->image_url,
            'isActive' => (bool) $this->is_active,
        ];
    }
}
