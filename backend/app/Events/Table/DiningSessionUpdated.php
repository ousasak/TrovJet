<?php

namespace App\Events\Table;

use App\Models\Table\DiningSession;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DiningSessionUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly DiningSession $session,
        public readonly string $action = 'updated',
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("restaurant.{$this->session->restaurant_id}.tables"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'dining.session.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'sessionId' => $this->session->id,
            'sessionNumber' => $this->session->session_number,
            'restaurantId' => $this->session->restaurant_id,
            'primaryTableId' => $this->session->primary_table_id,
            'status' => is_object($this->session->status) ? $this->session->status->value : (string) $this->session->status,
            'action' => $this->action,
            'updatedAt' => $this->session->updated_at?->toIso8601String(),
        ];
    }
}
