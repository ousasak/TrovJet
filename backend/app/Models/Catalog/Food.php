<?php

namespace App\Models\Catalog;

use App\Models\Inventory\FoodComboItem;
use App\Models\Inventory\Recipe;
use App\Models\Inventory\RecipeModifier;
use App\Models\Kds\KitchenStation;
use Database\Factories\Catalog\FoodFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Food extends Model
{
    /** @use HasFactory<FoodFactory> */
    use HasFactory;

    protected $table = 'foods';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'menu_category_id',
        'kitchen_station_id',
        'slug',
        'sku',
        'name',
        'description',
        'price',
        'discount_price',
        'emoji',
        'image_url',
        'popular',
        'available',
        'is_combo',
        'combo_description',
        'combo_start_at',
        'combo_end_at',
        'combo_active_days',
        'combo_start_time',
        'combo_end_time',
        'prep_minutes',
        'position',
    ];

    protected static function newFactory(): FoodFactory
    {
        return FoodFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'float',
            'discount_price' => 'float',
            'popular' => 'boolean',
            'available' => 'boolean',
            'is_combo' => 'boolean',
            'combo_start_at' => 'datetime',
            'combo_end_at' => 'datetime',
            'combo_active_days' => 'array',
            'prep_minutes' => 'integer',
            'position' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function menuCategory(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class);
    }

    public function kitchenStation(): BelongsTo
    {
        return $this->belongsTo(KitchenStation::class);
    }

    public function optionGroups(): HasMany
    {
        return $this->hasMany(FoodOptionGroup::class)->orderBy('position');
    }

    public function addons(): HasMany
    {
        return $this->hasMany(FoodAddon::class)->orderBy('position');
    }

    public function recipes(): HasMany
    {
        return $this->hasMany(Recipe::class);
    }

    public function recipeModifiers(): HasMany
    {
        return $this->hasMany(RecipeModifier::class);
    }

    public function comboItems(): HasMany
    {
        return $this->hasMany(FoodComboItem::class, 'combo_food_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @param  Builder<Food>  $query
     * @return Builder<Food>
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('available', true);
    }
}
