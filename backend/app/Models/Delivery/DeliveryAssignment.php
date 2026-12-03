<?php

namespace App\Models\Delivery;

use App\Enums\Delivery\DeliveryAssignmentStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryAssignment extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'delivery_id',
        'restaurant_id',
        'driver_profile_id',
        'driver_user_id',
        'assigned_by_user_id',
        'assignment_mode',
        'status',
        'assigned_at',
        'responded_at',
        'completed_at',
        'rejection_reason',
        'reassigned_reason',
        'is_current',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeliveryAssignmentStatus::class,
            'assigned_at' => 'datetime',
            'responded_at' => 'datetime',
            'completed_at' => 'datetime',
            'is_current' => 'boolean',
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

    public function driverProfile(): BelongsTo
    {
        return $this->belongsTo(DriverProfile::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_user_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }
}
