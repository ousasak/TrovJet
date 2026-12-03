<?php

namespace App\Services\Table;

use App\Enums\Auth\StaffPermission;
use App\Enums\Table\ReservationSource;
use App\Enums\Table\ReservationStatus;
use App\Enums\Table\TableStatus;
use App\Events\Table\ReservationUpdated;
use App\Events\Table\TableStateUpdated;
use App\Models\Auth\User;
use App\Models\Table\DiningSession;
use App\Models\Table\DiningTable;
use App\Models\Table\TableReservation;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TableReservationService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly DiningTableService $tableService,
        private readonly DiningSessionService $sessionService,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function listReservations(User $actor, array $filters = []): array
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::ReservationView);

        $tz = (string) config('app.timezone', 'Asia/Phnom_Penh');
        $query = TableReservation::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['table.floor', 'session', 'createdBy:id,name'])
            ->orderBy('starts_at')
            ->orderBy('id');

        if (! empty($filters['date'])) {
            $query->whereDate('reservation_date', (string) $filters['date']);
        } elseif (! empty($filters['date_from']) || ! empty($filters['date_to'])) {
            if (! empty($filters['date_from'])) {
                $query->whereDate('reservation_date', '>=', (string) $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $query->whereDate('reservation_date', '<=', (string) $filters['date_to']);
            }
        }

        if (! empty($filters['status'])) {
            $st = ReservationStatus::tryFrom(strtoupper((string) $filters['status']));
            if ($st !== null) {
                $query->where('status', $st->value);
            }
        }

        if (! empty($filters['dining_table_id'])) {
            $query->where('dining_table_id', (int) $filters['dining_table_id']);
        }

        if (! empty($filters['q'])) {
            $escaped = addcslashes(trim((string) $filters['q']), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function ($builder) use ($operator, $pattern): void {
                $builder
                    ->where('reservation_number', $operator, $pattern)
                    ->orWhere('customer_name', $operator, $pattern)
                    ->orWhere('customer_phone', $operator, $pattern);
            });
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 30), 1), 60);
        $page = max((int) ($filters['page'] ?? 1), 1);

        /** @var LengthAwarePaginator $paginator */
        $paginator = $query->paginate(perPage: $perPage, page: $page);

        // Monthly / range calendar summary counts
        $calendarDate = ! empty($filters['date'])
            ? Carbon::parse((string) $filters['date'], $tz)
            : now($tz);
        $monthStart = $calendarDate->copy()->startOfMonth()->toDateString();
        $monthEnd = $calendarDate->copy()->endOfMonth()->toDateString();

        $calendarRows = TableReservation::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereBetween('reservation_date', [$monthStart, $monthEnd])
            ->whereIn('status', ReservationStatus::activeValues())
            ->get(['reservation_date', 'guest_count', 'status']);

        $calendarSummary = [];
        foreach ($calendarRows as $row) {
            $d = $row->reservation_date instanceof \DateTimeInterface
                ? $row->reservation_date->format('Y-m-d')
                : (string) $row->reservation_date;
            if (! isset($calendarSummary[$d])) {
                $calendarSummary[$d] = ['date' => $d, 'count' => 0, 'guests' => 0];
            }
            $calendarSummary[$d]['count']++;
            $calendarSummary[$d]['guests'] += (int) $row->guest_count;
        }

        return [
            'paginator' => $paginator,
            'calendar' => array_values($calendarSummary),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createReservation(User $actor, array $payload): TableReservation
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::ReservationCreate);

        $tz = (string) config('app.timezone', 'Asia/Phnom_Penh');
        $date = (string) $payload['reservation_date'];
        $startTime = substr((string) $payload['start_time'], 0, 5);
        $duration = max(15, min(720, (int) ($payload['duration_minutes'] ?? 90)));
        $guestCount = max(1, (int) $payload['guest_count']);

        $startsAt = Carbon::parse("{$date} {$startTime}", $tz);
        $endsAt = $startsAt->copy()->addMinutes($duration);

        return DB::transaction(function () use ($actor, $restaurant, $payload, $date, $startTime, $duration, $guestCount, $startsAt, $endsAt): TableReservation {
            $tableId = ! empty($payload['dining_table_id']) ? (int) $payload['dining_table_id'] : null;
            $extraTableIds = is_array($payload['table_ids'] ?? null)
                ? array_values(array_unique(array_map('intval', $payload['table_ids'])))
                : [];
            if ($tableId !== null && ! in_array($tableId, $extraTableIds, true)) {
                array_unshift($extraTableIds, $tableId);
            }
            sort($extraTableIds);

            $lockedTable = null;
            if ($extraTableIds !== []) {
                $tables = DiningTable::query()
                    ->where('restaurant_id', $restaurant->id)
                    ->whereIn('id', $extraTableIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($tables->count() !== count($extraTableIds)) {
                    throw ValidationException::withMessages([
                        'dining_table_id' => ['Selected table does not belong to this restaurant.'],
                    ]);
                }

                $combinedCapacity = 0;
                foreach ($tables as $tbl) {
                    $tblStatus = $tbl->status instanceof TableStatus ? $tbl->status : TableStatus::from((string) $tbl->status);
                    if (! $tbl->is_active || $tblStatus === TableStatus::Inactive) {
                        throw ValidationException::withMessages([
                            'dining_table_id' => ["Table {$tbl->table_number} is inactive and cannot be reserved."],
                        ]);
                    }

                    // Immediate-slot check if table is already occupied
                    $isImmediate = $startsAt->lte(now()->addMinutes(30)) && $endsAt->gt(now());
                    if ($isImmediate && in_array($tblStatus, [TableStatus::Occupied, TableStatus::BillRequested, TableStatus::WaitingForCleaning], true)) {
                        throw ValidationException::withMessages([
                            'dining_table_id' => ["Table {$tbl->table_number} is currently {$tblStatus->value} and unavailable for an immediate reservation."],
                        ]);
                    }

                    $combinedCapacity += (int) $tbl->capacity;
                }

                if ($guestCount > $combinedCapacity) {
                    throw ValidationException::withMessages([
                        'guest_count' => ["Guest count ({$guestCount}) exceeds selected table capacity ({$combinedCapacity})."],
                    ]);
                }

                $this->ensureNoOverlap($restaurant->id, $extraTableIds, $startsAt, $endsAt, null);
                $lockedTable = $tables->firstWhere('id', $tableId) ?? $tables->first();
                $tableId = $lockedTable?->id;
            }

            $source = ReservationSource::from((string) ($payload['source'] ?? ReservationSource::Staff->value));
            $initialStatus = ReservationStatus::Pending;
            $confirmedAt = null;
            if (! empty($payload['confirm']) || ($payload['status'] ?? null) === ReservationStatus::Confirmed->value) {
                $initialStatus = ReservationStatus::Confirmed;
                $confirmedAt = now();
            }

            $reservation = TableReservation::query()->create([
                'reservation_number' => 'RES-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                'restaurant_id' => $restaurant->id,
                'dining_table_id' => $tableId,
                'customer_user_id' => ! empty($payload['customer_user_id']) ? (int) $payload['customer_user_id'] : null,
                'customer_name' => trim((string) $payload['customer_name']),
                'customer_phone' => trim((string) $payload['customer_phone']),
                'guest_count' => $guestCount,
                'reservation_date' => $date,
                'start_time' => $startTime,
                'duration_minutes' => $duration,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => $initialStatus->value,
                'source' => $source->value,
                'special_requests' => filled($payload['special_requests'] ?? null) ? trim((string) $payload['special_requests']) : null,
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                'table_ids' => $extraTableIds !== [] ? $extraTableIds : null,
                'created_by_user_id' => $actor->id,
                'confirmed_at' => $confirmedAt,
            ]);

            if ($lockedTable !== null && $initialStatus === ReservationStatus::Confirmed) {
                $this->maybeLockTableAsReserved($lockedTable, $reservation, $actor);
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'reservation.created',
                entityType: 'table_reservation',
                entityId: $reservation->id,
                previousState: null,
                newState: [
                    'reservationNumber' => $reservation->reservation_number,
                    'tableId' => $tableId,
                    'guestCount' => $guestCount,
                    'startsAt' => $startsAt->toIso8601String(),
                    'status' => $initialStatus->value,
                ],
                requestReference: $reservation->reservation_number,
            );

            $loaded = $reservation->refresh()->load(['table.floor', 'session', 'createdBy:id,name']);
            DB::afterCommit(fn () => event(new ReservationUpdated($loaded, 'created')));

            return $loaded;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateReservation(User $actor, TableReservation $reservation, array $payload): TableReservation
    {
        $reservation->loadMissing('restaurant');
        $this->permissions->authorize($actor, $reservation->restaurant, StaffPermission::ReservationUpdate);

        return DB::transaction(function () use ($actor, $reservation, $payload): TableReservation {
            /** @var TableReservation $locked */
            $locked = TableReservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            $currentStatus = $locked->status instanceof ReservationStatus ? $locked->status : ReservationStatus::from((string) $locked->status);

            if (! in_array($currentStatus, [ReservationStatus::Pending, ReservationStatus::Confirmed, ReservationStatus::CheckedIn], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot edit reservation in status {$currentStatus->value}."],
                ]);
            }

            $tz = (string) config('app.timezone', 'Asia/Phnom_Penh');
            $date = (string) ($payload['reservation_date'] ?? ($locked->reservation_date instanceof \DateTimeInterface ? $locked->reservation_date->format('Y-m-d') : $locked->reservation_date));
            $startTime = substr((string) ($payload['start_time'] ?? $locked->start_time), 0, 5);
            $duration = max(15, min(720, (int) ($payload['duration_minutes'] ?? $locked->duration_minutes)));
            $guestCount = max(1, (int) ($payload['guest_count'] ?? $locked->guest_count));
            $startsAt = Carbon::parse("{$date} {$startTime}", $tz);
            $endsAt = $startsAt->copy()->addMinutes($duration);

            $tableId = array_key_exists('dining_table_id', $payload)
                ? ($payload['dining_table_id'] !== null ? (int) $payload['dining_table_id'] : null)
                : $locked->dining_table_id;

            $extraTableIds = array_key_exists('table_ids', $payload)
                ? (is_array($payload['table_ids']) ? array_values(array_unique(array_map('intval', $payload['table_ids']))) : [])
                : ($locked->table_ids ?? []);
            if ($tableId !== null && ! in_array($tableId, $extraTableIds, true)) {
                array_unshift($extraTableIds, $tableId);
            }
            sort($extraTableIds);

            if ($extraTableIds !== []) {
                $tables = DiningTable::query()
                    ->where('restaurant_id', $locked->restaurant_id)
                    ->whereIn('id', $extraTableIds)
                    ->lockForUpdate()
                    ->get();

                if ($tables->count() !== count($extraTableIds)) {
                    throw ValidationException::withMessages([
                        'dining_table_id' => ['Selected table does not belong to this restaurant.'],
                    ]);
                }

                $combinedCapacity = (int) $tables->sum('capacity');
                if ($guestCount > $combinedCapacity) {
                    throw ValidationException::withMessages([
                        'guest_count' => ["Guest count ({$guestCount}) exceeds selected table capacity ({$combinedCapacity})."],
                    ]);
                }

                $this->ensureNoOverlap($locked->restaurant_id, $extraTableIds, $startsAt, $endsAt, $locked->id);
            }

            $updates = [
                'dining_table_id' => $tableId,
                'table_ids' => $extraTableIds !== [] ? $extraTableIds : null,
                'guest_count' => $guestCount,
                'reservation_date' => $date,
                'start_time' => $startTime,
                'duration_minutes' => $duration,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ];

            foreach (['customer_name', 'customer_phone', 'special_requests', 'notes'] as $col) {
                if (array_key_exists($col, $payload)) {
                    $updates[$col] = filled($payload[$col]) ? trim((string) $payload[$col]) : null;
                }
            }

            $locked->update($updates);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'reservation.updated',
                entityType: 'table_reservation',
                entityId: $locked->id,
                previousState: null,
                newState: ['tableId' => $tableId, 'guestCount' => $guestCount, 'startsAt' => $startsAt->toIso8601String()],
                requestReference: $locked->reservation_number,
            );

            $loaded = $locked->refresh()->load(['table.floor', 'session', 'createdBy:id,name']);
            DB::afterCommit(fn () => event(new ReservationUpdated($loaded, 'updated')));

            return $loaded;
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function confirmReservation(User $actor, TableReservation $reservation): TableReservation
    {
        $reservation->loadMissing('restaurant');
        $this->permissions->authorize($actor, $reservation->restaurant, StaffPermission::ReservationUpdate);

        return DB::transaction(function () use ($actor, $reservation): TableReservation {
            /** @var TableReservation $locked */
            $locked = TableReservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status instanceof ReservationStatus ? $locked->status : ReservationStatus::from((string) $locked->status);

            if (! $current->canTransitionTo(ReservationStatus::Confirmed)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot confirm reservation from status {$current->value}."],
                ]);
            }

            $locked->update([
                'status' => ReservationStatus::Confirmed->value,
                'confirmed_at' => $locked->confirmed_at ?? now(),
            ]);

            if ($locked->dining_table_id !== null) {
                $table = DiningTable::query()->whereKey($locked->dining_table_id)->lockForUpdate()->first();
                if ($table !== null) {
                    $this->maybeLockTableAsReserved($table, $locked, $actor);
                }
            }

            $loaded = $locked->refresh()->load(['table.floor', 'session', 'createdBy:id,name']);
            DB::afterCommit(fn () => event(new ReservationUpdated($loaded, 'confirmed')));

            return $loaded;
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function checkInReservation(User $actor, TableReservation $reservation): TableReservation
    {
        $reservation->loadMissing('restaurant');
        $this->permissions->authorize($actor, $reservation->restaurant, StaffPermission::ReservationCheckIn);

        return DB::transaction(function () use ($actor, $reservation): TableReservation {
            /** @var TableReservation $locked */
            $locked = TableReservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status instanceof ReservationStatus ? $locked->status : ReservationStatus::from((string) $locked->status);

            if (! $current->canTransitionTo(ReservationStatus::CheckedIn)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot check in reservation from status {$current->value}."],
                ]);
            }

            $locked->update([
                'status' => ReservationStatus::CheckedIn->value,
                'confirmed_at' => $locked->confirmed_at ?? now(),
                'checked_in_at' => now(),
            ]);

            if ($locked->dining_table_id !== null) {
                $table = DiningTable::query()->whereKey($locked->dining_table_id)->lockForUpdate()->first();
                if ($table !== null && ($table->status === TableStatus::Available || $table->status === 'AVAILABLE')) {
                    $table->update(['status' => TableStatus::Reserved->value]);
                    $this->tableService->recordStatusHistory(
                        $table,
                        TableStatus::Available->value,
                        TableStatus::Reserved->value,
                        $actor,
                        null,
                        "Guest checked in for reservation {$locked->reservation_number}",
                    );
                    DB::afterCommit(fn () => event(new TableStateUpdated($table->refresh(), 'reserved')));
                }
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'reservation.checked_in',
                entityType: 'table_reservation',
                entityId: $locked->id,
                previousState: ['status' => $current->value],
                newState: ['status' => ReservationStatus::CheckedIn->value],
                requestReference: $locked->reservation_number,
            );

            $loaded = $locked->refresh()->load(['table.floor', 'session', 'createdBy:id,name']);
            DB::afterCommit(fn () => event(new ReservationUpdated($loaded, 'checked_in')));

            return $loaded;
        });
    }

    /**
     * Seat a reservation onto a table and start its active DiningSession.
     *
     * @return array{reservation: TableReservation, session: DiningSession}
     *
     * @throws AuthorizationException|ValidationException
     */
    public function seatReservation(User $actor, TableReservation $reservation, ?int $overrideTableId = null, ?int $waiterUserId = null): array
    {
        $reservation->loadMissing('restaurant');
        $this->permissions->authorize($actor, $reservation->restaurant, StaffPermission::ReservationCheckIn);
        $this->permissions->authorize($actor, $reservation->restaurant, StaffPermission::TableStartSession);

        $current = $reservation->status instanceof ReservationStatus ? $reservation->status : ReservationStatus::from((string) $reservation->status);
        if (! $current->canTransitionTo(ReservationStatus::Seated)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot seat reservation from status {$current->value}."],
            ]);
        }

        $targetTableId = $overrideTableId ?? $reservation->dining_table_id;
        if ($targetTableId === null) {
            throw ValidationException::withMessages([
                'dining_table_id' => ['Assign an available dining table before seating this reservation.'],
            ]);
        }

        $session = $this->sessionService->startSession($actor, [
            'restaurant_slug' => $reservation->restaurant->slug,
            'dining_table_id' => $targetTableId,
            'reservation_id' => $reservation->id,
            'guest_count' => $reservation->guest_count,
            'waiter_user_id' => $waiterUserId,
            'customer_name' => $reservation->customer_name,
            'customer_phone' => $reservation->customer_phone,
            'notes' => $reservation->special_requests,
        ]);

        $loadedReservation = $reservation->refresh()->load(['table.floor', 'session', 'createdBy:id,name']);
        DB::afterCommit(fn () => event(new ReservationUpdated($loadedReservation, 'seated')));

        return [
            'reservation' => $loadedReservation,
            'session' => $session,
        ];
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function cancelReservation(User $actor, TableReservation $reservation, string $reason): TableReservation
    {
        $reservation->loadMissing('restaurant');
        $this->permissions->authorize($actor, $reservation->restaurant, StaffPermission::ReservationCancel);

        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => ['A cancellation reason is required.'],
            ]);
        }

        return $this->terminateReservation($actor, $reservation, ReservationStatus::Cancelled, trim($reason));
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function markNoShow(User $actor, TableReservation $reservation, ?string $reason = null): TableReservation
    {
        $reservation->loadMissing('restaurant');
        $this->permissions->authorize($actor, $reservation->restaurant, StaffPermission::ReservationUpdate);

        return $this->terminateReservation($actor, $reservation, ReservationStatus::NoShow, $reason ?: 'Guest did not arrive (no-show)');
    }

    /**
     * @throws ValidationException
     */
    private function terminateReservation(
        User $actor,
        TableReservation $reservation,
        ReservationStatus $targetStatus,
        string $reason,
    ): TableReservation {
        return DB::transaction(function () use ($actor, $reservation, $targetStatus, $reason): TableReservation {
            /** @var TableReservation $locked */
            $locked = TableReservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status instanceof ReservationStatus ? $locked->status : ReservationStatus::from((string) $locked->status);

            if (! $current->canTransitionTo($targetStatus)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot transition reservation from {$current->value} to {$targetStatus->value}."],
                ]);
            }

            $locked->update([
                'status' => $targetStatus->value,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);

            // Release table RESERVED -> AVAILABLE only if no other active/checked-in reservation holds it
            if ($locked->dining_table_id !== null) {
                $table = DiningTable::query()->whereKey($locked->dining_table_id)->lockForUpdate()->first();
                if ($table !== null && ($table->status === TableStatus::Reserved || $table->status === 'RESERVED')) {
                    $otherHolding = TableReservation::query()
                        ->where('dining_table_id', $table->id)
                        ->where('id', '!=', $locked->id)
                        ->whereIn('status', [ReservationStatus::Confirmed->value, ReservationStatus::CheckedIn->value])
                        ->where('starts_at', '<=', now()->addHours(2))
                        ->where('ends_at', '>', now())
                        ->exists();

                    if (! $otherHolding) {
                        $table->update(['status' => TableStatus::Available->value]);
                        $this->tableService->recordStatusHistory(
                            $table,
                            TableStatus::Reserved->value,
                            TableStatus::Available->value,
                            $actor,
                            null,
                            "Reservation {$locked->reservation_number} {$targetStatus->value}: {$reason}",
                        );
                        DB::afterCommit(fn () => event(new TableStateUpdated($table->refresh(), 'released')));
                    }
                }
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: $targetStatus === ReservationStatus::NoShow ? 'reservation.no_show' : 'reservation.cancelled',
                entityType: 'table_reservation',
                entityId: $locked->id,
                previousState: ['status' => $current->value],
                newState: ['status' => $targetStatus->value],
                reason: $reason,
                requestReference: $locked->reservation_number,
            );

            $loaded = $locked->refresh()->load(['table.floor', 'session', 'createdBy:id,name']);
            DB::afterCommit(fn () => event(new ReservationUpdated($loaded, strtolower($targetStatus->value))));

            return $loaded;
        });
    }

    /**
     * @param  list<int>  $tableIds
     *
     * @throws ValidationException
     */
    private function ensureNoOverlap(
        int $restaurantId,
        array $tableIds,
        Carbon $startsAt,
        Carbon $endsAt,
        ?int $ignoreReservationId,
    ): void {
        $existing = TableReservation::query()
            ->where('restaurant_id', $restaurantId)
            ->when($ignoreReservationId !== null, fn ($q) => $q->where('id', '!=', $ignoreReservationId))
            ->whereIn('status', ReservationStatus::activeValues())
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->get();

        foreach ($existing as $res) {
            $resTables = is_array($res->table_ids) ? array_map('intval', $res->table_ids) : [];
            if ($res->dining_table_id !== null) {
                $resTables[] = (int) $res->dining_table_id;
            }
            if (array_intersect($tableIds, $resTables) !== []) {
                throw ValidationException::withMessages([
                    'dining_table_id' => ["Table already has an overlapping reservation ({$res->reservation_number}) during {$res->start_time}."],
                ]);
            }
        }
    }

    private function maybeLockTableAsReserved(DiningTable $table, TableReservation $reservation, User $actor): void
    {
        $tblStatus = $table->status instanceof TableStatus ? $table->status : TableStatus::from((string) $table->status);
        if ($tblStatus !== TableStatus::Available) {
            return;
        }

        // Reserve table visibly on floor plan if reservation is today/imminent (within 2 hours)
        if ($reservation->starts_at !== null && $reservation->starts_at->lte(now()->addHours(2)) && $reservation->ends_at->gt(now())) {
            $table->update(['status' => TableStatus::Reserved->value]);
            $this->tableService->recordStatusHistory(
                $table,
                TableStatus::Available->value,
                TableStatus::Reserved->value,
                $actor,
                null,
                "Reserved for {$reservation->reservation_number} ({$reservation->start_time})",
            );
            DB::afterCommit(fn () => event(new TableStateUpdated($table->refresh(), 'reserved')));
        }
    }
}
