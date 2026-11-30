<?php

namespace App\Models\Catalog;

use App\Enums\Catalog\CategoryKind;
use Database\Factories\Catalog\CategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'name',
        'name_km',
        'emoji',
        'kind',
        'position',
    ];

    protected static function newFactory(): CategoryFactory
    {
        return CategoryFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => CategoryKind::class,
            'position' => 'integer',
        ];
    }

    public function restaurants(): BelongsToMany
    {
        return $this->belongsToMany(Restaurant::class, 'restaurant_categories')
            ->withTimestamps();
    }

    /**
     * @param  Builder<Category>  $query
     * @return Builder<Category>
     */
    public function scopeCuisines(Builder $query): Builder
    {
        return $query->where('kind', CategoryKind::Cuisine->value)->orderBy('position');
    }

    /**
     * @param  Builder<Category>  $query
     * @return Builder<Category>
     */
    public function scopeShopTypes(Builder $query): Builder
    {
        return $query->where('kind', CategoryKind::ShopType->value)->orderBy('position');
    }
}
