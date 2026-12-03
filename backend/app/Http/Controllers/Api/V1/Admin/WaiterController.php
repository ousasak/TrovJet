<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\StaffPermission;
use App\Enums\Auth\UserRole;
use App\Enums\Table\DiningSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Table\DiningSessionResource;
use App\Http\Resources\Table\DiningTableResource;
use App\Http\Resources\Table\RestaurantFloorResource;
use App\Models\Auth\User;
use App\Models\Table\DiningSession;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Table\DiningTableService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WaiterController extends Controller
{
    public function overview(
        Request $request,
        RestaurantScopeService $scope,
        StaffPermissionService $permissions,
        DiningTableService $tableService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));
        $permissions->authorize($actor, $restaurant, StaffPermission::TableView);

        $board = $tableService->listBoard($actor, $request->only(['restaurant_slug', 'floor_id']));

        $assignedSessions = DiningSession::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('status', DiningSessionStatus::activeValues())
            ->with([
                'primaryTable.floor',
                'waiter:id,name,staff_role',
                'activeSessionTables.table',
                'orders.items.kitchenTicketItem.station',
                'orders.kitchenTicket.items.station',
                'payments',
            ])
            ->latest('started_at')
            ->get();

        $mySessions = $assignedSessions->where('waiter_user_id', $actor->id)->values();

        return ApiResponse::success(
            data: [
                'floors' => RestaurantFloorResource::collection($board['floors'])->resolve($request),
                'tables' => DiningTableResource::collection($board['tables'])->resolve($request),
                'summary' => $board['summary'],
                'mySessions' => DiningSessionResource::collection($mySessions)->resolve($request),
                'activeSessions' => DiningSessionResource::collection($assignedSessions)->resolve($request),
                'sync' => $board['sync'],
            ],
            message: 'Waiter workspace loaded',
        );
    }

    public function staff(
        Request $request,
        RestaurantScopeService $scope,
        StaffPermissionService $permissions,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));
        $permissions->authorize($actor, $restaurant, StaffPermission::TableView);

        $users = User::query()
            ->where(function ($q) use ($restaurant): void {
                $q->where('role', UserRole::Admin->value)
                    ->orWhere(fn ($oq) => $oq->where('role', UserRole::RestaurantOwner->value)->where('id', $restaurant->owner_id))
                    ->orWhere(fn ($sq) => $sq->where('role', UserRole::RestaurantStaff->value)->where('restaurant_id', $restaurant->id));
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'staff_role', 'restaurant_id'])
            ->map(static fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role instanceof UserRole ? $u->role->value : (string) $u->role,
                'staffRole' => $u->staff_role?->value,
            ])
            ->values()
            ->all();

        return ApiResponse::success(data: $users, message: 'Restaurant staff loaded');
    }
}
