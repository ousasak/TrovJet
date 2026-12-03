<?php

namespace App\Models\Inventory;

use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IngredientCostHistory extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'ingredient_id',
        'previous_average_cost',
        'new_average_cost',
        'unit_cost_source',
        'quantity_delta',
        'stock_after',
        'source_type',
        'source_id',
        'notes',
        'created_by_user_id',
        'recorded_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'previous_average_cost' => 'float',
            'new_average_cost' => 'float',
            'unit_cost_source' => 'float',
            'quantity_delta' => 'float',
            'stock_after' => 'float',
            'recorded_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
