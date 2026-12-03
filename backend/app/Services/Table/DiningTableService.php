<?php

namespace App\Services\Table;

use App\Enums\Auth\StaffPermission;
use App\Enums\Table\DiningSessionStatus;
use App\Enums\Table\ReservationStatus;
use App\Enums\Table\TableShape;
use App\Enums\Table\TableStatus;
use App\Events\Table\TableStateUpdated;
use App\Models\Auth\User;
use App\Models\Table\DiningSession;
use App\Models\Table\DiningSessionTable;
use App\Models\Table\DiningTable;
use App\Models\Table\RestaurantFloor;
use App\Models\Table\TableReservation;
use App\Models\Table\TableStatusHistory;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DiningTableService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function listBoard(User $actor, array $filters = []): array
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::TableView);

        $floors = RestaurantFloor::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $allTables = DiningTable::query()
            ->where('restaurant_id', $restaurant->id)
            ->with([
                'floor',
                'currentSession.waiter:id,name',
                'currentSession.orders',
                'currentSession.activeSessionTables.table:id,table_number,display_label',
            ])
            ->orderBy('floor_id')
            ->orderBy('table_number')
            ->orderBy('id')
            ->get();

        $activeSessions = DiningSession::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('status', DiningSessionStatus::activeValues())
            ->with([
                'primaryTable:id,table_number,display_label,floor_id',
                'waiter:id,name',
                'orders',
                'activeSessionTables.table:id,table_number,display_label',
            ])
            ->get();

        $summary = [
            'totalTables' => $allTables->count(),
            'availableTables' => 0,
            'occupiedTables' => 0,
            'billRequestedTables' => 0,
            'reservedTables' => 0,
            'waitingForCleaningTables' => 0,
            'inactiveTables' => 0,
            'activeSessions' => $activeSessions->count(),
            'currentGuests' => (int) $activeSessions->sum('guest_count'),
        ];

        foreach ($allTables as $tbl) {
            $status = $tbl->status instanceof TableStatus ? $tbl->status : TableStatus::from((string) $tbl->status);
            match ($status) {
                TableStatus::Available => $summary['availableTables']++,
                TableStatus::Occupied => $summary['occupiedTables']++,
                TableStatus::BillRequested => $summary['billRequestedTables']++,
                TableStatus::Reserved => $summary['reservedTables']++,
                TableStatus::WaitingForCleaning => $summary['waitingForCleaningTables']++,
                TableStatus::Inactive => $summary['inactiveTables']++,
            };
        }

        $filtered = $allTables->filter(static function (DiningTable $tbl) use ($filters): bool {
            if (! empty($filters['floor_id']) && (int) $tbl->floor_id !== (int) $filters['floor_id']) {
                return false;
            }
            if (! empty($filters['status'])) {
                $statusVal = $tbl->status instanceof TableStatus ? $tbl->status->value : (string) $tbl->status;
                if ($statusVal !== strtoupper((string) $filters['status'])) {
                    return false;
                }
            }
            if (isset($filters['active_only']) && filter_var($filters['active_only'], FILTER_VALIDATE_BOOLEAN) && ! $tbl->is_active) {
                return false;
            }
            if (! empty($filters['q'])) {
                $q = mb_strtolower(trim((string) $filters['q']));
                $hay = mb_strtolower(trim($tbl->table_number.' '.($tbl->display_label ?? '').' '.($tbl->notes ?? '')));
                if (! str_contains($hay, $q)) {
                    return false;
                }
            }

            return true;
        })->values();

        $broadcastDriver = (string) config('broadcasting.default', 'null');
        $websocketActive = in_array($broadcastDriver, ['reverb', 'pusher'], true);

        return [
            'restaurantId' => $restaurant->id,
            'restaurantSlug' => $restaurant->slug,
            'floors' => $floors,
            'tables' => $filtered,
            'summary' => $summary,
            'sync' => [
                'mode' => $websocketActive ? 'websocket' : 'polling',
                'broadcastDriver' => $broadcastDriver,
                'pollIntervalMs' => 5000,
                'serverTime' => now()->toIso8601String(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createTable(User $actor, array $payload): DiningTable
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::TableCreate);

        $floor = RestaurantFloor::query()
            ->where('restaurant_id', $restaurant->id)
            ->find((int) ($payload['floor_id'] ?? 0));

        if ($floor === null) {
            throw ValidationException::withMessages([
                'floor_id' => ['Selected floor does not belong to this restaurant.'],
            ]);
        }

        $tableNumber = strtoupper(trim((string) ($payload['table_number'] ?? '')));
        if ($tableNumber === '') {
            throw ValidationException::withMessages([
                'table_number' => ['Table number is required.'],
            ]);
        }

        $duplicate = DiningTable::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereRaw('UPPER(table_number) = ?', [$tableNumber])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'table_number' => ["Table number '{$tableNumber}' already exists in this restaurant."],
            ]);
        }

        $isActive = (bool) ($payload['is_active'] ?? true);
        $initialStatus = $isActive ? TableStatus::Available->value : TableStatus::Inactive->value;

        return DB::transaction(function () use ($actor, $restaurant, $floor, $payload, $tableNumber, $isActive, $initialStatus): DiningTable {
            $table = DiningTable::query()->create([
                'restaurant_id' => $restaurant->id,
                'floor_id' => $floor->id,
                'table_number' => $tableNumber,
                'display_label' => filled($payload['display_label'] ?? null) ? trim((string) $payload['display_label']) : null,
                'capacity' => max(1, (int) ($payload['capacity'] ?? 4)),
                'shape' => TableShape::from((string) ($payload['shape'] ?? TableShape::Square->value))->value,
                'status' => $initialStatus,
                'position_x' => max(0, (int) ($payload['position_x'] ?? 40)),
                'position_y' => max(0, (int) ($payload['position_y'] ?? 40)),
                'width' => max(40, (int) ($payload['width'] ?? 110)),
                'height' => max(40, (int) ($payload['height'] ?? 110)),
                'rotation' => ((int) ($payload['rotation'] ?? 0)) % 360,
                'is_active' => $isActive,
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                'qr_token' => 'TBL-'.strtoupper(Str::random(12)),
            ]);

            $this->recordStatusHistory($table, null, $initialStatus, $actor, null, 'Table created');

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'table.created',
                entityType: 'dining_table',
                entityId: $table->id,
                previousState: null,
                newState: [
                    'tableNumber' => $table->table_number,
                    'floorId' => $floor->id,
                    'capacity' => $table->capacity,
                    'status' => $initialStatus,
                ],
            );

            $loaded = $table->refresh()->load(['floor', 'currentSession']);
            DB::afterCommit(fn () => event(new TableStateUpdated($loaded, 'created')));

            return $loaded;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateTable(User $actor, DiningTable $table, array $payload): DiningTable
    {
        $table->loadMissing('restaurant');
        $this->permissions->authorize($actor, $table->restaurant, StaffPermission::TableUpdate);

        return DB::transaction(function () use ($actor, $table, $payload): DiningTable {
            /** @var DiningTable $locked */
            $locked = DiningTable::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();
            $currentStatus = $locked->status instanceof TableStatus ? $locked->status : TableStatus::from((string) $locked->status);

            $updates = [];
            if (array_key_exists('floor_id', $payload)) {
                $floor = RestaurantFloor::query()
                    ->where('restaurant_id', $locked->restaurant_id)
                    ->find((int) $payload['floor_id']);
                if ($floor === null) {
                    throw ValidationException::withMessages([
                        'floor_id' => ['Selected floor does not belong to this restaurant.'],
                    ]);
                }
                $updates['floor_id'] = $floor->id;
            }

            if (array_key_exists('table_number', $payload) && filled($payload['table_number'])) {
                $tableNumber = strtoupper(trim((string) $payload['table_number']));
                $duplicate = DiningTable::query()
                    ->where('restaurant_id', $locked->restaurant_id)
                    ->where('id', '!=', $locked->id)
                    ->whereRaw('UPPER(table_number) = ?', [$tableNumber])
                    ->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'table_number' => ["Table number '{$tableNumber}' already exists in this restaurant."],
                    ]);
                }
                $updates['table_number'] = $tableNumber;
            }

            foreach (['display_label', 'notes'] as $strCol) {
                if (array_key_exists($strCol, $payload)) {
                    $updates[$strCol] = filled($payload[$strCol]) ? trim((string) $payload[$strCol]) : null;
                }
            }

            if (array_key_exists('capacity', $payload)) {
                $updates['capacity'] = max(1, (int) $payload['capacity']);
            }
            if (array_key_exists('shape', $payload)) {
                $updates['shape'] = TableShape::from((string) $payload['shape'])->value;
            }
            foreach (['position_x' => 0, 'position_y' => 0, 'width' => 40, 'height' => 40] as $col => $min) {
                if (array_key_exists($col, $payload)) {
                    $updates[$col] = max($min, (int) $payload[$col]);
                }
            }
            if (array_key_exists('rotation', $payload)) {
                $updates['rotation'] = ((int) $payload['rotation']) % 360;
            }

            if (array_key_exists('is_active', $payload)) {
                $nextActive = (bool) $payload['is_active'];
                if (! $nextActive && $locked->is_active) {
                    if ($locked->current_session_id !== null || in_array($currentStatus, [TableStatus::Occupied, TableStatus::BillRequested, TableStatus::Reserved], true)) {
                        throw ValidationException::withMessages([
                            'is_active' => ['Cannot deactivate a table while it is occupied, bill requested, or reserved.'],
                        ]);
                    }
                    $updates['is_active'] = false;
                    $updates['status'] = TableStatus::Inactive->value;
                    $this->recordStatusHistory($locked, $currentStatus->value, TableStatus::Inactive->value, $actor, null, 'Table deactivated');
                } elseif ($nextActive && ! $locked->is_active) {
                    $updates['is_active'] = true;
                    if ($currentStatus === TableStatus::Inactive) {
                        $updates['status'] = TableStatus::Available->value;
                        $this->recordStatusHistory($locked, $currentStatus->value, TableStatus::Available->value, $actor, null, 'Table reactivated');
                    }
                }
            }

            $locked->update($updates);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'table.updated',
                entityType: 'dining_table',
                entityId: $locked->id,
                previousState: ['status' => $currentStatus->value],
                newState: [
                    'tableNumber' => $locked->table_number,
                    'capacity' => $locked->capacity,
                    'isActive' => $locked->is_active,
                    'status' => $locked->status instanceof TableStatus ? $locked->status->value : (string) $locked->status,
                ],
            );

            $loaded = $locked->refresh()->load(['floor', 'currentSession']);
            DB::afterCommit(fn () => event(new TableStateUpdated($loaded, 'updated')));

            return $loaded;
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function deleteTable(User $actor, DiningTable $table): void
    {
        $table->loadMissing('restaurant');
        $this->permissions->authorize($actor, $table->restaurant, StaffPermission::TableDelete);

        DB::transaction(function () use ($actor, $table): void {
            /** @var DiningTable $locked */
            $locked = DiningTable::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();

            if ($locked->current_session_id !== null || DiningSessionTable::query()->where('dining_table_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'table' => ['Cannot delete a table with dining session history. Deactivate it instead.'],
                ]);
            }

            if (TableReservation::query()->where('dining_table_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'table' => ['Cannot delete a table with reservation history. Deactivate it instead.'],
                ]);
            }

            $id = $locked->id;
            $number = $locked->table_number;
            $restaurantId = $locked->restaurant_id;
            $locked->delete();

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurantId,
                action: 'table.deleted',
                entityType: 'dining_table',
                entityId: $id,
                previousState: ['tableNumber' => $number],
                newState: null,
            );
        });
    }

    /**
     * Batch save floor plan layout positions, dimensions, shapes, and floor assignments.
     *
     * @param  list<array<string, mixed>>  $items
     * @return Collection<int, DiningTable>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function saveFloorPlanLayout(User $actor, array $items, ?string $restaurantSlug = null): Collection
    {
        $restaurant = $this->scope->resolveForActor($actor, $restaurantSlug);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::TableManageFloor);

        return DB::transaction(function () use ($actor, $restaurant, $items): Collection {
            $updatedIds = [];

            foreach ($items as $idx => $entry) {
                $tableId = (int) ($entry['id'] ?? 0);
                /** @var ?DiningTable $table */
                $table = DiningTable::query()
                    ->where('restaurant_id', $restaurant->id)
                    ->lockForUpdate()
                    ->find($tableId);

                if ($table === null) {
                    throw ValidationException::withMessages([
                        "tables.{$idx}.id" => ['Table not found in this restaurant.'],
                    ]);
                }

                $updates = [
                    'position_x' => max(0, (int) ($entry['position_x'] ?? $table->position_x)),
                    'position_y' => max(0, (int) ($entry['position_y'] ?? $table->position_y)),
                    'width' => max(40, (int) ($entry['width'] ?? $table->width)),
                    'height' => max(40, (int) ($entry['height'] ?? $table->height)),
                    'rotation' => ((int) ($entry['rotation'] ?? $table->rotation)) % 360,
                ];

                if (isset($entry['shape'])) {
                    $updates['shape'] = TableShape::from((string) $entry['shape'])->value;
                }

                if (isset($entry['floor_id'])) {
                    $floorOk = RestaurantFloor::query()
                        ->where('restaurant_id', $restaurant->id)
                        ->where('id', (int) $entry['floor_id'])
                        ->exists();
                    if (! $floorOk) {
                        throw ValidationException::withMessages([
                            "tables.{$idx}.floor_id" => ['Floor does not belong to this restaurant.'],
                        ]);
                    }
                    $updates['floor_id'] = (int) $entry['floor_id'];
                }

                $table->update($updates);
                $updatedIds[] = $table->id;
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'floor_plan.layout_saved',
                entityType: 'restaurant',
                entityId: $restaurant->id,
                previousState: null,
                newState: ['updatedTableIds' => $updatedIds],
            );

            $tables = DiningTable::query()
                ->where('restaurant_id', $restaurant->id)
                ->whereIn('id', $updatedIds)
                ->with(['floor', 'currentSession'])
                ->get();

            DB::afterCommit(function () use ($tables): void {
                foreach ($tables as $t) {
                    event(new TableStateUpdated($t, 'layout_updated'));
                }
            });

            return $tables;
        });
    }

    /**
     * Controlled status transition with strict operational & financial guards.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function transitionStatus(
        User $actor,
        DiningTable $table,
        TableStatus $nextStatus,
        ?string $reason = null,
    ): DiningTable {
        $table->loadMissing('restaurant');
        if ($nextStatus === TableStatus::Available) {
            $this->permissions->authorize($actor, $table->restaurant, StaffPermission::TableUpdate, StaffPermission::TableCloseSession, StaffPermission::DineInManage);
        } else {
            $this->permissions->authorize($actor, $table->restaurant, StaffPermission::TableUpdate);
        }

        return DB::transaction(function () use ($actor, $table, $nextStatus, $reason): DiningTable {
            /** @var DiningTable $locked */
            $locked = DiningTable::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status instanceof TableStatus ? $locked->status : TableStatus::from((string) $locked->status);

            if ($current === $nextStatus) {
                return $locked->load(['floor', 'currentSession']);
            }

            if (! $current->canTransitionTo($nextStatus)) {
                throw ValidationException::withMessages([
                    'status' => ["Invalid table status transition from {$current->value} to {$nextStatus->value}."],
                ]);
            }

            // Never allow manually forcing OCCUPIED without starting a real DiningSession
            if ($nextStatus === TableStatus::Occupied) {
                throw ValidationException::withMessages([
                    'status' => ['Start a dining session to occupy a table rather than setting OCCUPIED manually.'],
                ]);
            }

            // Never allow marking a table AVAILABLE while an active session or unpaid balance exists
            if ($nextStatus === TableStatus::Available) {
                $activeSession = DiningSession::query()
                    ->where('restaurant_id', $locked->restaurant_id)
                    ->whereIn('status', DiningSessionStatus::activeValues())
                    ->where(function ($q) use ($locked): void {
                        $q->where('id', $locked->current_session_id)
                            ->orWhereHas('sessionTables', fn ($st) => $st->where('dining_table_id', $locked->id)->where('status', 'ACTIVE'));
                    })
                    ->first();

                if ($activeSession !== null) {
                    throw ValidationException::withMessages([
                        'status' => ['Cannot mark table AVAILABLE while an active dining session is open. Close and settle the session first.'],
                    ]);
                }

                // Do not auto-release a RESERVED table if a guest has already checked in or been seated
                if ($current === TableStatus::Reserved) {
                    $checkedInRes = TableReservation::query()
                        ->where('dining_table_id', $locked->id)
                        ->whereIn('status', [ReservationStatus::CheckedIn->value, ReservationStatus::Seated->value])
                        ->exists();
                    if ($checkedInRes) {
                        throw ValidationException::withMessages([
                            'status' => ['Cannot mark reserved table AVAILABLE while a guest has already checked in or been seated. Cancel or complete the reservation first.'],
                        ]);
                    }
                }
            }

            if ($nextStatus === TableStatus::Inactive) {
                if ($locked->current_session_id !== null) {
                    throw ValidationException::withMessages([
                        'status' => ['Cannot deactivate a table with an active dining session.'],
                    ]);
                }
                $locked->update(['status' => $nextStatus->value, 'is_active' => false]);
            } elseif ($current === TableStatus::Inactive && $nextStatus === TableStatus::Available) {
                $locked->update(['status' => $nextStatus->value, 'is_active' => true]);
            } else {
                $locked->update(['status' => $nextStatus->value]);
            }

            $this->recordStatusHistory($locked, $current->value, $nextStatus->value, $actor, $locked->current_session_id, $reason);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'table.status_updated',
                entityType: 'dining_table',
                entityId: $locked->id,
                previousState: ['status' => $current->value],
                newState: ['status' => $nextStatus->value],
                reason: $reason,
            );

            $loaded = $locked->refresh()->load(['floor', 'currentSession']);
            DB::afterCommit(fn () => event(new TableStateUpdated($loaded, 'status_changed')));

            return $loaded;
        });
    }

    /**
     * Complete the table cleaning lifecycle step: WAITING_FOR_CLEANING -> AVAILABLE.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function markCleaned(User $actor, DiningTable $table, ?string $notes = null): DiningTable
    {
        $table->loadMissing('restaurant');
        $this->permissions->authorize($actor, $table->restaurant, StaffPermission::TableCloseSession, StaffPermission::DineInManage, StaffPermission::TableUpdate);

        return DB::transaction(function () use ($actor, $table, $notes): DiningTable {
            /** @var DiningTable $locked */
            $locked = DiningTable::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status instanceof TableStatus ? $locked->status : TableStatus::from((string) $locked->status);

            if ($current !== TableStatus::WaitingForCleaning) {
                throw ValidationException::withMessages([
                    'status' => ["Only tables WAITING_FOR_CLEANING can be marked cleaned (current: {$current->value})."],
                ]);
            }

            if ($locked->current_session_id !== null) {
                throw ValidationException::withMessages([
                    'status' => ['Table still references an active dining session.'],
                ]);
            }

            $locked->update([
                'status' => TableStatus::Available->value,
            ]);

            $this->recordStatusHistory(
                table: $locked,
                previousStatus: $current->value,
                newStatus: TableStatus::Available->value,
                actor: $actor,
                sessionId: null,
                reason: filled($notes) ? trim($notes) : 'Table cleaned and ready for next guests',
            );

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'table.cleaned',
                entityType: 'dining_table',
                entityId: $locked->id,
                previousState: ['status' => $current->value],
                newState: ['status' => TableStatus::Available->value],
                reason: $notes,
            );

            $loaded = $locked->refresh()->load(['floor', 'currentSession']);
            DB::afterCommit(fn () => event(new TableStateUpdated($loaded, 'cleaned')));

            return $loaded;
        });
    }

    public function recordStatusHistory(
        DiningTable $table,
        ?string $previousStatus,
        string $newStatus,
        ?User $actor,
        ?int $sessionId = null,
        ?string $reason = null,
    ): void {
        TableStatusHistory::query()->create([
            'restaurant_id' => $table->restaurant_id,
            'dining_table_id' => $table->id,
            'dining_session_id' => $sessionId,
            'previous_status' => $previousStatus,
            'new_status' => $newStatus,
            'changed_by_user_id' => $actor?->id,
            'reason' => $reason !== null ? mb_substr(trim($reason), 0, 255) : null,
            'occurred_at' => now(),
        ]);
    }
}
