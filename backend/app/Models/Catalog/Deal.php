<?php

namespace App\Models\Catalog;

use App\Enums\Catalog\DealSection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Deal extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'title',
        'subtitle',
        'restaurant_id',
        'section',
        'tint_from',
        'tint_to',
        'emoji',
        'active',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'section' => DealSection::class,
            'active' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    /**
     * @param  Builder<Deal>  $query
     * @return Builder<Deal>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true)->orderBy('position');
    }
}
