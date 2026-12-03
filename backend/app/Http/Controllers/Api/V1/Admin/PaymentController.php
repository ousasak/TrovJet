<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentTransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Order\OrderPaymentResource;
use App\Models\Auth\User;
use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Order\PaymentLedgerService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function index(Request $request, RestaurantScopeService $scope): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->input('restaurant_slug'));

        $query = OrderPayment::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['order:id,order_number,total,payment_status,status', 'shift:id,shift_number', 'cashier:id,name', 'verifiedBy:id,name', 'verificationEvents'])
            ->latest('created_at')
            ->latest('id');

        if ($method = PaymentMethod::tryFrom((string) $request->input('payment_method', ''))) {
            $query->where('payment_method', $method->value);
        }

        if (filled($request->input('provider'))) {
            $query->where('provider', trim((string) $request->input('provider')));
        }

        if ($status = PaymentTransactionStatus::tryFrom((string) $request->input('status', ''))) {
            $query->where('status', $status->value);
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
                    ->where('payment_number', $operator, $pattern)
                    ->orWhere('payment_reference', $operator, $pattern)
                    ->orWhere('provider_transaction_id', $operator, $pattern)
                    ->orWhereHas('order', fn (Builder $oq): Builder => $oq->where('order_number', $operator, $pattern));
            });
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 60);
        $page = max((int) $request->input('page', 1), 1);
        $paginator = $query->paginate(perPage: $perPage, page: $page);

        // Compute summary totals across matching scope (separating settled vs pending!)
        $allScope = (clone $query)->get(['id', 'status', 'amount', 'refunded_amount', 'payment_method']);
        $summary = [
            'collectedUsd' => round((float) $allScope->filter(fn ($p) => ($p->status instanceof PaymentTransactionStatus ? $p->status : PaymentTransactionStatus::from((string) $p->status))->isSettled())->sum('amount'), 2),
            'pendingUsd' => round((float) $allScope->filter(fn ($p) => in_array($p->status instanceof PaymentTransactionStatus ? $p->status->value : (string) $p->status, ['PENDING', 'PROCESSING'], true))->sum('amount'), 2),
            'failedUsd' => round((float) $allScope->filter(fn ($p) => ($p->status instanceof PaymentTransactionStatus ? $p->status->value : (string) $p->status) === 'FAILED')->sum('amount'), 2),
            'refundedUsd' => round((float) $allScope->sum('refunded_amount'), 2),
            'pendingCount' => $allScope->filter(fn ($p) => in_array($p->status instanceof PaymentTransactionStatus ? $p->status->value : (string) $p->status, ['PENDING', 'PROCESSING'], true))->count(),
        ];

        return ApiResponse::success(
            data: OrderPaymentResource::collection($paginator->getCollection())->resolve($request),
            message: 'Payments loaded',
            meta: array_merge(ApiResponse::paginationMeta($paginator), ['summary' => $summary]),
        );
    }

    public function show(Request $request, OrderPayment $payment): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $payment->loadMissing(['order.restaurant', 'shift', 'cashier', 'verifiedBy', 'verificationEvents.actor']);
        Gate::forUser($actor)->authorize('manage', $payment->order);

        return ApiResponse::success(
            data: (new OrderPaymentResource($payment))->resolve($request),
            message: 'Payment loaded',
        );
    }

    public function storeForOrder(
        Request $request,
        Order $order,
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

        $payment = $ledger->recordPayment($actor, $order, $validated);

        return ApiResponse::success(
            data: (new OrderPaymentResource($payment))->resolve($request),
            message: 'Payment recorded',
            status: 201,
        );
    }

    public function verify(
        Request $request,
        OrderPayment $payment,
        PaymentLedgerService $ledger,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'amount' => ['nullable', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $verified = $ledger->verifyManually(
            actor: $actor,
            payment: $payment,
            paymentReference: $validated['payment_reference'] ?? null,
            note: $validated['note'] ?? null,
            verifiedAmount: isset($validated['amount']) ? (float) $validated['amount'] : null,
        );

        return ApiResponse::success(
            data: (new OrderPaymentResource($verified))->resolve($request),
            message: 'Payment verified',
        );
    }

    public function reject(
        Request $request,
        OrderPayment $payment,
        PaymentLedgerService $ledger,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:255'],
        ]);

        $rejected = $ledger->rejectManually($actor, $payment, $validated['reason']);

        return ApiResponse::success(
            data: (new OrderPaymentResource($rejected))->resolve($request),
            message: 'Payment rejected',
        );
    }

    public function checkStatus(
        Request $request,
        OrderPayment $payment,
        PaymentLedgerService $ledger,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $result = $ledger->checkProviderStatus($actor, $payment);

        return ApiResponse::success(
            data: [
                'payment' => (new OrderPaymentResource($result['payment']))->resolve($request),
                'providerCheck' => $result['providerCheck'],
            ],
            message: 'Provider status checked',
        );
    }
}
