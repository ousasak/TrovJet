<?php

namespace App\Models\Loyalty;

use App\Enums\Loyalty\LoyaltyTransactionType;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyTransaction extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'user_id',
        'customer_loyalty_account_id',
        'order_id',
        'loyalty_redemption_id',
        'actor_user_id',
        'type',
        'points',
        'balance_after',
        'remaining_unexpired_points',
        'expires_at',
        'expired_at',
        'idempotency_key',
        'description',
        'metadata',
        'occurred_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LoyaltyTransactionType::class,
            'points' => 'integer',
            'balance_after' => 'integer',
            'remaining_unexpired_points' => 'integer',
            'expires_at' => 'datetime',
            'expired_at' => 'datetime',
            'metadata' => 'array',
            'occurred_at' => 'datetime',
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

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function redemption(): BelongsTo
    {
        return $this->belongsTo(LoyaltyRedemption::class, 'loyalty_redemption_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
