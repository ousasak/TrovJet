<?php

namespace App\Services\Order;

use App\Enums\Order\CashMovementType;
use App\Enums\Order\CashShiftStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Enums\Order\PaymentTransactionStatus;
use App\Enums\Order\RefundRequestStatus;
use App\Enums\Order\RefundTransactionStatus;
use App\Enums\Order\RefundType;
use App\Integrations\Payments\PaymentGatewayManager;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Order\CashMovement;
use App\Models\Order\CashShift;
use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use App\Models\Order\PaymentVerificationEvent;
use App\Models\Order\RefundRequest;
use App\Models\Order\RefundTransaction;
use App\Services\Audit\FinancialAuditService;
use App\Services\Cashier\CashierShiftService;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Promotion\PromotionPricingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RefundService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly PaymentLedgerService $paymentLedger,
        private readonly CashierShiftService $shifts,
        private readonly RestaurantScopeService $scope,
        private readonly FinancialAuditService $audit,
        private readonly LoyaltyService $loyalty,
        private readonly PromotionPricingService $promoPricing,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createRequest(User $actor, Order $order, array $payload): RefundRequest
    {
        $order->loadMissing('restaurant');
        Gate::forUser($actor)->authorize('manage', $order);

        $idempotencyKey = filled($payload['idempotency_key'] ?? null)
            ? trim((string) $payload['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = RefundRequest::query()
                ->where('idempotency_key', $idempotencyKey)
                ->with(['order', 'orderPayment', 'requestedBy', 'approvedBy', 'processedBy', 'transactions'])
                ->first();
            if ($existing !== null) {
                if ((int) $existing->order_id !== (int) $order->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Idempotency key belongs to another order.'],
                    ]);
                }

                return $existing;
            }
        }

        return DB::transaction(function () use ($actor, $order, $payload, $idempotencyKey): RefundRequest {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $targetPayment = null;
            if (! empty($payload['order_payment_id'])) {
                $targetPayment = OrderPayment::query()
                    ->where('order_id', $lockedOrder->id)
                    ->lockForUpdate()
                    ->find((int) $payload['order_payment_id']);

                if ($targetPayment === null) {
                    throw ValidationException::withMessages([
                        'order_payment_id' => ['Selected payment transaction does not belong to this order.'],
                    ]);
                }
            }

            $settledPayments = OrderPayment::query()
                ->where('order_id', $lockedOrder->id)
                ->whereIn('status', [
                    PaymentTransactionStatus::Paid->value,
                    PaymentTransactionStatus::PartiallyRefunded->value,
                ])
                ->when($targetPayment !== null, fn ($q) => $q->where('id', $targetPayment->id))
                ->lockForUpdate()
                ->orderBy('id')
                ->get();

            if ($settledPayments->isEmpty()) {
                throw ValidationException::withMessages([
                    'order' => ['Only verified paid transactions can be refunded.'],
                ]);
            }

            $remainingCents = (int) $settledPayments->sum(
                static fn (OrderPayment $p): int => (int) round($p->remainingRefundableAmount() * 100)
            );

            $inFlightCents = (int) RefundRequest::query()
                ->where('order_id', $lockedOrder->id)
                ->when($targetPayment !== null, fn ($q) => $q->where('order_payment_id', $targetPayment->id))
                ->whereIn('status', [
                    RefundRequestStatus::PendingApproval->value,
                    RefundRequestStatus::Approved->value,
                    RefundRequestStatus::Processing->value,
                ])
                ->get()
                ->sum(static fn (RefundRequest $r): int => (int) round((float) $r->amount * 100));

            $availableCents = max($remainingCents - $inFlightCents, 0);
            if ($availableCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['No remaining refundable balance is available on this order.'],
                ]);
            }

            $refundType = RefundType::from((string) ($payload['refund_type'] ?? RefundType::Partial->value));
            $requestedAmountCents = $refundType === RefundType::Full && ! isset($payload['amount'])
                ? $availableCents
                : (int) round((float) ($payload['amount'] ?? 0) * 100);

            if ($requestedAmountCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Refund amount must be greater than zero.'],
                ]);
            }

            if ($requestedAmountCents > $availableCents) {
                throw ValidationException::withMessages([
                    'amount' => ['Refund amount cannot exceed remaining refundable balance ($'.number_format($availableCents / 100, 2).').'],
                ]);
            }

            $reason = trim((string) ($payload['reason'] ?? ''));
            if ($reason === '') {
                throw ValidationException::withMessages([
                    'reason' => ['Refund reason is required.'],
                ]);
            }

            $primaryPayment = $targetPayment ?? $settledPayments->first();
            $refundMethod = isset($payload['refund_method'])
                ? PaymentMethod::from((string) $payload['refund_method'])
                : ($primaryPayment->payment_method instanceof PaymentMethod
                    ? $primaryPayment->payment_method
                    : PaymentMethod::from((string) $primaryPayment->payment_method));

            $refundRequest = RefundRequest::query()->create([
                'refund_number' => 'REF-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                'order_id' => $lockedOrder->id,
                'restaurant_id' => $lockedOrder->restaurant_id,
                'order_payment_id' => $targetPayment?->id,
                'refund_type' => $refundType->value,
                'refund_method' => $refundMethod->value,
                'amount' => round($requestedAmountCents / 100, 2),
                'currency' => $primaryPayment->currency ?? 'USD',
                'exchange_rate_snapshot' => (float) ($primaryPayment->exchange_rate_snapshot ?? $lockedOrder->exchange_rate ?? 4100),
                'reason' => $reason,
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                'supporting_reference' => filled($payload['supporting_reference'] ?? null) ? trim((string) $payload['supporting_reference']) : null,
                'refund_items' => $payload['refund_items'] ?? null,
                'status' => RefundRequestStatus::PendingApproval->value,
                'requested_by_user_id' => $actor->id,
                'idempotency_key' => $idempotencyKey,
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedOrder->restaurant_id,
                action: 'refund.requested',
                entityType: 'refund_request',
                entityId: $refundRequest->id,
                previousState: null,
                newState: [
                    'refundNumber' => $refundRequest->refund_number,
                    'orderNumber' => $lockedOrder->order_number,
                    'type' => $refundType->value,
                    'amount' => $refundRequest->amount,
                    'method' => $refundMethod->value,
                ],
                reason: $reason,
                requestReference: $refundRequest->refund_number,
            );

            return $refundRequest->load(['order', 'orderPayment', 'requestedBy', 'approvedBy', 'processedBy', 'transactions']);
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function approveRequest(User $actor, RefundRequest $refundRequest, ?string $notes = null): RefundRequest
    {
        $refundRequest->loadMissing('order.restaurant');
        Gate::forUser($actor)->authorize('manage', $refundRequest->order);

        if (! $this->scope->isManagerOrAbove($actor)) {
            throw new AuthorizationException('Only managers, owners, or administrators can approve refund requests.');
        }

        if ((int) $refundRequest->requested_by_user_id === (int) $actor->id) {
            throw new AuthorizationException('Users cannot approve their own refund request (separation of duties).');
        }

        return DB::transaction(function () use ($actor, $refundRequest, $notes): RefundRequest {
            /** @var RefundRequest $locked */
            $locked = RefundRequest::query()->whereKey($refundRequest->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== RefundRequestStatus::PendingApproval) {
                throw ValidationException::withMessages([
                    'status' => ["Only pending refund requests can be approved (current: {$locked->status->value})."],
                ]);
            }

            $locked->update([
                'status' => RefundRequestStatus::Approved->value,
                'approved_by_user_id' => $actor->id,
                'approved_at' => now(),
                'notes' => filled($notes) ? trim($notes) : $locked->notes,
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'refund.approved',
                entityType: 'refund_request',
                entityId: $locked->id,
                previousState: ['status' => RefundRequestStatus::PendingApproval->value],
                newState: ['status' => RefundRequestStatus::Approved->value],
                reason: $notes,
                requestReference: $locked->refund_number,
            );

            return $locked->refresh()->load(['order', 'orderPayment', 'requestedBy', 'approvedBy', 'processedBy', 'transactions']);
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function rejectRequest(User $actor, RefundRequest $refundRequest, string $reason): RefundRequest
    {
        $refundRequest->loadMissing('order.restaurant');
        Gate::forUser($actor)->authorize('manage', $refundRequest->order);

        if (! $this->scope->isManagerOrAbove($actor)) {
            throw new AuthorizationException('Only managers, owners, or administrators can reject refund requests.');
        }

        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => ['Rejection reason is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $refundRequest, $reason): RefundRequest {
            /** @var RefundRequest $locked */
            $locked = RefundRequest::query()->whereKey($refundRequest->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [RefundRequestStatus::PendingApproval, RefundRequestStatus::Approved], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot reject a refund request with status {$locked->status->value}."],
                ]);
            }

            $prev = $locked->status->value;
            $locked->update([
                'status' => RefundRequestStatus::Rejected->value,
                'rejected_by_user_id' => $actor->id,
                'rejected_at' => now(),
                'rejection_reason' => trim($reason),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'refund.rejected',
                entityType: 'refund_request',
                entityId: $locked->id,
                previousState: ['status' => $prev],
                newState: ['status' => RefundRequestStatus::Rejected->value],
                reason: trim($reason),
                requestReference: $locked->refund_number,
            );

            return $locked->refresh()->load(['order', 'orderPayment', 'requestedBy', 'approvedBy', 'rejectedBy', 'processedBy', 'transactions']);
        });
    }

    /**
     * Execute an approved refund across allocated payment transactions.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function executeRequest(User $actor, RefundRequest $refundRequest, ?int $cashShiftId = null): RefundRequest
    {
        $refundRequest->loadMissing('order.restaurant');
        Gate::forUser($actor)->authorize('manage', $refundRequest->order);

        if (! $this->scope->isManagerOrAbove($actor)) {
            throw new AuthorizationException('Only managers, owners, or administrators can execute refunds.');
        }

        // Phase 1: Validate & allocate transactions inside DB transaction
        $prepared = DB::transaction(function () use ($actor, $refundRequest, $cashShiftId): array {
            /** @var RefundRequest $lockedReq */
            $lockedReq = RefundRequest::query()->whereKey($refundRequest->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($lockedReq->order_id)->lockForUpdate()->firstOrFail();

            if ($lockedReq->status !== RefundRequestStatus::Approved) {
                throw ValidationException::withMessages([
                    'status' => ["Refund request must be APPROVED before execution (current: {$lockedReq->status->value})."],
                ]);
            }

            // Prevent duplicate execution
            if ($lockedReq->transactions()->whereIn('status', [
                RefundTransactionStatus::Success->value,
                RefundTransactionStatus::Pending->value,
                RefundTransactionStatus::Processing->value,
            ])->exists()) {
                throw ValidationException::withMessages([
                    'status' => ['Refund transactions have already been created for this request.'],
                ]);
            }

            $shift = null;
            if ($cashShiftId !== null) {
                $shift = CashShift::query()
                    ->where('restaurant_id', $lockedOrder->restaurant_id)
                    ->lockForUpdate()
                    ->find($cashShiftId);

                if ($shift === null || $shift->status !== CashShiftStatus::Open) {
                    throw ValidationException::withMessages([
                        'cash_shift_id' => ['Refunds can only attach to an OPEN cashier shift in this restaurant.'],
                    ]);
                }
            } else {
                $shift = $this->shifts->findActiveShiftForCashier($actor, $lockedOrder->restaurant_id);
            }

            $eligiblePayments = OrderPayment::query()
                ->where('order_id', $lockedOrder->id)
                ->whereIn('status', [
                    PaymentTransactionStatus::Paid->value,
                    PaymentTransactionStatus::PartiallyRefunded->value,
                ])
                ->when($lockedReq->order_payment_id !== null, fn ($q) => $q->where('id', $lockedReq->order_payment_id))
                ->lockForUpdate()
                ->orderBy('id')
                ->get();

            $toAllocateCents = (int) round((float) $lockedReq->amount * 100);
            $allocations = [];

            foreach ($eligiblePayments as $p) {
                if ($toAllocateCents <= 0) {
                    break;
                }
                $availCents = (int) round($p->remainingRefundableAmount() * 100);
                if ($availCents <= 0) {
                    continue;
                }
                $sliceCents = min($availCents, $toAllocateCents);
                $toAllocateCents -= $sliceCents;

                $method = $lockedReq->refund_method instanceof PaymentMethod
                    ? $lockedReq->refund_method
                    : PaymentMethod::from((string) $lockedReq->refund_method);

                $sliceUsd = round($sliceCents / 100, 2);
                $rate = (float) ($p->exchange_rate_snapshot ?: $lockedOrder->exchange_rate ?: 4100);
                $sliceKhr = round(($sliceUsd * $rate) / 100) * 100;

                $tx = RefundTransaction::query()->create([
                    'refund_request_id' => $lockedReq->id,
                    'order_id' => $lockedOrder->id,
                    'order_payment_id' => $p->id,
                    'restaurant_id' => $lockedOrder->restaurant_id,
                    'cash_shift_id' => $method === PaymentMethod::Cash ? $shift?->id : null,
                    'refund_method' => $method->value,
                    'provider' => $p->provider,
                    'amount' => $sliceUsd,
                    'currency' => $p->currency ?? 'USD',
                    'exchange_rate_snapshot' => $rate,
                    'amount_khr' => $sliceKhr,
                    'status' => RefundTransactionStatus::Processing->value,
                    'processed_by_user_id' => $actor->id,
                ]);

                $allocations[] = [
                    'payment' => $p,
                    'transaction' => $tx,
                    'method' => $method,
                ];
            }

            if ($toAllocateCents > 0 || $allocations === []) {
                throw ValidationException::withMessages([
                    'amount' => ['Insufficient remaining refundable balance across original payments.'],
                ]);
            }

            $lockedReq->update([
                'status' => RefundRequestStatus::Processing->value,
                'processed_by_user_id' => $actor->id,
            ]);

            return [
                'request' => $lockedReq,
                'order' => $lockedOrder,
                'shift' => $shift,
                'allocations' => $allocations,
            ];
        });

        // Phase 2: Invoke external gateways OUTSIDE DB transaction for digital refunds
        $gatewayResults = [];
        foreach ($prepared['allocations'] as $alloc) {
            /** @var OrderPayment $payment */
            $payment = $alloc['payment'];
            /** @var RefundTransaction $tx */
            $tx = $alloc['transaction'];
            /** @var PaymentMethod $method */
            $method = $alloc['method'];

            if ($method === PaymentMethod::Cash) {
                $gatewayResults[$tx->id] = ['status' => 'SUCCESS', 'providerRefundId' => null, 'reason' => null, 'metadata' => []];
            } else {
                $gateway = $this->gateways->forMethod($method);
                $gatewayResults[$tx->id] = $gateway !== null
                    ? $gateway->refundTransaction($payment, $tx)
                    : ['status' => 'PENDING', 'providerRefundId' => null, 'reason' => 'Manual digital refund pending.', 'metadata' => []];
            }
        }

        // Phase 3: Commit final refund states, cash movements, payment updates, and coupon restoration atomically
        return DB::transaction(function () use ($actor, $prepared, $gatewayResults): RefundRequest {
            /** @var RefundRequest $lockedReq */
            $lockedReq = RefundRequest::query()->whereKey($prepared['request']->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($prepared['order']->id)->lockForUpdate()->firstOrFail();

            $allSuccess = true;
            $anyFailed = false;

            foreach ($prepared['allocations'] as $alloc) {
                /** @var OrderPayment $payment */
                $payment = OrderPayment::query()->whereKey($alloc['payment']->id)->lockForUpdate()->firstOrFail();
                /** @var RefundTransaction $tx */
                $tx = RefundTransaction::query()->whereKey($alloc['transaction']->id)->lockForUpdate()->firstOrFail();
                $res = $gatewayResults[$tx->id];

                if ($res['status'] === 'SUCCESS') {
                    $tx->update([
                        'status' => RefundTransactionStatus::Success->value,
                        'provider_refund_id' => $res['providerRefundId'] ?? null,
                        'processed_at' => now(),
                        'metadata' => $res['metadata'] ?? [],
                    ]);

                    $this->applySuccessfulRefundToPayment($actor, $lockedOrder, $payment, $tx);
                } elseif ($res['status'] === 'FAILED') {
                    $allSuccess = false;
                    $anyFailed = true;
                    $tx->update([
                        'status' => RefundTransactionStatus::Failed->value,
                        'failure_reason' => $res['reason'] ?? 'Provider refund failed.',
                        'processed_at' => now(),
                        'metadata' => $res['metadata'] ?? [],
                    ]);
                } else {
                    // PENDING digital refund (requires provider webhook or manager manual confirmation)
                    $allSuccess = false;
                    $tx->update([
                        'status' => RefundTransactionStatus::Pending->value,
                        'failure_reason' => $res['reason'] ?? null,
                        'metadata' => $res['metadata'] ?? [],
                    ]);
                }
            }

            if ($anyFailed && ! $allSuccess) {
                $lockedReq->update([
                    'status' => RefundRequestStatus::Failed->value,
                    'processed_at' => now(),
                ]);
            } elseif ($allSuccess) {
                $lockedReq->update([
                    'status' => RefundRequestStatus::Completed->value,
                    'processed_at' => now(),
                ]);
                $this->restoreCouponIfFullyRefunded($lockedOrder, $lockedReq);
            } else {
                $lockedReq->update([
                    'status' => RefundRequestStatus::Processing->value,
                ]);
            }

            $this->paymentLedger->syncOrderPaymentSummary($lockedOrder, $actor, "Refund {$lockedReq->refund_number} ({$lockedReq->status->value})");

            $lockedOrder->refresh();
            $payStatusAfter = $lockedOrder->payment_status instanceof PaymentStatus
                ? $lockedOrder->payment_status
                : PaymentStatus::from((string) $lockedOrder->payment_status);

            if (in_array($payStatusAfter, [PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded], true)) {
                $isFullRefund = $payStatusAfter === PaymentStatus::Refunded;
                $this->loyalty->handleOrderReversedOrRefunded($lockedOrder, $actor, $isFullRefund);
                if ($isFullRefund) {
                    $this->promoPricing->reverseOrderPromotionUsages($lockedOrder);
                }
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedOrder->restaurant_id,
                action: 'refund.executed',
                entityType: 'refund_request',
                entityId: $lockedReq->id,
                previousState: ['status' => RefundRequestStatus::Approved->value],
                newState: [
                    'status' => $lockedReq->status->value,
                    'amount' => $lockedReq->amount,
                    'method' => $lockedReq->refund_method instanceof PaymentMethod ? $lockedReq->refund_method->value : (string) $lockedReq->refund_method,
                ],
                reason: $lockedReq->reason,
                requestReference: $lockedReq->refund_number,
            );

            return $lockedReq->refresh()->load(['order', 'orderPayment', 'requestedBy', 'approvedBy', 'processedBy', 'transactions']);
        });
    }

    /**
     * Controlled manual completion for pending digital refunds when provider lacks automated refund API.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function completeManualDigitalRefund(
        User $actor,
        RefundRequest $refundRequest,
        string $providerRefundRef,
        ?string $note = null,
    ): RefundRequest {
        $refundRequest->loadMissing('order.restaurant');
        Gate::forUser($actor)->authorize('manage', $refundRequest->order);

        if (! $this->scope->isManagerOrAbove($actor)) {
            throw new AuthorizationException('Only managers, owners, or administrators can confirm manual digital refunds.');
        }

        if (! filled($providerRefundRef)) {
            throw ValidationException::withMessages([
                'provider_refund_id' => ['A bank or provider refund reference is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $refundRequest, $providerRefundRef, $note): RefundRequest {
            /** @var RefundRequest $lockedReq */
            $lockedReq = RefundRequest::query()->whereKey($refundRequest->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($lockedReq->order_id)->lockForUpdate()->firstOrFail();

            if ($lockedReq->status !== RefundRequestStatus::Processing) {
                throw ValidationException::withMessages([
                    'status' => ['Only PROCESSING digital refund requests can be manually confirmed.'],
                ]);
            }

            $pendingTxs = RefundTransaction::query()
                ->where('refund_request_id', $lockedReq->id)
                ->whereIn('status', [RefundTransactionStatus::Pending->value, RefundTransactionStatus::Processing->value])
                ->lockForUpdate()
                ->get();

            if ($pendingTxs->isEmpty()) {
                throw ValidationException::withMessages([
                    'status' => ['No pending refund transactions found on this request.'],
                ]);
            }

            foreach ($pendingTxs as $tx) {
                /** @var OrderPayment $payment */
                $payment = OrderPayment::query()->whereKey($tx->order_payment_id)->lockForUpdate()->firstOrFail();

                $tx->update([
                    'status' => RefundTransactionStatus::Success->value,
                    'provider_refund_id' => trim($providerRefundRef),
                    'processed_by_user_id' => $actor->id,
                    'processed_at' => now(),
                    'metadata' => array_merge($tx->metadata ?? [], ['manualVerificationNote' => $note]),
                ]);

                $this->applySuccessfulRefundToPayment($actor, $lockedOrder, $payment, $tx);
            }

            $lockedReq->update([
                'status' => RefundRequestStatus::Completed->value,
                'processed_by_user_id' => $actor->id,
                'processed_at' => now(),
                'supporting_reference' => trim($providerRefundRef),
            ]);

            $this->restoreCouponIfFullyRefunded($lockedOrder, $lockedReq);
            $this->paymentLedger->syncOrderPaymentSummary($lockedOrder, $actor, "Digital refund {$lockedReq->refund_number} confirmed (Ref: {$providerRefundRef})");

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedOrder->restaurant_id,
                action: 'refund.manual_completed',
                entityType: 'refund_request',
                entityId: $lockedReq->id,
                previousState: ['status' => RefundRequestStatus::Processing->value],
                newState: ['status' => RefundRequestStatus::Completed->value, 'providerRefundId' => trim($providerRefundRef)],
                reason: $note ?: $lockedReq->reason,
                requestReference: $lockedReq->refund_number,
            );

            return $lockedReq->refresh()->load(['order', 'orderPayment', 'requestedBy', 'approvedBy', 'processedBy', 'transactions']);
        });
    }

    private function applySuccessfulRefundToPayment(
        User $actor,
        Order $order,
        OrderPayment $payment,
        RefundTransaction $tx,
    ): void {
        $prevStatus = $payment->status instanceof PaymentTransactionStatus
            ? $payment->status
            : PaymentTransactionStatus::from((string) $payment->status);

        $newRefundedCents = (int) round((float) $payment->refunded_amount * 100) + (int) round((float) $tx->amount * 100);
        $paymentAmountCents = (int) round((float) $payment->amount * 100);
        $newRefundedCents = min($newRefundedCents, $paymentAmountCents);

        $nextPaymentStatus = $newRefundedCents >= $paymentAmountCents
            ? PaymentTransactionStatus::Refunded
            : PaymentTransactionStatus::PartiallyRefunded;

        $payment->update([
            'refunded_amount' => round($newRefundedCents / 100, 2),
            'status' => $nextPaymentStatus->value,
        ]);

        PaymentVerificationEvent::query()->create([
            'order_payment_id' => $payment->id,
            'order_id' => $order->id,
            'restaurant_id' => $order->restaurant_id,
            'event_type' => 'REFUND_APPLIED',
            'previous_status' => $prevStatus->value,
            'new_status' => $nextPaymentStatus->value,
            'provider' => $tx->provider,
            'provider_transaction_id' => $tx->provider_refund_id,
            'actor_user_id' => $actor->id,
            'note' => 'Refund applied ($'.number_format((float) $tx->amount, 2).')',
            'occurred_at' => now(),
        ]);

        if (($tx->refund_method instanceof PaymentMethod ? $tx->refund_method : PaymentMethod::from((string) $tx->refund_method)) === PaymentMethod::Cash && $tx->cash_shift_id !== null) {
            $isKhr = strtoupper((string) $tx->currency) === 'KHR';
            CashMovement::query()->create([
                'cash_shift_id' => $tx->cash_shift_id,
                'restaurant_id' => $order->restaurant_id,
                'type' => CashMovementType::CashRefund->value,
                'amount' => $isKhr ? (float) ($tx->amount_khr ?? round($tx->amount * $tx->exchange_rate_snapshot)) : (float) $tx->amount,
                'currency' => $isKhr ? 'KHR' : 'USD',
                'reason' => "Cash refund for order {$order->order_number}",
                'reference' => $tx->refundRequest?->refund_number ?? "REF-TX-{$tx->id}",
                'order_payment_id' => $payment->id,
                'refund_transaction_id' => $tx->id,
                'created_by_user_id' => $actor->id,
                'approved_by_user_id' => $tx->refundRequest?->approved_by_user_id,
                'occurred_at' => now(),
            ]);
        }
    }

    private function restoreCouponIfFullyRefunded(Order $order, RefundRequest $refundRequest): void
    {
        if ($order->coupon_id === null || $order->coupon_restored) {
            return;
        }

        $totalRefundedCents = (int) RefundTransaction::query()
            ->where('order_id', $order->id)
            ->where('status', RefundTransactionStatus::Success->value)
            ->get()
            ->sum(static fn (RefundTransaction $t): int => (int) round((float) $t->amount * 100));

        $settledCents = $this->paymentLedger->settledAmountCents($order);

        if ($settledCents > 0 && $totalRefundedCents >= $settledCents) {
            $order->update(['coupon_restored' => true]);
            $refundRequest->update(['coupon_restored' => true]);

            Coupon::query()
                ->where('id', $order->coupon_id)
                ->where('used_count', '>', 0)
                ->decrement('used_count');
        }
    }
}
