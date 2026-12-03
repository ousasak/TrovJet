<?php

namespace App\Models\Inventory;

use App\Enums\Inventory\ApprovalStatus;
use App\Enums\Inventory\WasteCategory;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryWaste extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'waste_number',
        'restaurant_id',
        'inventory_location_id',
        'ingredient_id',
        'unit_id',
        'quantity',
        'base_quantity',
        'unit_cost_snapshot',
        'total_cost',
        'waste_category',
        'reason',
        'notes',
        'attachment_url',
        'batch_number',
        'waste_date',
        'status',
        'rejection_reason',
        'reported_by_user_id',
        'submitted_at',
        'approved_by_user_id',
        'approved_at',
        'rejected_by_user_id',
        'rejected_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'base_quantity' => 'float',
            'unit_cost_snapshot' => 'float',
            'total_cost' => 'float',
            'waste_category' => WasteCategory::class,
            'waste_date' => 'date',
            'status' => ApprovalStatus::class,
            'submitted_at' => 'datetime',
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

    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_user_id');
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
