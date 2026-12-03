<?php

namespace App\Models\Delivery;

use App\Enums\Delivery\DeliveryFeeType;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryZone extends Model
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
        'provinces',
        'cities',
        'districts',
        'communes',
        'center_latitude',
        'center_longitude',
        'max_radius_km',
        'fee_type',
        'delivery_fee',
        'free_delivery_threshold',
        'minimum_order_amount',
        'distance_fee_per_km',
        'base_distance_km',
        'estimated_minutes',
        'priority',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provinces' => 'array',
            'cities' => 'array',
            'districts' => 'array',
            'communes' => 'array',
            'center_latitude' => 'float',
            'center_longitude' => 'float',
            'max_radius_km' => 'float',
            'fee_type' => DeliveryFeeType::class,
            'delivery_fee' => 'float',
            'free_delivery_threshold' => 'float',
            'minimum_order_amount' => 'float',
            'distance_fee_per_km' => 'float',
            'base_distance_km' => 'float',
            'estimated_minutes' => 'integer',
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }
}
