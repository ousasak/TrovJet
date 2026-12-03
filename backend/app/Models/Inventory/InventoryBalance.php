<?php

namespace App\Models\Inventory;

use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryBalance extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'inventory_location_id',
        'ingredient_id',
        'on_hand_qty',
        'reserved_qty',
        'last_transaction_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'on_hand_qty' => 'float',
            'reserved_qty' => 'float',
            'last_transaction_at' => 'datetime',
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

    public function availableQty(): float
    {
        return round((float) $this->on_hand_qty - (float) $this->reserved_qty, 6);
    }
}
