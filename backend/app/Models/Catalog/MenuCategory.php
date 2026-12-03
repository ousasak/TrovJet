<?php

namespace App\Models\Catalog;

use App\Models\Kds\KitchenStation;
use Database\Factories\Catalog\MenuCategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuCategory extends Model
{
    /** @use HasFactory<MenuCategoryFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'kitchen_station_id',
        'name',
        'image_url',
        'active',
        'position',
    ];

    protected static function newFactory(): MenuCategoryFactory
    {
        return MenuCategoryFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function kitchenStation(): BelongsTo
    {
        return $this->belongsTo(KitchenStation::class);
    }

    public function foods(): HasMany
    {
        return $this->hasMany(Food::class)->orderBy('position');
    }

    /**
     * @param  Builder<MenuCategory>  $query
     * @return Builder<MenuCategory>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
