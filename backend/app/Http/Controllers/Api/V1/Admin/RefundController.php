<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Order\PaymentMethod;
use App\Enums\Order\RefundRequestStatus;
use App\Enums\Order\RefundType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Order\RefundRequestResource;
use App\Models\Auth\User;
use App\Models\Order\Order;
use App\Models\Order\RefundRequest;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Order\RefundService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RefundController extends Controller
{
    public function index(Request $request, RestaurantScopeService $scope): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));

        $query = RefundRequest::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['order:id,order_number,total,payment_status', 'orderPayment:id,payment_number', 'requestedBy:id,name', 'approvedBy:id,name', 'rejectedBy:id,name', 'processedBy:id,name', 'transactions'])
            ->latest('created_at')
            ->latest('id');

        if ($status = RefundRequestStatus::tryFrom((string) $request->input('status', ''))) {
            $query->where('status', $status->value);
        }

        if ($method = PaymentMethod::tryFrom((string) $request->input('refund_method', ''))) {
            $query->where('refund_method', $method->value);
        }

        $tz = (string) config('app.timezone', 'Asia/Phnom_Penh');
        if (filled($request->input('date_from'))) {
            try {
                $from = Carbon::parse((string) $request->input('date_from'), $tz)->timezone($tz)->startOfDay();
                $query->where('created_at', '>=', $from);
            } catch (\Throwable) {
                // Ignore invalid date filter
            }
        }
        if (filled($request->input('date_to'))) {
            try {
                $to = Carbon::parse((string) $request->input('date_to'), $tz)->timezone($tz)->endOfDay();
                $query->where('created_at', '<=', $to);
            } catch (\Throwable) {
                // Ignore invalid date filter
            }
        }

        if (filled($request->input('q'))) {
            $escaped = addcslashes(trim((string) $request->input('q')), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function (Builder $builder) use ($operator, $pattern): void {
                $builder
                    ->where('refund_number', $operator, $pattern)
                    ->orWhere('supporting_reference', $operator, $pattern)
                    ->orWhere('reason', $operator, $pattern)
                    ->orWhereHas('order', fn (Builder $oq): Builder => $oq->where('order_number', $operator, $pattern));
            });
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 60);
        $page = max((int) $request->input('page', 1), 1);
        $paginator = $query->paginate(perPage: $perPage, page: $page);

        return ApiResponse::success(
            data: RefundRequestResource::collection($paginator->getCollection())->resolve($request),
            message: 'Refund requests loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }

    public function show(Request $request, RefundRequest $refundRequest): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $refundRequest->loadMissing(['order.restaurant', 'orderPayment', 'requestedBy', 'approvedBy', 'rejectedBy', 'processedBy', 'transactions']);
        Gate::forUser($actor)->authorize('manage', $refundRequest->order);

        return ApiResponse::success(
            data: (new RefundRequestResource($refundRequest))->resolve($request),
            message: 'Refund request loaded',
        );
    }

    public function store(
        Request $request,
        Order $order,
        RefundService $refundService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'order_payment_id' => ['nullable', 'integer', 'exists:order_payments,id'],
            'refund_type' => ['required', 'string', Rule::enum(RefundType::class)],
            'refund_method' => ['nullable', 'string', Rule::enum(PaymentMethod::class)],
            'amount' => ['nullable', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'min:2', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'supporting_reference' => ['nullable', 'string', 'max:120'],
            'refund_items' => ['nullable', 'array'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $refundRequest = $refundService->createRequest($actor, $order, $validated);

        return ApiResponse::success(
            data: (new RefundRequestResource($refundRequest))->resolve($request),
            message: 'Refund request created',
            status: 201,
        );
    }

    public function approve(
        Request $request,
        RefundRequest $refundRequest,
        RefundService $refundService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $approved = $refundService->approveRequest($actor, $refundRequest, $validated['notes'] ?? null);

        return ApiResponse::success(
            data: (new RefundRequestResource($approved))->resolve($request),
            message: 'Refund request approved',
        );
    }

    public function reject(
        Request $request,
        RefundRequest $refundRequest,
        RefundService $refundService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:255'],
        ]);

        $rejected = $refundService->rejectRequest($actor, $refundRequest, $validated['reason']);

        return ApiResponse::success(
            data: (new RefundRequestResource($rejected))->resolve($request),
            message: 'Refund request rejected',
        );
    }

    public function execute(
        Request $request,
        RefundRequest $refundRequest,
        RefundService $refundService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'cash_shift_id' => ['nullable', 'integer', 'exists:cash_shifts,id'],
        ]);

        $executed = $refundService->executeRequest(
            actor: $actor,
            refundRequest: $refundRequest,
            cashShiftId: isset($validated['cash_shift_id']) ? (int) $validated['cash_shift_id'] : null,
        );

        return ApiResponse::success(
            data: (new RefundRequestResource($executed))->resolve($request),
            message: 'Refund execution processed',
        );
    }

    public function completeManual(
        Request $request,
        RefundRequest $refundRequest,
        RefundService $refundService,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'provider_refund_id' => ['required', 'string', 'min:2', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $completed = $refundService->completeManualDigitalRefund(
            actor: $actor,
            refundRequest: $refundRequest,
            providerRefundRef: $validated['provider_refund_id'],
            note: $validated['note'] ?? null,
        );

        return ApiResponse::success(
            data: (new RefundRequestResource($completed))->resolve($request),
            message: 'Digital refund confirmed',
        );
    }
}
