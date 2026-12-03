<?php

namespace App\Models\Delivery;

use App\Enums\Delivery\DriverAvailabilityStatus;
use App\Enums\Delivery\DriverVehicleType;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DriverProfile extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'restaurant_id',
        'vehicle_type',
        'vehicle_plate',
        'license_number',
        'availability_status',
        'is_active',
        'max_concurrent_deliveries',
        'current_latitude',
        'current_longitude',
        'last_location_at',
        'emergency_contact',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'vehicle_type' => DriverVehicleType::class,
            'availability_status' => DriverAvailabilityStatus::class,
            'is_active' => 'boolean',
            'max_concurrent_deliveries' => 'integer',
            'current_latitude' => 'float',
            'current_longitude' => 'float',
            'last_location_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DeliveryAssignment::class);
    }
}
