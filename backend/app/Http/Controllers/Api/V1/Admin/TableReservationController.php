<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\StaffPermission;
use App\Enums\Table\ReservationSource;
use App\Enums\Table\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Table\DiningSessionResource;
use App\Http\Resources\Table\TableReservationResource;
use App\Models\Auth\User;
use App\Models\Table\TableReservation;
use App\Services\Auth\StaffPermissionService;
use App\Services\Table\TableReservationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TableReservationController extends Controller
{
    public function index(Request $request, TableReservationService $reservationService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $reservationService->listReservations($actor, $request->only([
            'restaurant_slug',
            'date',
            'date_from',
            'date_to',
            'status',
            'dining_table_id',
            'q',
            'per_page',
            'page',
        ]));

        return ApiResponse::success(
            data: [
                'reservations' => TableReservationResource::collection($result['paginator']->getCollection())->resolve($request),
                'calendar' => $result['calendar'],
            ],
            message: 'Reservations loaded',
            meta: ApiResponse::paginationMeta($result['paginator']),
        );
    }

    public function store(Request $request, TableReservationService $reservationService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'dining_table_id' => ['nullable', 'integer', 'exists:dining_tables,id'],
            'table_ids' => ['nullable', 'array'],
            'table_ids.*' => ['integer', 'exists:dining_tables,id'],
            'customer_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'customer_name' => ['required', 'string', 'min:2', 'max:120'],
            'customer_phone' => ['required', 'string', 'min:6', 'max:32'],
            'guest_count' => ['required', 'integer', 'min:1', 'max:100'],
            'reservation_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:720'],
            'source' => ['nullable', 'string', Rule::enum(ReservationSource::class)],
            'status' => ['nullable', 'string', Rule::in([ReservationStatus::Pending->value, ReservationStatus::Confirmed->value])],
            'confirm' => ['sometimes', 'boolean'],
            'special_requests' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $reservation = $reservationService->createReservation($actor, $validated);

        return ApiResponse::success(
            data: (new TableReservationResource($reservation))->resolve($request),
            message: 'Reservation created',
            status: 201,
        );
    }

    public function show(Request $request, TableReservation $reservation, TableReservationService $reservationService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $reservation->load(['table.floor', 'session', 'createdBy:id,name']);

        // Validate restaurant scope & permission via service list or policy
        $this->authorizeReservationView($actor, $reservation);

        return ApiResponse::success(
            data: (new TableReservationResource($reservation))->resolve($request),
            message: 'Reservation loaded',
        );
    }

    public function update(Request $request, TableReservation $reservation, TableReservationService $reservationService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'dining_table_id' => ['nullable', 'integer', 'exists:dining_tables,id'],
            'table_ids' => ['nullable', 'array'],
            'table_ids.*' => ['integer', 'exists:dining_tables,id'],
            'customer_name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'customer_phone' => ['sometimes', 'string', 'min:6', 'max:32'],
            'guest_count' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'reservation_date' => ['sometimes', 'date_format:Y-m-d'],
            'start_time' => ['sometimes', 'date_format:H:i'],
            'duration_minutes' => ['sometimes', 'integer', 'min:15', 'max:720'],
            'special_requests' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $reservationService->updateReservation($actor, $reservation, $validated);

        return ApiResponse::success(
            data: (new TableReservationResource($updated))->resolve($request),
            message: 'Reservation updated',
        );
    }

    public function confirm(Request $request, TableReservation $reservation, TableReservationService $reservationService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $reservationService->confirmReservation($actor, $reservation);

        return ApiResponse::success(
            data: (new TableReservationResource($updated))->resolve($request),
            message: 'Reservation confirmed',
        );
    }

    public function checkIn(Request $request, TableReservation $reservation, TableReservationService $reservationService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $reservationService->checkInReservation($actor, $reservation);

        return ApiResponse::success(
            data: (new TableReservationResource($updated))->resolve($request),
            message: 'Guest checked in',
        );
    }

    public function seat(Request $request, TableReservation $reservation, TableReservationService $reservationService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'dining_table_id' => ['nullable', 'integer', 'exists:dining_tables,id'],
            'waiter_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $result = $reservationService->seatReservation(
            actor: $actor,
            reservation: $reservation,
            overrideTableId: isset($validated['dining_table_id']) ? (int) $validated['dining_table_id'] : null,
            waiterUserId: isset($validated['waiter_user_id']) ? (int) $validated['waiter_user_id'] : null,
        );

        return ApiResponse::success(
            data: [
                'reservation' => (new TableReservationResource($result['reservation']))->resolve($request),
                'session' => (new DiningSessionResource($result['session']))->resolve($request),
            ],
            message: 'Reservation seated and dining session started',
        );
    }

    public function cancel(Request $request, TableReservation $reservation, TableReservationService $reservationService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:255'],
        ]);

        $updated = $reservationService->cancelReservation($actor, $reservation, $validated['reason']);

        return ApiResponse::success(
            data: (new TableReservationResource($updated))->resolve($request),
            message: 'Reservation cancelled',
        );
    }

    public function noShow(Request $request, TableReservation $reservation, TableReservationService $reservationService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $reservationService->markNoShow($actor, $reservation, $validated['reason'] ?? null);

        return ApiResponse::success(
            data: (new TableReservationResource($updated))->resolve($request),
            message: 'Reservation marked as no-show',
        );
    }

    private function authorizeReservationView(User $actor, TableReservation $reservation): void
    {
        $reservation->loadMissing('restaurant');
        app(StaffPermissionService::class)->authorize(
            $actor,
            $reservation->restaurant,
            StaffPermission::ReservationView,
        );
    }
}
