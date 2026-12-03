<?php

namespace App\Models\Loyalty;

use App\Enums\Loyalty\LoyaltyCalculationBasis;
use App\Enums\Loyalty\LoyaltyRoundingMode;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyProgram extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'is_active',
        'name',
        'name_km',
        'points_per_usd',
        'usd_per_point',
        'minimum_order_to_earn',
        'minimum_points_to_redeem',
        'max_redemption_percent_of_order',
        'points_expiry_days',
        'rounding_mode',
        'calculation_basis',
        'earn_on_storefront',
        'earn_on_pos',
        'earn_on_dine_in',
        'allow_partial_redemption',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'points_per_usd' => 'float',
            'usd_per_point' => 'float',
            'minimum_order_to_earn' => 'float',
            'minimum_points_to_redeem' => 'integer',
            'max_redemption_percent_of_order' => 'float',
            'points_expiry_days' => 'integer',
            'rounding_mode' => LoyaltyRoundingMode::class,
            'calculation_basis' => LoyaltyCalculationBasis::class,
            'earn_on_storefront' => 'boolean',
            'earn_on_pos' => 'boolean',
            'earn_on_dine_in' => 'boolean',
            'allow_partial_redemption' => 'boolean',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
