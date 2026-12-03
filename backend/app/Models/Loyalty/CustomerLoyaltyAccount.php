<?php

namespace App\Models\Loyalty;

use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerLoyaltyAccount extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'user_id',
        'loyalty_tier_id',
        'points_balance',
        'lifetime_points_earned',
        'lifetime_points_redeemed',
        'lifetime_points_expired',
        'lifetime_qualifying_spent',
        'qualifying_orders_count',
        'tier_evaluated_at',
        'last_activity_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'points_balance' => 'integer',
            'lifetime_points_earned' => 'integer',
            'lifetime_points_redeemed' => 'integer',
            'lifetime_points_expired' => 'integer',
            'lifetime_qualifying_spent' => 'float',
            'qualifying_orders_count' => 'integer',
            'tier_evaluated_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(LoyaltyTier::class, 'loyalty_tier_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class)->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(LoyaltyRedemption::class)->orderByDesc('reserved_at');
    }
}
