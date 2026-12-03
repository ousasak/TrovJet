<?php

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransferItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'stock_transfer_id',
        'from_ingredient_id',
        'to_ingredient_id',
        'unit_id',
        'requested_qty',
        'dispatched_qty',
        'received_qty',
        'unit_cost_snapshot',
        'discrepancy_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requested_qty' => 'float',
            'dispatched_qty' => 'float',
            'received_qty' => 'float',
            'unit_cost_snapshot' => 'float',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    public function fromIngredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class, 'from_ingredient_id');
    }

    public function toIngredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class, 'to_ingredient_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(MeasurementUnit::class, 'unit_id');
    }
}
