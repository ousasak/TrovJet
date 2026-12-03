<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Order\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Resources\Order\OrderPaymentResource;
use App\Http\Resources\Order\OrderResource;
use App\Http\Resources\Table\DiningSessionResource;
use App\Http\Resources\Table\TableMergeResource;
use App\Http\Resources\Table\TableTransferResource;
use App\Models\Auth\User;
use App\Models\Table\DiningSession;
use App\Models\Table\DiningTable;
use App\Services\Order\PaymentLedgerService;
use App\Services\Table\DiningSessionService;
use App\Services\Table\SplitBillService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DiningSessionController extends Controller
{
    public function index(Request $request, DiningSessionService $sessionService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $paginator = $sessionService->paginateSessions($actor, $request->only([
            'restaurant_slug',
            'status',
            'active_only',
            'table_id',
            'waiter_user_id',
            'q',
            'per_page',
            'page',
        ]));

        return ApiResponse::success(
            data: DiningSessionResource::collection($paginator->getCollection())->resolve($request),
            message: 'Dining sessions loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }

    public function store(Request $request, DiningSessionService $sessionService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'dining_table_id' => ['required', 'integer', 'exists:dining_tables,id'],
            'reservation_id' => ['nullable', 'integer', 'exists:table_reservations,id'],
            'guest_count' => ['required', 'integer', 'min:1', 'max:100'],
            'waiter_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'customer_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $session = $sessionService->startSession($actor, $validated);

        return ApiResponse::success(
            data: (new DiningSessionResource($session))->resolve($request),
            message: 'Dining session started',
            status: 201,
        );
    }

    public function show(Request $request, DiningSession $session, DiningSessionService $sessionService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $loaded = $sessionService->loadDetail($actor, $session);

        return ApiResponse::success(
            data: (new DiningSessionResource($loaded))->resolve($request),
            message: 'Dining session loaded',
        );
    }

    public function update(Request $request, DiningSession $session, DiningSessionService $sessionService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'guest_count' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'waiter_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $sessionService->updateSession($actor, $session, $validated);

        return ApiResponse::success(
            data: (new DiningSessionResource($updated))->resolve($request),
            message: 'Dining session updated',
        );
    }

    public function addOrder(Request $request, DiningSession $session, DiningSessionService $sessionService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'coupon_code' => ['nullable', 'string', 'max:64'],
            'payment_method' => ['nullable', 'string', Rule::enum(PaymentMethod::class)],
            'special_instructions' => ['nullable', 'string', 'max:300'],
            'cash_shift_id' => ['nullable', 'integer', 'min:1'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.food_id' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.selections' => ['nullable', 'array'],
            'items.*.selections.*.group_id' => ['required_with:items.*.selections', 'string', 'max:64'],
            'items.*.selections.*.choice_id' => ['required_with:items.*.selections', 'string', 'max:64'],
            'items.*.addon_ids' => ['nullable', 'array'],
            'items.*.addon_ids.*' => ['string', 'max:64'],
            'items.*.note' => ['nullable', 'string', 'max:250'],
        ]);

        $order = $sessionService->addOrderToSession($actor, $session, $validated);

        return ApiResponse::success(
            data: (new OrderResource($order))->resolve($request),
            message: 'Order added to dining session',
            status: 201,
        );
    }

    public function requestBill(Request $request, DiningSession $session, DiningSessionService $sessionService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $sessionService->requestBill($actor, $session);

        return ApiResponse::success(
            data: (new DiningSessionResource($updated))->resolve($request),
            message: 'Bill requested for dining session',
        );
    }

    public function reopenTab(Request $request, DiningSession $session, DiningSessionService $sessionService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $sessionService->reopenTab($actor, $session);

        return ApiResponse::success(
            data: (new DiningSessionResource($updated))->resolve($request),
            message: 'Dining tab reopened',
        );
    }

    public function bill(Request $request, DiningSession $session, SplitBillService $splitBillService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $bill = $splitBillService->buildSessionBill($actor, $session);

        return ApiResponse::success(
            data: $bill,
            message: 'Dining session bill loaded',
        );
    }

    public function recordPayment(
        Request $request,
        DiningSession $session,
        PaymentLedgerService $ledger,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'payment_method' => ['required', 'string', Rule::enum(PaymentMethod::class)],
            'amount' => ['nullable', 'numeric', 'min:0.01'],
            'tendered_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', Rule::in(['USD', 'KHR', 'usd', 'khr'])],
            'cash_shift_id' => ['nullable', 'integer', 'exists:cash_shifts,id'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $ledger->recordDiningPayment($actor, $session, $validated);

        return ApiResponse::success(
            data: [
                'payments' => OrderPaymentResource::collection(collect($result['payments']))->resolve($request),
                'totalAppliedUsd' => $result['totalAppliedUsd'],
                'changeAmount' => $result['changeAmount'],
                'currency' => $result['currency'],
            ],
            message: 'Session payment recorded',
            status: 201,
        );
    }

    public function transfer(
        Request $request,
        DiningSession $session,
        DiningSessionService $sessionService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'to_table_id' => ['required', 'integer', 'exists:dining_tables,id'],
            'reason' => ['required', 'string', 'min:2', 'max:255'],
            'waiter_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $destTable = DiningTable::query()->findOrFail((int) $validated['to_table_id']);
        $transfer = $sessionService->transferTable(
            actor: $actor,
            session: $session,
            destinationTable: $destTable,
            reason: $validated['reason'],
            newWaiterUserId: isset($validated['waiter_user_id']) ? (int) $validated['waiter_user_id'] : null,
        );

        return ApiResponse::success(
            data: (new TableTransferResource($transfer))->resolve($request),
            message: 'Table transferred successfully',
            status: 201,
        );
    }

    public function storeTransfer(Request $request, DiningSessionService $sessionService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'dining_session_id' => ['required', 'integer', 'exists:dining_sessions,id'],
            'to_table_id' => ['required', 'integer', 'exists:dining_tables,id'],
            'reason' => ['required', 'string', 'min:2', 'max:255'],
            'waiter_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $session = DiningSession::query()->findOrFail((int) $validated['dining_session_id']);
        $destTable = DiningTable::query()->findOrFail((int) $validated['to_table_id']);

        $transfer = $sessionService->transferTable(
            actor: $actor,
            session: $session,
            destinationTable: $destTable,
            reason: $validated['reason'],
            newWaiterUserId: isset($validated['waiter_user_id']) ? (int) $validated['waiter_user_id'] : null,
        );

        return ApiResponse::success(
            data: (new TableTransferResource($transfer))->resolve($request),
            message: 'Table transferred successfully',
            status: 201,
        );
    }

    public function merge(
        Request $request,
        DiningSession $session,
        DiningSessionService $sessionService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'secondary_table_ids' => ['required', 'array', 'min:1'],
            'secondary_table_ids.*' => ['integer', 'exists:dining_tables,id'],
            'reason' => ['required', 'string', 'min:2', 'max:255'],
        ]);

        $primaryTable = DiningTable::query()->findOrFail($session->primary_table_id);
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

    public function close(Request $request, DiningSession $session, DiningSessionService $sessionService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'override_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $closed = $sessionService->closeSession($actor, $session, $validated['override_reason'] ?? null);

        return ApiResponse::success(
            data: (new DiningSessionResource($closed))->resolve($request),
            message: 'Dining session closed; table awaiting cleaning',
        );
    }

    public function cancel(Request $request, DiningSession $session, DiningSessionService $sessionService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:255'],
        ]);

        $cancelled = $sessionService->cancelSession($actor, $session, $validated['reason']);

        return ApiResponse::success(
            data: (new DiningSessionResource($cancelled))->resolve($request),
            message: 'Dining session cancelled',
        );
    }
}
