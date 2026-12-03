<?php

namespace App\Models\Inventory;

use App\Enums\Inventory\ApprovalStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryAdjustment extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'adjustment_number',
        'restaurant_id',
        'inventory_location_id',
        'ingredient_id',
        'unit_id',
        'adjustment_type',
        'reason',
        'notes',
        'attachment_url',
        'before_qty',
        'adjusted_qty',
        'base_adjusted_qty',
        'after_qty',
        'unit_cost',
        'total_cost',
        'status',
        'created_by_user_id',
        'approved_by_user_id',
        'approved_at',
        'rejected_by_user_id',
        'rejected_at',
        'rejection_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'before_qty' => 'float',
            'adjusted_qty' => 'float',
            'base_adjusted_qty' => 'float',
            'after_qty' => 'float',
            'unit_cost' => 'float',
            'total_cost' => 'float',
            'status' => ApprovalStatus::class,
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'inventory_location_id');
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(MeasurementUnit::class, 'unit_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by_user_id');
    }
}
