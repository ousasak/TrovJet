<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\UserRole;
use App\Enums\Order\CashMovementType;
use App\Enums\Order\CashShiftStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Order\CashShiftResource;
use App\Models\Auth\User;
use App\Models\Order\CashMovement;
use App\Models\Order\CashRegister;
use App\Models\Order\CashShift;
use App\Services\Cashier\CashierShiftService;
use App\Services\Catalog\RestaurantScopeService;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CashierShiftController extends Controller
{
    public function registers(
        Request $request,
        RestaurantScopeService $scope,
        CashierShiftService $shiftService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));
        $shiftService->ensureDefaultRegister($restaurant);

        $registers = CashRegister::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('id')
            ->get()
            ->map(static fn (CashRegister $r): array => [
                'id' => $r->id,
                'code' => $r->code,
                'name' => $r->name,
                'isActive' => (bool) $r->is_active,
            ])
            ->values()
            ->all();

        return ApiResponse::success(data: $registers, message: 'Cash registers loaded');
    }

    public function current(
        Request $request,
        RestaurantScopeService $scope,
        CashierShiftService $shiftService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));
        $shiftService->ensureDefaultRegister($restaurant);

        $shift = $shiftService->findActiveShiftForCashier($actor, $restaurant->id);
        if ($shift !== null) {
            $shift->load(['register', 'cashier', 'openedBy', 'movements.createdBy', 'movements.approvedBy']);
        }

        $registers = CashRegister::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->map(static fn (CashRegister $r): array => [
                'id' => $r->id,
                'code' => $r->code,
                'name' => $r->name,
            ])
            ->values()
            ->all();

        return ApiResponse::success(
            data: [
                'activeShift' => $shift !== null ? (new CashShiftResource($shift))->resolve($request) : null,
                'registers' => $registers,
            ],
            message: 'Current shift status loaded',
        );
    }

    public function index(
        Request $request,
        RestaurantScopeService $scope,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));

        $query = CashShift::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['register', 'cashier', 'openedBy', 'closedBy', 'reviewedBy'])
            ->latest('opened_at');

        // Cashiers (restaurant_staff) can ONLY see their own shifts
        if ($actor->role === UserRole::RestaurantStaff) {
            $query->where('cashier_user_id', $actor->id);
        }

        if ($status = CashShiftStatus::tryFrom((string) $request->input('status', ''))) {
            $query->where('status', $status->value);
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 60);
        $page = max((int) $request->input('page', 1), 1);
        $paginator = $query->paginate(perPage: $perPage, page: $page);

        return ApiResponse::success(
            data: CashShiftResource::collection($paginator->getCollection())->resolve($request),
            message: 'Cashier shifts loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }

    public function show(
        Request $request,
        CashShift $shift,
        RestaurantScopeService $scope,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $shift->loadMissing(['restaurant', 'register', 'cashier', 'openedBy', 'closedBy', 'reviewedBy', 'movements.createdBy', 'movements.approvedBy']);

        if (! $actor->canManageRestaurant($shift->restaurant)) {
            throw new AuthorizationException('Cannot access shifts outside your restaurant.');
        }

        if (! $scope->isManagerOrAbove($actor) && (int) $shift->cashier_user_id !== (int) $actor->id) {
            throw new AuthorizationException('Cashiers can only view their own shift details.');
        }

        return ApiResponse::success(
            data: (new CashShiftResource($shift))->resolve($request),
            message: 'Cashier shift loaded',
        );
    }

    public function open(Request $request, CashierShiftService $shiftService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'cash_register_id' => ['nullable', 'integer', 'exists:cash_registers,id'],
            'cashier_user_id' => ['nullable', 'integer'],
            'opening_float_usd' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'opening_float_khr' => ['nullable', 'numeric', 'min:0', 'max:500000000'],
            'opening_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $shift = $shiftService->openShift($actor, $validated);

        return ApiResponse::success(
            data: (new CashShiftResource($shift))->resolve($request),
            message: 'Cashier shift opened',
            status: 201,
        );
    }

    public function close(
        Request $request,
        CashShift $shift,
        CashierShiftService $shiftService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'counted_cash_usd' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'counted_cash_khr' => ['nullable', 'numeric', 'min:0', 'max:5000000000'],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $closed = $shiftService->closeShift($actor, $shift, $validated);
        $closed->load(['movements.createdBy', 'movements.approvedBy']);

        return ApiResponse::success(
            data: (new CashShiftResource($closed))->resolve($request),
            message: 'Cashier shift closed',
        );
    }

    public function review(
        Request $request,
        CashShift $shift,
        CashierShiftService $shiftService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'review_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $reviewed = $shiftService->reviewShift($actor, $shift, $validated['review_notes'] ?? null);

        return ApiResponse::success(
            data: (new CashShiftResource($reviewed))->resolve($request),
            message: 'Cashier shift reviewed',
        );
    }

    public function reopen(
        Request $request,
        CashShift $shift,
        CashierShiftService $shiftService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $reopened = $shiftService->reopenShift($actor, $shift, $validated['reason']);

        return ApiResponse::success(
            data: (new CashShiftResource($reopened))->resolve($request),
            message: 'Cashier shift reopened',
        );
    }

    public function recordMovement(
        Request $request,
        CashShift $shift,
        CashierShiftService $shiftService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in([
                CashMovementType::CashIn->value,
                CashMovementType::CashOut->value,
                CashMovementType::CashDeposit->value,
                CashMovementType::CashWithdrawal->value,
            ])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['required', 'string', Rule::in(['USD', 'KHR', 'usd', 'khr'])],
            'reason' => ['required', 'string', 'min:2', 'max:255'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        $movement = $shiftService->recordCashMovement($actor, $shift, $validated);

        return ApiResponse::success(
            data: [
                'id' => $movement->id,
                'cashShiftId' => $movement->cash_shift_id,
                'type' => $movement->type instanceof CashMovementType ? $movement->type->value : (string) $movement->type,
                'amount' => (float) $movement->amount,
                'currency' => $movement->currency,
                'reason' => $movement->reason,
                'reference' => $movement->reference,
                'createdByName' => $movement->createdBy?->name,
                'approvedByName' => $movement->approvedBy?->name,
                'occurredAt' => $movement->occurred_at?->toIso8601String(),
            ],
            message: 'Cash movement recorded',
            status: 201,
        );
    }

    public function movements(Request $request, RestaurantScopeService $scope): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));

        $query = CashMovement::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['shift:id,shift_number,cashier_user_id', 'createdBy:id,name', 'approvedBy:id,name'])
            ->latest('occurred_at');

        if (! $scope->isManagerOrAbove($actor)) {
            $query->whereHas('shift', fn ($q) => $q->where('cashier_user_id', $actor->id));
        }

        if ($request->filled('cash_shift_id')) {
            $query->where('cash_shift_id', (int) $request->input('cash_shift_id'));
        }

        $perPage = min(max((int) $request->input('per_page', 30), 1), 60);
        $page = max((int) $request->input('page', 1), 1);
        $paginator = $query->paginate(perPage: $perPage, page: $page);

        $items = $paginator->getCollection()->map(static fn (CashMovement $m): array => [
            'id' => $m->id,
            'cashShiftId' => $m->cash_shift_id,
            'shiftNumber' => $m->shift?->shift_number,
            'type' => $m->type instanceof CashMovementType ? $m->type->value : (string) $m->type,
            'amount' => (float) $m->amount,
            'currency' => $m->currency,
            'reason' => $m->reason,
            'reference' => $m->reference,
            'createdByName' => $m->createdBy?->name,
            'approvedByName' => $m->approvedBy?->name,
            'occurredAt' => $m->occurred_at?->toIso8601String(),
        ])->values()->all();

        return ApiResponse::success(
            data: $items,
            message: 'Cash movements loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }
}
