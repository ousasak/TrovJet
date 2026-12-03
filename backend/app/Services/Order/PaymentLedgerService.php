<?php

namespace App\Services\Order;

use App\Enums\Auth\StaffPermission;
use App\Enums\Order\CashMovementType;
use App\Enums\Order\CashShiftStatus;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Enums\Order\PaymentTransactionStatus;
use App\Enums\Table\DiningSessionStatus;
use App\Enums\Table\SplitBillStatus;
use App\Events\Order\OrderPaymentVerified;
use App\Events\Table\DiningSessionUpdated;
use App\Integrations\Payments\PaymentGatewayManager;
use App\Models\Auth\User;
use App\Models\Catalog\ExchangeRate;
use App\Models\Delivery\Delivery;
use App\Models\Order\CashMovement;
use App\Models\Order\CashShift;
use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use App\Models\Order\OrderStatusHistory;
use App\Models\Order\PaymentVerificationEvent;
use App\Models\Table\BillPaymentAllocation;
use App\Models\Table\DiningSession;
use App\Models\Table\SplitBill;
use App\Services\Audit\FinancialAuditService;
use App\Services\Cashier\CashierShiftService;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Loyalty\LoyaltyService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentLedgerService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly CashierShiftService $shifts,
        private readonly RestaurantScopeService $scope,
        private readonly FinancialAuditService $audit,
        private readonly LoyaltyService $loyalty,
    ) {}

    /**
     * Record a payment transaction (cash, partial/split, or digital payment intent) against an order.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function recordPayment(
        ?User $actor,
        Order $order,
        array $payload,
        bool $allowCustomerSelfInitiate = false,
        bool $allowAssignedDriverCod = false,
    ): OrderPayment {
        $order->loadMissing('restaurant');

        if ($allowAssignedDriverCod && $actor !== null) {
            $ownsDelivery = Delivery::query()
                ->where('order_id', $order->id)
                ->where('driver_user_id', $actor->id)
                ->exists();
            if (! $ownsDelivery) {
                throw new AuthorizationException('Drivers can only record COD for their assigned delivery.');
            }
        } elseif ($allowCustomerSelfInitiate && $actor !== null) {
            Gate::forUser($actor)->authorize('view', $order);
        } elseif ($actor !== null) {
            Gate::forUser($actor)->authorize('manage', $order);
        } else {
            throw new AuthorizationException('Authentication required.');
        }

        $idempotencyKey = filled($payload['idempotency_key'] ?? null)
            ? trim((string) $payload['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = OrderPayment::query()
                ->where('idempotency_key', $idempotencyKey)
                ->with(['verificationEvents', 'cashier', 'verifiedBy'])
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

        return DB::transaction(function () use ($actor, $order, $payload, $idempotencyKey, $allowCustomerSelfInitiate, $allowAssignedDriverCod): OrderPayment {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $orderStatus = $lockedOrder->status instanceof OrderStatus
                ? $lockedOrder->status
                : OrderStatus::from((string) $lockedOrder->status);

            if ($orderStatus === OrderStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'order' => ['Cannot record payment for a cancelled order.'],
                ]);
            }

            $method = PaymentMethod::from((string) ($payload['payment_method'] ?? $lockedOrder->payment_method?->value ?? PaymentMethod::Cash->value));
            $currency = strtoupper((string) ($payload['currency'] ?? 'USD'));
            if (! in_array($currency, ['USD', 'KHR'], true)) {
                throw ValidationException::withMessages([
                    'currency' => ['Supported currencies are USD and KHR.'],
                ]);
            }

            if ($allowCustomerSelfInitiate && $method !== PaymentMethod::Cash) {
                $existingActive = OrderPayment::query()
                    ->where('order_id', $lockedOrder->id)
                    ->where('payment_method', $method->value)
                    ->whereIn('status', [
                        PaymentTransactionStatus::Pending->value,
                        PaymentTransactionStatus::Processing->value,
                    ])
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                if ($existingActive !== null) {
                    $gateway = $this->gateways->forMethod($method);
                    if ($gateway !== null) {
                        $intent = $gateway->createPaymentIntent($lockedOrder, $existingActive);
                        $existingActive->update([
                            'qr_payload' => $intent['qrPayload'],
                            'provider_expires_at' => $intent['expiresAt'] ? now()->parse($intent['expiresAt']) : null,
                            'metadata' => array_merge($intent['metadata'], [
                                'checkoutUrl' => $intent['checkoutUrl'],
                            ]),
                        ]);
                    }

                    return $existingActive->fresh(['verificationEvents', 'cashier', 'verifiedBy']);
                }
            }

            $exchangeRate = (float) ($lockedOrder->exchange_rate ?: (ExchangeRate::current()?->rate ?? config('trovjet.khr_per_usd', 4100)));
            if ($exchangeRate <= 0) {
                $exchangeRate = 4100.0;
            }

            // Compute remaining payable balance in integer cents
            $settledCents = $this->settledAmountCents($lockedOrder);
            $inFlightCents = $this->inFlightAmountCents($lockedOrder);
            $orderTotalCents = (int) round((float) $lockedOrder->total * 100);
            $remainingCents = max($orderTotalCents - $settledCents, 0);

            if ($remainingCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Order is already fully paid.'],
                ]);
            }

            if (isset($payload['amount']) && $payload['amount'] !== null && $payload['amount'] !== '') {
                $requestedRaw = (float) $payload['amount'];
                if ($requestedRaw <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => ['Payment amount must be greater than zero.'],
                    ]);
                }

                if ($currency === 'KHR') {
                    $appliedKhr = (int) round($requestedRaw);
                    $appliedUsdCents = (int) round(($appliedKhr / $exchangeRate) * 100);
                    $expectedRemainKhr = (int) round((($remainingCents / 100) * $exchangeRate) / 100) * 100;

                    if (isset($payload['expected_usd_cents'])) {
                        $expectedSliceCents = (int) $payload['expected_usd_cents'];
                        if ($expectedSliceCents > 0 && abs($appliedUsdCents - $expectedSliceCents) <= 2) {
                            $appliedUsdCents = $expectedSliceCents;
                        }
                    } elseif (abs($appliedUsdCents - $remainingCents) <= 2 && $appliedKhr >= $expectedRemainKhr) {
                        $appliedUsdCents = $remainingCents;
                    }
                } else {
                    $appliedUsdCents = (int) round($requestedRaw * 100);
                    $appliedKhr = (int) round((($appliedUsdCents / 100) * $exchangeRate) / 100) * 100;
                }
            } else {
                $appliedUsdCents = $remainingCents;
                $appliedKhr = (int) round((($appliedUsdCents / 100) * $exchangeRate) / 100) * 100;
            }

            if ($appliedUsdCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Payment amount must be greater than zero.'],
                ]);
            }

            // Prevent overpaying beyond remaining balance (+1 cent tolerance for KHR conversion rounding)
            $toleranceCents = $currency === 'KHR' ? 2 : 0;
            if ($appliedUsdCents > ($remainingCents + $toleranceCents)) {
                throw ValidationException::withMessages([
                    'amount' => ['Payment amount cannot exceed remaining payable balance ($'.number_format($remainingCents / 100, 2).').'],
                ]);
            }
            if ($appliedUsdCents > $remainingCents) {
                $appliedUsdCents = $remainingCents;
            }

            if (($settledCents + $inFlightCents + $appliedUsdCents) > ($orderTotalCents + $toleranceCents)) {
                throw ValidationException::withMessages([
                    'amount' => ['Pending and settled payments combined cannot exceed the order total.'],
                ]);
            }

            // Resolve cashier shift (only for staff/POS operations, never customer self-checkout or driver road COD)
            $shift = null;
            if (! $allowCustomerSelfInitiate && ! $allowAssignedDriverCod && $actor !== null) {
                $shift = $this->resolveShiftForPayment($actor, $lockedOrder, $payload['cash_shift_id'] ?? null);
            }

            $appliedUsd = round($appliedUsdCents / 100, 2);
            $tenderedAmount = null;
            $changeAmount = null;

            $initialStatus = PaymentTransactionStatus::Pending;
            $paidAt = null;
            $verifiedAt = null;
            $verifiedById = null;

            if ($method === PaymentMethod::Cash) {
                if ($allowCustomerSelfInitiate) {
                    throw new AuthorizationException('Customers cannot mark cash payments directly.');
                }

                $expectedInCurrency = $currency === 'KHR' ? (float) $appliedKhr : $appliedUsd;
                $rawTendered = isset($payload['tendered_amount']) && $payload['tendered_amount'] !== null && $payload['tendered_amount'] !== ''
                    ? (float) $payload['tendered_amount']
                    : (isset($payload['paid_amount']) && $payload['paid_amount'] !== null && $payload['paid_amount'] !== ''
                        ? (float) $payload['paid_amount']
                        : $expectedInCurrency);

                $tenderedInCurrency = $currency === 'KHR'
                    ? round($rawTendered, 0)
                    : round($rawTendered, 2);

                if ($tenderedInCurrency < $expectedInCurrency) {
                    throw ValidationException::withMessages([
                        'tendered_amount' => ['Cash tendered cannot be less than the payment amount.'],
                    ]);
                }

                $tenderedAmount = $tenderedInCurrency;
                $changeAmount = $currency === 'KHR'
                    ? max(0.0, round(($tenderedInCurrency - $expectedInCurrency) / 100) * 100)
                    : max(0.0, round(($tenderedInCurrency * 100 - $expectedInCurrency * 100) / 100, 2));

                $initialStatus = PaymentTransactionStatus::Paid;
                $paidAt = now();
                $verifiedAt = now();
                $verifiedById = $actor->id;
            }

            $providerCode = $this->gateways->providerCodeForMethod($method);
            $paymentNumber = 'PAY-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6));

            $payment = OrderPayment::query()->create([
                'payment_number' => $paymentNumber,
                'order_id' => $lockedOrder->id,
                'restaurant_id' => $lockedOrder->restaurant_id,
                'cash_shift_id' => $shift?->id,
                'dining_session_id' => isset($payload['dining_session_id']) ? (int) $payload['dining_session_id'] : $lockedOrder->dining_session_id,
                'split_bill_id' => isset($payload['split_bill_id']) ? (int) $payload['split_bill_id'] : null,
                'cashier_user_id' => $allowCustomerSelfInitiate ? null : $actor?->id,
                'payment_method' => $method->value,
                'provider' => $providerCode,
                'payment_reference' => $paymentNumber,
                'idempotency_key' => $idempotencyKey,
                'amount' => $appliedUsd,
                'tendered_amount' => $tenderedAmount,
                'change_amount' => $changeAmount,
                'currency' => $currency,
                'exchange_rate_snapshot' => $exchangeRate,
                'amount_khr' => $appliedKhr,
                'status' => $initialStatus->value,
                'refunded_amount' => 0,
                'paid_at' => $paidAt,
                'verified_at' => $verifiedAt,
                'verified_by_user_id' => $verifiedById,
                'verification_note' => filled($payload['note'] ?? null) ? trim((string) $payload['note']) : null,
            ]);

            if ($method !== PaymentMethod::Cash) {
                $gateway = $this->gateways->forMethod($method);
                if ($gateway !== null) {
                    $intent = $gateway->createPaymentIntent($lockedOrder, $payment);
                    $payment->update([
                        'qr_payload' => $intent['qrPayload'],
                        'provider_expires_at' => $intent['expiresAt'] ? now()->parse($intent['expiresAt']) : null,
                        'metadata' => array_merge($intent['metadata'], [
                            'checkoutUrl' => $intent['checkoutUrl'],
                        ]),
                    ]);
                }
            } else {
                // Record CASH_SALE movement when a shift is active
                if ($shift !== null) {
                    CashMovement::query()->create([
                        'cash_shift_id' => $shift->id,
                        'restaurant_id' => $lockedOrder->restaurant_id,
                        'type' => CashMovementType::CashSale->value,
                        'amount' => $currency === 'KHR' ? $appliedKhr : $appliedUsd,
                        'currency' => $currency,
                        'reason' => "Cash payment for order {$lockedOrder->order_number}",
                        'reference' => $payment->payment_number,
                        'order_payment_id' => $payment->id,
                        'created_by_user_id' => $actor->id,
                        'occurred_at' => now(),
                    ]);
                }
            }

            PaymentVerificationEvent::query()->create([
                'order_payment_id' => $payment->id,
                'order_id' => $lockedOrder->id,
                'restaurant_id' => $lockedOrder->restaurant_id,
                'event_type' => $method === PaymentMethod::Cash ? 'CASH_CAPTURED' : 'PROVIDER_REQUESTED',
                'previous_status' => null,
                'new_status' => $initialStatus->value,
                'provider' => $providerCode,
                'actor_user_id' => $actor?->id,
                'note' => $method === PaymentMethod::Cash ? 'Cash payment verified at counter' : 'Digital payment intent created (pending verification)',
                'payload_sanitized' => [
                    'amount' => $appliedUsd,
                    'currency' => $currency,
                    'tenderedAmount' => $tenderedAmount,
                    'changeAmount' => $changeAmount,
                ],
                'occurred_at' => now(),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedOrder->restaurant_id,
                action: 'payment.created',
                entityType: 'order_payment',
                entityId: $payment->id,
                previousState: null,
                newState: [
                    'paymentNumber' => $payment->payment_number,
                    'orderNumber' => $lockedOrder->order_number,
                    'method' => $method->value,
                    'amount' => $appliedUsd,
                    'currency' => $currency,
                    'status' => $initialStatus->value,
                    'cashShiftId' => $shift?->id,
                ],
                requestReference: $payment->payment_number,
            );

            $this->syncOrderPaymentSummary($lockedOrder, $actor);

            return $payment->refresh()->load(['order', 'verificationEvents.actor', 'cashier', 'verifiedBy', 'shift']);
        });
    }

    /**
     * Manual verification by authorized manager/owner/admin ONLY (unprivileged cashiers are blocked with 403).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function verifyManually(
        User $actor,
        OrderPayment $payment,
        ?string $paymentReference = null,
        ?string $note = null,
        ?float $verifiedAmount = null,
    ): OrderPayment {
        $payment->loadMissing('order.restaurant');
        Gate::forUser($actor)->authorize('manage', $payment->order);

        if (! $this->scope->isManagerOrAbove($actor)) {
            throw new AuthorizationException('Only managers, owners, or administrators can manually verify digital payments.');
        }

        return DB::transaction(function () use ($actor, $payment, $paymentReference, $note, $verifiedAmount): OrderPayment {
            /** @var OrderPayment $lockedPayment */
            $lockedPayment = OrderPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($lockedPayment->order_id)->lockForUpdate()->firstOrFail();

            $orderStatus = $lockedOrder->status instanceof OrderStatus ? $lockedOrder->status : OrderStatus::from((string) $lockedOrder->status);
            if ($orderStatus === OrderStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'order' => ['Cannot verify payment for a cancelled order.'],
                ]);
            }

            $currentStatus = $lockedPayment->status instanceof PaymentTransactionStatus
                ? $lockedPayment->status
                : PaymentTransactionStatus::from((string) $lockedPayment->status);

            if (! in_array($currentStatus, [PaymentTransactionStatus::Pending, PaymentTransactionStatus::Processing], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot verify a payment with status {$currentStatus->value}."],
                ]);
            }

            if ($verifiedAmount !== null) {
                $expectedCents = (int) round((float) $lockedPayment->amount * 100);
                $providedCents = (int) round($verifiedAmount * 100);
                if (abs($expectedCents - $providedCents) > 1) {
                    throw ValidationException::withMessages([
                        'amount' => ['Verified amount does not match payment transaction amount ($'.number_format((float) $lockedPayment->amount, 2).').'],
                    ]);
                }
            }

            $trimmedRef = filled($paymentReference) ? trim((string) $paymentReference) : null;
            if ($trimmedRef !== null) {
                $duplicateRef = OrderPayment::query()
                    ->where('id', '!=', $lockedPayment->id)
                    ->where('provider', $lockedPayment->provider)
                    ->where('provider_transaction_id', $trimmedRef)
                    ->exists();
                if ($duplicateRef) {
                    throw ValidationException::withMessages([
                        'payment_reference' => ['This provider transaction reference has already been used for another payment.'],
                    ]);
                }
            }

            $lockedPayment->update([
                'status' => PaymentTransactionStatus::Paid->value,
                'provider_transaction_id' => $trimmedRef ?? $lockedPayment->provider_transaction_id,
                'payment_reference' => $trimmedRef ?? $lockedPayment->payment_reference,
                'paid_at' => $lockedPayment->paid_at ?? now(),
                'verified_at' => now(),
                'verified_by_user_id' => $actor->id,
                'verification_note' => filled($note) ? trim((string) $note) : 'Manually verified by manager',
            ]);

            PaymentVerificationEvent::query()->create([
                'order_payment_id' => $lockedPayment->id,
                'order_id' => $lockedOrder->id,
                'restaurant_id' => $lockedOrder->restaurant_id,
                'event_type' => 'MANUAL_VERIFIED',
                'previous_status' => $currentStatus->value,
                'new_status' => PaymentTransactionStatus::Paid->value,
                'provider' => $lockedPayment->provider,
                'provider_transaction_id' => $lockedPayment->provider_transaction_id,
                'actor_user_id' => $actor->id,
                'note' => $lockedPayment->verification_note,
                'payload_sanitized' => ['amount' => $lockedPayment->amount, 'currency' => $lockedPayment->currency],
                'occurred_at' => now(),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedOrder->restaurant_id,
                action: 'payment.manual_verified',
                entityType: 'order_payment',
                entityId: $lockedPayment->id,
                previousState: ['status' => $currentStatus->value],
                newState: [
                    'status' => PaymentTransactionStatus::Paid->value,
                    'providerTransactionId' => $lockedPayment->provider_transaction_id,
                ],
                reason: $lockedPayment->verification_note,
                requestReference: $lockedPayment->payment_number,
            );

            $this->syncOrderPaymentSummary($lockedOrder, $actor, $lockedPayment->verification_note);

            $loaded = $lockedPayment->refresh()->load(['order', 'verificationEvents.actor', 'cashier', 'verifiedBy', 'shift']);
            DB::afterCommit(fn () => event(new OrderPaymentVerified($lockedOrder->refresh(), $loaded)));

            return $loaded;
        });
    }

    /**
     * Reject an incorrect/unverified payment claim (Manager/Owner/Admin only).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function rejectManually(User $actor, OrderPayment $payment, string $reason): OrderPayment
    {
        $payment->loadMissing('order.restaurant');
        Gate::forUser($actor)->authorize('manage', $payment->order);

        if (! $this->scope->isManagerOrAbove($actor)) {
            throw new AuthorizationException('Only managers, owners, or administrators can reject payment claims.');
        }

        return DB::transaction(function () use ($actor, $payment, $reason): OrderPayment {
            /** @var OrderPayment $lockedPayment */
            $lockedPayment = OrderPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($lockedPayment->order_id)->lockForUpdate()->firstOrFail();

            $currentStatus = $lockedPayment->status instanceof PaymentTransactionStatus
                ? $lockedPayment->status
                : PaymentTransactionStatus::from((string) $lockedPayment->status);

            if (! in_array($currentStatus, [PaymentTransactionStatus::Pending, PaymentTransactionStatus::Processing], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot reject a payment with status {$currentStatus->value}."],
                ]);
            }

            $lockedPayment->update([
                'status' => PaymentTransactionStatus::Failed->value,
                'verified_at' => now(),
                'verified_by_user_id' => $actor->id,
                'verification_note' => trim($reason),
            ]);

            PaymentVerificationEvent::query()->create([
                'order_payment_id' => $lockedPayment->id,
                'order_id' => $lockedOrder->id,
                'restaurant_id' => $lockedOrder->restaurant_id,
                'event_type' => 'MANUAL_REJECTED',
                'previous_status' => $currentStatus->value,
                'new_status' => PaymentTransactionStatus::Failed->value,
                'provider' => $lockedPayment->provider,
                'actor_user_id' => $actor->id,
                'note' => trim($reason),
                'occurred_at' => now(),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedOrder->restaurant_id,
                action: 'payment.manual_rejected',
                entityType: 'order_payment',
                entityId: $lockedPayment->id,
                previousState: ['status' => $currentStatus->value],
                newState: ['status' => PaymentTransactionStatus::Failed->value],
                reason: trim($reason),
                requestReference: $lockedPayment->payment_number,
            );

            $this->syncOrderPaymentSummary($lockedOrder, $actor, trim($reason));

            return $lockedPayment->refresh()->load(['order', 'verificationEvents.actor', 'cashier', 'verifiedBy', 'shift']);
        });
    }

    /**
     * Handle signed webhook callback from a payment provider.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function handleProviderCallback(string $provider, Request $request): OrderPayment
    {
        $gateway = $this->gateways->forProvider($provider);
        if ($gateway === null) {
            throw ValidationException::withMessages([
                'provider' => ["Unknown payment provider '{$provider}'."],
            ]);
        }

        $verification = $gateway->verifyCallback($request);
        if (! $verification['valid']) {
            throw new AuthorizationException($verification['reason'] ?? 'Invalid provider callback signature.');
        }

        $providerTxId = $verification['providerTransactionId'];
        $paymentRef = $verification['paymentReference'];

        if (! filled($paymentRef) && ! filled($providerTxId)) {
            throw ValidationException::withMessages([
                'payment_reference' => ['Callback missing payment reference and transaction ID.'],
            ]);
        }

        return DB::transaction(function () use ($gateway, $verification, $providerTxId, $paymentRef): OrderPayment {
            /** @var ?OrderPayment $lockedPayment */
            $lockedPayment = OrderPayment::query()
                ->when(filled($paymentRef), fn ($q) => $q->where('payment_number', $paymentRef)->orWhere('payment_reference', $paymentRef))
                ->when(! filled($paymentRef) && filled($providerTxId), fn ($q) => $q->where('provider_transaction_id', $providerTxId))
                ->lockForUpdate()
                ->first();

            if ($lockedPayment === null) {
                throw ValidationException::withMessages([
                    'payment_reference' => ['Payment transaction not found.'],
                ]);
            }

            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($lockedPayment->order_id)->lockForUpdate()->firstOrFail();
            $currentStatus = $lockedPayment->status instanceof PaymentTransactionStatus
                ? $lockedPayment->status
                : PaymentTransactionStatus::from((string) $lockedPayment->status);

            // Idempotent duplicate callback handling
            if ($currentStatus === PaymentTransactionStatus::Paid) {
                if ($providerTxId === null || $lockedPayment->provider_transaction_id === $providerTxId) {
                    return $lockedPayment->load(['order', 'verificationEvents', 'cashier', 'verifiedBy']);
                }

                throw ValidationException::withMessages([
                    'transaction_id' => ['Payment already settled with a different transaction ID.'],
                ]);
            }

            // Replay protection across payments
            if ($providerTxId !== null) {
                $replay = OrderPayment::query()
                    ->where('id', '!=', $lockedPayment->id)
                    ->where('provider', $gateway->providerCode())
                    ->where('provider_transaction_id', $providerTxId)
                    ->exists();

                if ($replay) {
                    throw ValidationException::withMessages([
                        'transaction_id' => ['Duplicate provider transaction ID detected (replay rejected).'],
                    ]);
                }
            }

            $sanitizedPayload = $this->audit->sanitize($verification['payload']);

            // Currency verification
            if ($verification['currency'] !== null && strtoupper($verification['currency']) !== strtoupper($lockedPayment->currency)) {
                PaymentVerificationEvent::query()->create([
                    'order_payment_id' => $lockedPayment->id,
                    'order_id' => $lockedOrder->id,
                    'restaurant_id' => $lockedOrder->restaurant_id,
                    'event_type' => 'DISCREPANCY_CURRENCY',
                    'previous_status' => $currentStatus->value,
                    'new_status' => $currentStatus->value,
                    'provider' => $gateway->providerCode(),
                    'provider_transaction_id' => $providerTxId,
                    'note' => "Currency mismatch: expected {$lockedPayment->currency}, got {$verification['currency']}",
                    'payload_sanitized' => $sanitizedPayload,
                    'occurred_at' => now(),
                ]);

                throw ValidationException::withMessages([
                    'currency' => ["Payment currency mismatch (expected {$lockedPayment->currency})."],
                ]);
            }

            // Amount verification
            if ($verification['amount'] !== null) {
                $expectedAmount = $lockedPayment->currency === 'KHR'
                    ? (float) ($lockedPayment->amount_khr ?? round($lockedPayment->amount * $lockedPayment->exchange_rate_snapshot))
                    : (float) $lockedPayment->amount;

                $diff = abs($expectedAmount - (float) $verification['amount']);
                $tolerance = $lockedPayment->currency === 'KHR' ? 100.0 : 0.01;

                if ($diff > $tolerance) {
                    PaymentVerificationEvent::query()->create([
                        'order_payment_id' => $lockedPayment->id,
                        'order_id' => $lockedOrder->id,
                        'restaurant_id' => $lockedOrder->restaurant_id,
                        'event_type' => 'DISCREPANCY_AMOUNT',
                        'previous_status' => $currentStatus->value,
                        'new_status' => $currentStatus->value,
                        'provider' => $gateway->providerCode(),
                        'provider_transaction_id' => $providerTxId,
                        'note' => "Amount mismatch: expected {$expectedAmount} {$lockedPayment->currency}, got {$verification['amount']}",
                        'payload_sanitized' => $sanitizedPayload,
                        'occurred_at' => now(),
                    ]);

                    throw ValidationException::withMessages([
                        'amount' => ["Payment amount mismatch (expected {$expectedAmount} {$lockedPayment->currency})."],
                    ]);
                }
            }

            $nextStatus = $verification['status'] === 'FAILED'
                ? PaymentTransactionStatus::Failed
                : PaymentTransactionStatus::Paid;

            $lockedPayment->update([
                'status' => $nextStatus->value,
                'provider_transaction_id' => $providerTxId ?? $lockedPayment->provider_transaction_id,
                'paid_at' => $nextStatus === PaymentTransactionStatus::Paid ? now() : null,
                'verified_at' => now(),
                'verification_note' => $nextStatus === PaymentTransactionStatus::Paid
                    ? "Verified via {$gateway->providerCode()} callback"
                    : "Failed via {$gateway->providerCode()} callback",
            ]);

            PaymentVerificationEvent::query()->create([
                'order_payment_id' => $lockedPayment->id,
                'order_id' => $lockedOrder->id,
                'restaurant_id' => $lockedOrder->restaurant_id,
                'event_type' => 'CALLBACK_RECEIVED',
                'previous_status' => $currentStatus->value,
                'new_status' => $nextStatus->value,
                'provider' => $gateway->providerCode(),
                'provider_transaction_id' => $providerTxId,
                'note' => $lockedPayment->verification_note,
                'payload_sanitized' => $sanitizedPayload,
                'occurred_at' => now(),
            ]);

            $this->audit->log(
                actor: null,
                restaurantId: $lockedOrder->restaurant_id,
                action: $nextStatus === PaymentTransactionStatus::Paid ? 'payment.callback_verified' : 'payment.callback_failed',
                entityType: 'order_payment',
                entityId: $lockedPayment->id,
                previousState: ['status' => $currentStatus->value],
                newState: ['status' => $nextStatus->value, 'providerTransactionId' => $providerTxId],
                requestReference: $lockedPayment->payment_number,
            );

            $this->syncOrderPaymentSummary($lockedOrder, null, $lockedPayment->verification_note);

            $loaded = $lockedPayment->refresh()->load(['order', 'verificationEvents', 'cashier', 'verifiedBy']);
            if ($nextStatus === PaymentTransactionStatus::Paid) {
                DB::afterCommit(fn () => event(new OrderPaymentVerified($lockedOrder->refresh(), $loaded)));
            }

            return $loaded;
        });
    }

    /**
     * Poll provider API OUTSIDE DB transaction, then apply verified result inside transaction.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function checkProviderStatus(User $actor, OrderPayment $payment, bool $allowCustomer = false): array
    {
        $payment->loadMissing('order.restaurant');
        if ($allowCustomer) {
            Gate::forUser($actor)->authorize('view', $payment->order);
        } else {
            Gate::forUser($actor)->authorize('manage', $payment->order);
        }

        $method = $payment->payment_method instanceof PaymentMethod ? $payment->payment_method : PaymentMethod::from((string) $payment->payment_method);
        $gateway = $this->gateways->forMethod($method);
        if ($gateway === null) {
            throw ValidationException::withMessages([
                'payment_method' => ['Cash payments do not require external provider polling.'],
            ]);
        }

        // External HTTP call happens strictly OUTSIDE any DB transaction!
        $result = $gateway->checkTransactionStatus($payment);

        if (! $result['verified']) {
            return [
                'payment' => $payment->load(['order', 'verificationEvents.actor']),
                'providerCheck' => $result,
            ];
        }

        $updated = DB::transaction(function () use ($actor, $payment, $gateway, $result): OrderPayment {
            /** @var OrderPayment $lockedPayment */
            $lockedPayment = OrderPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($lockedPayment->order_id)->lockForUpdate()->firstOrFail();

            $currentStatus = $lockedPayment->status instanceof PaymentTransactionStatus
                ? $lockedPayment->status
                : PaymentTransactionStatus::from((string) $lockedPayment->status);

            if ($currentStatus === PaymentTransactionStatus::Paid) {
                return $lockedPayment->load(['order', 'verificationEvents.actor']);
            }

            if ($result['currency'] !== null && strtoupper($result['currency']) !== strtoupper($lockedPayment->currency)) {
                throw ValidationException::withMessages([
                    'currency' => ['Provider reported mismatched currency.'],
                ]);
            }

            if ($result['amount'] !== null) {
                $expectedAmount = $lockedPayment->currency === 'KHR'
                    ? (float) ($lockedPayment->amount_khr ?? round($lockedPayment->amount * $lockedPayment->exchange_rate_snapshot))
                    : (float) $lockedPayment->amount;

                $tolerance = $lockedPayment->currency === 'KHR' ? 100.0 : 0.01;
                if (abs($expectedAmount - (float) $result['amount']) > $tolerance) {
                    throw ValidationException::withMessages([
                        'amount' => ['Provider reported mismatched payment amount.'],
                    ]);
                }
            }

            $providerTxId = $result['providerTransactionId'];
            if ($providerTxId !== null) {
                $replay = OrderPayment::query()
                    ->where('id', '!=', $lockedPayment->id)
                    ->where('provider', $gateway->providerCode())
                    ->where('provider_transaction_id', $providerTxId)
                    ->exists();
                if ($replay) {
                    throw ValidationException::withMessages([
                        'provider_transaction_id' => ['Provider transaction ID already linked to another payment.'],
                    ]);
                }
            }

            $lockedPayment->update([
                'status' => PaymentTransactionStatus::Paid->value,
                'provider_transaction_id' => $providerTxId ?? $lockedPayment->provider_transaction_id,
                'paid_at' => now(),
                'verified_at' => now(),
                'verified_by_user_id' => $actor->id,
                'verification_note' => "Verified via {$gateway->providerCode()} status API",
            ]);

            PaymentVerificationEvent::query()->create([
                'order_payment_id' => $lockedPayment->id,
                'order_id' => $lockedOrder->id,
                'restaurant_id' => $lockedOrder->restaurant_id,
                'event_type' => 'STATUS_POLLED',
                'previous_status' => $currentStatus->value,
                'new_status' => PaymentTransactionStatus::Paid->value,
                'provider' => $gateway->providerCode(),
                'provider_transaction_id' => $providerTxId,
                'actor_user_id' => $actor->id,
                'note' => $lockedPayment->verification_note,
                'payload_sanitized' => $this->audit->sanitize($result['metadata']),
                'occurred_at' => now(),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedOrder->restaurant_id,
                action: 'payment.status_polled_verified',
                entityType: 'order_payment',
                entityId: $lockedPayment->id,
                previousState: ['status' => $currentStatus->value],
                newState: ['status' => PaymentTransactionStatus::Paid->value, 'providerTransactionId' => $providerTxId],
                requestReference: $lockedPayment->payment_number,
            );

            $this->syncOrderPaymentSummary($lockedOrder, $actor, $lockedPayment->verification_note);

            return $lockedPayment->refresh()->load(['order', 'verificationEvents.actor']);
        });

        return [
            'payment' => $updated,
            'providerCheck' => $result,
        ];
    }

    /**
     * Recompute authoritative order payment status, paid_amount, change_amount, and refunded_amount from ledger.
     */
    public function syncOrderPaymentSummary(Order $order, ?User $actor = null, ?string $note = null): Order
    {
        $payments = OrderPayment::query()->where('order_id', $order->id)->get();

        $settledCents = 0;
        $refundedCents = 0;
        $tenderedUsdCents = 0;
        $changeUsdCents = 0;
        $hasProcessing = false;
        $hasFailedOnly = false;
        $lastVerifiedAt = $order->payment_verified_at;
        $lastVerifiedBy = $order->payment_verified_by_user_id;
        $lastReference = $order->payment_reference;

        foreach ($payments as $p) {
            $status = $p->status instanceof PaymentTransactionStatus
                ? $p->status
                : PaymentTransactionStatus::from((string) $p->status);

            if ($status->isSettled()) {
                $settledCents += (int) round((float) $p->amount * 100);
                $refundedCents += (int) round((float) $p->refunded_amount * 100);

                if (strtoupper((string) $p->currency) === 'KHR') {
                    $tenderedUsdCents += (int) round((float) $p->amount * 100);
                } else {
                    $tenderedUsdCents += (int) round((float) ($p->tendered_amount ?? $p->amount) * 100);
                    $changeUsdCents += (int) round((float) ($p->change_amount ?? 0) * 100);
                }

                if ($p->verified_at !== null) {
                    $lastVerifiedAt = $p->verified_at;
                }
                if ($p->verified_by_user_id !== null) {
                    $lastVerifiedBy = $p->verified_by_user_id;
                }
                if (filled($p->provider_transaction_id ?? $p->payment_reference)) {
                    $lastReference = $p->provider_transaction_id ?? $p->payment_reference;
                }
            } elseif (in_array($status, [PaymentTransactionStatus::Pending, PaymentTransactionStatus::Processing], true)) {
                $hasProcessing = true;
            } elseif ($status === PaymentTransactionStatus::Failed) {
                $hasFailedOnly = true;
            }
        }

        $totalCents = (int) round((float) $order->total * 100);

        if ($settledCents > 0) {
            if ($refundedCents >= $settledCents) {
                $newPaymentStatus = PaymentStatus::Refunded;
            } elseif ($refundedCents > 0) {
                $newPaymentStatus = PaymentStatus::PartiallyRefunded;
            } elseif ($settledCents >= $totalCents) {
                $newPaymentStatus = PaymentStatus::Paid;
            } else {
                $newPaymentStatus = PaymentStatus::PartiallyPaid;
            }
        } elseif ($hasProcessing) {
            $newPaymentStatus = PaymentStatus::Unpaid;
        } elseif ($hasFailedOnly && $payments->isNotEmpty()) {
            $newPaymentStatus = PaymentStatus::Failed;
        } else {
            $newPaymentStatus = PaymentStatus::Unpaid;
        }

        $prevStatus = $order->payment_status instanceof PaymentStatus ? $order->payment_status : PaymentStatus::from((string) $order->payment_status);

        $order->update([
            'payment_status' => $newPaymentStatus->value,
            'paid_amount' => $settledCents > 0 ? round($tenderedUsdCents / 100, 2) : $order->paid_amount,
            'change_amount' => $settledCents > 0 ? round($changeUsdCents / 100, 2) : $order->change_amount,
            'refunded_amount' => $refundedCents > 0 ? round($refundedCents / 100, 2) : null,
            'payment_verified_at' => $lastVerifiedAt,
            'payment_verified_by_user_id' => $lastVerifiedBy,
            'payment_reference' => $lastReference,
        ]);

        if ($prevStatus !== $newPaymentStatus) {
            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'status' => ($order->status instanceof OrderStatus ? $order->status->value : (string) $order->status),
                'changed_by_user_id' => $actor?->id,
                'note' => $note ?: "Order payment status updated to {$newPaymentStatus->value}",
                'occurred_at' => now(),
            ]);

            if ($newPaymentStatus === PaymentStatus::Paid) {
                $this->loyalty->earnPointsForOrder($order->refresh(), $actor);
            }
        }

        // Synchronize any linked SplitBills & DiningSession state
        $splitBillIds = $payments->pluck('split_bill_id')->filter()->unique()->values()->all();
        foreach ($splitBillIds as $splitBillId) {
            $sb = SplitBill::query()->find((int) $splitBillId);
            if ($sb !== null) {
                $this->syncSplitBillSummary($sb);
            }
        }

        if ($order->dining_session_id !== null) {
            $session = DiningSession::query()->find($order->dining_session_id);
            if ($session !== null) {
                $this->syncDiningSessionPaymentState($session);
            }
        }

        return $order->refresh();
    }

    /**
     * Collect a payment for a DiningSession (or a specific SplitBill) and allocate it across orders in order_payments.
     *
     * @param  array<string, mixed>  $payload
     * @return array{payments: list<OrderPayment>, allocations: list<BillPaymentAllocation>, totalAppliedUsd: float, changeAmount: float, currency: string}
     *
     * @throws AuthorizationException|ValidationException
     */
    public function recordDiningPayment(
        User $actor,
        DiningSession $session,
        array $payload,
        ?SplitBill $splitBill = null,
    ): array {
        $session->loadMissing('restaurant');
        if (! $actor->canManageRestaurant($session->restaurant)) {
            throw new AuthorizationException('You are not authorized to collect payments for this restaurant.');
        }

        if (! $actor->hasPermission(StaffPermission::SplitBillPay) && ! $actor->hasPermission(StaffPermission::DineInManage)) {
            throw new AuthorizationException('Missing required permission: split_bill.pay or dine_in.manage.');
        }

        $idempotencyKey = filled($payload['idempotency_key'] ?? null)
            ? trim((string) $payload['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existingAllocs = BillPaymentAllocation::query()
                ->where('idempotency_key', $idempotencyKey)
                ->with('payment')
                ->orderBy('id')
                ->get();

            if ($existingAllocs->isNotEmpty()) {
                if ((int) $existingAllocs->first()->dining_session_id !== (int) $session->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Idempotency key belongs to another dining session.'],
                    ]);
                }

                return [
                    'payments' => $existingAllocs->map(static fn (BillPaymentAllocation $a) => $a->payment)->filter()->values()->all(),
                    'allocations' => $existingAllocs->values()->all(),
                    'totalAppliedUsd' => round((float) $existingAllocs->sum('allocated_amount'), 2),
                    'changeAmount' => round((float) $existingAllocs->sum(static fn (BillPaymentAllocation $a): float => (float) ($a->payment?->change_amount ?? 0)), 2),
                    'currency' => (string) $existingAllocs->first()->currency,
                ];
            }
        }

        return DB::transaction(function () use ($actor, $session, $payload, $splitBill, $idempotencyKey): array {
            /** @var DiningSession $lockedSession */
            $lockedSession = DiningSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $sessionStatus = $lockedSession->status instanceof DiningSessionStatus
                ? $lockedSession->status
                : DiningSessionStatus::from((string) $lockedSession->status);

            if (! $sessionStatus->isActive()) {
                throw ValidationException::withMessages([
                    'session' => ["Cannot record payment for a session with status {$sessionStatus->value}."],
                ]);
            }

            $lockedSplitBill = null;
            $prioritizedOrderIds = [];
            if ($splitBill !== null) {
                /** @var SplitBill $lockedSplitBill */
                $lockedSplitBill = SplitBill::query()
                    ->where('dining_session_id', $lockedSession->id)
                    ->lockForUpdate()
                    ->findOrFail($splitBill->id);

                $sbStatus = $lockedSplitBill->status instanceof SplitBillStatus
                    ? $lockedSplitBill->status
                    : SplitBillStatus::from((string) $lockedSplitBill->status);

                if (in_array($sbStatus, [SplitBillStatus::Paid, SplitBillStatus::Voided], true)) {
                    throw ValidationException::withMessages([
                        'split_bill' => ["Cannot pay split bill with status {$sbStatus->value}."],
                    ]);
                }

                $prioritizedOrderIds = $lockedSplitBill->items()->pluck('order_id')->unique()->map(fn ($id): int => (int) $id)->values()->all();
            }

            $orders = Order::query()
                ->where('dining_session_id', $lockedSession->id)
                ->where('status', '!=', OrderStatus::Cancelled->value)
                ->lockForUpdate()
                ->orderBy('order_round')
                ->orderBy('id')
                ->get();

            if ($orders->isEmpty()) {
                throw ValidationException::withMessages([
                    'session' => ['Cannot collect payment on a dining session with no active orders.'],
                ]);
            }

            $method = PaymentMethod::from((string) ($payload['payment_method'] ?? PaymentMethod::Cash->value));
            $currency = strtoupper((string) ($payload['currency'] ?? 'USD'));
            if (! in_array($currency, ['USD', 'KHR'], true)) {
                throw ValidationException::withMessages([
                    'currency' => ['Supported currencies are USD and KHR.'],
                ]);
            }

            $exchangeRate = (float) ($orders->first()->exchange_rate ?: (ExchangeRate::current()?->rate ?? config('trovjet.khr_per_usd', 4100)));
            if ($exchangeRate <= 0) {
                $exchangeRate = 4100.0;
            }

            // Compute payable remaining per order (settled + in-flight)
            $orderAvailCents = [];
            $totalSessionRemainingCents = 0;
            foreach ($orders as $ord) {
                $ordTotalCents = (int) round((float) $ord->total * 100);
                $settled = $this->settledAmountCents($ord);
                $inFlight = $this->inFlightAmountCents($ord);
                $avail = max($ordTotalCents - $settled - $inFlight, 0);
                $orderAvailCents[$ord->id] = $avail;
                $totalSessionRemainingCents += $avail;
            }

            if ($totalSessionRemainingCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['All orders in this dining session are already paid or have pending payments covering the balance.'],
                ]);
            }

            $maxTargetCents = $totalSessionRemainingCents;
            if ($lockedSplitBill !== null) {
                $sbRemainingCents = $this->remainingSplitBillCents($lockedSplitBill);
                if ($sbRemainingCents <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => ['Split bill is already paid or covered by pending payments.'],
                    ]);
                }
                $maxTargetCents = min($sbRemainingCents, $totalSessionRemainingCents);
            }

            if (isset($payload['amount']) && $payload['amount'] !== null && $payload['amount'] !== '') {
                $requestedRaw = (float) $payload['amount'];
                if ($requestedRaw <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => ['Payment amount must be greater than zero.'],
                    ]);
                }
                if ($currency === 'KHR') {
                    $appliedKhr = (int) round($requestedRaw);
                    $targetUsdCents = (int) round(($appliedKhr / $exchangeRate) * 100);
                    $expectedMaxKhr = (int) round((($maxTargetCents / 100) * $exchangeRate) / 100) * 100;
                    if (abs($targetUsdCents - $maxTargetCents) <= 2 && $appliedKhr >= $expectedMaxKhr) {
                        $targetUsdCents = $maxTargetCents;
                    }
                } else {
                    $targetUsdCents = (int) round($requestedRaw * 100);
                    $appliedKhr = (int) round((($targetUsdCents / 100) * $exchangeRate) / 100) * 100;
                }
            } else {
                $targetUsdCents = $maxTargetCents;
                $appliedKhr = (int) round((($targetUsdCents / 100) * $exchangeRate) / 100) * 100;
            }

            $toleranceCents = $currency === 'KHR' ? 2 : 0;
            if ($targetUsdCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Payment amount must be greater than zero.'],
                ]);
            }

            if ($targetUsdCents > ($maxTargetCents + $toleranceCents)) {
                throw ValidationException::withMessages([
                    'amount' => ['Payment amount cannot exceed remaining payable balance ($'.number_format($maxTargetCents / 100, 2).').'],
                ]);
            }
            if ($targetUsdCents > $maxTargetCents) {
                $targetUsdCents = $maxTargetCents;
            }

            // Validate cash tendered if Cash
            $totalChangeAmount = 0.0;
            $tenderedTotalInCurrency = null;
            $appliedUsd = round($targetUsdCents / 100, 2);

            if ($method === PaymentMethod::Cash) {
                $expectedInCurrency = $currency === 'KHR' ? (float) $appliedKhr : $appliedUsd;
                $rawTendered = isset($payload['tendered_amount']) && $payload['tendered_amount'] !== null && $payload['tendered_amount'] !== ''
                    ? (float) $payload['tendered_amount']
                    : (isset($payload['paid_amount']) && $payload['paid_amount'] !== null && $payload['paid_amount'] !== ''
                        ? (float) $payload['paid_amount']
                        : $expectedInCurrency);

                $tenderedTotalInCurrency = $currency === 'KHR' ? round($rawTendered, 0) : round($rawTendered, 2);
                if ($tenderedTotalInCurrency < $expectedInCurrency) {
                    throw ValidationException::withMessages([
                        'tendered_amount' => ['Cash tendered cannot be less than the payment amount.'],
                    ]);
                }

                $totalChangeAmount = $currency === 'KHR'
                    ? max(0.0, round(($tenderedTotalInCurrency - $expectedInCurrency) / 100) * 100)
                    : max(0.0, round(($tenderedTotalInCurrency * 100 - $expectedInCurrency * 100) / 100, 2));
            }

            // Order list sorted so prioritizedOrderIds (for item split bills) come first
            $sortedOrders = $orders->sortBy(static function (Order $o) use ($prioritizedOrderIds): int {
                $idx = array_search((int) $o->id, $prioritizedOrderIds, true);

                return $idx === false ? 100000 + $o->id : $idx;
            })->values();

            $remainingToAllocateCents = $targetUsdCents;
            $createdPayments = [];
            $createdAllocations = [];
            $partIndex = 0;

            foreach ($sortedOrders as $ord) {
                if ($remainingToAllocateCents <= 0) {
                    break;
                }
                $availCents = $orderAvailCents[$ord->id] ?? 0;
                if ($availCents <= 0) {
                    continue;
                }

                $sliceCents = min($availCents, $remainingToAllocateCents);
                $remainingToAllocateCents -= $sliceCents;
                $sliceUsd = round($sliceCents / 100, 2);
                $sliceKhr = (int) round((($sliceCents / 100) * $exchangeRate) / 100) * 100;

                $slicePayload = [
                    'payment_method' => $method->value,
                    'currency' => $currency,
                    'amount' => $currency === 'KHR' ? $sliceKhr : $sliceUsd,
                    'expected_usd_cents' => $sliceCents,
                    'cash_shift_id' => $payload['cash_shift_id'] ?? null,
                    'dining_session_id' => $lockedSession->id,
                    'split_bill_id' => $lockedSplitBill?->id,
                    'note' => $payload['note'] ?? ($lockedSplitBill !== null ? "Split bill {$lockedSplitBill->bill_number}" : "Table session {$lockedSession->session_number}"),
                ];

                if ($idempotencyKey !== null) {
                    $slicePayload['idempotency_key'] = $partIndex === 0 ? $idempotencyKey : "{$idempotencyKey}:{$partIndex}";
                }

                if ($method === PaymentMethod::Cash) {
                    $sliceExpected = $currency === 'KHR' ? (float) $sliceKhr : $sliceUsd;
                    $slicePayload['tendered_amount'] = $partIndex === 0
                        ? ($currency === 'KHR' ? $sliceExpected + $totalChangeAmount : round($sliceExpected + $totalChangeAmount, 2))
                        : $sliceExpected;
                }

                $payment = $this->recordPayment($actor, $ord, $slicePayload);
                $createdPayments[] = $payment;

                $alloc = BillPaymentAllocation::query()->create([
                    'restaurant_id' => $lockedSession->restaurant_id,
                    'dining_session_id' => $lockedSession->id,
                    'split_bill_id' => $lockedSplitBill?->id,
                    'order_id' => $ord->id,
                    'order_payment_id' => $payment->id,
                    'allocated_amount' => (float) $payment->amount,
                    'currency' => $currency,
                    'idempotency_key' => $idempotencyKey,
                    'created_by_user_id' => $actor->id,
                ]);
                $createdAllocations[] = $alloc;
                $partIndex++;
            }

            if ($remainingToAllocateCents > 2) {
                throw ValidationException::withMessages([
                    'amount' => ['Unable to allocate full payment across active session orders.'],
                ]);
            }

            if ($lockedSplitBill !== null) {
                $this->syncSplitBillSummary($lockedSplitBill);
            }
            $this->syncDiningSessionPaymentState($lockedSession);

            DB::afterCommit(fn () => event(new DiningSessionUpdated($lockedSession->refresh(), 'payment_recorded')));

            return [
                'payments' => $createdPayments,
                'allocations' => $createdAllocations,
                'totalAppliedUsd' => round(array_sum(array_map(static fn (OrderPayment $p): float => (float) $p->amount, $createdPayments)), 2),
                'changeAmount' => $totalChangeAmount,
                'currency' => $currency,
            ];
        });
    }

    public function syncSplitBillSummary(SplitBill $splitBill): SplitBill
    {
        $payments = OrderPayment::query()
            ->where('split_bill_id', $splitBill->id)
            ->get();

        $settledCents = 0;
        $hasProcessing = false;
        foreach ($payments as $p) {
            $status = $p->status instanceof PaymentTransactionStatus ? $p->status : PaymentTransactionStatus::from((string) $p->status);
            if ($status->isSettled()) {
                $settledCents += (int) round((float) $p->amount * 100);
            } elseif (in_array($status, [PaymentTransactionStatus::Pending, PaymentTransactionStatus::Processing], true)) {
                $hasProcessing = true;
            }
        }

        $totalCents = (int) round((float) $splitBill->total_amount * 100);
        $paidUsd = round(min($settledCents, $totalCents) / 100, 2);

        $currStatus = $splitBill->status instanceof SplitBillStatus ? $splitBill->status : SplitBillStatus::from((string) $splitBill->status);
        if ($currStatus === SplitBillStatus::Voided) {
            return $splitBill;
        }

        if ($settledCents >= $totalCents && $totalCents > 0) {
            $nextStatus = SplitBillStatus::Paid;
        } elseif ($settledCents > 0) {
            $nextStatus = SplitBillStatus::PartiallyPaid;
        } elseif ($hasProcessing) {
            $nextStatus = SplitBillStatus::Processing;
        } else {
            $nextStatus = SplitBillStatus::Unpaid;
        }

        $splitBill->update([
            'paid_amount' => $paidUsd,
            'status' => $nextStatus->value,
            'paid_at' => $nextStatus === SplitBillStatus::Paid ? ($splitBill->paid_at ?? now()) : null,
        ]);

        return $splitBill->refresh();
    }

    public function syncDiningSessionPaymentState(DiningSession $session): DiningSession
    {
        $status = $session->status instanceof DiningSessionStatus ? $session->status : DiningSessionStatus::from((string) $session->status);
        if (! $status->isActive()) {
            return $session;
        }

        $orders = Order::query()
            ->where('dining_session_id', $session->id)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->get();

        $hasInFlight = OrderPayment::query()
            ->where('dining_session_id', $session->id)
            ->whereIn('status', [PaymentTransactionStatus::Pending->value, PaymentTransactionStatus::Processing->value])
            ->exists();

        if (! $hasInFlight && $orders->isNotEmpty()) {
            $hasInFlight = OrderPayment::query()
                ->whereIn('order_id', $orders->pluck('id'))
                ->whereIn('status', [PaymentTransactionStatus::Pending->value, PaymentTransactionStatus::Processing->value])
                ->exists();
        }

        $session->setRelation('orders', $orders);
        $summary = $session->financialSummary();

        if ($hasInFlight && $summary['outstandingBalance'] > 0) {
            $session->update(['status' => DiningSessionStatus::PaymentPending->value]);
        } elseif ($status === DiningSessionStatus::PaymentPending && ! $hasInFlight) {
            $session->update(['status' => DiningSessionStatus::BillRequested->value]);
        }

        return $session->refresh();
    }

    private function remainingSplitBillCents(SplitBill $splitBill): int
    {
        $totalCents = (int) round((float) $splitBill->total_amount * 100);
        $committedCents = (int) OrderPayment::query()
            ->where('split_bill_id', $splitBill->id)
            ->whereIn('status', [
                PaymentTransactionStatus::Pending->value,
                PaymentTransactionStatus::Processing->value,
                PaymentTransactionStatus::Paid->value,
                PaymentTransactionStatus::PartiallyRefunded->value,
                PaymentTransactionStatus::Refunded->value,
            ])
            ->get()
            ->sum(static fn (OrderPayment $p): int => (int) round((float) $p->amount * 100));

        return max($totalCents - $committedCents, 0);
    }

    public function settledAmountCents(Order $order): int
    {
        return (int) OrderPayment::query()
            ->where('order_id', $order->id)
            ->whereIn('status', [
                PaymentTransactionStatus::Paid->value,
                PaymentTransactionStatus::PartiallyRefunded->value,
                PaymentTransactionStatus::Refunded->value,
            ])
            ->get()
            ->sum(static fn (OrderPayment $p): int => (int) round((float) $p->amount * 100));
    }

    private function inFlightAmountCents(Order $order): int
    {
        return (int) OrderPayment::query()
            ->where('order_id', $order->id)
            ->whereIn('status', [
                PaymentTransactionStatus::Pending->value,
                PaymentTransactionStatus::Processing->value,
            ])
            ->get()
            ->sum(static fn (OrderPayment $p): int => (int) round((float) $p->amount * 100));
    }

    /**
     * @throws ValidationException|AuthorizationException
     */
    private function resolveShiftForPayment(User $actor, Order $order, mixed $requestedShiftId): ?CashShift
    {
        if ($requestedShiftId !== null && $requestedShiftId !== '') {
            $shift = CashShift::query()
                ->where('restaurant_id', $order->restaurant_id)
                ->lockForUpdate()
                ->find((int) $requestedShiftId);

            if ($shift === null) {
                throw ValidationException::withMessages([
                    'cash_shift_id' => ['Selected cashier shift does not exist for this restaurant.'],
                ]);
            }

            if ($shift->status !== CashShiftStatus::Open) {
                throw ValidationException::withMessages([
                    'cash_shift_id' => ['Cannot attach payment to a closed cashier shift.'],
                ]);
            }

            if (! $this->scope->isManagerOrAbove($actor) && (int) $shift->cashier_user_id !== (int) $actor->id) {
                throw new AuthorizationException('Cashiers cannot attach payments to another cashier\'s shift.');
            }

            if ($order->cash_shift_id === null) {
                $order->update([
                    'cash_shift_id' => $shift->id,
                    'cashier_id' => $order->cashier_id ?? $actor->id,
                ]);
            }

            return $shift;
        }

        $activeShift = $this->shifts->findActiveShiftForCashier($actor, $order->restaurant_id);
        if ($activeShift !== null && $order->cash_shift_id === null) {
            $order->update([
                'cash_shift_id' => $activeShift->id,
                'cashier_id' => $order->cashier_id ?? $actor->id,
            ]);
        }

        return $activeShift;
    }
}
