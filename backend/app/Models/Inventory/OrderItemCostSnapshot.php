<?php

namespace App\Models\Inventory;

use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItemCostSnapshot extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'order_id',
        'order_item_id',
        'food_id',
        'recipe_id',
        'recipe_version',
        'quantity',
        'unit_selling_price',
        'line_net_sales',
        'theoretical_unit_cost',
        'theoretical_total_cost',
        'actual_total_cost',
        'cost_complete',
        'missing_cost_ingredients',
        'ingredient_breakdown',
        'consumption_status',
        'consumed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recipe_version' => 'integer',
            'quantity' => 'integer',
            'unit_selling_price' => 'float',
            'line_net_sales' => 'float',
            'theoretical_unit_cost' => 'float',
            'theoretical_total_cost' => 'float',
            'actual_total_cost' => 'float',
            'cost_complete' => 'boolean',
            'missing_cost_ingredients' => 'array',
            'ingredient_breakdown' => 'array',
            'consumed_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }
}
