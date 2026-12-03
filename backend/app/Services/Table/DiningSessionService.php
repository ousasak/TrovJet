<?php

namespace App\Services\Table;

use App\Enums\Auth\StaffPermission;
use App\Enums\Auth\UserRole;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentTransactionStatus;
use App\Enums\Table\DiningSessionStatus;
use App\Enums\Table\ReservationStatus;
use App\Enums\Table\SplitBillStatus;
use App\Enums\Table\TableStatus;
use App\Events\Kds\KitchenTicketUpdated;
use App\Events\Table\DiningSessionUpdated;
use App\Events\Table\TableStateUpdated;
use App\Models\Auth\User;
use App\Models\Kds\KitchenTicket;
use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use App\Models\Table\BillPaymentAllocation;
use App\Models\Table\DiningSession;
use App\Models\Table\DiningSessionTable;
use App\Models\Table\DiningTable;
use App\Models\Table\SplitBill;
use App\Models\Table\TableMerge;
use App\Models\Table\TableReservation;
use App\Models\Table\TableTransfer;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Order\OrderService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DiningSessionService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly DiningTableService $tableService,
        private readonly OrderService $orderService,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function paginateSessions(User $actor, array $filters = []): LengthAwarePaginator
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::TableView);

        $query = DiningSession::query()
            ->where('restaurant_id', $restaurant->id)
            ->with([
                'primaryTable.floor',
                'waiter:id,name,email,staff_role',
                'startedBy:id,name',
                'closedBy:id,name',
                'activeSessionTables.table',
                'orders.items',
                'orders.kitchenTicket.items.station',
                'payments',
                'splitBills',
            ])
            ->latest('started_at')
            ->latest('id');

        if (! empty($filters['status'])) {
            $status = DiningSessionStatus::tryFrom(strtoupper((string) $filters['status']));
            if ($status !== null) {
                $query->where('status', $status->value);
            }
        } elseif (filter_var($filters['active_only'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereIn('status', DiningSessionStatus::activeValues());
        }

        if (! empty($filters['table_id'])) {
            $tableId = (int) $filters['table_id'];
            $query->whereHas('sessionTables', fn ($q) => $q->where('dining_table_id', $tableId)->where('status', 'ACTIVE'));
        }

        if (! empty($filters['waiter_user_id'])) {
            $query->where('waiter_user_id', (int) $filters['waiter_user_id']);
        }

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $escaped = addcslashes($q, '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function ($builder) use ($operator, $pattern): void {
                $builder
                    ->where('session_number', $operator, $pattern)
                    ->orWhere('customer_name', $operator, $pattern)
                    ->orWhere('customer_phone', $operator, $pattern)
                    ->orWhereHas('primaryTable', fn ($tq) => $tq->where('table_number', $operator, $pattern));
            });
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 60);
        $page = max((int) ($filters['page'] ?? 1), 1);

        return $query->paginate(perPage: $perPage, page: $page);
    }

    /**
     * @throws AuthorizationException
     */
    public function loadDetail(User $actor, DiningSession $session): DiningSession
    {
        $session->loadMissing('restaurant');
        $this->permissions->authorize($actor, $session->restaurant, StaffPermission::TableView);

        return $session->load([
            'restaurant',
            'primaryTable.floor',
            'reservation',
            'waiter:id,name,email,staff_role',
            'customer:id,name,email,phone',
            'startedBy:id,name',
            'closedBy:id,name',
            'sessionTables.table.floor',
            'orders.restaurant',
            'orders.items.kitchenTicketItem.station',
            'orders.kitchenTicket.items.station',
            'orders.originTable',
            'orders.diningTable',
            'orders.payments',
            'payments.cashier:id,name',
            'payments.verifiedBy:id,name',
            'splitBills.items.orderItem',
            'splitBills.payments',
            'transfers.fromTable',
            'transfers.toTable',
            'transfers.transferredBy:id,name',
            'merges.primaryTable',
            'merges.mergedBy:id,name',
        ]);
    }

    /**
     * Seat guests and start an active dining session / open tab atomically.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function startSession(User $actor, array $payload): DiningSession
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::TableStartSession);

        if (! ($restaurant->dine_in_enabled ?? true)) {
            throw ValidationException::withMessages([
                'dine_in' => ['Dine-in service is currently disabled in shop settings.'],
            ]);
        }

        $guestCount = (int) ($payload['guest_count'] ?? 0);
        if ($guestCount < 1) {
            throw ValidationException::withMessages([
                'guest_count' => ['Guest count must be at least 1.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $restaurant, $payload, $guestCount): DiningSession {
            /** @var ?DiningTable $table */
            $table = DiningTable::query()
                ->where('restaurant_id', $restaurant->id)
                ->lockForUpdate()
                ->find((int) ($payload['dining_table_id'] ?? 0));

            if ($table === null) {
                throw ValidationException::withMessages([
                    'dining_table_id' => ['Selected dining table does not exist for this restaurant.'],
                ]);
            }

            $currentStatus = $table->status instanceof TableStatus ? $table->status : TableStatus::from((string) $table->status);

            if (! $table->is_active || $currentStatus === TableStatus::Inactive) {
                throw ValidationException::withMessages([
                    'dining_table_id' => ['Inactive tables cannot start a dining session.'],
                ]);
            }

            if ($currentStatus === TableStatus::WaitingForCleaning) {
                throw ValidationException::withMessages([
                    'dining_table_id' => ['Table is waiting for cleaning before seating new guests.'],
                ]);
            }

            if ($table->current_session_id !== null || in_array($currentStatus, [TableStatus::Occupied, TableStatus::BillRequested], true)) {
                throw ValidationException::withMessages([
                    'dining_table_id' => ['Table is already occupied by an active dining session.'],
                ]);
            }

            $alreadyAttached = DiningSessionTable::query()
                ->where('dining_table_id', $table->id)
                ->where('status', 'ACTIVE')
                ->exists();

            if ($alreadyAttached) {
                throw ValidationException::withMessages([
                    'dining_table_id' => ['Table is already attached to another active dining session.'],
                ]);
            }

            $reservation = null;
            if (! empty($payload['reservation_id'])) {
                /** @var ?TableReservation $reservation */
                $reservation = TableReservation::query()
                    ->where('restaurant_id', $restaurant->id)
                    ->lockForUpdate()
                    ->find((int) $payload['reservation_id']);

                if ($reservation === null) {
                    throw ValidationException::withMessages([
                        'reservation_id' => ['Reservation does not belong to this restaurant.'],
                    ]);
                }

                $resStatus = $reservation->status instanceof ReservationStatus ? $reservation->status : ReservationStatus::from((string) $reservation->status);
                if (! in_array($resStatus, [ReservationStatus::Pending, ReservationStatus::Confirmed, ReservationStatus::CheckedIn], true)) {
                    throw ValidationException::withMessages([
                        'reservation_id' => ["Cannot seat a reservation with status {$resStatus->value}."],
                    ]);
                }
            } elseif ($currentStatus === TableStatus::Reserved) {
                $checkedInHolding = TableReservation::query()
                    ->where('dining_table_id', $table->id)
                    ->whereIn('status', [ReservationStatus::CheckedIn->value, ReservationStatus::Confirmed->value])
                    ->where('starts_at', '<=', now()->addMinutes(45))
                    ->where('ends_at', '>', now())
                    ->exists();

                if ($checkedInHolding) {
                    throw ValidationException::withMessages([
                        'dining_table_id' => ['Table is reserved for an upcoming or checked-in guest. Seat via reservation check-in instead.'],
                    ]);
                }
            }

            $waiterId = null;
            if (! empty($payload['waiter_user_id'])) {
                $waiter = User::query()->find((int) $payload['waiter_user_id']);
                if ($waiter === null || ! $waiter->canManageRestaurant($restaurant)) {
                    throw ValidationException::withMessages([
                        'waiter_user_id' => ['Assigned waiter must belong to this restaurant.'],
                    ]);
                }
                $waiterId = $waiter->id;
            } elseif ($actor->role === UserRole::RestaurantStaff) {
                $waiterId = $actor->id;
            }

            $customerId = ! empty($payload['customer_user_id']) ? (int) $payload['customer_user_id'] : $reservation?->customer_user_id;
            $customerName = filled($payload['customer_name'] ?? null)
                ? trim((string) $payload['customer_name'])
                : $reservation?->customer_name;
            $customerPhone = filled($payload['customer_phone'] ?? null)
                ? trim((string) $payload['customer_phone'])
                : $reservation?->customer_phone;

            $session = DiningSession::query()->create([
                'session_number' => 'SES-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                'restaurant_id' => $restaurant->id,
                'primary_table_id' => $table->id,
                'reservation_id' => $reservation?->id,
                'guest_count' => $guestCount,
                'waiter_user_id' => $waiterId,
                'customer_user_id' => $customerId,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'status' => DiningSessionStatus::Open->value,
                'started_by_user_id' => $actor->id,
                'started_at' => now(),
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : $reservation?->special_requests,
            ]);

            DiningSessionTable::query()->create([
                'dining_session_id' => $session->id,
                'dining_table_id' => $table->id,
                'restaurant_id' => $restaurant->id,
                'is_primary' => true,
                'status' => 'ACTIVE',
                'attached_at' => now(),
                'attached_by_user_id' => $actor->id,
            ]);

            $table->update([
                'status' => TableStatus::Occupied->value,
                'current_session_id' => $session->id,
            ]);

            $this->tableService->recordStatusHistory(
                table: $table,
                previousStatus: $currentStatus->value,
                newStatus: TableStatus::Occupied->value,
                actor: $actor,
                sessionId: $session->id,
                reason: $reservation !== null
                    ? "Seated reservation {$reservation->reservation_number}"
                    : "Started dining session {$session->session_number} ({$guestCount} guests)",
            );

            if ($reservation !== null) {
                $reservation->update([
                    'status' => ReservationStatus::Seated->value,
                    'dining_table_id' => $table->id,
                    'dining_session_id' => $session->id,
                    'seated_at' => now(),
                ]);
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'dining_session.started',
                entityType: 'dining_session',
                entityId: $session->id,
                previousState: null,
                newState: [
                    'sessionNumber' => $session->session_number,
                    'tableNumber' => $table->table_number,
                    'guestCount' => $guestCount,
                    'waiterUserId' => $waiterId,
                ],
                requestReference: $session->session_number,
            );

            $loaded = $this->loadDetail($actor, $session->refresh());
            DB::afterCommit(function () use ($loaded, $table): void {
                event(new DiningSessionUpdated($loaded, 'started'));
                event(new TableStateUpdated($table->refresh(), 'occupied'));
            });

            return $loaded;
        });
    }

    /**
     * Update guest count, waiter assignment, customer info, or notes on an active session.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateSession(User $actor, DiningSession $session, array $payload): DiningSession
    {
        $session->loadMissing('restaurant');
        $this->permissions->authorize($actor, $session->restaurant, StaffPermission::DineInManage, StaffPermission::WaiterManageOrders);

        return DB::transaction(function () use ($actor, $session, $payload): DiningSession {
            /** @var DiningSession $locked */
            $locked = DiningSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $status = $locked->status instanceof DiningSessionStatus ? $locked->status : DiningSessionStatus::from((string) $locked->status);
            if (! $status->isActive()) {
                throw ValidationException::withMessages([
                    'session' => ["Cannot update a session with status {$status->value}."],
                ]);
            }

            $updates = [];
            if (isset($payload['guest_count'])) {
                $updates['guest_count'] = max(1, (int) $payload['guest_count']);
            }
            if (array_key_exists('waiter_user_id', $payload)) {
                if ($payload['waiter_user_id'] === null) {
                    $updates['waiter_user_id'] = null;
                } else {
                    $waiter = User::query()->find((int) $payload['waiter_user_id']);
                    if ($waiter === null || ! $waiter->canManageRestaurant($session->restaurant)) {
                        throw ValidationException::withMessages([
                            'waiter_user_id' => ['Assigned waiter must belong to this restaurant.'],
                        ]);
                    }
                    $updates['waiter_user_id'] = $waiter->id;
                }
            }
            foreach (['customer_name', 'customer_phone', 'notes'] as $col) {
                if (array_key_exists($col, $payload)) {
                    $updates[$col] = filled($payload[$col]) ? trim((string) $payload[$col]) : null;
                }
            }

            $locked->update($updates);
            $loaded = $this->loadDetail($actor, $locked->refresh());
            DB::afterCommit(fn () => event(new DiningSessionUpdated($loaded, 'updated')));

            return $loaded;
        });
    }

    /**
     * Place another order round under an existing dining session using OrderService.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function addOrderToSession(User $actor, DiningSession $session, array $payload): Order
    {
        $session->loadMissing('restaurant');
        $this->permissions->authorize($actor, $session->restaurant, StaffPermission::WaiterManageOrders, StaffPermission::DineInManage);

        $orderPayload = array_merge($payload, [
            'restaurant_slug' => $session->restaurant->slug,
            'fulfilment' => FulfilmentType::DineIn->value,
            'dining_session_id' => $session->id,
        ]);

        return $this->orderService->placeOrder($actor, $orderPayload, OrderChannel::Pos);
    }

    /**
     * Request the bill for an open dining session.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function requestBill(User $actor, DiningSession $session): DiningSession
    {
        $session->loadMissing('restaurant');
        $this->permissions->authorize($actor, $session->restaurant, StaffPermission::WaiterManageOrders, StaffPermission::DineInManage);

        return DB::transaction(function () use ($actor, $session): DiningSession {
            /** @var DiningSession $locked */
            $locked = DiningSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status instanceof DiningSessionStatus ? $locked->status : DiningSessionStatus::from((string) $locked->status);

            if (! in_array($current, [DiningSessionStatus::Open, DiningSessionStatus::BillRequested], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot request bill for session in status {$current->value}."],
                ]);
            }

            $locked->update([
                'status' => DiningSessionStatus::BillRequested->value,
                'bill_requested_at' => $locked->bill_requested_at ?? now(),
            ]);

            $tableIds = DiningSessionTable::query()
                ->where('dining_session_id', $locked->id)
                ->where('status', 'ACTIVE')
                ->pluck('dining_table_id')
                ->all();

            $tables = DiningTable::query()->whereIn('id', $tableIds)->lockForUpdate()->get();
            foreach ($tables as $tbl) {
                $prevTbl = $tbl->status instanceof TableStatus ? $tbl->status->value : (string) $tbl->status;
                if ($prevTbl !== TableStatus::BillRequested->value) {
                    $tbl->update(['status' => TableStatus::BillRequested->value]);
                    $this->tableService->recordStatusHistory($tbl, $prevTbl, TableStatus::BillRequested->value, $actor, $locked->id, 'Bill requested');
                }
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'dining_session.bill_requested',
                entityType: 'dining_session',
                entityId: $locked->id,
                previousState: ['status' => $current->value],
                newState: ['status' => DiningSessionStatus::BillRequested->value],
                requestReference: $locked->session_number,
            );

            $loaded = $this->loadDetail($actor, $locked->refresh());
            DB::afterCommit(function () use ($loaded, $tables): void {
                event(new DiningSessionUpdated($loaded, 'bill_requested'));
                foreach ($tables as $t) {
                    event(new TableStateUpdated($t->refresh(), 'bill_requested'));
                }
            });

            return $loaded;
        });
    }

    /**
     * Reopen tab from BILL_REQUESTED back to OPEN when guests order additional items.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function reopenTab(User $actor, DiningSession $session): DiningSession
    {
        $session->loadMissing('restaurant');
        $this->permissions->authorize($actor, $session->restaurant, StaffPermission::WaiterManageOrders, StaffPermission::DineInManage);

        return DB::transaction(function () use ($actor, $session): DiningSession {
            /** @var DiningSession $locked */
            $locked = DiningSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status instanceof DiningSessionStatus ? $locked->status : DiningSessionStatus::from((string) $locked->status);

            if ($current !== DiningSessionStatus::BillRequested) {
                throw ValidationException::withMessages([
                    'status' => ["Only BILL_REQUESTED sessions can reopen tab (current: {$current->value})."],
                ]);
            }

            $locked->update(['status' => DiningSessionStatus::Open->value]);

            $tableIds = DiningSessionTable::query()
                ->where('dining_session_id', $locked->id)
                ->where('status', 'ACTIVE')
                ->pluck('dining_table_id')
                ->all();

            $tables = DiningTable::query()->whereIn('id', $tableIds)->lockForUpdate()->get();
            foreach ($tables as $tbl) {
                $prevTbl = $tbl->status instanceof TableStatus ? $tbl->status->value : (string) $tbl->status;
                if ($prevTbl !== TableStatus::Occupied->value) {
                    $tbl->update(['status' => TableStatus::Occupied->value]);
                    $this->tableService->recordStatusHistory($tbl, $prevTbl, TableStatus::Occupied->value, $actor, $locked->id, 'Tab reopened');
                }
            }

            $loaded = $this->loadDetail($actor, $locked->refresh());
            DB::afterCommit(function () use ($loaded, $tables): void {
                event(new DiningSessionUpdated($loaded, 'reopened'));
                foreach ($tables as $t) {
                    event(new TableStateUpdated($t->refresh(), 'occupied'));
                }
            });

            return $loaded;
        });
    }

    /**
     * Transfer an active dining session from its current primary table to an available destination table.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function transferTable(
        User $actor,
        DiningSession $session,
        DiningTable $destinationTable,
        string $reason,
        ?int $newWaiterUserId = null,
    ): TableTransfer {
        $session->loadMissing('restaurant');
        $this->permissions->authorize($actor, $session->restaurant, StaffPermission::TableTransfer);

        if ((int) $destinationTable->restaurant_id !== (int) $session->restaurant_id) {
            throw new AuthorizationException('Cannot transfer a dining session to a table in another restaurant.');
        }

        if ((int) $destinationTable->id === (int) $session->primary_table_id) {
            throw ValidationException::withMessages([
                'to_table_id' => ['Destination table must differ from the current table.'],
            ]);
        }

        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => ['A transfer reason is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $session, $destinationTable, $reason, $newWaiterUserId): TableTransfer {
            /** @var DiningSession $lockedSession */
            $lockedSession = DiningSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $sessionStatus = $lockedSession->status instanceof DiningSessionStatus
                ? $lockedSession->status
                : DiningSessionStatus::from((string) $lockedSession->status);

            if (! $sessionStatus->isActive()) {
                throw ValidationException::withMessages([
                    'session' => ["Cannot transfer a session with status {$sessionStatus->value}."],
                ]);
            }

            // Lock source and destination tables in ascending ID order to eliminate deadlocks
            $tableIdsToLock = [$lockedSession->primary_table_id, $destinationTable->id];
            sort($tableIdsToLock);
            $lockedTables = DiningTable::query()
                ->whereIn('id', $tableIdsToLock)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var DiningTable $fromTable */
            $fromTable = $lockedTables->get($lockedSession->primary_table_id);
            /** @var DiningTable $toTable */
            $toTable = $lockedTables->get($destinationTable->id);

            $destStatus = $toTable->status instanceof TableStatus ? $toTable->status : TableStatus::from((string) $toTable->status);
            if (! $toTable->is_active || $destStatus !== TableStatus::Available || $toTable->current_session_id !== null) {
                throw ValidationException::withMessages([
                    'to_table_id' => ["Destination table {$toTable->table_number} is not AVAILABLE for transfer (status: {$destStatus->value}). Use merge for occupied tables."],
                ]);
            }

            $destAlreadyActive = DiningSessionTable::query()
                ->where('dining_table_id', $toTable->id)
                ->where('status', 'ACTIVE')
                ->exists();
            if ($destAlreadyActive) {
                throw ValidationException::withMessages([
                    'to_table_id' => ["Destination table {$toTable->table_number} is already attached to an active session."],
                ]);
            }

            $fromWaiterId = $lockedSession->waiter_user_id;
            $toWaiterId = $fromWaiterId;
            if ($newWaiterUserId !== null) {
                $newWaiter = User::query()->find($newWaiterUserId);
                if ($newWaiter === null || ! $newWaiter->canManageRestaurant($session->restaurant)) {
                    throw ValidationException::withMessages([
                        'waiter_user_id' => ['Reassigned waiter must belong to this restaurant.'],
                    ]);
                }
                $toWaiterId = $newWaiter->id;
            }

            // Detach old primary table link
            DiningSessionTable::query()
                ->where('dining_session_id', $lockedSession->id)
                ->where('dining_table_id', $fromTable->id)
                ->where('status', 'ACTIVE')
                ->update([
                    'is_primary' => false,
                    'status' => 'TRANSFERRED_OUT',
                    'detached_at' => now(),
                    'detached_by_user_id' => $actor->id,
                    'notes' => trim($reason),
                ]);

            // Attach destination table as new primary
            DiningSessionTable::query()->create([
                'dining_session_id' => $lockedSession->id,
                'dining_table_id' => $toTable->id,
                'restaurant_id' => $lockedSession->restaurant_id,
                'is_primary' => true,
                'status' => 'ACTIVE',
                'attached_at' => now(),
                'attached_by_user_id' => $actor->id,
                'notes' => "Transferred from {$fromTable->table_number}",
            ]);

            $hasOrders = Order::query()->where('dining_session_id', $lockedSession->id)->exists();
            $fromNextStatus = $hasOrders ? TableStatus::WaitingForCleaning : TableStatus::Available;
            $prevFromStatus = $fromTable->status instanceof TableStatus ? $fromTable->status->value : (string) $fromTable->status;

            $fromTable->update([
                'current_session_id' => null,
                'status' => $fromNextStatus->value,
            ]);

            $toNextStatus = $sessionStatus === DiningSessionStatus::BillRequested
                ? TableStatus::BillRequested
                : TableStatus::Occupied;

            $toTable->update([
                'current_session_id' => $lockedSession->id,
                'status' => $toNextStatus->value,
            ]);

            $lockedSession->update([
                'primary_table_id' => $toTable->id,
                'waiter_user_id' => $toWaiterId,
            ]);

            // Update current dining_table_id on orders while NEVER mutating origin_table_id or recreating orders/payments/tickets!
            Order::query()
                ->where('dining_session_id', $lockedSession->id)
                ->update(['dining_table_id' => $toTable->id]);

            if ($lockedSession->reservation_id !== null) {
                TableReservation::query()
                    ->whereKey($lockedSession->reservation_id)
                    ->update(['dining_table_id' => $toTable->id]);
            }

            $transfer = TableTransfer::query()->create([
                'restaurant_id' => $lockedSession->restaurant_id,
                'dining_session_id' => $lockedSession->id,
                'from_table_id' => $fromTable->id,
                'to_table_id' => $toTable->id,
                'transferred_by_user_id' => $actor->id,
                'from_waiter_user_id' => $fromWaiterId,
                'to_waiter_user_id' => $toWaiterId,
                'reason' => trim($reason),
                'transferred_at' => now(),
            ]);

            $this->tableService->recordStatusHistory(
                $fromTable,
                $prevFromStatus,
                $fromNextStatus->value,
                $actor,
                $lockedSession->id,
                "Transferred session {$lockedSession->session_number} to {$toTable->table_number}: ".trim($reason),
            );

            $this->tableService->recordStatusHistory(
                $toTable,
                TableStatus::Available->value,
                $toNextStatus->value,
                $actor,
                $lockedSession->id,
                "Received transferred session {$lockedSession->session_number} from {$fromTable->table_number}",
            );

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedSession->restaurant_id,
                action: 'table.transferred',
                entityType: 'dining_session',
                entityId: $lockedSession->id,
                previousState: ['tableId' => $fromTable->id, 'tableNumber' => $fromTable->table_number],
                newState: ['tableId' => $toTable->id, 'tableNumber' => $toTable->table_number],
                reason: trim($reason),
                requestReference: $lockedSession->session_number,
            );

            $ticketsToNotify = KitchenTicket::query()
                ->whereHas('order', fn ($q) => $q->where('dining_session_id', $lockedSession->id))
                ->get();

            DB::afterCommit(function () use ($lockedSession, $fromTable, $toTable, $ticketsToNotify): void {
                event(new DiningSessionUpdated($lockedSession->refresh(), 'transferred'));
                event(new TableStateUpdated($fromTable->refresh(), 'transferred_out'));
                event(new TableStateUpdated($toTable->refresh(), 'transferred_in'));
                foreach ($ticketsToNotify as $tk) {
                    event(new KitchenTicketUpdated($tk->refresh(), 'table_transferred'));
                }
            });

            return $transfer->load(['fromTable', 'toTable', 'transferredBy:id,name', 'session.primaryTable']);
        });
    }

    /**
     * Merge one or more secondary tables (occupied or available) into a primary active table/session.
     *
     * @param  list<int>  $secondaryTableIds
     *
     * @throws AuthorizationException|ValidationException
     */
    public function mergeTables(
        User $actor,
        DiningTable $primaryTable,
        array $secondaryTableIds,
        string $reason,
    ): TableMerge {
        $primaryTable->loadMissing('restaurant');
        $this->permissions->authorize($actor, $primaryTable->restaurant, StaffPermission::TableMerge);

        $secondaryIds = array_values(array_unique(array_filter(
            array_map('intval', $secondaryTableIds),
            static fn (int $id): bool => $id > 0 && $id !== (int) $primaryTable->id
        )));

        if ($secondaryIds === []) {
            throw ValidationException::withMessages([
                'secondary_table_ids' => ['Select at least one other table to merge.'],
            ]);
        }

        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => ['A merge reason is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $primaryTable, $secondaryIds, $reason): TableMerge {
            $allTableIds = array_merge([(int) $primaryTable->id], $secondaryIds);
            sort($allTableIds);

            $lockedTables = DiningTable::query()
                ->where('restaurant_id', $primaryTable->restaurant_id)
                ->whereIn('id', $allTableIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($lockedTables->count() !== count($allTableIds)) {
                throw ValidationException::withMessages([
                    'secondary_table_ids' => ['All tables to merge must belong to the same restaurant.'],
                ]);
            }

            /** @var DiningTable $lockedPrimary */
            $lockedPrimary = $lockedTables->get($primaryTable->id);
            $primaryTableStatus = $lockedPrimary->status instanceof TableStatus ? $lockedPrimary->status : TableStatus::from((string) $lockedPrimary->status);

            if (! $lockedPrimary->is_active || $lockedPrimary->current_session_id === null) {
                throw ValidationException::withMessages([
                    'primary_table_id' => ['Primary table must be active and have an open dining session before merging.'],
                ]);
            }

            if (in_array($primaryTableStatus, [TableStatus::Inactive, TableStatus::WaitingForCleaning], true)) {
                throw ValidationException::withMessages([
                    'primary_table_id' => ["Primary table cannot be merged in status {$primaryTableStatus->value}."],
                ]);
            }

            // Collect all active sessions to lock in ascending ID order
            $sessionIds = [$lockedPrimary->current_session_id];
            foreach ($secondaryIds as $secId) {
                /** @var DiningTable $sec */
                $sec = $lockedTables->get($secId);
                if ($sec->current_session_id !== null) {
                    $sessionIds[] = (int) $sec->current_session_id;
                }
            }
            $sessionIds = array_values(array_unique($sessionIds));
            sort($sessionIds);

            $lockedSessions = DiningSession::query()
                ->where('restaurant_id', $primaryTable->restaurant_id)
                ->whereIn('id', $sessionIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var DiningSession $primarySession */
            $primarySession = $lockedSessions->get($lockedPrimary->current_session_id);
            $primarySessionStatus = $primarySession->status instanceof DiningSessionStatus
                ? $primarySession->status
                : DiningSessionStatus::from((string) $primarySession->status);

            if (! in_array($primarySessionStatus, [DiningSessionStatus::Open, DiningSessionStatus::BillRequested], true)) {
                throw ValidationException::withMessages([
                    'primary_table_id' => ["Primary session cannot merge while in status {$primarySessionStatus->value}."],
                ]);
            }

            // Validate every secondary table & optional secondary session
            $absorbedSessionIds = [];
            $snapshotSecondary = [];
            $addedGuests = 0;

            foreach ($secondaryIds as $secId) {
                /** @var DiningTable $sec */
                $sec = $lockedTables->get($secId);
                $secStatus = $sec->status instanceof TableStatus ? $sec->status : TableStatus::from((string) $sec->status);

                if (! $sec->is_active || in_array($secStatus, [TableStatus::Inactive, TableStatus::WaitingForCleaning], true)) {
                    throw ValidationException::withMessages([
                        'secondary_table_ids' => ["Table {$sec->table_number} cannot be merged while {$secStatus->value}."],
                    ]);
                }

                if ($secStatus === TableStatus::Reserved) {
                    throw ValidationException::withMessages([
                        'secondary_table_ids' => ["Table {$sec->table_number} is reserved and cannot be merged."],
                    ]);
                }

                if ((int) $sec->current_session_id === (int) $primarySession->id) {
                    throw ValidationException::withMessages([
                        'secondary_table_ids' => ["Table {$sec->table_number} is already part of this session."],
                    ]);
                }

                if ($sec->current_session_id !== null) {
                    /** @var DiningSession $secSession */
                    $secSession = $lockedSessions->get($sec->current_session_id);
                    $secSessionStatus = $secSession->status instanceof DiningSessionStatus
                        ? $secSession->status
                        : DiningSessionStatus::from((string) $secSession->status);

                    if (! in_array($secSessionStatus, [DiningSessionStatus::Open, DiningSessionStatus::BillRequested], true)) {
                        throw ValidationException::withMessages([
                            'secondary_table_ids' => ["Session on table {$sec->table_number} has status {$secSessionStatus->value} and cannot be merged."],
                        ]);
                    }

                    $hasActiveSplitPayment = SplitBill::query()
                        ->where('dining_session_id', $secSession->id)
                        ->whereIn('status', [SplitBillStatus::Processing->value, SplitBillStatus::PartiallyPaid->value, SplitBillStatus::Paid->value])
                        ->exists();

                    if ($hasActiveSplitPayment) {
                        throw ValidationException::withMessages([
                            'secondary_table_ids' => ["Table {$sec->table_number} already has split-bill payments; reset or complete them before merging."],
                        ]);
                    }

                    $absorbedSessionIds[] = $secSession->id;
                    $addedGuests += (int) $secSession->guest_count;

                    $movedOrderIds = Order::query()
                        ->where('dining_session_id', $secSession->id)
                        ->pluck('id')
                        ->all();

                    $snapshotSecondary[] = [
                        'tableId' => $sec->id,
                        'tableNumber' => $sec->table_number,
                        'absorbedSessionId' => $secSession->id,
                        'absorbedSessionNumber' => $secSession->session_number,
                        'guestCount' => $secSession->guest_count,
                        'movedOrderIds' => $movedOrderIds,
                    ];

                    // Void any unpaid split bills on the absorbed session so primary session stays consistent
                    SplitBill::query()
                        ->where('dining_session_id', $secSession->id)
                        ->where('status', SplitBillStatus::Unpaid->value)
                        ->update(['status' => SplitBillStatus::Voided->value]);

                    // Consolidate orders, payments, allocations, and reservation links without erasing origin_table_id or origin_dining_session_id!
                    Order::query()
                        ->where('dining_session_id', $secSession->id)
                        ->update([
                            'dining_session_id' => $primarySession->id,
                            'dining_table_id' => $lockedPrimary->id,
                        ]);

                    OrderPayment::query()
                        ->where('dining_session_id', $secSession->id)
                        ->update(['dining_session_id' => $primarySession->id]);

                    BillPaymentAllocation::query()
                        ->where('dining_session_id', $secSession->id)
                        ->update(['dining_session_id' => $primarySession->id]);

                    if ($secSession->reservation_id !== null) {
                        TableReservation::query()
                            ->whereKey($secSession->reservation_id)
                            ->update(['dining_session_id' => $primarySession->id]);
                    }

                    // Detach absorbed session's active table rows cleanly
                    DiningSessionTable::query()
                        ->where('dining_session_id', $secSession->id)
                        ->where('status', 'ACTIVE')
                        ->update([
                            'is_primary' => false,
                            'status' => 'MERGED',
                            'detached_at' => now(),
                            'detached_by_user_id' => $actor->id,
                            'notes' => "Merged into {$primarySession->session_number}",
                        ]);

                    $secSession->update([
                        'status' => DiningSessionStatus::Merged->value,
                        'merged_into_session_id' => $primarySession->id,
                        'closed_at' => now(),
                        'closed_by_user_id' => $actor->id,
                    ]);
                } else {
                    $snapshotSecondary[] = [
                        'tableId' => $sec->id,
                        'tableNumber' => $sec->table_number,
                        'absorbedSessionId' => null,
                    ];
                }

                // Attach secondary table to primary session as an active group table
                DiningSessionTable::query()->create([
                    'dining_session_id' => $primarySession->id,
                    'dining_table_id' => $sec->id,
                    'restaurant_id' => $primarySession->restaurant_id,
                    'is_primary' => false,
                    'status' => 'ACTIVE',
                    'attached_at' => now(),
                    'attached_by_user_id' => $actor->id,
                    'notes' => "Merged with primary table {$lockedPrimary->table_number}",
                ]);

                $targetTableStatus = $primarySessionStatus === DiningSessionStatus::BillRequested
                    ? TableStatus::BillRequested->value
                    : TableStatus::Occupied->value;

                $sec->update([
                    'current_session_id' => $primarySession->id,
                    'status' => $targetTableStatus,
                ]);

                $this->tableService->recordStatusHistory(
                    $sec,
                    $secStatus->value,
                    $targetTableStatus,
                    $actor,
                    $primarySession->id,
                    "Merged with {$lockedPrimary->table_number}: ".trim($reason),
                );
            }

            if ($addedGuests > 0) {
                $primarySession->update([
                    'guest_count' => (int) $primarySession->guest_count + $addedGuests,
                ]);
            }

            $merge = TableMerge::query()->create([
                'restaurant_id' => $primarySession->restaurant_id,
                'primary_session_id' => $primarySession->id,
                'primary_table_id' => $lockedPrimary->id,
                'secondary_table_ids' => $secondaryIds,
                'absorbed_session_ids' => $absorbedSessionIds,
                'merged_by_user_id' => $actor->id,
                'reason' => trim($reason),
                'details' => [
                    'primaryTableNumber' => $lockedPrimary->table_number,
                    'secondary' => $snapshotSecondary,
                    'consolidatedGuestCount' => $primarySession->refresh()->guest_count,
                ],
                'merged_at' => now(),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $primarySession->restaurant_id,
                action: 'table.merged',
                entityType: 'dining_session',
                entityId: $primarySession->id,
                previousState: ['absorbedSessionIds' => $absorbedSessionIds],
                newState: [
                    'primaryTableId' => $lockedPrimary->id,
                    'secondaryTableIds' => $secondaryIds,
                    'guestCount' => $primarySession->guest_count,
                ],
                reason: trim($reason),
                requestReference: $primarySession->session_number,
            );

            $ticketsToNotify = KitchenTicket::query()
                ->whereHas('order', fn ($q) => $q->where('dining_session_id', $primarySession->id))
                ->get();

            DB::afterCommit(function () use ($primarySession, $lockedTables, $ticketsToNotify): void {
                event(new DiningSessionUpdated($primarySession->refresh(), 'merged'));
                foreach ($lockedTables as $tbl) {
                    event(new TableStateUpdated($tbl->refresh(), 'merged'));
                }
                foreach ($ticketsToNotify as $tk) {
                    event(new KitchenTicketUpdated($tk->refresh(), 'table_merged'));
                }
            });

            return $merge->load(['primaryTable', 'mergedBy:id,name', 'primarySession.activeSessionTables.table']);
        });
    }

    /**
     * Close a settled dining session and move all attached tables to WAITING_FOR_CLEANING.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function closeSession(User $actor, DiningSession $session, ?string $overrideReason = null): DiningSession
    {
        $session->loadMissing('restaurant');
        $this->permissions->authorize($actor, $session->restaurant, StaffPermission::TableCloseSession);

        return DB::transaction(function () use ($actor, $session, $overrideReason): DiningSession {
            /** @var DiningSession $locked */
            $locked = DiningSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status instanceof DiningSessionStatus ? $locked->status : DiningSessionStatus::from((string) $locked->status);

            if (! $current->isActive()) {
                throw ValidationException::withMessages([
                    'status' => ["Session is already {$current->value}."],
                ]);
            }

            // Lock orders on this session
            $orders = Order::query()
                ->where('dining_session_id', $locked->id)
                ->lockForUpdate()
                ->get();

            $hasPendingDigital = OrderPayment::query()
                ->where('dining_session_id', $locked->id)
                ->whereIn('status', [PaymentTransactionStatus::Pending->value, PaymentTransactionStatus::Processing->value])
                ->exists();

            if (! $hasPendingDigital && $orders->isNotEmpty()) {
                $hasPendingDigital = OrderPayment::query()
                    ->whereIn('order_id', $orders->pluck('id'))
                    ->whereIn('status', [PaymentTransactionStatus::Pending->value, PaymentTransactionStatus::Processing->value])
                    ->exists();
            }

            if ($hasPendingDigital) {
                throw ValidationException::withMessages([
                    'payment' => ['Cannot close dining session while digital payments are still pending verification.'],
                ]);
            }

            $locked->setRelation('orders', $orders);
            $summary = $locked->financialSummary();

            if ($summary['outstandingBalance'] > 0.0) {
                $canOverride = $this->scope->isManagerOrAbove($actor) || $actor->staff_role?->value === 'manager';
                if (! $canOverride || ! filled($overrideReason)) {
                    throw ValidationException::withMessages([
                        'balance' => ['Cannot close dining session with an unpaid balance ($'.number_format($summary['outstandingBalance'], 2).'). Collect payment first or provide an authorized manager override reason.'],
                    ]);
                }
            }

            $locked->update([
                'status' => DiningSessionStatus::Closed->value,
                'closed_by_user_id' => $actor->id,
                'closed_at' => now(),
                'close_override_reason' => filled($overrideReason) ? trim((string) $overrideReason) : null,
            ]);

            if ($locked->reservation_id !== null) {
                TableReservation::query()
                    ->whereKey($locked->reservation_id)
                    ->where('status', ReservationStatus::Seated->value)
                    ->update([
                        'status' => ReservationStatus::Completed->value,
                        'completed_at' => now(),
                    ]);
            }

            $attachedLinks = DiningSessionTable::query()
                ->where('dining_session_id', $locked->id)
                ->where('status', 'ACTIVE')
                ->lockForUpdate()
                ->get();

            $tableIds = $attachedLinks->pluck('dining_table_id')->all();
            if (! in_array($locked->primary_table_id, $tableIds, true)) {
                $tableIds[] = $locked->primary_table_id;
            }
            sort($tableIds);

            $tables = DiningTable::query()->whereIn('id', $tableIds)->lockForUpdate()->get();
            foreach ($tables as $tbl) {
                $prevTbl = $tbl->status instanceof TableStatus ? $tbl->status->value : (string) $tbl->status;
                $tbl->update([
                    'status' => TableStatus::WaitingForCleaning->value,
                    'current_session_id' => null,
                ]);
                $this->tableService->recordStatusHistory(
                    $tbl,
                    $prevTbl,
                    TableStatus::WaitingForCleaning->value,
                    $actor,
                    $locked->id,
                    "Session {$locked->session_number} closed; awaiting cleaning",
                );
            }

            DiningSessionTable::query()
                ->where('dining_session_id', $locked->id)
                ->where('status', 'ACTIVE')
                ->update([
                    'status' => 'RELEASED',
                    'detached_at' => now(),
                    'detached_by_user_id' => $actor->id,
                ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'dining_session.closed',
                entityType: 'dining_session',
                entityId: $locked->id,
                previousState: ['status' => $current->value],
                newState: [
                    'status' => DiningSessionStatus::Closed->value,
                    'total' => $summary['total'],
                    'paidAmount' => $summary['paidAmount'],
                    'outstandingBalance' => $summary['outstandingBalance'],
                ],
                reason: $overrideReason,
                requestReference: $locked->session_number,
            );

            $loaded = $this->loadDetail($actor, $locked->refresh());
            DB::afterCommit(function () use ($loaded, $tables): void {
                event(new DiningSessionUpdated($loaded, 'closed'));
                foreach ($tables as $t) {
                    event(new TableStateUpdated($t->refresh(), 'waiting_for_cleaning'));
                }
            });

            return $loaded;
        });
    }

    /**
     * Cancel an empty or unpaid session (blocks if settled payments exist).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function cancelSession(User $actor, DiningSession $session, string $reason): DiningSession
    {
        $session->loadMissing('restaurant');
        $this->permissions->authorize($actor, $session->restaurant, StaffPermission::TableCloseSession);

        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => ['A cancellation reason is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $session, $reason): DiningSession {
            /** @var DiningSession $locked */
            $locked = DiningSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status instanceof DiningSessionStatus ? $locked->status : DiningSessionStatus::from((string) $locked->status);

            if (! $current->isActive()) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot cancel a session with status {$current->value}."],
                ]);
            }

            $orders = Order::query()->where('dining_session_id', $locked->id)->lockForUpdate()->get();
            $locked->setRelation('orders', $orders);
            $summary = $locked->financialSummary();

            if ($summary['paidAmount'] > 0.0) {
                throw ValidationException::withMessages([
                    'payment' => ['Cannot cancel a session that already has settled payments. Refund payments first.'],
                ]);
            }

            $activeNonCancelled = $orders->filter(static fn (Order $o): bool => $o->status !== OrderStatus::Cancelled);
            if ($activeNonCancelled->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'orders' => ['Cancel active orders on this session before cancelling the session.'],
                ]);
            }

            $locked->update([
                'status' => DiningSessionStatus::Cancelled->value,
                'closed_by_user_id' => $actor->id,
                'closed_at' => now(),
                'close_override_reason' => trim($reason),
            ]);

            $tableIds = DiningSessionTable::query()
                ->where('dining_session_id', $locked->id)
                ->where('status', 'ACTIVE')
                ->pluck('dining_table_id')
                ->all();
            if (! in_array($locked->primary_table_id, $tableIds, true)) {
                $tableIds[] = $locked->primary_table_id;
            }

            $nextTableStatus = $orders->isEmpty() ? TableStatus::Available : TableStatus::WaitingForCleaning;
            $tables = DiningTable::query()->whereIn('id', $tableIds)->lockForUpdate()->get();
            foreach ($tables as $tbl) {
                $prev = $tbl->status instanceof TableStatus ? $tbl->status->value : (string) $tbl->status;
                $tbl->update([
                    'status' => $nextTableStatus->value,
                    'current_session_id' => null,
                ]);
                $this->tableService->recordStatusHistory($tbl, $prev, $nextTableStatus->value, $actor, $locked->id, trim($reason));
            }

            DiningSessionTable::query()
                ->where('dining_session_id', $locked->id)
                ->where('status', 'ACTIVE')
                ->update([
                    'status' => 'RELEASED',
                    'detached_at' => now(),
                    'detached_by_user_id' => $actor->id,
                ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'dining_session.cancelled',
                entityType: 'dining_session',
                entityId: $locked->id,
                previousState: ['status' => $current->value],
                newState: ['status' => DiningSessionStatus::Cancelled->value],
                reason: trim($reason),
                requestReference: $locked->session_number,
            );

            $loaded = $this->loadDetail($actor, $locked->refresh());
            DB::afterCommit(function () use ($loaded, $tables): void {
                event(new DiningSessionUpdated($loaded, 'cancelled'));
                foreach ($tables as $t) {
                    event(new TableStateUpdated($t->refresh(), 'released'));
                }
            });

            return $loaded;
        });
    }
}
