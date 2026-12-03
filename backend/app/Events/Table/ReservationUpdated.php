<?php

namespace App\Events\Table;

use App\Models\Table\TableReservation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ReservationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly TableReservation $reservation,
        public readonly string $action = 'updated',
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("restaurant.{$this->reservation->restaurant_id}.tables"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'table.reservation.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'reservationId' => $this->reservation->id,
            'reservationNumber' => $this->reservation->reservation_number,
            'restaurantId' => $this->reservation->restaurant_id,
            'diningTableId' => $this->reservation->dining_table_id,
            'status' => is_object($this->reservation->status) ? $this->reservation->status->value : (string) $this->reservation->status,
            'action' => $this->action,
            'updatedAt' => $this->reservation->updated_at?->toIso8601String(),
        ];
    }
}
