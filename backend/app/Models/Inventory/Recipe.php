<?php

namespace App\Models\Inventory;

use App\Enums\Inventory\RecipeStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Food;
use App\Models\Catalog\FoodOptionChoice;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recipe extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'food_id',
        'food_option_choice_id',
        'name',
        'version',
        'serving_size',
        'yield_quantity',
        'yield_unit',
        'instructions',
        'notes',
        'status',
        'cached_total_cost',
        'cached_unit_cost',
        'cost_complete',
        'cost_calculated_at',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'serving_size' => 'float',
            'yield_quantity' => 'float',
            'status' => RecipeStatus::class,
            'cached_total_cost' => 'float',
            'cached_unit_cost' => 'float',
            'cost_complete' => 'boolean',
            'cost_calculated_at' => 'datetime',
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

    public function items(): HasMany
    {
        return $this->hasMany(RecipeItem::class, 'recipe_id')->orderBy('sort_order')->orderBy('id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(RecipeVersion::class, 'recipe_id')->orderByDesc('version');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
