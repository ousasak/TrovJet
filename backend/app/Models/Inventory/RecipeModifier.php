<?php

namespace App\Models\Inventory;

use App\Enums\Inventory\ModifierAdjustmentType;
use App\Models\Catalog\Food;
use App\Models\Catalog\FoodAddon;
use App\Models\Catalog\FoodOptionChoice;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecipeModifier extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'food_id',
        'food_option_choice_id',
        'food_addon_id',
        'ingredient_id',
        'unit_id',
        'adjustment_type',
        'quantity',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'adjustment_type' => ModifierAdjustmentType::class,
            'quantity' => 'float',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }

    public function optionChoice(): BelongsTo
    {
        return $this->belongsTo(FoodOptionChoice::class, 'food_option_choice_id');
    }

    public function addon(): BelongsTo
    {
        return $this->belongsTo(FoodAddon::class, 'food_addon_id');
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
