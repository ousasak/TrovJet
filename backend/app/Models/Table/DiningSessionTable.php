<?php

namespace App\Models\Table;

use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiningSessionTable extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'dining_session_id',
        'dining_table_id',
        'restaurant_id',
        'is_primary',
        'status',
        'attached_at',
        'detached_at',
        'attached_by_user_id',
        'detached_by_user_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'attached_at' => 'datetime',
            'detached_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(DiningSession::class, 'dining_session_id');
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function attachedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attached_by_user_id');
    }

    public function detachedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'detached_by_user_id');
    }
}
