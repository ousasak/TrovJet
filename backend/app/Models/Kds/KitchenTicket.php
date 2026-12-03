<?php

namespace App\Models\Kds;

use App\Enums\Kds\KitchenTicketStatus;
use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KitchenTicket extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'restaurant_id',
        'ticket_number',
        'status',
        'priority',
        'expected_prep_minutes',
        'accepted_at',
        'started_at',
        'ready_at',
        'served_at',
        'cancelled_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => KitchenTicketStatus::class,
            'priority' => 'integer',
            'expected_prep_minutes' => 'integer',
            'accepted_at' => 'datetime',
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
            'served_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(KitchenTicketItem::class)->orderBy('id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(KitchenStatusHistory::class)->orderBy('occurred_at');
    }

    public function isDelayed(): bool
    {
        $status = $this->status instanceof KitchenTicketStatus
            ? $this->status
            : KitchenTicketStatus::from((string) $this->status);

        if (in_array($status, [KitchenTicketStatus::Ready, KitchenTicketStatus::Served, KitchenTicketStatus::Cancelled], true)) {
            return false;
        }

        if ($this->created_at === null) {
            return false;
        }

        $deadline = $this->created_at->copy()->addMinutes(max(1, (int) $this->expected_prep_minutes));

        return now()->gt($deadline);
    }
}
