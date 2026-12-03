<?php

namespace App\Http\Resources\Table;

use App\Enums\Table\ReservationSource;
use App\Enums\Table\ReservationStatus;
use App\Models\Table\TableReservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TableReservation
 */
class TableReservationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reservationNumber' => $this->reservation_number,
            'restaurantId' => $this->restaurant_id,
            'diningTableId' => $this->dining_table_id !== null ? (int) $this->dining_table_id : null,
            'tableNumber' => $this->relationLoaded('table') ? $this->table?->table_number : null,
            'floorName' => $this->relationLoaded('table') ? $this->table?->floor?->name : null,
            'tableIds' => $this->table_ids ?? [],
            'diningSessionId' => $this->dining_session_id !== null ? (int) $this->dining_session_id : null,
            'sessionNumber' => $this->relationLoaded('session') ? $this->session?->session_number : null,
            'customerUserId' => $this->customer_user_id !== null ? (int) $this->customer_user_id : null,
            'customerName' => $this->customer_name,
            'customerPhone' => $this->customer_phone,
            'guestCount' => (int) $this->guest_count,
            'reservationDate' => $this->reservation_date instanceof \DateTimeInterface
                ? $this->reservation_date->format('Y-m-d')
                : (string) $this->reservation_date,
            'startTime' => substr((string) $this->start_time, 0, 5),
            'durationMinutes' => (int) $this->duration_minutes,
            'startsAt' => $this->starts_at?->toIso8601String(),
            'endsAt' => $this->ends_at?->toIso8601String(),
            'status' => $this->status instanceof ReservationStatus ? $this->status->value : (string) $this->status,
            'source' => $this->source instanceof ReservationSource ? $this->source->value : (string) $this->source,
            'specialRequests' => $this->special_requests,
            'notes' => $this->notes,
            'createdByName' => $this->relationLoaded('createdBy') ? $this->createdBy?->name : null,
            'confirmedAt' => $this->confirmed_at?->toIso8601String(),
            'checkedInAt' => $this->checked_in_at?->toIso8601String(),
            'seatedAt' => $this->seated_at?->toIso8601String(),
            'cancelledAt' => $this->cancelled_at?->toIso8601String(),
            'cancellationReason' => $this->cancellation_reason,
            'completedAt' => $this->completed_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
