<?php

namespace App\Models\Promotion;

use App\Enums\Promotion\PromotionDiscountUnit;
use App\Enums\Promotion\PromotionTargetScope;
use App\Enums\Promotion\PromotionType;
use App\Models\Catalog\Restaurant;
use App\Models\Loyalty\LoyaltyTier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Promotion extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'code',
        'name',
        'name_km',
        'description',
        'description_km',
        'type',
        'target_scope',
        'discount_unit',
        'discount_value',
        'max_discount_usd',
        'minimum_order_amount',
        'buy_quantity',
        'get_quantity',
        'get_discount_percent',
        'applicable_food_ids',
        'applicable_category_ids',
        'reward_food_ids',
        'applicable_channels',
        'applicable_fulfilments',
        'min_loyalty_tier_id',
        'requires_loyalty_member',
        'new_customer_only',
        'is_happy_hour',
        'active_weekdays',
        'happy_hour_start_time',
        'happy_hour_end_time',
        'starts_at',
        'ends_at',
        'priority',
        'is_stackable',
        'usage_limit',
        'usage_limit_per_customer',
        'usage_count',
        'is_active',
        'show_banner',
        'banner_image_url',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PromotionType::class,
            'target_scope' => PromotionTargetScope::class,
            'discount_unit' => PromotionDiscountUnit::class,
            'discount_value' => 'float',
            'max_discount_usd' => 'float',
            'minimum_order_amount' => 'float',
            'buy_quantity' => 'integer',
            'get_quantity' => 'integer',
            'get_discount_percent' => 'float',
            'applicable_food_ids' => 'array',
            'applicable_category_ids' => 'array',
            'reward_food_ids' => 'array',
            'applicable_channels' => 'array',
            'applicable_fulfilments' => 'array',
            'requires_loyalty_member' => 'boolean',
            'new_customer_only' => 'boolean',
            'is_happy_hour' => 'boolean',
            'active_weekdays' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'priority' => 'integer',
            'is_stackable' => 'boolean',
            'usage_limit' => 'integer',
            'usage_limit_per_customer' => 'integer',
            'usage_count' => 'integer',
            'is_active' => 'boolean',
            'show_banner' => 'boolean',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function minTier(): BelongsTo
    {
        return $this->belongsTo(LoyaltyTier::class, 'min_loyalty_tier_id');
    }

    public function usages(): HasMany
    {
        return $this->hasMany(PromotionUsage::class);
    }
}
