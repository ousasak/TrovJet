<?php

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCountItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'stock_count_id',
        'ingredient_id',
        'unit_id',
        'system_qty',
        'counted_qty',
        'variance_qty',
        'unit_cost_snapshot',
        'variance_cost',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'system_qty' => 'float',
            'counted_qty' => 'float',
            'variance_qty' => 'float',
            'unit_cost_snapshot' => 'float',
            'variance_cost' => 'float',
        ];
    }

    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(MeasurementUnit::class, 'unit_id');
    }
}
