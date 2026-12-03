<?php

namespace App\Models\Inventory;

use App\Models\Catalog\Food;
use App\Models\Catalog\FoodOptionChoice;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodComboItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'combo_food_id',
        'component_food_id',
        'component_option_choice_id',
        'quantity',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'sort_order' => 'integer',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function comboFood(): BelongsTo
    {
        return $this->belongsTo(Food::class, 'combo_food_id');
    }

    public function componentFood(): BelongsTo
    {
        return $this->belongsTo(Food::class, 'component_food_id');
    }

    public function componentOptionChoice(): BelongsTo
    {
        return $this->belongsTo(FoodOptionChoice::class, 'component_option_choice_id');
    }
}
