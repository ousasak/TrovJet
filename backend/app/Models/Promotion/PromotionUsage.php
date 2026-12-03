<?php

namespace App\Models\Promotion;

use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionUsage extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'promotion_id',
        'restaurant_id',
        'order_id',
        'user_id',
        'discount_amount_usd',
        'free_delivery_saved_usd',
        'status',
        'used_at',
        'reversed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_amount_usd' => 'float',
            'free_delivery_saved_usd' => 'float',
            'used_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
