<?php

namespace App\Models\Loyalty;

use App\Enums\Loyalty\LoyaltyRewardType;
use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoyaltyReward extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'code',
        'title',
        'title_km',
        'description',
        'description_km',
        'reward_type',
        'points_cost',
        'discount_value',
        'max_discount_usd',
        'free_food_id',
        'minimum_order_amount',
        'min_loyalty_tier_id',
        'max_redemptions_total',
        'max_redemptions_per_customer',
        'redeemed_count',
        'valid_from',
        'valid_until',
        'image_url',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reward_type' => LoyaltyRewardType::class,
            'points_cost' => 'integer',
            'discount_value' => 'float',
            'max_discount_usd' => 'float',
            'minimum_order_amount' => 'float',
            'max_redemptions_total' => 'integer',
            'max_redemptions_per_customer' => 'integer',
            'redeemed_count' => 'integer',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function freeFood(): BelongsTo
    {
        return $this->belongsTo(Food::class, 'free_food_id');
    }

    public function minTier(): BelongsTo
    {
        return $this->belongsTo(LoyaltyTier::class, 'min_loyalty_tier_id');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(LoyaltyRedemption::class);
    }
}
