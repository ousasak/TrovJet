<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\StaffPermission;
use App\Enums\Order\PaymentMethod;
use App\Enums\Table\SplitBillType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Order\OrderPaymentResource;
use App\Http\Resources\Table\SplitBillResource;
use App\Models\Auth\User;
use App\Models\Table\DiningSession;
use App\Models\Table\SplitBill;
use App\Services\Auth\StaffPermissionService;
use App\Services\Table\SplitBillService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SplitBillController extends Controller
{
    public function index(Request $request, SplitBillService $splitBillService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $bills = $splitBillService->listSplitBills($actor, $request->only([
            'restaurant_slug',
            'dining_session_id',
            'status',
        ]));

        return ApiResponse::success(
            data: SplitBillResource::collection($bills)->resolve($request),
            message: 'Split bills loaded',
        );
    }

    public function store(Request $request, DiningSession $session, SplitBillService $splitBillService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'split_type' => ['required', 'string', Rule::enum(SplitBillType::class)],
            'split_count' => ['nullable', 'integer', 'min:2', 'max:20'],
            'labels' => ['nullable', 'array'],
            'labels.*' => ['string', 'max:100'],
            'guests' => ['nullable', 'array'],
            'auto_remainder' => ['sometimes', 'boolean'],
            'bills' => ['nullable', 'array'],
            'bills.*.label' => ['nullable', 'string', 'max:100'],
            'bills.*.guest_name' => ['nullable', 'string', 'max:120'],
            'bills.*.amount' => ['nullable', 'numeric', 'min:0.01'],
            'bills.*.notes' => ['nullable', 'string', 'max:255'],
            'bills.*.items' => ['nullable', 'array'],
            'bills.*.items.*.order_item_id' => ['required_with:bills.*.items', 'integer', 'min:1'],
            'bills.*.items.*.quantity' => ['required_with:bills.*.items', 'numeric', 'min:1'],
        ]);

        $bills = $splitBillService->createSplitBills($actor, $session, $validated);

        return ApiResponse::success(
            data: SplitBillResource::collection($bills)->resolve($request),
            message: 'Split bills created',
            status: 201,
        );
    }

    public function show(
        Request $request,
        SplitBill $splitBill,
        StaffPermissionService $permissions,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $splitBill->loadMissing('session.restaurant');
        $permissions->authorize($actor, $splitBill->session->restaurant, StaffPermission::TableView);
        $splitBill->load(['session.primaryTable', 'items.orderItem', 'payments']);

        return ApiResponse::success(
            data: (new SplitBillResource($splitBill))->resolve($request),
            message: 'Split bill loaded',
        );
    }

    public function destroy(Request $request, SplitBill $splitBill, SplitBillService $splitBillService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $splitBillService->voidSplitBill($actor, $splitBill);

        return ApiResponse::success(data: null, message: 'Unpaid split bills reset');
    }

    public function resetForSession(Request $request, DiningSession $session, SplitBillService $splitBillService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $splitBillService->resetUnpaidSplitBills($actor, $session);

        return ApiResponse::success(data: null, message: 'Unpaid split bills reset');
    }

    public function pay(Request $request, SplitBill $splitBill, SplitBillService $splitBillService): JsonResponse
    {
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

        $result = $splitBillService->paySplitBill($actor, $splitBill, $validated);

        return ApiResponse::success(
            data: [
                'splitBill' => (new SplitBillResource($result['splitBill']))->resolve($request),
                'payments' => OrderPaymentResource::collection(collect($result['payments']))->resolve($request),
                'totalAppliedUsd' => $result['totalAppliedUsd'],
                'changeAmount' => $result['changeAmount'],
                'currency' => $result['currency'],
            ],
            message: 'Split bill payment recorded',
            status: 201,
        );
    }
}
