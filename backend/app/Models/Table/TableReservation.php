<?php

namespace App\Models\Table;

use App\Enums\Table\ReservationSource;
use App\Enums\Table\ReservationStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TableReservation extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'reservation_number',
        'restaurant_id',
        'dining_table_id',
        'dining_session_id',
        'customer_user_id',
        'customer_name',
        'customer_phone',
        'guest_count',
        'reservation_date',
        'start_time',
        'duration_minutes',
        'starts_at',
        'ends_at',
        'status',
        'source',
        'special_requests',
        'notes',
        'table_ids',
        'created_by_user_id',
        'confirmed_at',
        'checked_in_at',
        'seated_at',
        'cancelled_at',
        'cancellation_reason',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'guest_count' => 'integer',
            'duration_minutes' => 'integer',
            'reservation_date' => 'date:Y-m-d',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => ReservationStatus::class,
            'source' => ReservationSource::class,
            'table_ids' => 'array',
            'confirmed_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'seated_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reservation_number';
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        if ($field !== null) {
            return $this->where($field, $value)->first();
        }

        return $this->where('reservation_number', $value)
            ->when(ctype_digit((string) $value), fn ($q) => $q->orWhere('id', (int) $value))
            ->first();
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(DiningSession::class, 'dining_session_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
