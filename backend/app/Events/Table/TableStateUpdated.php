<?php

namespace App\Events\Table;

use App\Models\Table\DiningTable;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TableStateUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly DiningTable $table,
        public readonly string $action = 'updated',
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("restaurant.{$this->table->restaurant_id}.tables"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'table.state.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'tableId' => $this->table->id,
            'tableNumber' => $this->table->table_number,
            'restaurantId' => $this->table->restaurant_id,
            'floorId' => $this->table->floor_id,
            'status' => is_object($this->table->status) ? $this->table->status->value : (string) $this->table->status,
            'currentSessionId' => $this->table->current_session_id,
            'action' => $this->action,
            'updatedAt' => $this->table->updated_at?->toIso8601String(),
        ];
    }
}
