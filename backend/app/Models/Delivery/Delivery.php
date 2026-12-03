<?php

namespace App\Models\Delivery;

use App\Enums\Delivery\DeliveryStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Delivery extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'order_id',
        'delivery_zone_id',
        'driver_profile_id',
        'driver_user_id',
        'tracking_code',
        'status',
        'delivery_fee',
        'estimated_minutes',
        'estimated_delivery_at',
        'customer_name',
        'customer_phone',
        'delivery_address',
        'delivery_notes',
        'assigned_at',
        'driver_accepted_at',
        'ready_for_pickup_at',
        'picked_up_at',
        'on_the_way_at',
        'delivered_at',
        'failed_at',
        'cancelled_at',
        'failure_reason',
        'customer_rating',
        'created_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'delivery_fee' => 'float',
            'estimated_minutes' => 'integer',
            'estimated_delivery_at' => 'datetime',
            'delivery_address' => 'array',
            'assigned_at' => 'datetime',
            'driver_accepted_at' => 'datetime',
            'ready_for_pickup_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'on_the_way_at' => 'datetime',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'customer_rating' => 'integer',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'delivery_zone_id');
    }

    public function driverProfile(): BelongsTo
    {
        return $this->belongsTo(DriverProfile::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_user_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DeliveryAssignment::class)->orderByDesc('assigned_at');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(DeliveryStatusHistory::class)->orderBy('occurred_at');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(DeliveryDriverLocation::class)->orderByDesc('recorded_at');
    }

    public function proofs(): HasMany
    {
        return $this->hasMany(DeliveryProof::class)->orderByDesc('captured_at');
    }

    public function codCollection(): HasOne
    {
        return $this->hasOne(DeliveryCodCollection::class);
    }
}
