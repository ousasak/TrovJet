<?php

namespace App\Models\Catalog;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodOptionChoice extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'food_option_group_id',
        'key',
        'name',
        'price_delta',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_delta' => 'float',
            'position' => 'integer',
        ];
    }

    public function optionGroup(): BelongsTo
    {
        return $this->belongsTo(FoodOptionGroup::class, 'food_option_group_id');
    }
}
