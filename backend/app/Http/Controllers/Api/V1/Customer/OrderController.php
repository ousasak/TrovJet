<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\PlaceOrderRequest;
use App\Http\Resources\Order\OrderResource;
use App\Models\Auth\User;
use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use App\Services\Order\OrderService;
use App\Services\Order\PaymentLedgerService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $statusFilter = OrderStatus::tryFrom(strtoupper(trim((string) $request->query('status', ''))));

        $orders = Order::query()
            ->where('user_id', $user->id)
            ->when($statusFilter !== null, fn ($query) => $query->where('status', $statusFilter->value))
            ->with(['restaurant', 'user', 'items', 'statusHistories', 'kitchenTicket'])
            ->latest('placed_at')
            ->paginate(perPage: min(max((int) $request->input('per_page', 15), 1), 50));

        return ApiResponse::success(
            data: OrderResource::collection($orders->getCollection())->resolve($request),
            message: 'Customer orders loaded',
            meta: ApiResponse::paginationMeta($orders),
        );
    }

    public function preview(PlaceOrderRequest $request, OrderService $orderService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $quote = $orderService->previewOrder($user, $request->validated(), OrderChannel::Storefront);

        return ApiResponse::success(
            data: $quote,
            message: 'Order quote calculated',
        );
    }

    public function store(PlaceOrderRequest $request, OrderService $orderService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $order = $orderService->placeOrder($user, $request->validated(), OrderChannel::Storefront);

        return ApiResponse::success(
            data: (new OrderResource($order))->resolve($request),
            message: 'Order placed successfully',
            status: 201,
        );
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($order->user_id !== $user->id && ! $user->isAdmin()) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $order->load(['restaurant', 'user', 'items', 'statusHistories', 'kitchenTicket']);

        return ApiResponse::success(
            data: (new OrderResource($order))->resolve($request),
            message: 'Order loaded',
        );
    }

    public function cancel(Request $request, Order $order, OrderService $orderService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updated = $orderService->cancelByCustomer(
            customer: $user,
            order: $order,
            reason: $request->input('reason'),
        );

        return ApiResponse::success(
            data: (new OrderResource($updated))->resolve($request),
            message: 'Order cancelled',
        );
    }

    public function initiatePayment(
        Request $request,
        Order $order,
        PaymentLedgerService $ledger,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        if ((int) $order->user_id !== (int) $user->id) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $validated = $request->validate([
            'payment_method' => ['required', 'string', Rule::in([
                PaymentMethod::Khqr->value,
                PaymentMethod::Aba->value,
                PaymentMethod::Acleda->value,
                PaymentMethod::Wing->value,
            ])],
            'currency' => ['nullable', 'string', Rule::in(['USD', 'KHR', 'usd', 'khr'])],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $payment = $ledger->recordPayment($user, $order, $validated, allowCustomerSelfInitiate: true);

        return ApiResponse::success(
            data: [
                'id' => $payment->id,
                'paymentNumber' => $payment->payment_number,
                'method' => is_object($payment->payment_method) ? $payment->payment_method->value : (string) $payment->payment_method,
                'provider' => $payment->provider,
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
                'status' => is_object($payment->status) ? $payment->status->value : (string) $payment->status,
                'qrPayload' => $payment->qr_payload,
                'expiresAt' => $payment->provider_expires_at?->toIso8601String(),
                'checkoutUrl' => $payment->metadata['checkoutUrl'] ?? null,
                'apiConfigured' => (bool) ($payment->metadata['apiVerificationConfigured'] ?? false),
            ],
            message: 'Digital payment request created',
            status: 201,
        );
    }

    public function checkPaymentStatus(
        Request $request,
        Order $order,
        OrderPayment $payment,
        PaymentLedgerService $ledger,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        if ((int) $order->user_id !== (int) $user->id || (int) $payment->order_id !== (int) $order->id) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $result = $ledger->checkProviderStatus($user, $payment, allowCustomer: true);
        $updatedPayment = $result['payment'];

        return ApiResponse::success(
            data: [
                'paymentNumber' => $updatedPayment->payment_number,
                'status' => is_object($updatedPayment->status) ? $updatedPayment->status->value : (string) $updatedPayment->status,
                'orderPaymentStatus' => is_object($updatedPayment->order->payment_status) ? $updatedPayment->order->payment_status->value : (string) $updatedPayment->order->payment_status,
                'verified' => (bool) ($result['providerCheck']['verified'] ?? false),
                'configured' => (bool) ($result['providerCheck']['configured'] ?? false),
                'reason' => $result['providerCheck']['reason'] ?? null,
            ],
            message: 'Payment status checked',
        );
    }
}
