<?php

namespace App\Models\Table;

use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TableMerge extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'primary_session_id',
        'primary_table_id',
        'secondary_table_ids',
        'absorbed_session_ids',
        'merged_by_user_id',
        'reason',
        'details',
        'merged_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secondary_table_ids' => 'array',
            'absorbed_session_ids' => 'array',
            'details' => 'array',
            'merged_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function primarySession(): BelongsTo
    {
        return $this->belongsTo(DiningSession::class, 'primary_session_id');
    }

    public function primaryTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'primary_table_id');
    }

    public function mergedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merged_by_user_id');
    }
}
