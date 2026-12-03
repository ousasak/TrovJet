<?php

namespace App\Http\Resources\Kds;

use App\Enums\Kds\KitchenItemStatus;
use App\Enums\Kds\KitchenTicketStatus;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentStatus;
use App\Models\Kds\KitchenStatusHistory;
use App\Models\Kds\KitchenTicket;
use App\Models\Kds\KitchenTicketItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kitchen-safe ticket payload: never exposes customer email, phone, or home street address.
 *
 * @mixin KitchenTicket
 */
class KitchenTicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $order = $this->order;
        $status = $this->status instanceof KitchenTicketStatus ? $this->status->value : (string) $this->status;

        $displayCustomer = null;
        if ($order !== null && filled($order->customer_name)) {
            $firstPart = explode(' ', trim((string) $order->customer_name))[0];
            $displayCustomer = $firstPart ?: null;
        }

        $elapsedSeconds = $this->created_at !== null
            ? max(0, (int) $this->created_at->diffInSeconds($this->ready_at ?? $this->cancelled_at ?? now()))
            : 0;
        $expectedSeconds = max(1, (int) $this->expected_prep_minutes) * 60;
        $isDelayed = $this->isDelayed();

        $session = $order?->relationLoaded('diningSession') ? $order->diningSession : null;
        $primaryTable = $session?->primaryTable ?? ($order?->relationLoaded('diningTable') ? $order->diningTable : null);
        $tableNumbers = [];
        if ($session !== null && $session->relationLoaded('activeSessionTables')) {
            $tableNumbers = $session->activeSessionTables
                ->map(static fn ($st): ?string => $st->table?->table_number)
                ->filter()
                ->values()
                ->all();
        }
        if ($tableNumbers === [] && $primaryTable !== null) {
            $tableNumbers = [$primaryTable->table_number];
        }

        return [
            'id' => $this->id,
            'ticketNumber' => $this->ticket_number,
            'orderId' => $this->order_id,
            'orderNumber' => $order?->order_number,
            'orderRound' => (int) ($order?->order_round ?? 1),
            'diningSessionId' => $order?->dining_session_id !== null ? (int) $order->dining_session_id : null,
            'sessionNumber' => $session?->session_number,
            'tableId' => $primaryTable?->id ?? ($order?->dining_table_id !== null ? (int) $order->dining_table_id : null),
            'tableNumber' => $primaryTable?->table_number,
            'tableLabel' => $tableNumbers !== [] ? implode(' + ', $tableNumbers) : null,
            'originTableNumber' => $order?->relationLoaded('originTable') ? $order->originTable?->table_number : null,
            'waiterName' => $session?->relationLoaded('waiter') ? $session->waiter?->name : null,
            'guestCount' => $session?->guest_count !== null ? (int) $session->guest_count : null,
            'restaurantId' => $this->restaurant_id,
            'restaurantName' => $order?->restaurant?->name,
            'channel' => $order?->channel instanceof OrderChannel ? $order->channel->value : ($order?->channel ? (string) $order->channel : null),
            'fulfilment' => $order?->fulfilment instanceof FulfilmentType ? $order->fulfilment->value : ($order?->fulfilment ? (string) $order->fulfilment : null),
            'orderStatus' => $order?->status instanceof OrderStatus ? $order->status->value : ($order?->status ? (string) $order->status : null),
            'paymentStatus' => $order?->payment_status instanceof PaymentStatus ? $order->payment_status->value : ($order?->payment_status ? (string) $order->payment_status : null),
            'customerDisplayName' => $displayCustomer,
            'specialInstructions' => (string) ($this->notes ?? $order?->special_instructions ?? ''),
            'status' => $status,
            'priority' => (int) $this->priority,
            'expectedPrepMinutes' => (int) $this->expected_prep_minutes,
            'elapsedSeconds' => $elapsedSeconds,
            'isDelayed' => $isDelayed,
            'delayMinutes' => $isDelayed ? max(1, (int) ceil(($elapsedSeconds - $expectedSeconds) / 60)) : 0,
            'acceptedAt' => $this->accepted_at?->toIso8601String(),
            'startedAt' => $this->started_at?->toIso8601String(),
            'readyAt' => $this->ready_at?->toIso8601String(),
            'servedAt' => $this->served_at?->toIso8601String(),
            'cancelledAt' => $this->cancelled_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'items' => $this->items->map(static function (KitchenTicketItem $item): array {
                $itemStatus = $item->status instanceof KitchenItemStatus ? $item->status->value : (string) $item->status;

                return [
                    'id' => $item->id,
                    'orderItemId' => $item->order_item_id,
                    'stationId' => $item->kitchen_station_id,
                    'stationCode' => $item->station?->code,
                    'stationName' => $item->station?->name,
                    'stationNameKm' => $item->station?->name_km,
                    'stationColor' => $item->station?->color,
                    'foodName' => $item->food_name,
                    'quantity' => (int) $item->quantity,
                    'selections' => $item->selections ?? [],
                    'addons' => $item->addons ?? [],
                    'note' => (string) ($item->note ?? ''),
                    'status' => $itemStatus,
                    'expectedPrepMinutes' => (int) $item->expected_prep_minutes,
                    'acceptedAt' => $item->accepted_at?->toIso8601String(),
                    'startedAt' => $item->started_at?->toIso8601String(),
                    'readyAt' => $item->ready_at?->toIso8601String(),
                    'servedAt' => $item->served_at?->toIso8601String(),
                    'cancelledAt' => $item->cancelled_at?->toIso8601String(),
                    'cancellationReason' => $item->cancellation_reason,
                ];
            })->values()->all(),
            'histories' => $this->whenLoaded('histories', fn (): array => $this->histories->map(static fn (KitchenStatusHistory $h): array => [
                'id' => $h->id,
                'itemId' => $h->kitchen_ticket_item_id,
                'previousStatus' => $h->previous_status,
                'newStatus' => $h->new_status,
                'changedByName' => $h->changedBy?->name,
                'reason' => $h->reason,
                'occurredAt' => $h->occurred_at?->toIso8601String(),
            ])->values()->all()),
        ];
    }
}
