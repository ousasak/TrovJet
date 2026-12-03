<?php

namespace App\Services\Cashier;

use App\Enums\Auth\UserRole;
use App\Enums\Order\CashMovementType;
use App\Enums\Order\CashShiftStatus;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentTransactionStatus;
use App\Enums\Order\RefundTransactionStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Order\CashMovement;
use App\Models\Order\CashRegister;
use App\Models\Order\CashShift;
use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use App\Models\Order\RefundTransaction;
use App\Services\Audit\FinancialAuditService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CashierShiftService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly FinancialAuditService $audit,
    ) {}

    public function ensureDefaultRegister(Restaurant $restaurant): CashRegister
    {
        $existing = CashRegister::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return CashRegister::query()->create([
            'restaurant_id' => $restaurant->id,
            'code' => 'REG-01',
            'name' => 'Main Counter',
            'is_active' => true,
        ]);
    }

    public function findActiveShiftForCashier(User $actor, int $restaurantId): ?CashShift
    {
        return CashShift::query()
            ->where('restaurant_id', $restaurantId)
            ->where('cashier_user_id', $actor->id)
            ->where('status', CashShiftStatus::Open->value)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function openShift(User $actor, array $payload): CashShift
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);

        if (isset($payload['cashier_user_id']) && (int) $payload['cashier_user_id'] !== (int) $actor->id) {
            throw new AuthorizationException('Users cannot open a shift on behalf of another cashier.');
        }

        return DB::transaction(function () use ($actor, $restaurant, $payload): CashShift {
            $defaultReg = $this->ensureDefaultRegister($restaurant);
            $registerId = isset($payload['cash_register_id']) ? (int) $payload['cash_register_id'] : $defaultReg->id;

            $register = CashRegister::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('is_active', true)
                ->find($registerId);

            if ($register === null) {
                throw ValidationException::withMessages([
                    'cash_register_id' => ['Selected cash register is invalid or inactive for this restaurant.'],
                ]);
            }

            $existingCashierOpen = CashShift::query()
                ->where('cashier_user_id', $actor->id)
                ->where('status', CashShiftStatus::Open->value)
                ->lockForUpdate()
                ->first();

            if ($existingCashierOpen !== null) {
                throw ValidationException::withMessages([
                    'shift' => ["You already have an open shift ({$existingCashierOpen->shift_number}). Close it before opening a new one."],
                ]);
            }

            $existingRegisterOpen = CashShift::query()
                ->where('cash_register_id', $register->id)
                ->where('status', CashShiftStatus::Open->value)
                ->lockForUpdate()
                ->first();

            if ($existingRegisterOpen !== null) {
                throw ValidationException::withMessages([
                    'cash_register_id' => ["Register '{$register->name}' already has an active open shift ({$existingRegisterOpen->shift_number})."],
                ]);
            }

            $floatUsd = round(max(0.0, (float) ($payload['opening_float_usd'] ?? 0)), 2);
            $floatKhr = round(max(0.0, (float) ($payload['opening_float_khr'] ?? 0)), 0);

            $shift = CashShift::query()->create([
                'shift_number' => 'SHF-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(5)),
                'restaurant_id' => $restaurant->id,
                'cash_register_id' => $register->id,
                'cashier_user_id' => $actor->id,
                'status' => CashShiftStatus::Open->value,
                'opening_float_usd' => $floatUsd,
                'opening_float_khr' => $floatKhr,
                'opening_notes' => filled($payload['opening_notes'] ?? null) ? trim((string) $payload['opening_notes']) : null,
                'opened_at' => now(),
                'opened_by_user_id' => $actor->id,
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'shift.opened',
                entityType: 'cash_shift',
                entityId: $shift->id,
                previousState: null,
                newState: [
                    'shiftNumber' => $shift->shift_number,
                    'registerId' => $register->id,
                    'openingFloatUsd' => $floatUsd,
                    'openingFloatKhr' => $floatKhr,
                ],
                reason: $shift->opening_notes,
            );

            return $shift->load(['restaurant', 'register', 'cashier', 'openedBy']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function recordCashMovement(User $actor, CashShift $shift, array $payload): CashMovement
    {
        $shift->loadMissing('restaurant');
        if (! $actor->canManageRestaurant($shift->restaurant)) {
            throw new AuthorizationException('Cannot access shifts outside your restaurant.');
        }

        $type = CashMovementType::from((string) $payload['type']);
        if (! in_array($type, [
            CashMovementType::CashIn,
            CashMovementType::CashOut,
            CashMovementType::CashDeposit,
            CashMovementType::CashWithdrawal,
        ], true)) {
            throw ValidationException::withMessages([
                'type' => ['Unsupported manual cash movement type.'],
            ]);
        }

        $isCashOutOp = in_array($type, [CashMovementType::CashOut, CashMovementType::CashWithdrawal], true);
        if ($isCashOutOp && ! $this->scope->isManagerOrAbove($actor)) {
            throw new AuthorizationException('Only managers, owners, or administrators can authorize cash-out or withdrawal movements.');
        }

        if (! $this->scope->isManagerOrAbove($actor) && (int) $shift->cashier_user_id !== (int) $actor->id) {
            throw new AuthorizationException('Cashiers can only record movements in their own active shift.');
        }

        return DB::transaction(function () use ($actor, $shift, $type, $payload, $isCashOutOp): CashMovement {
            /** @var CashShift $lockedShift */
            $lockedShift = CashShift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();

            if ($lockedShift->status !== CashShiftStatus::Open) {
                throw ValidationException::withMessages([
                    'shift' => ['Cannot record cash movements on a closed shift.'],
                ]);
            }

            $currency = strtoupper((string) ($payload['currency'] ?? 'USD'));
            if (! in_array($currency, ['USD', 'KHR'], true)) {
                throw ValidationException::withMessages([
                    'currency' => ['Currency must be USD or KHR.'],
                ]);
            }

            $amount = $currency === 'KHR'
                ? round((float) $payload['amount'], 0)
                : round((float) $payload['amount'], 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Movement amount must be greater than zero.'],
                ]);
            }

            $movement = CashMovement::query()->create([
                'cash_shift_id' => $lockedShift->id,
                'restaurant_id' => $lockedShift->restaurant_id,
                'type' => $type->value,
                'amount' => $amount,
                'currency' => $currency,
                'reason' => trim((string) $payload['reason']),
                'reference' => filled($payload['reference'] ?? null) ? trim((string) $payload['reference']) : null,
                'created_by_user_id' => $actor->id,
                'approved_by_user_id' => $isCashOutOp ? $actor->id : null,
                'occurred_at' => now(),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedShift->restaurant_id,
                action: $isCashOutOp ? 'shift.cash_out' : 'shift.cash_in',
                entityType: 'cash_movement',
                entityId: $movement->id,
                previousState: null,
                newState: [
                    'shiftId' => $lockedShift->id,
                    'type' => $type->value,
                    'amount' => $amount,
                    'currency' => $currency,
                ],
                reason: $movement->reason,
                requestReference: $movement->reference,
            );

            return $movement->load(['createdBy', 'approvedBy']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function closeShift(User $actor, CashShift $shift, array $payload): CashShift
    {
        $shift->loadMissing('restaurant');
        if (! $actor->canManageRestaurant($shift->restaurant)) {
            throw new AuthorizationException('Cannot access shifts outside your restaurant.');
        }

        if ($actor->role === UserRole::RestaurantStaff && (int) $shift->cashier_user_id !== (int) $actor->id) {
            throw new AuthorizationException('Cashiers can only close their own shift.');
        }

        return DB::transaction(function () use ($actor, $shift, $payload): CashShift {
            /** @var CashShift $locked */
            $locked = CashShift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === CashShiftStatus::Closed) {
                throw ValidationException::withMessages([
                    'shift' => ['This shift is already closed.'],
                ]);
            }

            $metrics = $this->computeShiftMetrics($locked);
            $countedUsd = round(max(0.0, (float) ($payload['counted_cash_usd'] ?? 0)), 2);
            $countedKhr = round(max(0.0, (float) ($payload['counted_cash_khr'] ?? 0)), 0);

            $expectedUsd = (float) $metrics['expectedCashUsd'];
            $expectedKhr = (float) $metrics['expectedCashKhr'];

            $varianceUsd = round(($countedUsd * 100 - $expectedUsd * 100) / 100, 2);
            $varianceKhr = round($countedKhr - $expectedKhr, 0);

            $locked->update([
                'status' => CashShiftStatus::Closed->value,
                'expected_cash_usd' => $expectedUsd,
                'expected_cash_khr' => $expectedKhr,
                'counted_cash_usd' => $countedUsd,
                'counted_cash_khr' => $countedKhr,
                'variance_usd' => $varianceUsd,
                'variance_khr' => $varianceKhr,
                'closing_notes' => filled($payload['closing_notes'] ?? null) ? trim((string) $payload['closing_notes']) : null,
                'closed_at' => now(),
                'closed_by_user_id' => $actor->id,
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'shift.closed',
                entityType: 'cash_shift',
                entityId: $locked->id,
                previousState: ['status' => CashShiftStatus::Open->value],
                newState: [
                    'status' => CashShiftStatus::Closed->value,
                    'expectedCashUsd' => $expectedUsd,
                    'countedCashUsd' => $countedUsd,
                    'varianceUsd' => $varianceUsd,
                    'expectedCashKhr' => $expectedKhr,
                    'countedCashKhr' => $countedKhr,
                    'varianceKhr' => $varianceKhr,
                ],
                reason: $locked->closing_notes,
            );

            return $locked->refresh()->load(['restaurant', 'register', 'cashier', 'openedBy', 'closedBy', 'reviewedBy']);
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function reviewShift(User $actor, CashShift $shift, ?string $notes = null): CashShift
    {
        $shift->loadMissing('restaurant');
        if (! $actor->canManageRestaurant($shift->restaurant) || ! $this->scope->isManagerOrAbove($actor)) {
            throw new AuthorizationException('Only managers, owners, or administrators can review closed shifts.');
        }

        if ($shift->status !== CashShiftStatus::Closed) {
            throw ValidationException::withMessages([
                'shift' => ['Only closed shifts can be marked as reviewed.'],
            ]);
        }

        $shift->update([
            'reviewed_at' => now(),
            'reviewed_by_user_id' => $actor->id,
            'review_notes' => filled($notes) ? trim($notes) : null,
        ]);

        $this->audit->log(
            actor: $actor,
            restaurantId: $shift->restaurant_id,
            action: 'shift.reviewed',
            entityType: 'cash_shift',
            entityId: $shift->id,
            previousState: null,
            newState: ['reviewedAt' => $shift->reviewed_at?->toIso8601String()],
            reason: $shift->review_notes,
        );

        return $shift->refresh()->load(['restaurant', 'register', 'cashier', 'openedBy', 'closedBy', 'reviewedBy']);
    }

    /**
     * Auditable exceptional reopen for closed shifts. Preserves previous closing record in audit log.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function reopenShift(User $actor, CashShift $shift, string $reason): CashShift
    {
        $shift->loadMissing('restaurant');
        if (! $actor->canManageRestaurant($shift->restaurant) || ! $this->scope->isManagerOrAbove($actor)) {
            throw new AuthorizationException('Only managers, owners, or administrators can reopen a closed shift.');
        }

        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => ['A reason is required to reopen a closed shift.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $shift, $reason): CashShift {
            /** @var CashShift $locked */
            $locked = CashShift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === CashShiftStatus::Open) {
                throw ValidationException::withMessages([
                    'shift' => ['Shift is already open.'],
                ]);
            }

            $cashierConflict = CashShift::query()
                ->where('cashier_user_id', $locked->cashier_user_id)
                ->where('status', CashShiftStatus::Open->value)
                ->where('id', '!=', $locked->id)
                ->exists();

            if ($cashierConflict) {
                throw ValidationException::withMessages([
                    'shift' => ['Cashier already has another active open shift.'],
                ]);
            }

            if ($locked->cash_register_id !== null) {
                $registerConflict = CashShift::query()
                    ->where('cash_register_id', $locked->cash_register_id)
                    ->where('status', CashShiftStatus::Open->value)
                    ->where('id', '!=', $locked->id)
                    ->exists();

                if ($registerConflict) {
                    throw ValidationException::withMessages([
                        'shift' => ['Cash register already has another active open shift.'],
                    ]);
                }
            }

            $prevSnapshot = [
                'status' => CashShiftStatus::Closed->value,
                'expectedCashUsd' => $locked->expected_cash_usd,
                'countedCashUsd' => $locked->counted_cash_usd,
                'varianceUsd' => $locked->variance_usd,
                'expectedCashKhr' => $locked->expected_cash_khr,
                'countedCashKhr' => $locked->counted_cash_khr,
                'varianceKhr' => $locked->variance_khr,
                'closedAt' => $locked->closed_at?->toIso8601String(),
            ];

            $locked->update([
                'status' => CashShiftStatus::Open->value,
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'shift.reopened',
                entityType: 'cash_shift',
                entityId: $locked->id,
                previousState: $prevSnapshot,
                newState: ['status' => CashShiftStatus::Open->value],
                reason: trim($reason),
            );

            return $locked->refresh()->load(['restaurant', 'register', 'cashier', 'openedBy', 'closedBy', 'reviewedBy']);
        });
    }

    /**
     * Authoritative shift financial & cash drawer summary with strict USD/KHR separation.
     *
     * @return array<string, mixed>
     */
    public function computeShiftMetrics(CashShift $shift): array
    {
        $payments = OrderPayment::query()
            ->where('cash_shift_id', $shift->id)
            ->get();

        $movements = CashMovement::query()
            ->where('cash_shift_id', $shift->id)
            ->get();

        $settledCashPayments = $payments->filter(static function (OrderPayment $p): bool {
            $method = $p->payment_method instanceof PaymentMethod ? $p->payment_method : PaymentMethod::from((string) $p->payment_method);
            $status = $p->status instanceof PaymentTransactionStatus ? $p->status : PaymentTransactionStatus::from((string) $p->status);

            return $method === PaymentMethod::Cash && $status->isSettled();
        });

        $cashSalesUsdCents = 0;
        $cashSalesKhr = 0;

        foreach ($settledCashPayments as $p) {
            if (strtoupper((string) $p->currency) === 'KHR') {
                $cashSalesKhr += (int) round((float) ($p->amount_khr ?? ($p->amount * $p->exchange_rate_snapshot)));
            } else {
                $cashSalesUsdCents += (int) round((float) $p->amount * 100);
            }
        }

        $cashInUsdCents = 0;
        $cashInKhr = 0;
        $cashOutUsdCents = 0;
        $cashOutKhr = 0;
        $cashRefundsUsdCents = 0;
        $cashRefundsKhr = 0;

        foreach ($movements as $m) {
            $type = $m->type instanceof CashMovementType ? $m->type : CashMovementType::from((string) $m->type);
            $isKhr = strtoupper((string) $m->currency) === 'KHR';
            $valCents = $isKhr ? (int) round((float) $m->amount) : (int) round((float) $m->amount * 100);

            if (in_array($type, [CashMovementType::CashIn, CashMovementType::CashDeposit], true)) {
                if ($isKhr) {
                    $cashInKhr += $valCents;
                } else {
                    $cashInUsdCents += $valCents;
                }
            } elseif (in_array($type, [CashMovementType::CashOut, CashMovementType::CashWithdrawal], true)) {
                if ($isKhr) {
                    $cashOutKhr += $valCents;
                } else {
                    $cashOutUsdCents += $valCents;
                }
            } elseif ($type === CashMovementType::CashRefund) {
                if ($isKhr) {
                    $cashRefundsKhr += $valCents;
                } else {
                    $cashRefundsUsdCents += $valCents;
                }
            }
        }

        $openingUsdCents = (int) round((float) $shift->opening_float_usd * 100);
        $openingKhr = (int) round((float) $shift->opening_float_khr);

        $expectedUsdCents = $openingUsdCents + $cashSalesUsdCents + $cashInUsdCents - $cashRefundsUsdCents - $cashOutUsdCents;
        $expectedKhr = $openingKhr + $cashSalesKhr + $cashInKhr - $cashRefundsKhr - $cashOutKhr;

        // Digital payments settled vs pending (pending never included in collected totals!)
        $digitalByMethod = [];
        $pendingDigitalUsdCents = 0;
        $pendingDigitalCount = 0;

        foreach ($payments as $p) {
            $method = $p->payment_method instanceof PaymentMethod ? $p->payment_method : PaymentMethod::from((string) $p->payment_method);
            $status = $p->status instanceof PaymentTransactionStatus ? $p->status : PaymentTransactionStatus::from((string) $p->status);

            if ($method === PaymentMethod::Cash) {
                continue;
            }

            if ($status->isSettled()) {
                $mKey = $method->value;
                if (! isset($digitalByMethod[$mKey])) {
                    $digitalByMethod[$mKey] = ['method' => $mKey, 'count' => 0, 'amountUsd' => 0.0];
                }
                $digitalByMethod[$mKey]['count']++;
                $digitalByMethod[$mKey]['amountUsd'] = round(
                    $digitalByMethod[$mKey]['amountUsd'] + (float) $p->amount,
                    2
                );
            } elseif (in_array($status, [PaymentTransactionStatus::Pending, PaymentTransactionStatus::Processing], true)) {
                $pendingDigitalCount++;
                $pendingDigitalUsdCents += (int) round((float) $p->amount * 100);
            }
        }

        $shiftOrders = Order::query()
            ->where('cash_shift_id', $shift->id)
            ->get(['id', 'status']);

        $paidOrderIds = $payments
            ->filter(static fn (OrderPayment $p): bool => ($p->status instanceof PaymentTransactionStatus ? $p->status : PaymentTransactionStatus::from((string) $p->status))->isSettled())
            ->groupBy('order_id')
            ->filter(static fn ($group): bool => $group->count() > 1)
            ->keys();

        $refundCount = RefundTransaction::query()
            ->where('cash_shift_id', $shift->id)
            ->where('status', RefundTransactionStatus::Success->value)
            ->count();

        $durationMinutes = $shift->opened_at !== null
            ? max(0, (int) $shift->opened_at->diffInMinutes($shift->closed_at ?? now()))
            : 0;

        return [
            'openingFloatUsd' => round($openingUsdCents / 100, 2),
            'openingFloatKhr' => $openingKhr,
            'cashSalesUsd' => round($cashSalesUsdCents / 100, 2),
            'cashSalesKhr' => $cashSalesKhr,
            'cashRefundsUsd' => round($cashRefundsUsdCents / 100, 2),
            'cashRefundsKhr' => $cashRefundsKhr,
            'cashInUsd' => round($cashInUsdCents / 100, 2),
            'cashInKhr' => $cashInKhr,
            'cashOutUsd' => round($cashOutUsdCents / 100, 2),
            'cashOutKhr' => $cashOutKhr,
            'expectedCashUsd' => round($expectedUsdCents / 100, 2),
            'expectedCashKhr' => $expectedKhr,
            'digitalPayments' => array_values($digitalByMethod),
            'digitalCollectedUsd' => round(array_sum(array_column($digitalByMethod, 'amountUsd')), 2),
            'pendingDigitalCount' => $pendingDigitalCount,
            'pendingDigitalAmountUsd' => round($pendingDigitalUsdCents / 100, 2),
            'orderCount' => $shiftOrders->count(),
            'cancelledOrdersCount' => $shiftOrders->where('status', OrderStatus::Cancelled)->count(),
            'splitPaymentOrdersCount' => $paidOrderIds->count(),
            'refundCount' => $refundCount,
            'shiftDurationMinutes' => $durationMinutes,
        ];
    }
}
