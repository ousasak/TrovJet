<?php

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'purchase_order_id',
        'ingredient_id',
        'purchase_unit_id',
        'ordered_qty',
        'received_qty',
        'rejected_qty',
        'unit_cost',
        'line_total',
        'conversion_factor_snapshot',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ordered_qty' => 'float',
            'received_qty' => 'float',
            'rejected_qty' => 'float',
            'unit_cost' => 'float',
            'line_total' => 'float',
            'conversion_factor_snapshot' => 'float',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(MeasurementUnit::class, 'purchase_unit_id');
    }

    public function remainingQty(): float
    {
        return max(round((float) $this->ordered_qty - (float) $this->received_qty, 6), 0.0);
    }
}
