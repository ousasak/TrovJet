<?php

namespace App\Models\Order;

use App\Models\Catalog\Food;
use App\Models\Inventory\InventoryReservation;
use App\Models\Inventory\OrderItemCostSnapshot;
use App\Models\Kds\KitchenTicketItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrderItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'food_id',
        'food_slug',
        'food_name',
        'emoji',
        'image_url',
        'unit_price',
        'quantity',
        'line_total',
        'selections',
        'addons',
        'note',
        'is_cancelled',
        'cancelled_at',
        'cancellation_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price' => 'float',
            'quantity' => 'integer',
            'line_total' => 'float',
            'selections' => 'array',
            'addons' => 'array',
            'is_cancelled' => 'boolean',
            'cancelled_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }

    public function kitchenTicketItem(): HasOne
    {
        return $this->hasOne(KitchenTicketItem::class);
    }

    public function inventoryReservations(): HasMany
    {
        return $this->hasMany(InventoryReservation::class, 'order_item_id');
    }

    public function costSnapshot(): HasOne
    {
        return $this->hasOne(OrderItemCostSnapshot::class, 'order_item_id');
    }
}
