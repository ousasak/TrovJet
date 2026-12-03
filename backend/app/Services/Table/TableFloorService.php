<?php

namespace App\Services\Table;

use App\Enums\Auth\StaffPermission;
use App\Enums\Table\DiningSessionStatus;
use App\Enums\Table\TableStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Table\DiningSession;
use App\Models\Table\RestaurantFloor;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TableFloorService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @return Collection<int, RestaurantFloor>
     *
     * @throws AuthorizationException
     */
    public function listFloors(User $actor, ?string $restaurantSlug = null, bool $includeInactive = true): Collection
    {
        $restaurant = $this->scope->resolveForActor($actor, $restaurantSlug);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::TableView);

        return RestaurantFloor::query()
            ->where('restaurant_id', $restaurant->id)
            ->when(! $includeInactive, fn ($q) => $q->where('is_active', true))
            ->with(['tables' => fn ($q) => $q->orderBy('table_number')->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createFloor(User $actor, array $payload): RestaurantFloor
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::TableManageFloor);

        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => ['Floor name is required.'],
            ]);
        }

        $duplicate = RestaurantFloor::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'name' => ["A floor named '{$name}' already exists in this restaurant."],
            ]);
        }

        return DB::transaction(function () use ($actor, $restaurant, $payload, $name): RestaurantFloor {
            $floor = RestaurantFloor::query()->create([
                'restaurant_id' => $restaurant->id,
                'name' => $name,
                'name_km' => filled($payload['name_km'] ?? null) ? trim((string) $payload['name_km']) : null,
                'description' => filled($payload['description'] ?? null) ? trim((string) $payload['description']) : null,
                'sort_order' => (int) ($payload['sort_order'] ?? 0),
                'is_active' => (bool) ($payload['is_active'] ?? true),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'floor.created',
                entityType: 'restaurant_floor',
                entityId: $floor->id,
                previousState: null,
                newState: ['name' => $floor->name, 'isActive' => $floor->is_active],
            );

            return $floor->load('tables');
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateFloor(User $actor, RestaurantFloor $floor, array $payload): RestaurantFloor
    {
        $floor->loadMissing('restaurant');
        $this->permissions->authorize($actor, $floor->restaurant, StaffPermission::TableManageFloor);

        return DB::transaction(function () use ($actor, $floor, $payload): RestaurantFloor {
            /** @var RestaurantFloor $locked */
            $locked = RestaurantFloor::query()->whereKey($floor->id)->lockForUpdate()->firstOrFail();

            $updates = [];
            if (array_key_exists('name', $payload) && filled($payload['name'])) {
                $name = trim((string) $payload['name']);
                $duplicate = RestaurantFloor::query()
                    ->where('restaurant_id', $locked->restaurant_id)
                    ->where('id', '!=', $locked->id)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'name' => ["A floor named '{$name}' already exists in this restaurant."],
                    ]);
                }
                $updates['name'] = $name;
            }

            if (array_key_exists('name_km', $payload)) {
                $updates['name_km'] = filled($payload['name_km']) ? trim((string) $payload['name_km']) : null;
            }
            if (array_key_exists('description', $payload)) {
                $updates['description'] = filled($payload['description']) ? trim((string) $payload['description']) : null;
            }
            if (array_key_exists('sort_order', $payload)) {
                $updates['sort_order'] = max(0, (int) $payload['sort_order']);
            }
            if (array_key_exists('is_active', $payload)) {
                $nextActive = (bool) $payload['is_active'];
                if (! $nextActive) {
                    $this->ensureNoActiveOperationsOnFloor($locked);
                }
                $updates['is_active'] = $nextActive;
            }

            $prev = ['name' => $locked->name, 'isActive' => $locked->is_active];
            $locked->update($updates);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'floor.updated',
                entityType: 'restaurant_floor',
                entityId: $locked->id,
                previousState: $prev,
                newState: ['name' => $locked->name, 'isActive' => $locked->is_active],
            );

            return $locked->refresh()->load('tables');
        });
    }

    /**
     * Safely deactivate or delete a floor (prevents breaking active sessions or occupied tables).
     *
     * @return array{deleted: bool, floor: ?RestaurantFloor}
     *
     * @throws AuthorizationException|ValidationException
     */
    public function deleteOrDeactivateFloor(User $actor, RestaurantFloor $floor, bool $deactivateOnly = false): array
    {
        $floor->loadMissing('restaurant');
        $this->permissions->authorize($actor, $floor->restaurant, StaffPermission::TableManageFloor);

        return DB::transaction(function () use ($actor, $floor, $deactivateOnly): array {
            /** @var RestaurantFloor $locked */
            $locked = RestaurantFloor::query()->whereKey($floor->id)->lockForUpdate()->firstOrFail();
            $this->ensureNoActiveOperationsOnFloor($locked);

            $hasTables = $locked->tables()->exists();
            if ($hasTables && ! $deactivateOnly) {
                throw ValidationException::withMessages([
                    'floor' => ['Cannot delete a floor that still has dining tables assigned. Move or remove its tables first, or deactivate the floor instead.'],
                ]);
            }

            if ($deactivateOnly || $hasTables) {
                $locked->update(['is_active' => false]);
                $this->audit->log(
                    actor: $actor,
                    restaurantId: $locked->restaurant_id,
                    action: 'floor.deactivated',
                    entityType: 'restaurant_floor',
                    entityId: $locked->id,
                    previousState: ['isActive' => true],
                    newState: ['isActive' => false],
                );

                return ['deleted' => false, 'floor' => $locked->refresh()->load('tables')];
            }

            $floorId = $locked->id;
            $floorName = $locked->name;
            $restaurantId = $locked->restaurant_id;
            $locked->delete();

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurantId,
                action: 'floor.deleted',
                entityType: 'restaurant_floor',
                entityId: $floorId,
                previousState: ['name' => $floorName],
                newState: null,
            );

            return ['deleted' => true, 'floor' => null];
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureNoActiveOperationsOnFloor(RestaurantFloor $floor): void
    {
        $tableIds = $floor->tables()->pluck('id');
        if ($tableIds->isEmpty()) {
            return;
        }

        $hasActiveSession = DiningSession::query()
            ->where('restaurant_id', $floor->restaurant_id)
            ->whereIn('status', DiningSessionStatus::activeValues())
            ->whereHas('sessionTables', fn ($q) => $q->whereIn('dining_table_id', $tableIds)->where('status', 'ACTIVE'))
            ->exists();

        if ($hasActiveSession) {
            throw ValidationException::withMessages([
                'floor' => ['Cannot modify or deactivate a floor while tables on this floor have active dining sessions.'],
            ]);
        }

        $busyTableExists = $floor->tables()
            ->whereIn('status', [
                TableStatus::Occupied->value,
                TableStatus::BillRequested->value,
                TableStatus::Reserved->value,
            ])
            ->exists();

        if ($busyTableExists) {
            throw ValidationException::withMessages([
                'floor' => ['Cannot deactivate a floor with occupied or reserved tables.'],
            ]);
        }
    }

    public function ensureDefaultFloor(Restaurant $restaurant): RestaurantFloor
    {
        $existing = RestaurantFloor::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return RestaurantFloor::query()->create([
            'restaurant_id' => $restaurant->id,
            'name' => 'Ground Floor',
            'name_km' => 'ជាន់ផ្ទាល់ដី',
            'description' => 'Main dining hall',
            'sort_order' => 0,
            'is_active' => true,
        ]);
    }
}
