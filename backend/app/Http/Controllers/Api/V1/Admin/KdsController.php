<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\UserRole;
use App\Enums\Kds\KitchenItemStatus;
use App\Enums\Kds\KitchenTicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Kds\KitchenNotificationResource;
use App\Http\Resources\Kds\KitchenStationResource;
use App\Http\Resources\Kds\KitchenTicketResource;
use App\Models\Auth\User;
use App\Models\Kds\KitchenNotification;
use App\Models\Kds\KitchenStation;
use App\Models\Kds\KitchenTicket;
use App\Models\Kds\KitchenTicketItem;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Kds\KdsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class KdsController extends Controller
{
    public function board(
        Request $request,
        RestaurantScopeService $scope,
        KdsService $kdsService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));

        $stations = $kdsService->ensureDefaultStations($restaurant);
        $kdsService->detectDelayedTickets($restaurant->id);

        $query = KitchenTicket::query()
            ->where('restaurant_id', $restaurant->id)
            ->with([
                'order.restaurant',
                'order.diningSession.primaryTable',
                'order.diningSession.waiter:id,name',
                'order.diningSession.activeSessionTables.table:id,table_number',
                'order.diningTable',
                'order.originTable',
                'items.station',
                'histories.changedBy',
            ]);

        if ($status = KitchenTicketStatus::tryFrom((string) $request->input('status', ''))) {
            $query->where('status', $status->value);
        } elseif (! filter_var($request->input('include_completed', false), FILTER_VALIDATE_BOOLEAN)) {
            $query->whereNotIn('status', [
                KitchenTicketStatus::Served->value,
                KitchenTicketStatus::Cancelled->value,
            ]);
        }

        $stationId = $request->filled('station_id') ? (int) $request->input('station_id') : null;
        if ($stationId !== null) {
            $query->whereHas('items', fn ($q) => $q->where('kitchen_station_id', $stationId));
        }

        if (filled($request->input('updated_since'))) {
            try {
                $since = Carbon::parse((string) $request->input('updated_since'));
                $query->where('updated_at', '>=', $since);
            } catch (\Throwable) {
                // Ignore invalid cursor
            }
        }

        $tickets = $query
            ->orderByDesc('priority')
            ->orderBy('created_at')
            ->limit(100)
            ->get();

        // Compute status counts across today's active + completed tickets for the restaurant
        $allRestaurantTickets = KitchenTicket::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('created_at', '>=', now()->startOfDay())
            ->get(['id', 'status', 'expected_prep_minutes', 'created_at', 'ready_at', 'cancelled_at']);

        $counts = [
            'NEW' => 0,
            'ACCEPTED' => 0,
            'PREPARING' => 0,
            'READY' => 0,
            'SERVED' => 0,
            'CANCELLED' => 0,
            'DELAYED' => 0,
        ];

        foreach ($allRestaurantTickets as $row) {
            $s = $row->status instanceof KitchenTicketStatus ? $row->status->value : (string) $row->status;
            if (isset($counts[$s])) {
                $counts[$s]++;
            }
            if ($row->isDelayed()) {
                $counts['DELAYED']++;
            }
        }

        $notifications = KitchenNotification::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereNull('acknowledged_at')
            ->latest('created_at')
            ->limit(25)
            ->get();

        $broadcastDriver = (string) config('broadcasting.default', 'null');
        $websocketActive = in_array($broadcastDriver, ['reverb', 'pusher'], true);

        return ApiResponse::success(
            data: [
                'tickets' => KitchenTicketResource::collection($tickets)->resolve($request),
                'stations' => KitchenStationResource::collection($stations)->resolve($request),
                'counts' => $counts,
                'notifications' => KitchenNotificationResource::collection($notifications)->resolve($request),
                'sync' => [
                    'mode' => $websocketActive ? 'websocket' : 'polling',
                    'broadcastDriver' => $broadcastDriver,
                    'pollIntervalMs' => 5000,
                    'serverTime' => now()->toIso8601String(),
                ],
            ],
            message: 'KDS board loaded',
        );
    }

    public function stations(
        Request $request,
        RestaurantScopeService $scope,
        KdsService $kdsService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));
        $stations = $kdsService->ensureDefaultStations($restaurant);

        return ApiResponse::success(
            data: KitchenStationResource::collection($stations)->resolve($request),
            message: 'Kitchen stations loaded',
        );
    }

    public function storeStation(Request $request, RestaurantScopeService $scope): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (! $scope->isManagerOrAbove($actor)) {
            return ApiResponse::error(message: 'Only managers or administrators can manage kitchen stations.', status: 403);
        }

        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'name_km' => ['nullable', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:32'],
            'color' => ['nullable', 'string', 'max:24'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $code = filled($validated['code'] ?? null)
            ? Str::slug((string) $validated['code'])
            : Str::slug((string) $validated['name']);

        if (KitchenStation::query()->where('restaurant_id', $restaurant->id)->where('code', $code)->exists()) {
            $code .= '-'.substr(Str::lower(Str::random(4)), 0, 4);
        }

        if (! empty($validated['is_default'])) {
            KitchenStation::query()->where('restaurant_id', $restaurant->id)->update(['is_default' => false]);
        }

        $station = KitchenStation::query()->create([
            'restaurant_id' => $restaurant->id,
            'code' => $code,
            'name' => trim($validated['name']),
            'name_km' => $validated['name_km'] ?? null,
            'color' => $validated['color'] ?? '#00008b',
            'sort_order' => (int) ($validated['sort_order'] ?? 10),
            'is_default' => (bool) ($validated['is_default'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return ApiResponse::success(
            data: (new KitchenStationResource($station))->resolve($request),
            message: 'Kitchen station created',
            status: 201,
        );
    }

    public function updateStation(
        Request $request,
        KitchenStation $station,
        RestaurantScopeService $scope,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        if (! $scope->isManagerOrAbove($actor)) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $restaurant = $scope->resolveForActor($actor);
        if ((int) $station->restaurant_id !== (int) $restaurant->id) {
            return ApiResponse::error(message: 'Station does not belong to this restaurant.', status: 403);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'name_km' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:24'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['is_default'])) {
            KitchenStation::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('id', '!=', $station->id)
                ->update(['is_default' => false]);
        }

        $station->update($validated);

        return ApiResponse::success(
            data: (new KitchenStationResource($station->refresh()))->resolve($request),
            message: 'Kitchen station updated',
        );
    }

    public function updateTicketStatus(
        Request $request,
        KitchenTicket $ticket,
        KdsService $kdsService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::enum(KitchenTicketStatus::class)],
            'station_id' => ['nullable', 'integer', 'exists:kitchen_stations,id'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $kdsService->updateTicketStatus(
            actor: $actor,
            ticket: $ticket,
            nextStatus: KitchenTicketStatus::from($validated['status']),
            reason: $validated['reason'] ?? null,
            stationId: isset($validated['station_id']) ? (int) $validated['station_id'] : null,
        );

        return ApiResponse::success(
            data: (new KitchenTicketResource($updated))->resolve($request),
            message: 'Kitchen ticket updated',
        );
    }

    public function updateTicketPriority(
        Request $request,
        KitchenTicket $ticket,
        KdsService $kdsService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'priority' => ['required', 'integer', 'min:0', 'max:10'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $kdsService->updateTicketPriority(
            actor: $actor,
            ticket: $ticket,
            priority: (int) $validated['priority'],
            reason: $validated['reason'] ?? null,
        );

        return ApiResponse::success(
            data: (new KitchenTicketResource($updated))->resolve($request),
            message: 'Ticket priority updated',
        );
    }

    public function updateItemStatus(
        Request $request,
        KitchenTicketItem $item,
        KdsService $kdsService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::enum(KitchenItemStatus::class)],
            'reason' => ['nullable', 'string', 'max:255'],
            'override' => ['sometimes', 'boolean'],
        ]);

        $updated = $kdsService->updateItemStatus(
            actor: $actor,
            item: $item,
            nextStatus: KitchenItemStatus::from($validated['status']),
            reason: $validated['reason'] ?? null,
            override: (bool) ($validated['override'] ?? false),
        );

        return ApiResponse::success(
            data: (new KitchenTicketResource($updated))->resolve($request),
            message: 'Kitchen item updated',
        );
    }

    public function showTicket(Request $request, KitchenTicket $ticket): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $ticket->loadMissing([
            'order.restaurant',
            'order.diningSession.primaryTable',
            'order.diningSession.waiter:id,name',
            'order.diningSession.activeSessionTables.table:id,table_number',
            'order.diningTable',
            'order.originTable',
            'items.station',
            'histories.changedBy',
        ]);
        Gate::forUser($actor)->authorize('manage', $ticket->order);

        return ApiResponse::success(
            data: (new KitchenTicketResource($ticket))->resolve($request),
            message: 'Kitchen ticket loaded',
        );
    }

    public function acknowledgeNotification(
        Request $request,
        KitchenNotification $notification,
        RestaurantScopeService $scope,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor);

        if ((int) $notification->restaurant_id !== (int) $restaurant->id && $actor->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        if ($notification->acknowledged_at === null) {
            $notification->update([
                'acknowledged_at' => now(),
                'acknowledged_by_user_id' => $actor->id,
            ]);
        }

        return ApiResponse::success(
            data: (new KitchenNotificationResource($notification->refresh()))->resolve($request),
            message: 'Notification acknowledged',
        );
    }
}
