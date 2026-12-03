<?php

namespace App\Services\Loyalty;

use App\Enums\Auth\StaffPermission;
use App\Enums\Loyalty\LoyaltyCalculationBasis;
use App\Enums\Loyalty\LoyaltyRedemptionStatus;
use App\Enums\Loyalty\LoyaltyRewardType;
use App\Enums\Loyalty\LoyaltyRoundingMode;
use App\Enums\Loyalty\LoyaltyTransactionType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use App\Models\Loyalty\CustomerLoyaltyAccount;
use App\Models\Loyalty\LoyaltyProgram;
use App\Models\Loyalty\LoyaltyRedemption;
use App\Models\Loyalty\LoyaltyReward;
use App\Models\Loyalty\LoyaltyTier;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Models\Order\Order;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoyaltyService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly FinancialAuditService $audit,
    ) {}

    public function ensureProgramForRestaurant(Restaurant $restaurant): LoyaltyProgram
    {
        $program = LoyaltyProgram::query()->where('restaurant_id', $restaurant->id)->first();
        if ($program === null) {
            $program = LoyaltyProgram::query()->create([
                'restaurant_id' => $restaurant->id,
                'is_active' => (bool) ($restaurant->loyalty_enabled ?? true),
                'name' => $restaurant->name.' Rewards',
                'name_km' => 'កម្មវិធីសមាជិក '.$restaurant->name,
                'points_per_usd' => 10.00,
                'usd_per_point' => 0.0100,
                'minimum_order_to_earn' => 1.00,
                'minimum_points_to_redeem' => 50,
                'max_redemption_percent_of_order' => 50.00,
                'points_expiry_days' => 365,
                'rounding_mode' => LoyaltyRoundingMode::Floor->value,
                'calculation_basis' => LoyaltyCalculationBasis::SubtotalAfterDiscount->value,
                'earn_on_storefront' => true,
                'earn_on_pos' => true,
                'earn_on_dine_in' => true,
                'allow_partial_redemption' => true,
            ]);
        }

        if (! LoyaltyTier::query()->where('restaurant_id', $restaurant->id)->exists()) {
            $defaults = [
                [
                    'code' => 'BRONZE',
                    'name' => 'Bronze',
                    'name_km' => 'សំរឹទ្ធ',
                    'min_lifetime_spent' => 0,
                    'min_lifetime_points' => 0,
                    'points_multiplier' => 1.00,
                    'discount_percent' => 0,
                    'free_delivery' => false,
                    'priority' => 1,
                    'badge_color' => '#92400E',
                    'benefits_summary' => 'Earn 10 pts per $1 on paid orders.',
                    'benefits_summary_km' => 'ទទួលបាន ១០ ពិន្ទុក្នុង ១ ដុល្លារសម្រាប់ការបញ្ជាទិញដែលបានទូទាត់។',
                ],
                [
                    'code' => 'SILVER',
                    'name' => 'Silver',
                    'name_km' => 'ប្រាក់',
                    'min_lifetime_spent' => 50,
                    'min_lifetime_points' => 0,
                    'points_multiplier' => 1.25,
                    'discount_percent' => 2.00,
                    'free_delivery' => false,
                    'priority' => 2,
                    'badge_color' => '#475569',
                    'benefits_summary' => '1.25x points multiplier and 2% member discount.',
                    'benefits_summary_km' => 'ពិន្ទុគុណ ១.២៥ ដង និងបញ្ចុះតម្លៃសមាជិក ២%។',
                ],
                [
                    'code' => 'GOLD',
                    'name' => 'Gold',
                    'name_km' => 'មាស',
                    'min_lifetime_spent' => 150,
                    'min_lifetime_points' => 0,
                    'points_multiplier' => 1.50,
                    'discount_percent' => 5.00,
                    'free_delivery' => false,
                    'priority' => 3,
                    'badge_color' => '#B45309',
                    'benefits_summary' => '1.5x points multiplier and 5% member discount.',
                    'benefits_summary_km' => 'ពិន្ទុគុណ ១.៥ ដង និងបញ្ចុះតម្លៃសមាជិក ៥%។',
                ],
                [
                    'code' => 'PLATINUM',
                    'name' => 'Platinum',
                    'name_km' => 'ផ្លាទីន',
                    'min_lifetime_spent' => 400,
                    'min_lifetime_points' => 0,
                    'points_multiplier' => 2.00,
                    'discount_percent' => 8.00,
                    'free_delivery' => true,
                    'priority' => 4,
                    'badge_color' => '#1D4ED8',
                    'benefits_summary' => '2x points, 8% discount, and free local delivery.',
                    'benefits_summary_km' => 'ពិន្ទុគុណ ២ ដង បញ្ចុះតម្លៃ ៨% និងដឹកជញ្ជូនឥតគិតថ្លៃ។',
                ],
            ];

            foreach ($defaults as $tier) {
                LoyaltyTier::query()->firstOrCreate(
                    ['restaurant_id' => $restaurant->id, 'code' => $tier['code']],
                    array_merge($tier, ['restaurant_id' => $restaurant->id, 'is_active' => true])
                );
            }
        }

        return $program;
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException
     */
    public function updateProgram(User $actor, array $payload): LoyaltyProgram
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::LoyaltyManage);

        return DB::transaction(function () use ($actor, $restaurant, $payload): LoyaltyProgram {
            $program = $this->ensureProgramForRestaurant($restaurant);
            $prev = $program->only(['is_active', 'points_per_usd', 'usd_per_point', 'points_expiry_days']);

            $updates = [];
            foreach ([
                'is_active',
                'name',
                'name_km',
                'points_per_usd',
                'usd_per_point',
                'minimum_order_to_earn',
                'minimum_points_to_redeem',
                'max_redemption_percent_of_order',
                'points_expiry_days',
                'rounding_mode',
                'calculation_basis',
                'earn_on_storefront',
                'earn_on_pos',
                'earn_on_dine_in',
                'allow_partial_redemption',
            ] as $field) {
                if (array_key_exists($field, $payload)) {
                    $updates[$field] = $payload[$field] === '' ? null : $payload[$field];
                }
            }

            if ($updates !== []) {
                $program->update($updates);
            }
            if (array_key_exists('is_active', $payload)) {
                $restaurant->update(['loyalty_enabled' => (bool) $payload['is_active']]);
            }

            $program->refresh();
            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'loyalty_program.updated',
                entityType: 'loyalty_program',
                entityId: $program->id,
                previousState: $prev,
                newState: $program->only(['is_active', 'points_per_usd', 'usd_per_point', 'points_expiry_days']),
            );

            return $program;
        });
    }

    /**
     * @return Collection<int, LoyaltyTier>
     *
     * @throws AuthorizationException
     */
    public function listTiers(User $actor, ?string $restaurantSlug = null): Collection
    {
        $restaurant = $this->scope->resolveForActor($actor, $restaurantSlug);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::LoyaltyView, StaffPermission::LoyaltyManage);
        $this->ensureProgramForRestaurant($restaurant);

        return LoyaltyTier::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('priority')
            ->orderBy('min_lifetime_spent')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createTier(User $actor, array $payload): LoyaltyTier
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::LoyaltyManage);

        $code = strtoupper(trim((string) $payload['code']));
        if (LoyaltyTier::query()->where('restaurant_id', $restaurant->id)->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => ['Loyalty tier code already exists for this branch.']]);
        }

        return LoyaltyTier::query()->create([
            'restaurant_id' => $restaurant->id,
            'code' => $code,
            'name' => trim((string) $payload['name']),
            'name_km' => filled($payload['name_km'] ?? null) ? trim((string) $payload['name_km']) : null,
            'min_lifetime_spent' => round((float) ($payload['min_lifetime_spent'] ?? 0), 2),
            'min_lifetime_points' => max((int) ($payload['min_lifetime_points'] ?? 0), 0),
            'points_multiplier' => max((float) ($payload['points_multiplier'] ?? 1.0), 1.0),
            'discount_percent' => round(min(max((float) ($payload['discount_percent'] ?? 0), 0), 100), 2),
            'free_delivery' => (bool) ($payload['free_delivery'] ?? false),
            'priority' => max((int) ($payload['priority'] ?? 1), 1),
            'badge_color' => filled($payload['badge_color'] ?? null) ? trim((string) $payload['badge_color']) : null,
            'benefits_summary' => filled($payload['benefits_summary'] ?? null) ? trim((string) $payload['benefits_summary']) : null,
            'benefits_summary_km' => filled($payload['benefits_summary_km'] ?? null) ? trim((string) $payload['benefits_summary_km']) : null,
            'is_active' => (bool) ($payload['is_active'] ?? true),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException
     */
    public function updateTier(User $actor, LoyaltyTier $tier, array $payload): LoyaltyTier
    {
        $tier->loadMissing('restaurant');
        $this->permissions->authorize($actor, $tier->restaurant, StaffPermission::LoyaltyManage);

        $updates = [];
        foreach (['name', 'name_km', 'min_lifetime_spent', 'min_lifetime_points', 'points_multiplier', 'discount_percent', 'free_delivery', 'priority', 'badge_color', 'benefits_summary', 'benefits_summary_km', 'is_active'] as $field) {
            if (array_key_exists($field, $payload)) {
                $updates[$field] = $payload[$field] === '' ? null : $payload[$field];
            }
        }
        $tier->update($updates);

        return $tier->refresh();
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createReward(User $actor, array $payload): LoyaltyReward
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::LoyaltyManage);

        $code = strtoupper(trim((string) $payload['code']));
        if (LoyaltyReward::query()->where('restaurant_id', $restaurant->id)->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => ['Reward code already exists for this branch.']]);
        }

        if (filled($payload['free_food_id'] ?? null)) {
            $foodOk = Food::query()->where('restaurant_id', $restaurant->id)->whereKey((int) $payload['free_food_id'])->exists();
            if (! $foodOk) {
                throw ValidationException::withMessages(['free_food_id' => ['Selected free item does not belong to this branch.']]);
            }
        }

        return LoyaltyReward::query()->create([
            'restaurant_id' => $restaurant->id,
            'code' => $code,
            'title' => trim((string) $payload['title']),
            'title_km' => filled($payload['title_km'] ?? null) ? trim((string) $payload['title_km']) : null,
            'description' => filled($payload['description'] ?? null) ? trim((string) $payload['description']) : null,
            'description_km' => filled($payload['description_km'] ?? null) ? trim((string) $payload['description_km']) : null,
            'reward_type' => ($payload['reward_type'] ?? LoyaltyRewardType::FixedDiscount->value),
            'points_cost' => max((int) $payload['points_cost'], 1),
            'discount_value' => round((float) ($payload['discount_value'] ?? 0), 2),
            'max_discount_usd' => isset($payload['max_discount_usd']) && $payload['max_discount_usd'] !== '' ? round((float) $payload['max_discount_usd'], 2) : null,
            'free_food_id' => filled($payload['free_food_id'] ?? null) ? (int) $payload['free_food_id'] : null,
            'minimum_order_amount' => round((float) ($payload['minimum_order_amount'] ?? 0), 2),
            'min_loyalty_tier_id' => filled($payload['min_loyalty_tier_id'] ?? null) ? (int) $payload['min_loyalty_tier_id'] : null,
            'max_redemptions_total' => filled($payload['max_redemptions_total'] ?? null) ? (int) $payload['max_redemptions_total'] : null,
            'max_redemptions_per_customer' => filled($payload['max_redemptions_per_customer'] ?? null) ? (int) $payload['max_redemptions_per_customer'] : null,
            'valid_from' => $payload['valid_from'] ?? null,
            'valid_until' => $payload['valid_until'] ?? null,
            'image_url' => filled($payload['image_url'] ?? null) ? trim((string) $payload['image_url']) : null,
            'is_active' => (bool) ($payload['is_active'] ?? true),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException
     */
    public function updateReward(User $actor, LoyaltyReward $reward, array $payload): LoyaltyReward
    {
        $reward->loadMissing('restaurant');
        $this->permissions->authorize($actor, $reward->restaurant, StaffPermission::LoyaltyManage);

        $updates = [];
        foreach (['title', 'title_km', 'description', 'description_km', 'reward_type', 'points_cost', 'discount_value', 'max_discount_usd', 'free_food_id', 'minimum_order_amount', 'min_loyalty_tier_id', 'max_redemptions_total', 'max_redemptions_per_customer', 'valid_from', 'valid_until', 'image_url', 'is_active'] as $field) {
            if (array_key_exists($field, $payload)) {
                $updates[$field] = $payload[$field] === '' ? null : $payload[$field];
            }
        }
        $reward->update($updates);

        return $reward->refresh()->load(['minTier', 'freeFood']);
    }

    /**
     * Award points idempotently when an order reaches PaymentStatus::Paid.
     */
    public function earnPointsForOrder(Order $order, ?User $actor = null): ?LoyaltyTransaction
    {
        if ($order->user_id === null) {
            return null;
        }

        $status = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);
        $payStatus = $order->payment_status instanceof PaymentStatus ? $order->payment_status : PaymentStatus::from((string) $order->payment_status);

        if ($status === OrderStatus::Cancelled || $payStatus !== PaymentStatus::Paid) {
            return null;
        }

        $order->loadMissing(['restaurant', 'user']);
        $restaurant = $order->restaurant;
        $user = $order->user;

        if ($restaurant === null || $user === null || ! ($restaurant->loyalty_enabled ?? true)) {
            return null;
        }

        $program = $this->ensureProgramForRestaurant($restaurant);
        if (! $program->is_active) {
            return null;
        }

        $channel = $order->channel instanceof OrderChannel ? $order->channel : OrderChannel::from((string) $order->channel);
        if ($channel === OrderChannel::Storefront && ! $program->earn_on_storefront) {
            return null;
        }
        if ($channel === OrderChannel::Pos && ! $program->earn_on_pos) {
            return null;
        }
        if ($order->dining_session_id !== null && ! $program->earn_on_dine_in) {
            return null;
        }

        $idempotencyKey = "earn:order:{$order->id}";
        $existing = LoyaltyTransaction::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($order, $restaurant, $user, $program, $idempotencyKey, $actor): ?LoyaltyTransaction {
            $account = CustomerLoyaltyAccount::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($account === null) {
                $account = $this->createAccount($restaurant, $user);
                $account = CustomerLoyaltyAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            }

            // Re-evaluate qualifying spend and current tier before calculating multiplier
            $this->evaluateCustomerTier($account);
            $account->refresh();

            $basis = $program->calculation_basis instanceof LoyaltyCalculationBasis
                ? $program->calculation_basis
                : LoyaltyCalculationBasis::from((string) $program->calculation_basis);

            $qualifyingUsd = $basis === LoyaltyCalculationBasis::NetPaidTotal
                ? max((float) $order->paid_amount - (float) $order->refunded_amount, 0.0)
                : max((float) $order->subtotal - (float) $order->discount, 0.0);

            if ($qualifyingUsd < (float) $program->minimum_order_to_earn) {
                return null;
            }

            $multiplier = max((float) ($account->tier?->points_multiplier ?? 1.0), 1.0);
            $rawPoints = $qualifyingUsd * (float) $program->points_per_usd * $multiplier;
            $rounding = $program->rounding_mode instanceof LoyaltyRoundingMode
                ? $program->rounding_mode
                : LoyaltyRoundingMode::from((string) $program->rounding_mode);

            $points = match ($rounding) {
                LoyaltyRoundingMode::Ceil => (int) ceil($rawPoints),
                LoyaltyRoundingMode::Round => (int) round($rawPoints),
                LoyaltyRoundingMode::Floor => (int) floor($rawPoints),
            };

            if ($points <= 0) {
                return null;
            }

            $newBalance = (int) $account->points_balance + $points;
            $expiresAt = $program->points_expiry_days !== null && (int) $program->points_expiry_days > 0
                ? now()->addDays((int) $program->points_expiry_days)
                : null;

            $tx = LoyaltyTransaction::query()->create([
                'restaurant_id' => $restaurant->id,
                'user_id' => $user->id,
                'customer_loyalty_account_id' => $account->id,
                'order_id' => $order->id,
                'actor_user_id' => $actor?->id,
                'type' => LoyaltyTransactionType::Earned->value,
                'points' => $points,
                'balance_after' => $newBalance,
                'remaining_unexpired_points' => $points,
                'expires_at' => $expiresAt,
                'idempotency_key' => $idempotencyKey,
                'description' => "Earned points from order {$order->order_number}",
                'metadata' => [
                    'qualifyingUsd' => round($qualifyingUsd, 2),
                    'multiplier' => $multiplier,
                    'orderNumber' => $order->order_number,
                ],
                'occurred_at' => now(),
            ]);

            $account->update([
                'points_balance' => $newBalance,
                'lifetime_points_earned' => (int) $account->lifetime_points_earned + $points,
                'last_activity_at' => now(),
            ]);

            $this->evaluateCustomerTier($account);

            return $tx;
        });
    }

    /**
     * Reverse earned loyalty points (and unapplied redemptions on cancel) when an order is refunded or cancelled.
     */
    public function handleOrderReversedOrRefunded(Order $order, ?User $actor = null, bool $isCancellationOrFullRefund = false): void
    {
        if ($order->user_id === null) {
            return;
        }

        DB::transaction(function () use ($order, $actor, $isCancellationOrFullRefund): void {
            /** @var ?CustomerLoyaltyAccount $account */
            $account = CustomerLoyaltyAccount::query()
                ->where('restaurant_id', $order->restaurant_id)
                ->where('user_id', $order->user_id)
                ->lockForUpdate()
                ->first();

            if ($account === null) {
                return;
            }

            // 1. Restore redeemed points if the order was cancelled prior to delivery or fully refunded
            if ($isCancellationOrFullRefund && $order->loyalty_redemption_id !== null) {
                /** @var ?LoyaltyRedemption $redemption */
                $redemption = LoyaltyRedemption::query()
                    ->whereKey($order->loyalty_redemption_id)
                    ->lockForUpdate()
                    ->first();

                if ($redemption !== null && in_array($redemption->status, [LoyaltyRedemptionStatus::Applied, LoyaltyRedemptionStatus::Reserved], true)) {
                    $revKey = "restore_redemption:{$redemption->id}:order:{$order->id}";
                    if (! LoyaltyTransaction::query()->where('restaurant_id', $order->restaurant_id)->where('idempotency_key', $revKey)->exists()) {
                        $restorePts = (int) $redemption->points_spent;
                        $nextBal = (int) $account->points_balance + $restorePts;
                        LoyaltyTransaction::query()->create([
                            'restaurant_id' => $order->restaurant_id,
                            'user_id' => $order->user_id,
                            'customer_loyalty_account_id' => $account->id,
                            'order_id' => $order->id,
                            'loyalty_redemption_id' => $redemption->id,
                            'actor_user_id' => $actor?->id,
                            'type' => LoyaltyTransactionType::Reversed->value,
                            'points' => $restorePts,
                            'balance_after' => $nextBal,
                            'remaining_unexpired_points' => $restorePts,
                            'idempotency_key' => $revKey,
                            'description' => "Restored redeemed points from cancelled/refunded order {$order->order_number}",
                            'occurred_at' => now(),
                        ]);

                        $account->update([
                            'points_balance' => $nextBal,
                            'lifetime_points_redeemed' => max((int) $account->lifetime_points_redeemed - $restorePts, 0),
                            'last_activity_at' => now(),
                        ]);
                        $account->refresh();
                    }

                    $redemption->update([
                        'status' => LoyaltyRedemptionStatus::Cancelled->value,
                        'cancelled_at' => now(),
                    ]);
                }
            }

            // 2. Claw back points previously earned on this order proportionally or completely
            $earnedTx = LoyaltyTransaction::query()
                ->where('restaurant_id', $order->restaurant_id)
                ->where('order_id', $order->id)
                ->where('type', LoyaltyTransactionType::Earned->value)
                ->first();

            if ($earnedTx !== null && $earnedTx->points > 0) {
                $totalOrder = max((float) $order->total, 0.01);
                $refundRatio = $isCancellationOrFullRefund
                    ? 1.0
                    : min(max($order->refundedAmountValue() / $totalOrder, 0.0), 1.0);

                $targetClawback = (int) floor((int) $earnedTx->points * $refundRatio);
                $alreadyReversed = (int) LoyaltyTransaction::query()
                    ->where('restaurant_id', $order->restaurant_id)
                    ->where('order_id', $order->id)
                    ->where('type', LoyaltyTransactionType::RefundReversal->value)
                    ->sum('points');
                $alreadyReversedAbs = abs($alreadyReversed);
                $delta = max($targetClawback - $alreadyReversedAbs, 0);

                if ($delta > 0) {
                    $deduct = min($delta, max((int) $account->points_balance, 0));
                    $nextBalance = max((int) $account->points_balance - $deduct, 0);

                    if ($deduct > 0) {
                        $this->consumePointsFromBatches($account, $deduct);
                        LoyaltyTransaction::query()->create([
                            'restaurant_id' => $order->restaurant_id,
                            'user_id' => $order->user_id,
                            'customer_loyalty_account_id' => $account->id,
                            'order_id' => $order->id,
                            'actor_user_id' => $actor?->id,
                            'type' => LoyaltyTransactionType::RefundReversal->value,
                            'points' => -$deduct,
                            'balance_after' => $nextBalance,
                            'remaining_unexpired_points' => 0,
                            'description' => "Points reversed due to refund on order {$order->order_number}",
                            'metadata' => ['requestedClawback' => $delta, 'deducted' => $deduct],
                            'occurred_at' => now(),
                        ]);

                        $account->update([
                            'points_balance' => $nextBalance,
                            'last_activity_at' => now(),
                        ]);
                    }
                }
            }

            $this->evaluateCustomerTier($account);
        });
    }

    /**
     * Concurrency-safe reward redemption using lockForUpdate() on both account and reward.
     *
     * @throws ValidationException
     */
    public function redeemReward(User $customer, LoyaltyReward $reward): LoyaltyRedemption
    {
        return DB::transaction(function () use ($customer, $reward): LoyaltyRedemption {
            /** @var LoyaltyReward $lockedReward */
            $lockedReward = LoyaltyReward::query()->with('restaurant')->whereKey($reward->id)->lockForUpdate()->firstOrFail();
            $restaurant = $lockedReward->restaurant;
            $program = $this->ensureProgramForRestaurant($restaurant);

            if (! ($restaurant->loyalty_enabled ?? true) || ! $program->is_active || ! $lockedReward->is_active) {
                throw ValidationException::withMessages(['reward' => ['This loyalty reward is currently inactive.']]);
            }

            $now = now();
            if (($lockedReward->valid_from !== null && $now->lt($lockedReward->valid_from))
                || ($lockedReward->valid_until !== null && $now->gt($lockedReward->valid_until))) {
                throw ValidationException::withMessages(['reward' => ['This reward is outside its active validity dates.']]);
            }

            if ($lockedReward->max_redemptions_total !== null && (int) $lockedReward->redeemed_count >= (int) $lockedReward->max_redemptions_total) {
                throw ValidationException::withMessages(['reward' => ['This reward has reached its total redemption limit.']]);
            }

            $account = CustomerLoyaltyAccount::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('user_id', $customer->id)
                ->lockForUpdate()
                ->first();

            if ($account === null) {
                $account = $this->createAccount($restaurant, $customer);
                $account = CustomerLoyaltyAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            }

            $this->expireOverduePointsForAccount($account);
            $account->refresh();

            if ($lockedReward->max_redemptions_per_customer !== null) {
                $custCount = LoyaltyRedemption::query()
                    ->where('loyalty_reward_id', $lockedReward->id)
                    ->where('user_id', $customer->id)
                    ->whereIn('status', [LoyaltyRedemptionStatus::Reserved->value, LoyaltyRedemptionStatus::Applied->value])
                    ->count();

                if ($custCount >= (int) $lockedReward->max_redemptions_per_customer) {
                    throw ValidationException::withMessages(['reward' => ['You have reached the redemption limit for this reward.']]);
                }
            }

            if ($lockedReward->min_loyalty_tier_id !== null) {
                $minTier = LoyaltyTier::query()->find($lockedReward->min_loyalty_tier_id);
                $curPriority = (int) ($account->tier?->priority ?? 0);
                if ($minTier !== null && $curPriority < (int) $minTier->priority) {
                    throw ValidationException::withMessages(['reward' => ["This reward requires at least {$minTier->name} tier."]]);
                }
            }

            if ((int) $account->points_balance < (int) $lockedReward->points_cost) {
                throw ValidationException::withMessages([
                    'points' => ["Insufficient loyalty points (balance: {$account->points_balance}, required: {$lockedReward->points_cost})."],
                ]);
            }

            if ((int) $lockedReward->points_cost < (int) $program->minimum_points_to_redeem && (int) $lockedReward->points_cost > 0) {
                // Allow reward catalog entry if explicitly created under min points, or enforce program threshold:
                // Only block direct flexible point redemption if below program min; rewards respect reward points_cost.
            }

            $nextBalance = (int) $account->points_balance - (int) $lockedReward->points_cost;
            $this->consumePointsFromBatches($account, (int) $lockedReward->points_cost);

            $redemption = LoyaltyRedemption::query()->create([
                'restaurant_id' => $restaurant->id,
                'user_id' => $customer->id,
                'customer_loyalty_account_id' => $account->id,
                'loyalty_reward_id' => $lockedReward->id,
                'redemption_code' => 'RDM-'.strtoupper(Str::random(8)),
                'points_spent' => (int) $lockedReward->points_cost,
                'discount_amount_usd' => (float) $lockedReward->discount_value,
                'status' => LoyaltyRedemptionStatus::Reserved->value,
                'reserved_at' => now(),
                'expires_at' => now()->addDays(14),
            ]);

            LoyaltyTransaction::query()->create([
                'restaurant_id' => $restaurant->id,
                'user_id' => $customer->id,
                'customer_loyalty_account_id' => $account->id,
                'loyalty_redemption_id' => $redemption->id,
                'actor_user_id' => $customer->id,
                'type' => LoyaltyTransactionType::Redeemed->value,
                'points' => -(int) $lockedReward->points_cost,
                'balance_after' => $nextBalance,
                'remaining_unexpired_points' => 0,
                'idempotency_key' => "redeem:{$redemption->id}",
                'description' => "Redeemed '{$lockedReward->title}' ({$redemption->redemption_code})",
                'occurred_at' => now(),
            ]);

            $account->update([
                'points_balance' => $nextBalance,
                'lifetime_points_redeemed' => (int) $account->lifetime_points_redeemed + (int) $lockedReward->points_cost,
                'last_activity_at' => now(),
            ]);

            $lockedReward->increment('redeemed_count');

            return $redemption->refresh()->load(['reward.freeFood', 'account.tier']);
        });
    }

    /**
     * Cancel an unused RESERVED redemption and credit points back atomically.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function cancelRedemption(User $actor, LoyaltyRedemption $redemption): LoyaltyRedemption
    {
        $redemption->loadMissing('restaurant');
        if ((int) $redemption->user_id !== (int) $actor->id) {
            $this->permissions->authorize($actor, $redemption->restaurant, StaffPermission::LoyaltyManage);
        }

        return DB::transaction(function () use ($actor, $redemption): LoyaltyRedemption {
            /** @var LoyaltyRedemption $locked */
            $locked = LoyaltyRedemption::query()->whereKey($redemption->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== LoyaltyRedemptionStatus::Reserved) {
                throw ValidationException::withMessages([
                    'redemption' => ["Cannot cancel a redemption with status {$locked->status->value}."],
                ]);
            }

            /** @var CustomerLoyaltyAccount $account */
            $account = CustomerLoyaltyAccount::query()->whereKey($locked->customer_loyalty_account_id)->lockForUpdate()->firstOrFail();

            $restorePts = (int) $locked->points_spent;
            $nextBalance = (int) $account->points_balance + $restorePts;

            LoyaltyTransaction::query()->create([
                'restaurant_id' => $locked->restaurant_id,
                'user_id' => $locked->user_id,
                'customer_loyalty_account_id' => $account->id,
                'loyalty_redemption_id' => $locked->id,
                'actor_user_id' => $actor->id,
                'type' => LoyaltyTransactionType::Reversed->value,
                'points' => $restorePts,
                'balance_after' => $nextBalance,
                'remaining_unexpired_points' => $restorePts,
                'idempotency_key' => "cancel_redemption:{$locked->id}",
                'description' => "Cancelled reward redemption {$locked->redemption_code}",
                'occurred_at' => now(),
            ]);

            $account->update([
                'points_balance' => $nextBalance,
                'lifetime_points_redeemed' => max((int) $account->lifetime_points_redeemed - $restorePts, 0),
                'last_activity_at' => now(),
            ]);

            LoyaltyReward::query()->whereKey($locked->loyalty_reward_id)->where('redeemed_count', '>', 0)->decrement('redeemed_count');

            $locked->update([
                'status' => LoyaltyRedemptionStatus::Cancelled->value,
                'cancelled_at' => now(),
            ]);

            return $locked->refresh()->load('reward');
        });
    }

    /**
     * Manual admin adjustment with required permission & audit trail.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function adjustPoints(User $actor, CustomerLoyaltyAccount $account, int $pointsDelta, string $reason): LoyaltyTransaction
    {
        $account->loadMissing(['restaurant', 'user']);
        $this->permissions->authorize($actor, $account->restaurant, StaffPermission::LoyaltyAdjust, StaffPermission::LoyaltyManage);

        if ($pointsDelta === 0) {
            throw ValidationException::withMessages(['points' => ['Adjustment points cannot be zero.']]);
        }
        if (! filled($reason)) {
            throw ValidationException::withMessages(['reason' => ['An adjustment reason is required.']]);
        }

        return DB::transaction(function () use ($actor, $account, $pointsDelta, $reason): LoyaltyTransaction {
            /** @var CustomerLoyaltyAccount $locked */
            $locked = CustomerLoyaltyAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            $nextBalance = (int) $locked->points_balance + $pointsDelta;

            if ($nextBalance < 0) {
                throw ValidationException::withMessages([
                    'points' => ["Adjustment would result in a negative balance ({$nextBalance})."],
                ]);
            }

            if ($pointsDelta < 0) {
                $this->consumePointsFromBatches($locked, abs($pointsDelta));
            }

            $program = $this->ensureProgramForRestaurant($account->restaurant);
            $expiresAt = ($pointsDelta > 0 && $program->points_expiry_days !== null && (int) $program->points_expiry_days > 0)
                ? now()->addDays((int) $program->points_expiry_days)
                : null;

            $tx = LoyaltyTransaction::query()->create([
                'restaurant_id' => $locked->restaurant_id,
                'user_id' => $locked->user_id,
                'customer_loyalty_account_id' => $locked->id,
                'actor_user_id' => $actor->id,
                'type' => LoyaltyTransactionType::ManualAdjustment->value,
                'points' => $pointsDelta,
                'balance_after' => $nextBalance,
                'remaining_unexpired_points' => $pointsDelta > 0 ? $pointsDelta : 0,
                'expires_at' => $expiresAt,
                'description' => trim($reason),
                'occurred_at' => now(),
            ]);

            $locked->update([
                'points_balance' => $nextBalance,
                'lifetime_points_earned' => $pointsDelta > 0 ? (int) $locked->lifetime_points_earned + $pointsDelta : $locked->lifetime_points_earned,
                'last_activity_at' => now(),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'loyalty.points_adjusted',
                entityType: 'customer_loyalty_account',
                entityId: $locked->id,
                previousState: ['points_balance' => $nextBalance - $pointsDelta],
                newState: ['points_balance' => $nextBalance, 'delta' => $pointsDelta],
                reason: $reason,
                requestReference: $account->user?->email,
            );

            return $tx;
        });
    }

    /**
     * Recompute customer lifetime qualifying spending from paid non-cancelled/non-refunded orders
     * and promote/demote membership tier cleanly.
     */
    public function evaluateCustomerTier(CustomerLoyaltyAccount $account): ?LoyaltyTier
    {
        $orders = Order::query()
            ->where('restaurant_id', $account->restaurant_id)
            ->where('user_id', $account->user_id)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereIn('payment_status', [PaymentStatus::Paid->value, PaymentStatus::PartiallyRefunded->value])
            ->get(['total', 'refunded_amount']);

        $qualifyingSpent = 0.0;
        $qualifyingCount = 0;
        foreach ($orders as $ord) {
            $net = max((float) $ord->total - (float) ($ord->refunded_amount ?? 0), 0.0);
            if ($net > 0) {
                $qualifyingSpent += $net;
                $qualifyingCount++;
            }
        }
        $qualifyingSpent = round($qualifyingSpent, 2);

        $tiers = LoyaltyTier::query()
            ->where('restaurant_id', $account->restaurant_id)
            ->where('is_active', true)
            ->orderByDesc('priority')
            ->orderByDesc('min_lifetime_spent')
            ->get();

        $matchedTier = null;
        foreach ($tiers as $tier) {
            if ($qualifyingSpent >= (float) $tier->min_lifetime_spent
                && (int) $account->lifetime_points_earned >= (int) $tier->min_lifetime_points) {
                $matchedTier = $tier;
                break;
            }
        }

        if ($matchedTier === null) {
            $matchedTier = $tiers->last();
        }

        $account->update([
            'loyalty_tier_id' => $matchedTier?->id,
            'lifetime_qualifying_spent' => $qualifyingSpent,
            'qualifying_orders_count' => $qualifyingCount,
            'tier_evaluated_at' => now(),
        ]);

        return $matchedTier;
    }

    /**
     * Expire overdue point batches on a specific account (called lazily on summary/redeem or via scheduler).
     */
    public function expireOverduePointsForAccount(CustomerLoyaltyAccount $account): int
    {
        $overdue = LoyaltyTransaction::query()
            ->where('customer_loyalty_account_id', $account->id)
            ->whereIn('type', [LoyaltyTransactionType::Earned->value, LoyaltyTransactionType::Bonus->value, LoyaltyTransactionType::ManualAdjustment->value])
            ->where('remaining_unexpired_points', '>', 0)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->whereNull('expired_at')
            ->orderBy('expires_at')
            ->lockForUpdate()
            ->get();

        if ($overdue->isEmpty()) {
            return 0;
        }

        $expiredTotal = 0;
        foreach ($overdue as $batch) {
            $pts = (int) $batch->remaining_unexpired_points;
            $batch->update([
                'remaining_unexpired_points' => 0,
                'expired_at' => now(),
            ]);
            $expiredTotal += $pts;
        }

        $deduct = min($expiredTotal, max((int) $account->points_balance, 0));
        if ($deduct > 0) {
            $nextBalance = max((int) $account->points_balance - $deduct, 0);
            LoyaltyTransaction::query()->create([
                'restaurant_id' => $account->restaurant_id,
                'user_id' => $account->user_id,
                'customer_loyalty_account_id' => $account->id,
                'type' => LoyaltyTransactionType::Expired->value,
                'points' => -$deduct,
                'balance_after' => $nextBalance,
                'remaining_unexpired_points' => 0,
                'description' => "Expired {$deduct} loyalty points",
                'occurred_at' => now(),
            ]);

            $account->update([
                'points_balance' => $nextBalance,
                'lifetime_points_expired' => (int) $account->lifetime_points_expired + $deduct,
            ]);
        }

        return $deduct;
    }

    public function getOrCreateAccount(Restaurant $restaurant, User $user): CustomerLoyaltyAccount
    {
        $account = CustomerLoyaltyAccount::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('user_id', $user->id)
            ->first();

        if ($account !== null) {
            return $account;
        }

        return DB::transaction(fn (): CustomerLoyaltyAccount => $this->createAccount($restaurant, $user));
    }

    /**
     * Customer-facing loyalty dashboard summary.
     *
     * @return array<string, mixed>
     */
    public function customerSummary(Restaurant $restaurant, User $customer): array
    {
        $program = $this->ensureProgramForRestaurant($restaurant);
        $account = DB::transaction(function () use ($restaurant, $customer): CustomerLoyaltyAccount {
            $acct = CustomerLoyaltyAccount::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('user_id', $customer->id)
                ->lockForUpdate()
                ->first();

            if ($acct === null) {
                $acct = $this->createAccount($restaurant, $customer);
            }

            $this->expireOverduePointsForAccount($acct);
            $this->evaluateCustomerTier($acct);

            return $acct->refresh();
        });

        $account->loadMissing('tier');
        $tiers = LoyaltyTier::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->orderBy('priority')
            ->get();

        $currentPriority = (int) ($account->tier?->priority ?? 0);
        $nextTier = $tiers->first(static fn (LoyaltyTier $t): bool => (int) $t->priority > $currentPriority);
        $amountToNext = $nextTier !== null
            ? round(max((float) $nextTier->min_lifetime_spent - (float) $account->lifetime_qualifying_spent, 0.0), 2)
            : 0.0;

        $rewards = LoyaltyReward::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->with(['freeFood:id,slug,name,price,image_url', 'minTier:id,code,name,name_km,priority'])
            ->orderBy('points_cost')
            ->get();

        $redemptions = LoyaltyRedemption::query()
            ->where('customer_loyalty_account_id', $account->id)
            ->with('reward.freeFood:id,slug,name,price')
            ->latest('reserved_at')
            ->limit(20)
            ->get();

        $transactions = LoyaltyTransaction::query()
            ->where('customer_loyalty_account_id', $account->id)
            ->with('order:id,order_number')
            ->latest('occurred_at')
            ->latest('id')
            ->limit(30)
            ->get();

        return [
            'restaurant' => [
                'id' => $restaurant->id,
                'slug' => $restaurant->slug,
                'name' => $restaurant->name,
            ],
            'program' => $program,
            'account' => $account,
            'tiers' => $tiers,
            'nextTier' => $nextTier,
            'amountToNextTier' => $amountToNext,
            'rewards' => $rewards,
            'redemptions' => $redemptions,
            'transactions' => $transactions,
        ];
    }

    private function createAccount(Restaurant $restaurant, User $user): CustomerLoyaltyAccount
    {
        $this->ensureProgramForRestaurant($restaurant);
        $baseTier = LoyaltyTier::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->orderBy('priority')
            ->first();

        return CustomerLoyaltyAccount::query()->firstOrCreate(
            ['restaurant_id' => $restaurant->id, 'user_id' => $user->id],
            [
                'loyalty_tier_id' => $baseTier?->id,
                'points_balance' => 0,
                'lifetime_points_earned' => 0,
                'lifetime_points_redeemed' => 0,
                'lifetime_points_expired' => 0,
                'lifetime_qualifying_spent' => 0,
                'qualifying_orders_count' => 0,
                'tier_evaluated_at' => now(),
            ]
        );
    }

    private function consumePointsFromBatches(CustomerLoyaltyAccount $account, int $pointsToConsume): void
    {
        if ($pointsToConsume <= 0) {
            return;
        }

        $batches = LoyaltyTransaction::query()
            ->where('customer_loyalty_account_id', $account->id)
            ->where('remaining_unexpired_points', '>', 0)
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $remaining = $pointsToConsume;
        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            $avail = (int) $batch->remaining_unexpired_points;
            $take = min($avail, $remaining);
            $batch->update(['remaining_unexpired_points' => $avail - $take]);
            $remaining -= $take;
        }
    }
}
