<?php

namespace App\Http\Controllers\Api\V1\POS;

use App\Enums\Auth\UserRole;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\PlaceOrderRequest;
use App\Http\Requests\POS\UpdateOrderStatusRequest;
use App\Http\Resources\Order\OrderResource;
use App\Models\Auth\User;
use App\Models\Order\Order;
use App\Services\Order\OrderQueryService;
use App\Services\Order\OrderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function index(Request $request, OrderQueryService $queryService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $this->canUsePos($user)) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $orders = $queryService->paginateForConsole($request, $user);

        return ApiResponse::success(
            data: OrderResource::collection($orders->getCollection())->resolve($request),
            message: 'POS orders loaded',
            meta: ApiResponse::paginationMeta($orders),
        );
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $this->canUsePos($user)) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $order->load(['restaurant', 'user', 'items', 'statusHistories']);

        if ($user->role === UserRole::RestaurantOwner && $order->restaurant->owner_id !== $user->id) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        return ApiResponse::success(
            data: (new OrderResource($order))->resolve($request),
            message: 'Order loaded',
        );
    }

    public function store(PlaceOrderRequest $request, OrderService $orderService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $this->canUsePos($user)) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $payload = array_merge($request->validated(), [
            'fulfilment' => $request->input('fulfilment', 'pickup'),
        ]);

        $order = $orderService->placeOrder($user, $payload, OrderChannel::Pos);

        return ApiResponse::success(
            data: (new OrderResource($order))->resolve($request),
            message: 'POS order created',
            status: 201,
        );
    }

    public function updateStatus(
        UpdateOrderStatusRequest $request,
        Order $order,
        OrderService $orderService,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $updated = $orderService->updateStatus(
            actor: $user,
            order: $order,
            status: OrderStatus::from($request->string('status')->toString()),
            note: $request->input('note'),
        );

        return ApiResponse::success(
            data: (new OrderResource($updated))->resolve($request),
            message: 'Order status updated',
        );
    }

    public function updatePayment(
        Request $request,
        Order $order,
        OrderService $orderService,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'payment_status' => ['required', 'string', Rule::enum(PaymentStatus::class)],
        ]);

        $updated = $orderService->updatePaymentStatus(
            actor: $user,
            order: $order,
            paymentStatus: PaymentStatus::from($validated['payment_status']),
        );

        return ApiResponse::success(
            data: (new OrderResource($updated))->resolve($request),
            message: 'Payment status updated',
        );
    }

    private function canUsePos(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::RestaurantOwner,
            UserRole::RestaurantStaff,
        ], true);
    }
}
