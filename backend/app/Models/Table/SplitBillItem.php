<?php

namespace App\Models\Table;

use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SplitBillItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'split_bill_id',
        'order_id',
        'order_item_id',
        'quantity',
        'unit_price',
        'gross_amount',
        'discount_amount',
        'tax_amount',
        'net_amount',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'float',
            'gross_amount' => 'float',
            'discount_amount' => 'float',
            'tax_amount' => 'float',
            'net_amount' => 'float',
        ];
    }

    public function splitBill(): BelongsTo
    {
        return $this->belongsTo(SplitBill::class, 'split_bill_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
