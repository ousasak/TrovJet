<?php

namespace App\Models\Loyalty;

use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoyaltyTier extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'code',
        'name',
        'name_km',
        'min_lifetime_spent',
        'min_lifetime_points',
        'points_multiplier',
        'discount_percent',
        'free_delivery',
        'priority',
        'badge_color',
        'benefits_summary',
        'benefits_summary_km',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_lifetime_spent' => 'float',
            'min_lifetime_points' => 'integer',
            'points_multiplier' => 'float',
            'discount_percent' => 'float',
            'free_delivery' => 'boolean',
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(CustomerLoyaltyAccount::class);
    }
}
