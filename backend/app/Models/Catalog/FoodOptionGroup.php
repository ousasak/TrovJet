<?php

namespace App\Models\Catalog;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FoodOptionGroup extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'food_id',
        'key',
        'name',
        'required',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }

    public function choices(): HasMany
    {
        return $this->hasMany(FoodOptionChoice::class)->orderBy('position');
    }
}
