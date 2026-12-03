<?php

namespace App\Models\Loyalty;

use App\Enums\Loyalty\LoyaltyRedemptionStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyRedemption extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'user_id',
        'customer_loyalty_account_id',
        'loyalty_reward_id',
        'order_id',
        'redemption_code',
        'points_spent',
        'discount_amount_usd',
        'status',
        'reserved_at',
        'applied_at',
        'expires_at',
        'cancelled_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'points_spent' => 'integer',
            'discount_amount_usd' => 'float',
            'status' => LoyaltyRedemptionStatus::class,
            'reserved_at' => 'datetime',
            'applied_at' => 'datetime',
            'expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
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

    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerLoyaltyAccount::class, 'customer_loyalty_account_id');
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(LoyaltyReward::class, 'loyalty_reward_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
