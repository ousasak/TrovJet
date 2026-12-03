<?php

namespace App\Events\Kds;

use App\Models\Kds\KitchenTicket;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class KitchenTicketUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly KitchenTicket $ticket,
        public readonly string $action = 'updated',
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("restaurant.{$this->ticket->restaurant_id}.kds"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'kitchen.ticket.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'ticketId' => $this->ticket->id,
            'ticketNumber' => $this->ticket->ticket_number,
            'orderId' => $this->ticket->order_id,
            'restaurantId' => $this->ticket->restaurant_id,
            'status' => is_object($this->ticket->status) ? $this->ticket->status->value : (string) $this->ticket->status,
            'action' => $this->action,
            'updatedAt' => $this->ticket->updated_at?->toIso8601String(),
        ];
    }
}
