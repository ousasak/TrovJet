<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\StaffPermission;
use App\Enums\Table\TableShape;
use App\Enums\Table\TableStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Table\DiningTableResource;
use App\Http\Resources\Table\RestaurantFloorResource;
use App\Http\Resources\Table\TableMergeResource;
use App\Http\Resources\Table\TableTransferResource;
use App\Models\Auth\User;
use App\Models\Table\DiningTable;
use App\Models\Table\TableMerge;
use App\Models\Table\TableTransfer;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Table\DiningSessionService;
use App\Services\Table\DiningTableService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DiningTableController extends Controller
{
    public function index(Request $request, DiningTableService $tableService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $board = $tableService->listBoard($actor, $request->only([
            'restaurant_slug',
            'floor_id',
            'status',
            'active_only',
            'q',
        ]));

        return ApiResponse::success(
            data: [
                'restaurantId' => $board['restaurantId'],
                'restaurantSlug' => $board['restaurantSlug'],
                'floors' => RestaurantFloorResource::collection($board['floors'])->resolve($request),
                'tables' => DiningTableResource::collection($board['tables'])->resolve($request),
                'summary' => $board['summary'],
                'sync' => $board['sync'],
            ],
            message: 'Dining tables loaded',
        );
    }

    public function store(Request $request, DiningTableService $tableService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'floor_id' => ['required', 'integer', 'exists:restaurant_floors,id'],
            'table_number' => ['required', 'string', 'min:1', 'max:32'],
            'display_label' => ['nullable', 'string', 'max:64'],
            'capacity' => ['required', 'integer', 'min:1', 'max:60'],
            'shape' => ['nullable', 'string', Rule::enum(TableShape::class)],
            'position_x' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'position_y' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'width' => ['nullable', 'integer', 'min:40', 'max:600'],
            'height' => ['nullable', 'integer', 'min:40', 'max:600'],
            'rotation' => ['nullable', 'integer', 'min:0', 'max:359'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $table = $tableService->createTable($actor, $validated);

        return ApiResponse::success(
            data: (new DiningTableResource($table))->resolve($request),
            message: 'Dining table created',
            status: 201,
        );
    }

    public function show(
        Request $request,
        DiningTable $table,
        StaffPermissionService $permissions,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $table->loadMissing('restaurant');
        $permissions->authorize($actor, $table->restaurant, StaffPermission::TableView);

        $table->load([
            'floor',
            'currentSession.waiter:id,name',
            'currentSession.orders.items',
            'currentSession.orders.kitchenTicket.items.station',
            'currentSession.activeSessionTables.table',
            'statusHistories.changedBy:id,name',
            'reservations' => fn ($q) => $q->whereIn('status', ['PENDING', 'CONFIRMED', 'CHECKED_IN', 'SEATED'])->orderBy('starts_at'),
        ]);

        return ApiResponse::success(
            data: (new DiningTableResource($table))->resolve($request),
            message: 'Dining table loaded',
        );
    }

    public function update(Request $request, DiningTable $table, DiningTableService $tableService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'floor_id' => ['sometimes', 'integer', 'exists:restaurant_floors,id'],
            'table_number' => ['sometimes', 'string', 'min:1', 'max:32'],
            'display_label' => ['nullable', 'string', 'max:64'],
            'capacity' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'shape' => ['sometimes', 'string', Rule::enum(TableShape::class)],
            'position_x' => ['sometimes', 'integer', 'min:0', 'max:5000'],
            'position_y' => ['sometimes', 'integer', 'min:0', 'max:5000'],
            'width' => ['sometimes', 'integer', 'min:40', 'max:600'],
            'height' => ['sometimes', 'integer', 'min:40', 'max:600'],
            'rotation' => ['sometimes', 'integer', 'min:0', 'max:359'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $tableService->updateTable($actor, $table, $validated);

        return ApiResponse::success(
            data: (new DiningTableResource($updated))->resolve($request),
            message: 'Dining table updated',
        );
    }

    public function destroy(Request $request, DiningTable $table, DiningTableService $tableService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $tableService->deleteTable($actor, $table);

        return ApiResponse::success(data: null, message: 'Dining table deleted');
    }

    public function updateStatus(Request $request, DiningTable $table, DiningTableService $tableService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::enum(TableStatus::class)],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $tableService->transitionStatus(
            actor: $actor,
            table: $table,
            nextStatus: TableStatus::from($validated['status']),
            reason: $validated['reason'] ?? null,
        );

        return ApiResponse::success(
            data: (new DiningTableResource($updated))->resolve($request),
            message: 'Table status updated',
        );
    }

    public function markCleaned(Request $request, DiningTable $table, DiningTableService $tableService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $tableService->markCleaned($actor, $table, $validated['notes'] ?? null);

        return ApiResponse::success(
            data: (new DiningTableResource($updated))->resolve($request),
            message: 'Table marked as cleaned and available',
        );
    }

    public function saveLayout(Request $request, DiningTableService $tableService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'tables' => ['required', 'array', 'min:1'],
            'tables.*.id' => ['required', 'integer', 'min:1'],
            'tables.*.floor_id' => ['nullable', 'integer', 'min:1'],
            'tables.*.position_x' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'tables.*.position_y' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'tables.*.width' => ['nullable', 'integer', 'min:40', 'max:600'],
            'tables.*.height' => ['nullable', 'integer', 'min:40', 'max:600'],
            'tables.*.rotation' => ['nullable', 'integer', 'min:0', 'max:359'],
            'tables.*.shape' => ['nullable', 'string', Rule::enum(TableShape::class)],
        ]);

        $tables = $tableService->saveFloorPlanLayout($actor, $validated['tables'], $validated['restaurant_slug'] ?? null);

        return ApiResponse::success(
            data: DiningTableResource::collection($tables)->resolve($request),
            message: 'Floor plan layout saved',
        );
    }

    public function transfers(
        Request $request,
        RestaurantScopeService $scope,
        StaffPermissionService $permissions,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));
        $permissions->authorize($actor, $restaurant, StaffPermission::TableView);

        $transfers = TableTransfer::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['fromTable', 'toTable', 'transferredBy:id,name', 'session'])
            ->latest('transferred_at')
            ->limit(50)
            ->get();

        return ApiResponse::success(
            data: TableTransferResource::collection($transfers)->resolve($request),
            message: 'Table transfers loaded',
        );
    }

    public function merges(
        Request $request,
        RestaurantScopeService $scope,
        StaffPermissionService $permissions,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));
        $permissions->authorize($actor, $restaurant, StaffPermission::TableView);

        $merges = TableMerge::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['primaryTable', 'mergedBy:id,name', 'primarySession'])
            ->latest('merged_at')
            ->limit(50)
            ->get();

        return ApiResponse::success(
            data: TableMergeResource::collection($merges)->resolve($request),
            message: 'Table merges loaded',
        );
    }

    public function storeMerge(
        Request $request,
        DiningSessionService $sessionService,
        RestaurantScopeService $scope,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));

        $validated = $request->validate([
            'primary_table_id' => ['required', 'integer', 'exists:dining_tables,id'],
            'secondary_table_ids' => ['required', 'array', 'min:1'],
            'secondary_table_ids.*' => ['integer', 'exists:dining_tables,id'],
            'reason' => ['required', 'string', 'min:2', 'max:255'],
        ]);

        $primaryTable = DiningTable::query()
            ->where('restaurant_id', $restaurant->id)
            ->findOrFail((int) $validated['primary_table_id']);

        $merge = $sessionService->mergeTables(
            actor: $actor,
            primaryTable: $primaryTable,
            secondaryTableIds: $validated['secondary_table_ids'],
            reason: $validated['reason'],
        );

        return ApiResponse::success(
            data: (new TableMergeResource($merge))->resolve($request),
            message: 'Tables merged successfully',
            status: 201,
        );
    }
}
