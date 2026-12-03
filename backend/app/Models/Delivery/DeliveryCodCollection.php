<?php

namespace App\Models\Delivery;

use App\Enums\Delivery\DeliveryCodStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Order\CashShift;
use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryCodCollection extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'delivery_id',
        'restaurant_id',
        'order_id',
        'driver_user_id',
        'order_payment_id',
        'cash_shift_id',
        'expected_amount',
        'collected_amount',
        'discrepancy_amount',
        'status',
        'collected_at',
        'settled_at',
        'settled_by_user_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expected_amount' => 'float',
            'collected_amount' => 'float',
            'discrepancy_amount' => 'float',
            'status' => DeliveryCodStatus::class,
            'collected_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_user_id');
    }

    public function orderPayment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class);
    }

    public function cashShift(): BelongsTo
    {
        return $this->belongsTo(CashShift::class);
    }

    public function settledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by_user_id');
    }
}
