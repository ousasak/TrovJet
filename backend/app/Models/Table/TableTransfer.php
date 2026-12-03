<?php

namespace App\Models\Table;

use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TableTransfer extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'dining_session_id',
        'from_table_id',
        'to_table_id',
        'transferred_by_user_id',
        'from_waiter_user_id',
        'to_waiter_user_id',
        'reason',
        'transferred_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transferred_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(DiningSession::class, 'dining_session_id');
    }

    public function fromTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'from_table_id');
    }

    public function toTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'to_table_id');
    }

    public function transferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by_user_id');
    }

    public function fromWaiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_waiter_user_id');
    }

    public function toWaiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_waiter_user_id');
    }
}
