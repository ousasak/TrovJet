<?php

namespace App\Services\Kds;

use App\Enums\Auth\UserRole;
use App\Enums\Kds\KitchenItemStatus;
use App\Enums\Kds\KitchenTicketStatus;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Events\Kds\KitchenTicketUpdated;
use App\Integrations\Telegram\TelegramNotificationService;
use App\Models\Auth\User;
use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use App\Models\Kds\KitchenNotification;
use App\Models\Kds\KitchenStation;
use App\Models\Kds\KitchenStatusHistory;
use App\Models\Kds\KitchenTicket;
use App\Models\Kds\KitchenTicketItem;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderStatusHistory;
use App\Services\Audit\FinancialAuditService;
use App\Services\Inventory\StockDeductionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class KdsService
{
    public function __construct(
        private readonly FinancialAuditService $audit,
        private readonly TelegramNotificationService $telegram,
        private readonly StockDeductionService $stockDeduction,
    ) {}

    /**
     * Ensure default preparation stations exist for a restaurant.
     *
     * @return Collection<int, KitchenStation>
     */
    public function ensureDefaultStations(Restaurant $restaurant): Collection
    {
        $existing = KitchenStation::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($existing->isNotEmpty()) {
            return $existing;
        }

        $defaults = [
            [
                'code' => 'kitchen',
                'name' => 'Food Kitchen',
                'name_km' => 'ផ្ទះបាយម្ហូប',
                'color' => '#00008b',
                'sort_order' => 0,
                'is_default' => true,
            ],
            [
                'code' => 'beverage',
                'name' => 'Beverage & Coffee',
                'name_km' => 'កន្លែងភេសជ្ជៈ និងកាហ្វេ',
                'color' => '#0f766e',
                'sort_order' => 1,
                'is_default' => false,
            ],
            [
                'code' => 'dessert',
                'name' => 'Dessert & Bakery',
                'name_km' => 'កន្លែងបង្អែម និងនំ',
                'color' => '#b45309',
                'sort_order' => 2,
                'is_default' => false,
            ],
        ];

        foreach ($defaults as $spec) {
            KitchenStation::query()->firstOrCreate(
                ['restaurant_id' => $restaurant->id, 'code' => $spec['code']],
                array_merge($spec, ['is_active' => true])
            );
        }

        return KitchenStation::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * Idempotently create or synchronize a KitchenTicket for an order.
     * Prevents duplicate tickets across repeated order events.
     */
    public function syncTicketForOrder(Order $order, ?User $actor = null): KitchenTicket
    {
        return DB::transaction(function () use ($order, $actor): KitchenTicket {
            $order->loadMissing(['restaurant', 'items.food.menuCategory']);
            $stations = $this->ensureDefaultStations($order->restaurant);
            $defaultStation = $stations->firstWhere('is_default', true) ?? $stations->first();

            $ticket = KitchenTicket::query()
                ->where('order_id', $order->id)
                ->lockForUpdate()
                ->first();

            $isNewTicket = false;
            if ($ticket === null) {
                $isNewTicket = true;
                $orderStatus = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);
                $initialTicketStatus = match ($orderStatus) {
                    OrderStatus::Confirmed => KitchenTicketStatus::Accepted,
                    OrderStatus::Preparing => KitchenTicketStatus::Preparing,
                    OrderStatus::Ready, OrderStatus::OutForDelivery => KitchenTicketStatus::Ready,
                    OrderStatus::Delivered => KitchenTicketStatus::Served,
                    OrderStatus::Cancelled => KitchenTicketStatus::Cancelled,
                    default => KitchenTicketStatus::New,
                };

                $ticket = KitchenTicket::query()->create([
                    'order_id' => $order->id,
                    'restaurant_id' => $order->restaurant_id,
                    'ticket_number' => 'KOT-'.strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $order->order_number) ?: (string) $order->id, -8)),
                    'status' => $initialTicketStatus->value,
                    'priority' => 0,
                    'expected_prep_minutes' => 15,
                    'notes' => $order->special_instructions ?: null,
                    'accepted_at' => in_array($initialTicketStatus, [KitchenTicketStatus::Accepted, KitchenTicketStatus::Preparing, KitchenTicketStatus::Ready, KitchenTicketStatus::Served], true) ? now() : null,
                    'started_at' => in_array($initialTicketStatus, [KitchenTicketStatus::Preparing, KitchenTicketStatus::Ready, KitchenTicketStatus::Served], true) ? now() : null,
                    'ready_at' => in_array($initialTicketStatus, [KitchenTicketStatus::Ready, KitchenTicketStatus::Served], true) ? now() : null,
                    'served_at' => $initialTicketStatus === KitchenTicketStatus::Served ? now() : null,
                    'cancelled_at' => $initialTicketStatus === KitchenTicketStatus::Cancelled ? now() : null,
                ]);
            }

            $existingItemIds = KitchenTicketItem::query()
                ->where('kitchen_ticket_id', $ticket->id)
                ->pluck('order_item_id')
                ->all();

            $addedNewItems = false;
            $maxPrep = (int) $ticket->expected_prep_minutes;

            foreach ($order->items as $orderItem) {
                if (in_array($orderItem->id, $existingItemIds, true)) {
                    continue;
                }

                $addedNewItems = true;
                $food = $orderItem->food;
                $stationId = $this->resolveStationId($food, $defaultStation?->id);
                $prepMinutes = max(1, (int) ($food?->prep_minutes ?? 15));
                $maxPrep = max($maxPrep, $prepMinutes);

                $ticketStatusValue = $ticket->status instanceof KitchenTicketStatus ? $ticket->status->value : (string) $ticket->status;
                $itemStatus = $orderItem->is_cancelled
                    ? KitchenItemStatus::Cancelled->value
                    : $ticketStatusValue;

                $kdsItem = KitchenTicketItem::query()->create([
                    'kitchen_ticket_id' => $ticket->id,
                    'order_item_id' => $orderItem->id,
                    'kitchen_station_id' => $stationId,
                    'food_name' => $orderItem->food_name,
                    'quantity' => $orderItem->quantity,
                    'selections' => $orderItem->selections ?? [],
                    'addons' => $orderItem->addons ?? [],
                    'note' => $orderItem->note ?? '',
                    'status' => $itemStatus,
                    'expected_prep_minutes' => $prepMinutes,
                    'accepted_at' => $ticket->accepted_at,
                    'started_at' => $ticket->started_at,
                    'ready_at' => $ticket->ready_at,
                    'served_at' => $ticket->served_at,
                    'cancelled_at' => $orderItem->is_cancelled ? ($orderItem->cancelled_at ?? now()) : $ticket->cancelled_at,
                    'cancellation_reason' => $orderItem->cancellation_reason,
                ]);

                KitchenStatusHistory::query()->create([
                    'kitchen_ticket_id' => $ticket->id,
                    'kitchen_ticket_item_id' => $kdsItem->id,
                    'previous_status' => null,
                    'new_status' => $itemStatus,
                    'changed_by_user_id' => $actor?->id ?? $order->created_by_user_id,
                    'reason' => $isNewTicket ? 'Ticket created from order' : 'Item added to ticket',
                    'occurred_at' => now(),
                ]);
            }

            if ($maxPrep !== (int) $ticket->expected_prep_minutes) {
                $ticket->update(['expected_prep_minutes' => $maxPrep]);
            }

            if ($isNewTicket && $ticket->status !== KitchenTicketStatus::Cancelled) {
                $this->createNotification(
                    restaurantId: $order->restaurant_id,
                    orderId: $order->id,
                    ticketId: $ticket->id,
                    stationId: null,
                    type: 'NEW_ORDER',
                    dedupeKey: "new_order:{$ticket->id}",
                    title: "New Order {$order->order_number}",
                    message: sprintf('%s · %d items', strtoupper($order->channel instanceof OrderChannel ? $order->channel->value : (string) $order->channel), $order->items->count()),
                    payload: ['orderNumber' => $order->order_number, 'ticketNumber' => $ticket->ticket_number],
                );
            } elseif (! $isNewTicket && $addedNewItems) {
                $this->createNotification(
                    restaurantId: $order->restaurant_id,
                    orderId: $order->id,
                    ticketId: $ticket->id,
                    stationId: null,
                    type: 'NEW_ITEM',
                    dedupeKey: "new_item:{$ticket->id}:".$order->items->count(),
                    title: "Items Added {$order->order_number}",
                    message: 'Additional items routed to kitchen.',
                    payload: ['orderNumber' => $order->order_number, 'ticketNumber' => $ticket->ticket_number],
                );
            }

            $loaded = $ticket->refresh()->load([
                'order.restaurant',
                'order.diningSession.primaryTable',
                'order.diningSession.waiter:id,name',
                'order.diningSession.activeSessionTables.table:id,table_number',
                'order.diningTable',
                'order.originTable',
                'items.station',
                'histories.changedBy',
            ]);

            DB::afterCommit(function () use ($loaded, $order, $isNewTicket): void {
                event(new KitchenTicketUpdated($loaded, $isNewTicket ? 'created' : 'updated'));
                if ($isNewTicket) {
                    $this->telegram->sendOrderAlert(
                        "<b>New Order {$order->order_number}</b>\nChannel: ".($order->channel instanceof OrderChannel ? $order->channel->value : (string) $order->channel)
                        ."\nTotal: $".number_format((float) $order->total, 2)
                    );
                }
            });

            return $loaded;
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function updateItemStatus(
        User $actor,
        KitchenTicketItem $item,
        KitchenItemStatus $nextStatus,
        ?string $reason = null,
        bool $override = false,
    ): KitchenTicket {
        $item->loadMissing('ticket.order.restaurant');
        $order = $item->ticket->order;
        Gate::forUser($actor)->authorize('manage', $order);

        if ($override) {
            if (! in_array($actor->role, [UserRole::Admin, UserRole::RestaurantOwner], true)) {
                throw new AuthorizationException('Only managers or owners can override kitchen item states.');
            }
            if (! filled($reason)) {
                throw ValidationException::withMessages([
                    'reason' => ['A reason is required for manual kitchen state overrides.'],
                ]);
            }
        }

        return DB::transaction(function () use ($actor, $item, $nextStatus, $reason, $override): KitchenTicket {
            /** @var KitchenTicket $ticket */
            $ticket = KitchenTicket::query()->whereKey($item->kitchen_ticket_id)->lockForUpdate()->firstOrFail();
            /** @var KitchenTicketItem $lockedItem */
            $lockedItem = KitchenTicketItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            $current = $lockedItem->status instanceof KitchenItemStatus
                ? $lockedItem->status
                : KitchenItemStatus::from((string) $lockedItem->status);

            if (! $override && ! $current->canTransitionTo($nextStatus)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot transition kitchen item from {$current->value} to {$nextStatus->value}."],
                ]);
            }

            if ($override && $current === $nextStatus) {
                throw ValidationException::withMessages([
                    'status' => ["Kitchen item is already {$nextStatus->value}."],
                ]);
            }

            $updates = ['status' => $nextStatus->value];
            $now = now();
            if ($nextStatus === KitchenItemStatus::Accepted && $lockedItem->accepted_at === null) {
                $updates['accepted_at'] = $now;
            }
            if ($nextStatus === KitchenItemStatus::Preparing) {
                $updates['accepted_at'] ??= $lockedItem->accepted_at ?? $now;
                $updates['started_at'] = $lockedItem->started_at ?? $now;
            }
            if ($nextStatus === KitchenItemStatus::Ready) {
                $updates['accepted_at'] ??= $lockedItem->accepted_at ?? $now;
                $updates['started_at'] ??= $lockedItem->started_at ?? $now;
                $updates['ready_at'] = $lockedItem->ready_at ?? $now;
            }
            if ($nextStatus === KitchenItemStatus::Served) {
                $updates['accepted_at'] ??= $lockedItem->accepted_at ?? $now;
                $updates['started_at'] ??= $lockedItem->started_at ?? $now;
                $updates['ready_at'] ??= $lockedItem->ready_at ?? $now;
                $updates['served_at'] = $lockedItem->served_at ?? $now;
            }
            if ($nextStatus === KitchenItemStatus::Cancelled) {
                $updates['cancelled_at'] = $now;
                $updates['cancellation_reason'] = $reason;
            }
            $updates['assigned_to_user_id'] = $lockedItem->assigned_to_user_id ?? $actor->id;

            $lockedItem->update($updates);

            KitchenStatusHistory::query()->create([
                'kitchen_ticket_id' => $ticket->id,
                'kitchen_ticket_item_id' => $lockedItem->id,
                'previous_status' => $current->value,
                'new_status' => $nextStatus->value,
                'changed_by_user_id' => $actor->id,
                'reason' => $reason ?: ($override ? 'Manager override' : null),
                'occurred_at' => $now,
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $ticket->restaurant_id,
                action: $override ? 'kds.item_override' : 'kds.item_status_updated',
                entityType: 'kitchen_ticket_item',
                entityId: $lockedItem->id,
                previousState: ['status' => $current->value],
                newState: ['status' => $nextStatus->value],
                reason: $reason,
            );

            if (in_array($nextStatus, [KitchenItemStatus::Preparing, KitchenItemStatus::Ready, KitchenItemStatus::Served], true)) {
                $lockedItem->loadMissing('orderItem');
                if ($lockedItem->orderItem !== null) {
                    $this->stockDeduction->handleOrderItemPreparationStarted($lockedItem->orderItem, $actor);
                }
            }

            if ($nextStatus === KitchenItemStatus::Ready) {
                $this->createNotification(
                    restaurantId: $ticket->restaurant_id,
                    orderId: $ticket->order_id,
                    ticketId: $ticket->id,
                    stationId: $lockedItem->kitchen_station_id,
                    type: 'ITEM_READY',
                    dedupeKey: "item_ready:{$lockedItem->id}:{$now->timestamp}",
                    title: "{$lockedItem->food_name} Ready",
                    message: "Item ready on ticket {$ticket->ticket_number}.",
                    payload: ['itemId' => $lockedItem->id, 'ticketNumber' => $ticket->ticket_number],
                );
            }

            return $this->recalculateTicketAndSyncOrder($ticket, $actor, $reason);
        });
    }

    /**
     * Advance all eligible items (optionally scoped to a single station) to a target stage.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateTicketStatus(
        User $actor,
        KitchenTicket $ticket,
        KitchenTicketStatus $nextStatus,
        ?string $reason = null,
        ?int $stationId = null,
    ): KitchenTicket {
        $ticket->loadMissing('order.restaurant');
        Gate::forUser($actor)->authorize('manage', $ticket->order);

        $targetItemStatus = KitchenItemStatus::from($nextStatus->value);

        return DB::transaction(function () use ($actor, $ticket, $targetItemStatus, $reason, $stationId): KitchenTicket {
            /** @var KitchenTicket $lockedTicket */
            $lockedTicket = KitchenTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $itemsQuery = KitchenTicketItem::query()->where('kitchen_ticket_id', $lockedTicket->id);
            if ($stationId !== null) {
                $itemsQuery->where('kitchen_station_id', $stationId);
            }
            $items = $itemsQuery->lockForUpdate()->get();

            $updatedCount = 0;
            $now = now();

            foreach ($items as $item) {
                $current = $item->status instanceof KitchenItemStatus
                    ? $item->status
                    : KitchenItemStatus::from((string) $item->status);

                if ($current === $targetItemStatus || $current === KitchenItemStatus::Cancelled || $current === KitchenItemStatus::Served) {
                    continue;
                }

                if (! $current->canTransitionTo($targetItemStatus)) {
                    continue;
                }

                $updates = [
                    'status' => $targetItemStatus->value,
                    'assigned_to_user_id' => $item->assigned_to_user_id ?? $actor->id,
                ];
                if ($targetItemStatus === KitchenItemStatus::Accepted) {
                    $updates['accepted_at'] = $item->accepted_at ?? $now;
                } elseif ($targetItemStatus === KitchenItemStatus::Preparing) {
                    $updates['accepted_at'] = $item->accepted_at ?? $now;
                    $updates['started_at'] = $item->started_at ?? $now;
                } elseif ($targetItemStatus === KitchenItemStatus::Ready) {
                    $updates['accepted_at'] = $item->accepted_at ?? $now;
                    $updates['started_at'] = $item->started_at ?? $now;
                    $updates['ready_at'] = $item->ready_at ?? $now;
                } elseif ($targetItemStatus === KitchenItemStatus::Served) {
                    $updates['accepted_at'] = $item->accepted_at ?? $now;
                    $updates['started_at'] = $item->started_at ?? $now;
                    $updates['ready_at'] = $item->ready_at ?? $now;
                    $updates['served_at'] = $item->served_at ?? $now;
                } elseif ($targetItemStatus === KitchenItemStatus::Cancelled) {
                    $updates['cancelled_at'] = $now;
                    $updates['cancellation_reason'] = $reason;
                }

                $item->update($updates);
                KitchenStatusHistory::query()->create([
                    'kitchen_ticket_id' => $lockedTicket->id,
                    'kitchen_ticket_item_id' => $item->id,
                    'previous_status' => $current->value,
                    'new_status' => $targetItemStatus->value,
                    'changed_by_user_id' => $actor->id,
                    'reason' => $reason,
                    'occurred_at' => $now,
                ]);

                if (in_array($targetItemStatus, [KitchenItemStatus::Preparing, KitchenItemStatus::Ready, KitchenItemStatus::Served], true)) {
                    $item->loadMissing('orderItem');
                    if ($item->orderItem !== null) {
                        $this->stockDeduction->handleOrderItemPreparationStarted($item->orderItem, $actor);
                    }
                }
                $updatedCount++;
            }

            if ($updatedCount === 0) {
                throw ValidationException::withMessages([
                    'status' => ["No kitchen items can transition to {$targetItemStatus->value}."],
                ]);
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedTicket->restaurant_id,
                action: 'kds.ticket_batch_updated',
                entityType: 'kitchen_ticket',
                entityId: $lockedTicket->id,
                previousState: null,
                newState: ['targetStatus' => $targetItemStatus->value, 'stationId' => $stationId, 'updatedItems' => $updatedCount],
                reason: $reason,
            );

            return $this->recalculateTicketAndSyncOrder($lockedTicket, $actor, $reason);
        });
    }

    /**
     * @throws AuthorizationException
     */
    public function updateTicketPriority(User $actor, KitchenTicket $ticket, int $priority, ?string $reason = null): KitchenTicket
    {
        $ticket->loadMissing('order.restaurant');
        Gate::forUser($actor)->authorize('manage', $ticket->order);

        return DB::transaction(function () use ($actor, $ticket, $priority, $reason): KitchenTicket {
            $locked = KitchenTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $prev = (int) $locked->priority;
            $clamped = max(0, min($priority, 10));
            $locked->update(['priority' => $clamped]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'kds.ticket_priority_updated',
                entityType: 'kitchen_ticket',
                entityId: $locked->id,
                previousState: ['priority' => $prev],
                newState: ['priority' => $clamped],
                reason: $reason,
            );

            $loaded = $locked->refresh()->load(['order.restaurant', 'items.station', 'histories.changedBy']);
            DB::afterCommit(fn () => event(new KitchenTicketUpdated($loaded, 'priority')));

            return $loaded;
        });
    }

    public function cancelTicketForOrder(Order $order, ?User $actor = null, ?string $reason = null): ?KitchenTicket
    {
        $ticket = KitchenTicket::query()->where('order_id', $order->id)->lockForUpdate()->first();
        if ($ticket === null) {
            return null;
        }

        $now = now();
        $prevTicketStatus = $ticket->status instanceof KitchenTicketStatus ? $ticket->status->value : (string) $ticket->status;

        $items = KitchenTicketItem::query()->where('kitchen_ticket_id', $ticket->id)->lockForUpdate()->get();
        foreach ($items as $item) {
            $prevItemStatus = $item->status instanceof KitchenItemStatus ? $item->status->value : (string) $item->status;
            if ($prevItemStatus === KitchenItemStatus::Cancelled->value) {
                continue;
            }
            $item->update([
                'status' => KitchenItemStatus::Cancelled->value,
                'cancelled_at' => $now,
                'cancellation_reason' => $reason ?: 'Order cancelled',
            ]);
            KitchenStatusHistory::query()->create([
                'kitchen_ticket_id' => $ticket->id,
                'kitchen_ticket_item_id' => $item->id,
                'previous_status' => $prevItemStatus,
                'new_status' => KitchenItemStatus::Cancelled->value,
                'changed_by_user_id' => $actor?->id,
                'reason' => $reason ?: 'Order cancelled',
                'occurred_at' => $now,
            ]);
        }

        $ticket->update([
            'status' => KitchenTicketStatus::Cancelled->value,
            'cancelled_at' => $ticket->cancelled_at ?? $now,
        ]);

        KitchenStatusHistory::query()->create([
            'kitchen_ticket_id' => $ticket->id,
            'kitchen_ticket_item_id' => null,
            'previous_status' => $prevTicketStatus,
            'new_status' => KitchenTicketStatus::Cancelled->value,
            'changed_by_user_id' => $actor?->id,
            'reason' => $reason ?: 'Order cancelled',
            'occurred_at' => $now,
        ]);

        $this->createNotification(
            restaurantId: $ticket->restaurant_id,
            orderId: $order->id,
            ticketId: $ticket->id,
            stationId: null,
            type: 'CANCELLED_ORDER',
            dedupeKey: "cancelled_order:{$ticket->id}",
            title: "Order Cancelled {$order->order_number}",
            message: $reason ?: 'Order was cancelled before completion.',
            payload: ['orderNumber' => $order->order_number],
        );

        $loaded = $ticket->refresh()->load([
            'order.restaurant',
            'order.diningSession.primaryTable',
            'order.diningSession.waiter:id,name',
            'order.diningSession.activeSessionTables.table:id,table_number',
            'order.diningTable',
            'order.originTable',
            'items.station',
            'histories.changedBy',
        ]);
        DB::afterCommit(fn () => event(new KitchenTicketUpdated($loaded, 'cancelled')));

        return $loaded;
    }

    public function cancelTicketItemForOrderItem(OrderItem $orderItem, ?User $actor, string $reason): ?KitchenTicket
    {
        $kdsItem = KitchenTicketItem::query()->where('order_item_id', $orderItem->id)->lockForUpdate()->first();
        if ($kdsItem === null) {
            return null;
        }

        /** @var KitchenTicket $ticket */
        $ticket = KitchenTicket::query()->whereKey($kdsItem->kitchen_ticket_id)->lockForUpdate()->firstOrFail();
        $prev = $kdsItem->status instanceof KitchenItemStatus ? $kdsItem->status->value : (string) $kdsItem->status;
        $now = now();

        if ($prev !== KitchenItemStatus::Cancelled->value) {
            $kdsItem->update([
                'status' => KitchenItemStatus::Cancelled->value,
                'cancelled_at' => $now,
                'cancellation_reason' => $reason,
            ]);

            KitchenStatusHistory::query()->create([
                'kitchen_ticket_id' => $ticket->id,
                'kitchen_ticket_item_id' => $kdsItem->id,
                'previous_status' => $prev,
                'new_status' => KitchenItemStatus::Cancelled->value,
                'changed_by_user_id' => $actor?->id,
                'reason' => $reason,
                'occurred_at' => $now,
            ]);

            $this->createNotification(
                restaurantId: $ticket->restaurant_id,
                orderId: $ticket->order_id,
                ticketId: $ticket->id,
                stationId: $kdsItem->kitchen_station_id,
                type: 'CANCELLED_ITEM',
                dedupeKey: "cancelled_item:{$kdsItem->id}",
                title: "Cancelled: {$kdsItem->food_name}",
                message: "Item cancelled on {$ticket->ticket_number}: {$reason}",
                payload: ['itemId' => $kdsItem->id, 'reason' => $reason],
            );
        }

        return $this->recalculateTicketAndSyncOrder($ticket, $actor, $reason);
    }

    public function detectDelayedTickets(int $restaurantId): int
    {
        $activeTickets = KitchenTicket::query()
            ->where('restaurant_id', $restaurantId)
            ->whereIn('status', [
                KitchenTicketStatus::New->value,
                KitchenTicketStatus::Accepted->value,
                KitchenTicketStatus::Preparing->value,
            ])
            ->with('order:id,order_number')
            ->get();

        $created = 0;
        foreach ($activeTickets as $ticket) {
            if (! $ticket->isDelayed()) {
                continue;
            }
            $notif = $this->createNotification(
                restaurantId: $restaurantId,
                orderId: $ticket->order_id,
                ticketId: $ticket->id,
                stationId: null,
                type: 'DELAYED_ORDER',
                dedupeKey: "delayed:{$ticket->id}",
                title: 'Delayed Order '.($ticket->order?->order_number ?? $ticket->ticket_number),
                message: "Ticket {$ticket->ticket_number} exceeded expected {$ticket->expected_prep_minutes}m prep SLA.",
                payload: ['ticketNumber' => $ticket->ticket_number],
            );
            if ($notif !== null) {
                $created++;
            }
        }

        return $created;
    }

    private function recalculateTicketAndSyncOrder(KitchenTicket $ticket, ?User $actor = null, ?string $reason = null): KitchenTicket
    {
        $items = KitchenTicketItem::query()
            ->where('kitchen_ticket_id', $ticket->id)
            ->get();

        $activeItems = $items->filter(static function (KitchenTicketItem $item): bool {
            $status = $item->status instanceof KitchenItemStatus ? $item->status : KitchenItemStatus::from((string) $item->status);

            return $status !== KitchenItemStatus::Cancelled;
        });

        $prevTicketStatus = $ticket->status instanceof KitchenTicketStatus ? $ticket->status : KitchenTicketStatus::from((string) $ticket->status);

        if ($activeItems->isEmpty()) {
            $newTicketStatus = KitchenTicketStatus::Cancelled;
        } else {
            $statuses = $activeItems->map(static fn (KitchenTicketItem $i): KitchenItemStatus => $i->status instanceof KitchenItemStatus ? $i->status : KitchenItemStatus::from((string) $i->status));

            if ($statuses->every(static fn (KitchenItemStatus $s): bool => $s === KitchenItemStatus::Served)) {
                $newTicketStatus = KitchenTicketStatus::Served;
            } elseif ($statuses->every(static fn (KitchenItemStatus $s): bool => in_array($s, [KitchenItemStatus::Ready, KitchenItemStatus::Served], true))) {
                $newTicketStatus = KitchenTicketStatus::Ready;
            } elseif ($statuses->contains(static fn (KitchenItemStatus $s): bool => in_array($s, [KitchenItemStatus::Preparing, KitchenItemStatus::Ready, KitchenItemStatus::Served], true))) {
                $newTicketStatus = KitchenTicketStatus::Preparing;
            } elseif ($statuses->contains(static fn (KitchenItemStatus $s): bool => $s === KitchenItemStatus::Accepted)) {
                $newTicketStatus = KitchenTicketStatus::Accepted;
            } else {
                $newTicketStatus = KitchenTicketStatus::New;
            }
        }

        $now = now();
        $updates = ['status' => $newTicketStatus->value];
        if ($newTicketStatus === KitchenTicketStatus::Accepted && $ticket->accepted_at === null) {
            $updates['accepted_at'] = $now;
        } elseif ($newTicketStatus === KitchenTicketStatus::Preparing) {
            $updates['accepted_at'] = $ticket->accepted_at ?? $now;
            $updates['started_at'] = $ticket->started_at ?? $now;
        } elseif ($newTicketStatus === KitchenTicketStatus::Ready) {
            $updates['accepted_at'] = $ticket->accepted_at ?? $now;
            $updates['started_at'] = $ticket->started_at ?? $now;
            $updates['ready_at'] = $ticket->ready_at ?? $now;
        } elseif ($newTicketStatus === KitchenTicketStatus::Served) {
            $updates['accepted_at'] = $ticket->accepted_at ?? $now;
            $updates['started_at'] = $ticket->started_at ?? $now;
            $updates['ready_at'] = $ticket->ready_at ?? $now;
            $updates['served_at'] = $ticket->served_at ?? $now;
        } elseif ($newTicketStatus === KitchenTicketStatus::Cancelled) {
            $updates['cancelled_at'] = $ticket->cancelled_at ?? $now;
        }

        $ticket->update($updates);

        if ($prevTicketStatus !== $newTicketStatus) {
            KitchenStatusHistory::query()->create([
                'kitchen_ticket_id' => $ticket->id,
                'kitchen_ticket_item_id' => null,
                'previous_status' => $prevTicketStatus->value,
                'new_status' => $newTicketStatus->value,
                'changed_by_user_id' => $actor?->id,
                'reason' => $reason,
                'occurred_at' => $now,
            ]);

            if ($newTicketStatus === KitchenTicketStatus::Ready) {
                $orderNumber = Order::query()->whereKey($ticket->order_id)->value('order_number') ?? $ticket->ticket_number;
                $this->createNotification(
                    restaurantId: $ticket->restaurant_id,
                    orderId: $ticket->order_id,
                    ticketId: $ticket->id,
                    stationId: null,
                    type: 'ORDER_READY',
                    dedupeKey: "order_ready:{$ticket->id}:{$now->timestamp}",
                    title: "Order Ready {$orderNumber}",
                    message: "All kitchen items are ready for handover ({$ticket->ticket_number}).",
                    payload: ['orderNumber' => $orderNumber, 'ticketNumber' => $ticket->ticket_number],
                );
            }
        }

        // Sync Order status forward WITHOUT ever altering payment_status
        /** @var ?Order $order */
        $order = Order::query()->whereKey($ticket->order_id)->lockForUpdate()->first();
        if ($order !== null) {
            $currentOrderStatus = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);
            if (! in_array($currentOrderStatus, [OrderStatus::OutForDelivery, OrderStatus::Delivered, OrderStatus::Cancelled], true)) {
                $targetOrderStatus = match ($newTicketStatus) {
                    KitchenTicketStatus::Accepted => $currentOrderStatus === OrderStatus::Pending ? OrderStatus::Confirmed : null,
                    KitchenTicketStatus::Preparing => in_array($currentOrderStatus, [OrderStatus::Pending, OrderStatus::Confirmed], true) ? OrderStatus::Preparing : null,
                    KitchenTicketStatus::Ready, KitchenTicketStatus::Served => in_array($currentOrderStatus, [OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Preparing], true) ? OrderStatus::Ready : null,
                    KitchenTicketStatus::Cancelled => OrderStatus::Cancelled,
                    default => null,
                };

                if ($targetOrderStatus !== null && $targetOrderStatus !== $currentOrderStatus) {
                    $order->update(['status' => $targetOrderStatus->value]);
                    OrderStatusHistory::query()->create([
                        'order_id' => $order->id,
                        'status' => $targetOrderStatus->value,
                        'changed_by_user_id' => $actor?->id,
                        'note' => "KDS updated ticket to {$newTicketStatus->value}",
                        'occurred_at' => $now,
                    ]);
                    $this->stockDeduction->handleOrderStatusTransition($order->refresh(), $targetOrderStatus, $actor);
                }
            }
        }

        $loaded = $ticket->refresh()->load([
            'order.restaurant',
            'order.diningSession.primaryTable',
            'order.diningSession.waiter:id,name',
            'order.diningSession.activeSessionTables.table:id,table_number',
            'order.diningTable',
            'order.originTable',
            'items.station',
            'histories.changedBy',
        ]);
        DB::afterCommit(fn () => event(new KitchenTicketUpdated($loaded, 'updated')));

        return $loaded;
    }

    private function resolveStationId(?Food $food, ?int $defaultStationId): ?int
    {
        if ($food === null) {
            return $defaultStationId;
        }

        if ($food->kitchen_station_id !== null) {
            return (int) $food->kitchen_station_id;
        }

        if ($food->menuCategory?->kitchen_station_id !== null) {
            return (int) $food->menuCategory->kitchen_station_id;
        }

        return $defaultStationId;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createNotification(
        int $restaurantId,
        ?int $orderId,
        ?int $ticketId,
        ?int $stationId,
        string $type,
        string $dedupeKey,
        string $title,
        string $message,
        array $payload = [],
    ): ?KitchenNotification {
        if (KitchenNotification::query()->where('dedupe_key', $dedupeKey)->exists()) {
            return null;
        }

        return KitchenNotification::query()->create([
            'restaurant_id' => $restaurantId,
            'order_id' => $orderId,
            'kitchen_ticket_id' => $ticketId,
            'kitchen_station_id' => $stationId,
            'type' => $type,
            'dedupe_key' => $dedupeKey,
            'title' => mb_substr($title, 0, 160),
            'message' => mb_substr($message, 0, 255),
            'payload' => $payload,
        ]);
    }
}
