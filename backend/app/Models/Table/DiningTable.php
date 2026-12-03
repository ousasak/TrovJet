<?php

namespace App\Models\Table;

use App\Enums\Table\TableShape;
use App\Enums\Table\TableStatus;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiningTable extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'floor_id',
        'table_number',
        'display_label',
        'capacity',
        'shape',
        'status',
        'position_x',
        'position_y',
        'width',
        'height',
        'rotation',
        'is_active',
        'notes',
        'current_session_id',
        'qr_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'shape' => TableShape::class,
            'status' => TableStatus::class,
            'position_x' => 'integer',
            'position_y' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'rotation' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function floor(): BelongsTo
    {
        return $this->belongsTo(RestaurantFloor::class, 'floor_id');
    }

    public function currentSession(): BelongsTo
    {
        return $this->belongsTo(DiningSession::class, 'current_session_id');
    }

    public function sessionTables(): HasMany
    {
        return $this->hasMany(DiningSessionTable::class, 'dining_table_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(TableReservation::class, 'dining_table_id')->orderBy('starts_at');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(TableStatusHistory::class, 'dining_table_id')->latest('occurred_at')->latest('id');
    }
}
