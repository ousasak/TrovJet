<?php

namespace App\Models\Inventory;

use App\Enums\Inventory\StockTransferStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'transfer_number',
        'from_restaurant_id',
        'to_restaurant_id',
        'from_location_id',
        'to_location_id',
        'status',
        'notes',
        'discrepancy_notes',
        'created_by_user_id',
        'submitted_by_user_id',
        'submitted_at',
        'approved_by_user_id',
        'approved_at',
        'dispatched_by_user_id',
        'dispatched_at',
        'received_by_user_id',
        'received_at',
        'cancelled_by_user_id',
        'cancelled_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StockTransferStatus::class,
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function fromRestaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class, 'from_restaurant_id');
    }

    public function toRestaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class, 'to_restaurant_id');
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'to_location_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class, 'stock_transfer_id')->orderBy('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function dispatchedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by_user_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_user_id');
    }
}
