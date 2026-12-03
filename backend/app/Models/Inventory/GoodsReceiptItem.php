<?php

namespace App\Models\Inventory;

use App\Enums\Inventory\DiscrepancyType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceiptItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'goods_receipt_id',
        'purchase_order_item_id',
        'ingredient_id',
        'purchase_unit_id',
        'received_qty',
        'rejected_qty',
        'damaged_qty',
        'conversion_factor',
        'base_received_qty',
        'actual_unit_cost',
        'base_unit_cost',
        'total_cost',
        'batch_number',
        'expiry_date',
        'discrepancy_type',
        'discrepancy_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_qty' => 'float',
            'rejected_qty' => 'float',
            'damaged_qty' => 'float',
            'conversion_factor' => 'float',
            'base_received_qty' => 'float',
            'actual_unit_cost' => 'float',
            'base_unit_cost' => 'float',
            'total_cost' => 'float',
            'expiry_date' => 'date',
            'discrepancy_type' => DiscrepancyType::class,
        ];
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(MeasurementUnit::class, 'purchase_unit_id');
    }
}
