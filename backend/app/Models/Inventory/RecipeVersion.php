<?php

namespace App\Models\Inventory;

use App\Models\Auth\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecipeVersion extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'recipe_id',
        'version',
        'serving_size',
        'yield_quantity',
        'items_snapshot',
        'total_cost_snapshot',
        'cost_per_serving_snapshot',
        'change_note',
        'created_by_user_id',
        'effective_from',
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
            'items_snapshot' => 'array',
            'total_cost_snapshot' => 'float',
            'cost_per_serving_snapshot' => 'float',
            'effective_from' => 'datetime',
        ];
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
