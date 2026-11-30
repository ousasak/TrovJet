<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\PlaceOrderRequest;
use App\Http\Resources\Order\OrderResource;
use App\Models\Auth\User;
use App\Models\Order\Order;
use App\Services\Order\OrderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
            ->with(['restaurant', 'user', 'items', 'statusHistories'])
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

        $order->load(['restaurant', 'user', 'items', 'statusHistories']);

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
}
