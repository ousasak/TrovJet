<?php

namespace App\Http\Resources\Kds;

use App\Models\Kds\KitchenNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin KitchenNotification
 */
class KitchenNotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'restaurantId' => $this->restaurant_id,
            'orderId' => $this->order_id,
            'kitchenTicketId' => $this->kitchen_ticket_id,
            'kitchenStationId' => $this->kitchen_station_id,
            'type' => $this->type,
            'title' => $this->title,
            'message' => $this->message,
            'payload' => $this->payload ?? [],
            'acknowledgedAt' => $this->acknowledged_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
