<?php

namespace App\Models\Kds;

use App\Enums\Kds\KitchenItemStatus;
use App\Models\Auth\User;
use App\Models\Order\OrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KitchenTicketItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'kitchen_ticket_id',
        'order_item_id',
        'kitchen_station_id',
        'food_name',
        'quantity',
        'selections',
        'addons',
        'note',
        'status',
        'expected_prep_minutes',
        'accepted_at',
        'started_at',
        'ready_at',
        'served_at',
        'cancelled_at',
        'cancellation_reason',
        'assigned_to_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => KitchenItemStatus::class,
            'quantity' => 'integer',
            'expected_prep_minutes' => 'integer',
            'selections' => 'array',
            'addons' => 'array',
            'accepted_at' => 'datetime',
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
            'served_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(KitchenTicket::class, 'kitchen_ticket_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(KitchenStation::class, 'kitchen_station_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }
}
