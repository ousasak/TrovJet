<?php

namespace App\Models\Catalog;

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

    public function optionGroups(): HasMany
    {
        return $this->hasMany(FoodOptionGroup::class)->orderBy('position');
    }

    public function addons(): HasMany
    {
        return $this->hasMany(FoodAddon::class)->orderBy('position');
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
