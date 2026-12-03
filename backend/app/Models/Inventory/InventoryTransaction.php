<?php

namespace App\Models\Inventory;

use App\Enums\Inventory\InventoryTransactionType;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryTransaction extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'transaction_number',
        'restaurant_id',
        'inventory_location_id',
        'ingredient_id',
        'inventory_batch_id',
        'transaction_type',
        'quantity',
        'unit_id',
        'input_quantity',
        'input_unit_id',
        'on_hand_delta',
        'reserved_delta',
        'on_hand_after',
        'reserved_after',
        'unit_cost',
        'total_cost',
        'reference_type',
        'reference_id',
        'reference_number',
        'idempotency_key',
        'batch_number',
        'expiry_date',
        'notes',
        'is_override',
        'created_by_user_id',
        'transaction_date',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transaction_type' => InventoryTransactionType::class,
            'quantity' => 'float',
            'input_quantity' => 'float',
            'on_hand_delta' => 'float',
            'reserved_delta' => 'float',
            'on_hand_after' => 'float',
            'reserved_after' => 'float',
            'unit_cost' => 'float',
            'total_cost' => 'float',
            'expiry_date' => 'date',
            'is_override' => 'boolean',
            'transaction_date' => 'datetime',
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

    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(MeasurementUnit::class, 'unit_id');
    }

    public function inputUnit(): BelongsTo
    {
        return $this->belongsTo(MeasurementUnit::class, 'input_unit_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
