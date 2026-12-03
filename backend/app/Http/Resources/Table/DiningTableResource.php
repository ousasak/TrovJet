<?php

namespace App\Http\Resources\Table;

use App\Enums\Table\DiningSessionStatus;
use App\Enums\Table\TableShape;
use App\Enums\Table\TableStatus;
use App\Models\Table\DiningTable;
use App\Models\Table\TableStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DiningTable
 */
class DiningTableResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $session = $this->relationLoaded('currentSession') ? $this->currentSession : null;
        $sessionSummary = null;
        if ($session !== null) {
            $financial = $session->financialSummary();
            $attachedNumbers = $session->relationLoaded('activeSessionTables')
                ? $session->activeSessionTables->map(static fn ($st): ?string => $st->table?->table_number)->filter()->values()->all()
                : [];
            $elapsedMinutes = $session->started_at !== null ? max(0, (int) $session->started_at->diffInMinutes(now())) : 0;

            $sessionSummary = [
                'id' => $session->id,
                'sessionNumber' => $session->session_number,
                'status' => $session->status instanceof DiningSessionStatus ? $session->status->value : (string) $session->status,
                'guestCount' => (int) $session->guest_count,
                'waiterUserId' => $session->waiter_user_id !== null ? (int) $session->waiter_user_id : null,
                'waiterName' => $session->relationLoaded('waiter') ? $session->waiter?->name : null,
                'customerName' => $session->customer_name,
                'startedAt' => $session->started_at?->toIso8601String(),
                'elapsedMinutes' => $elapsedMinutes,
                'ordersCount' => $session->relationLoaded('orders') ? $session->orders->where('status', '!=', 'CANCELLED')->count() : 0,
                'total' => $financial['total'],
                'paidAmount' => $financial['paidAmount'],
                'outstandingBalance' => $financial['outstandingBalance'],
                'mergedTableNumbers' => $attachedNumbers,
            ];
        }

        return [
            'id' => $this->id,
            'restaurantId' => $this->restaurant_id,
            'floorId' => $this->floor_id,
            'floorName' => $this->relationLoaded('floor') ? $this->floor?->name : null,
            'floorNameKm' => $this->relationLoaded('floor') ? $this->floor?->name_km : null,
            'tableNumber' => $this->table_number,
            'displayLabel' => $this->display_label,
            'capacity' => (int) $this->capacity,
            'shape' => $this->shape instanceof TableShape ? $this->shape->value : (string) $this->shape,
            'status' => $this->status instanceof TableStatus ? $this->status->value : (string) $this->status,
            'positionX' => (int) $this->position_x,
            'positionY' => (int) $this->position_y,
            'width' => (int) $this->width,
            'height' => (int) $this->height,
            'rotation' => (int) $this->rotation,
            'isActive' => (bool) $this->is_active,
            'notes' => $this->notes,
            'qrToken' => $this->qr_token,
            'currentSessionId' => $this->current_session_id !== null ? (int) $this->current_session_id : null,
            'currentSession' => $sessionSummary,
            'statusHistories' => $this->whenLoaded('statusHistories', fn (): array => $this->statusHistories->map(static fn (TableStatusHistory $h): array => [
                'id' => $h->id,
                'previousStatus' => $h->previous_status,
                'newStatus' => $h->new_status,
                'changedByName' => $h->relationLoaded('changedBy') ? $h->changedBy?->name : null,
                'reason' => $h->reason,
                'occurredAt' => $h->occurred_at?->toIso8601String(),
            ])->values()->all()),
            'reservations' => $this->whenLoaded('reservations', fn (): array => TableReservationResource::collection($this->reservations)->resolve($request)),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
