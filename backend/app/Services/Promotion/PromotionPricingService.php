<?php

namespace App\Services\Promotion;

use App\Enums\Auth\StaffPermission;
use App\Enums\Loyalty\LoyaltyRedemptionStatus;
use App\Enums\Loyalty\LoyaltyRewardType;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Promotion\PromotionDiscountUnit;
use App\Enums\Promotion\PromotionTargetScope;
use App\Enums\Promotion\PromotionType;
use App\Models\Auth\User;
use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use App\Models\Loyalty\CustomerLoyaltyAccount;
use App\Models\Loyalty\LoyaltyRedemption;
use App\Models\Loyalty\LoyaltyTier;
use App\Models\Order\Order;
use App\Models\Promotion\Promotion;
use App\Models\Promotion\PromotionUsage;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\CouponValidationService;
use App\Services\Catalog\RestaurantScopeService;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PromotionPricingService
{
    public function __construct(
        private readonly CouponValidationService $legacyCoupons,
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Promotion>
     *
     * @throws AuthorizationException
     */
    public function listForAdmin(User $actor, array $filters = []): Collection
    {
        if (filled($filters['restaurant_slug'] ?? null)) {
            $restaurant = $this->scope->resolveForActor($actor, (string) $filters['restaurant_slug']);
            $this->permissions->authorize($actor, $restaurant, StaffPermission::PromotionsView, StaffPermission::PromotionsManage);
            $restaurantIds = [$restaurant->id];
        } else {
            $this->permissions->authorizeAction($actor, StaffPermission::PromotionsView, StaffPermission::PromotionsManage);
            $restaurantIds = $this->scope->accessibleRestaurantIds($actor);
        }

        return Promotion::query()
            ->when($restaurantIds !== null, fn ($q) => $q->whereIn('restaurant_id', $restaurantIds))
            ->when(filled($filters['type'] ?? null), fn ($q) => $q->where('type', (string) $filters['type']))
            ->when(
                array_key_exists('is_happy_hour', $filters) && $filters['is_happy_hour'] !== null && $filters['is_happy_hour'] !== '',
                fn ($q) => $q->where('is_happy_hour', filter_var($filters['is_happy_hour'], FILTER_VALIDATE_BOOLEAN))
            )
            ->when(
                array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '',
                fn ($q) => $q->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN))
            )
            ->with(['restaurant:id,slug,name', 'minTier:id,code,name,name_km'])
            ->orderBy('priority')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function create(User $actor, array $payload): Promotion
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::PromotionsManage);

        $code = filled($payload['code'] ?? null) ? strtoupper(trim((string) $payload['code'])) : null;
        if ($code !== null && Promotion::query()->where('restaurant_id', $restaurant->id)->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => ['Promotion code already exists for this branch.']]);
        }

        return DB::transaction(function () use ($actor, $restaurant, $payload, $code): Promotion {
            $promo = Promotion::query()->create([
                'restaurant_id' => $restaurant->id,
                'code' => $code,
                'name' => trim((string) $payload['name']),
                'name_km' => filled($payload['name_km'] ?? null) ? trim((string) $payload['name_km']) : null,
                'description' => filled($payload['description'] ?? null) ? trim((string) $payload['description']) : null,
                'description_km' => filled($payload['description_km'] ?? null) ? trim((string) $payload['description_km']) : null,
                'type' => (string) $payload['type'],
                'target_scope' => (string) ($payload['target_scope'] ?? PromotionTargetScope::AllItems->value),
                'discount_unit' => (string) ($payload['discount_unit'] ?? PromotionDiscountUnit::Percentage->value),
                'discount_value' => round((float) ($payload['discount_value'] ?? 0), 2),
                'max_discount_usd' => isset($payload['max_discount_usd']) && $payload['max_discount_usd'] !== '' ? round((float) $payload['max_discount_usd'], 2) : null,
                'minimum_order_amount' => round((float) ($payload['minimum_order_amount'] ?? 0), 2),
                'buy_quantity' => filled($payload['buy_quantity'] ?? null) ? (int) $payload['buy_quantity'] : null,
                'get_quantity' => filled($payload['get_quantity'] ?? null) ? (int) $payload['get_quantity'] : null,
                'get_discount_percent' => round((float) ($payload['get_discount_percent'] ?? 100), 2),
                'applicable_food_ids' => $this->normalizeIntArray($payload['applicable_food_ids'] ?? null),
                'applicable_category_ids' => $this->normalizeIntArray($payload['applicable_category_ids'] ?? null),
                'reward_food_ids' => $this->normalizeIntArray($payload['reward_food_ids'] ?? null),
                'applicable_channels' => $this->normalizeStringArray($payload['applicable_channels'] ?? null),
                'applicable_fulfilments' => $this->normalizeStringArray($payload['applicable_fulfilments'] ?? null),
                'min_loyalty_tier_id' => filled($payload['min_loyalty_tier_id'] ?? null) ? (int) $payload['min_loyalty_tier_id'] : null,
                'requires_loyalty_member' => (bool) ($payload['requires_loyalty_member'] ?? false),
                'new_customer_only' => (bool) ($payload['new_customer_only'] ?? false),
                'is_happy_hour' => (bool) ($payload['is_happy_hour'] ?? (($payload['type'] ?? '') === PromotionType::HappyHour->value)),
                'active_weekdays' => $this->normalizeWeekdays($payload['active_weekdays'] ?? null),
                'happy_hour_start_time' => filled($payload['happy_hour_start_time'] ?? null) ? trim((string) $payload['happy_hour_start_time']) : null,
                'happy_hour_end_time' => filled($payload['happy_hour_end_time'] ?? null) ? trim((string) $payload['happy_hour_end_time']) : null,
                'starts_at' => $payload['starts_at'] ?? null,
                'ends_at' => $payload['ends_at'] ?? null,
                'priority' => (int) ($payload['priority'] ?? 10),
                'is_stackable' => (bool) ($payload['is_stackable'] ?? false),
                'usage_limit' => filled($payload['usage_limit'] ?? null) ? (int) $payload['usage_limit'] : null,
                'usage_limit_per_customer' => filled($payload['usage_limit_per_customer'] ?? null) ? (int) $payload['usage_limit_per_customer'] : null,
                'is_active' => (bool) ($payload['is_active'] ?? true),
                'show_banner' => (bool) ($payload['show_banner'] ?? true),
                'banner_image_url' => filled($payload['banner_image_url'] ?? null) ? trim((string) $payload['banner_image_url']) : null,
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'promotion.created',
                entityType: 'promotion',
                entityId: $promo->id,
                previousState: null,
                newState: $promo->only(['name', 'type', 'code', 'discount_value', 'is_happy_hour', 'is_active']),
                requestReference: $promo->code ?? $promo->name,
            );

            return $promo->load(['restaurant:id,slug,name', 'minTier']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException
     */
    public function update(User $actor, Promotion $promotion, array $payload): Promotion
    {
        $promotion->loadMissing('restaurant');
        $this->permissions->authorize($actor, $promotion->restaurant, StaffPermission::PromotionsManage);

        $updates = [];
        foreach ([
            'name', 'name_km', 'description', 'description_km', 'type', 'target_scope', 'discount_unit',
            'discount_value', 'max_discount_usd', 'minimum_order_amount', 'buy_quantity', 'get_quantity',
            'get_discount_percent', 'min_loyalty_tier_id', 'requires_loyalty_member', 'new_customer_only',
            'is_happy_hour', 'happy_hour_start_time', 'happy_hour_end_time', 'starts_at', 'ends_at',
            'priority', 'is_stackable', 'usage_limit', 'usage_limit_per_customer', 'is_active', 'show_banner', 'banner_image_url',
        ] as $field) {
            if (array_key_exists($field, $payload)) {
                $updates[$field] = $payload[$field] === '' ? null : $payload[$field];
            }
        }
        if (array_key_exists('code', $payload)) {
            $updates['code'] = filled($payload['code']) ? strtoupper(trim((string) $payload['code'])) : null;
        }
        if (array_key_exists('applicable_food_ids', $payload)) {
            $updates['applicable_food_ids'] = $this->normalizeIntArray($payload['applicable_food_ids']);
        }
        if (array_key_exists('applicable_category_ids', $payload)) {
            $updates['applicable_category_ids'] = $this->normalizeIntArray($payload['applicable_category_ids']);
        }
        if (array_key_exists('reward_food_ids', $payload)) {
            $updates['reward_food_ids'] = $this->normalizeIntArray($payload['reward_food_ids']);
        }
        if (array_key_exists('applicable_channels', $payload)) {
            $updates['applicable_channels'] = $this->normalizeStringArray($payload['applicable_channels']);
        }
        if (array_key_exists('applicable_fulfilments', $payload)) {
            $updates['applicable_fulfilments'] = $this->normalizeStringArray($payload['applicable_fulfilments']);
        }
        if (array_key_exists('active_weekdays', $payload)) {
            $updates['active_weekdays'] = $this->normalizeWeekdays($payload['active_weekdays']);
        }

        $prev = $promotion->only(['name', 'discount_value', 'is_active']);
        $promotion->update($updates);
        $promotion->refresh();

        $this->audit->log(
            actor: $actor,
            restaurantId: $promotion->restaurant_id,
            action: 'promotion.updated',
            entityType: 'promotion',
            entityId: $promotion->id,
            previousState: $prev,
            newState: $promotion->only(['name', 'discount_value', 'is_active']),
            requestReference: $promotion->code ?? $promotion->name,
        );

        return $promotion->load(['restaurant:id,slug,name', 'minTier']);
    }

    /**
     * Public storefront currently active campaigns (respects Cambodia timezone & Happy Hour schedule).
     *
     * @return Collection<int, Promotion>
     */
    public function activeStorefrontPromotions(Restaurant $restaurant, ?CarbonInterface $now = null): Collection
    {
        $nowTz = ($now ?? now())->copy()->timezone(config('app.timezone', 'Asia/Phnom_Penh'));

        return Promotion::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->with('minTier:id,code,name,name_km')
            ->orderBy('priority')
            ->orderBy('id')
            ->get()
            ->filter(fn (Promotion $p): bool => $this->isActiveAtTime($p, $nowTz))
            ->values();
    }

    /**
     * Single deterministic pricing & stacking engine used by checkout quote + order placement.
     *
     * @param  list<array{food: Food, unitPrice: float, quantity: int, lineTotal: float}>  $lines
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function evaluateOrderPricing(
        Restaurant $restaurant,
        ?User $customer,
        OrderChannel $channel,
        FulfilmentType $fulfilment,
        array $lines,
        float $subtotal,
        float $baseDeliveryFee,
        ?string $couponCode = null,
        ?int $loyaltyRedemptionId = null,
        bool $lockCoupon = false,
        ?CarbonInterface $now = null,
    ): array {
        $nowTz = ($now ?? now())->copy()->timezone(config('app.timezone', 'Asia/Phnom_Penh'));
        $normalizedCode = filled($couponCode) ? strtoupper(trim((string) $couponCode)) : null;

        $promotions = Promotion::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        // Preload customer loyalty & prior order count lazily only if needed
        $loyaltyAccount = $customer !== null
            ? CustomerLoyaltyAccount::query()->where('restaurant_id', $restaurant->id)->where('user_id', $customer->id)->with('tier')->first()
            : null;

        $priorOrderCount = null;
        $getPriorOrderCount = function () use ($restaurant, $customer, &$priorOrderCount): int {
            if ($priorOrderCount !== null) {
                return $priorOrderCount;
            }
            if ($customer === null) {
                return $priorOrderCount = 0;
            }

            return $priorOrderCount = Order::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('user_id', $customer->id)
                ->where('status', '!=', OrderStatus::Cancelled->value)
                ->count();
        };

        $coupon = null;
        $couponDiscount = 0.0;
        $freeDelivery = false;
        $freeDeliverySource = null;
        $appliedPromotions = [];
        $remainingSubtotal = round(max($subtotal, 0.0), 2);
        $promotionDiscount = 0.0;
        $primaryPromotion = null;
        $codeMatchedPromotion = false;

        // 1. Resolve explicit code if provided (promotion code OR legacy coupon)
        if ($normalizedCode !== null) {
            /** @var ?Promotion $codePromo */
            $codePromo = $promotions->first(
                static fn (Promotion $p): bool => filled($p->code) && strtoupper((string) $p->code) === $normalizedCode
            );

            if ($codePromo !== null) {
                $codeMatchedPromotion = true;
                $eligibility = $this->checkPromotionEligibility($codePromo, $restaurant, $customer, $loyaltyAccount, $getPriorOrderCount, $channel, $fulfilment, $subtotal, $nowTz, requireCodeMatch: $normalizedCode);
                if (! $eligibility['eligible']) {
                    throw ValidationException::withMessages(['coupon_code' => [$eligibility['reason']]]);
                }

                $calc = $this->calculatePromotionSavings($codePromo, $lines, $remainingSubtotal, $baseDeliveryFee);
                $appliedAmt = min($calc['itemDiscount'], $remainingSubtotal);
                $remainingSubtotal = round(max($remainingSubtotal - $appliedAmt, 0.0), 2);
                $promotionDiscount = round($promotionDiscount + $appliedAmt, 2);
                $primaryPromotion = $codePromo;

                if ($calc['freeDelivery']) {
                    $freeDelivery = true;
                    $freeDeliverySource = $codePromo->name;
                }

                $appliedPromotions[] = [
                    'promotionId' => $codePromo->id,
                    'code' => $codePromo->code,
                    'name' => $codePromo->name,
                    'nameKm' => $codePromo->name_km,
                    'type' => $codePromo->type instanceof PromotionType ? $codePromo->type->value : (string) $codePromo->type,
                    'discountAmount' => round($appliedAmt, 2),
                    'freeDelivery' => $calc['freeDelivery'],
                    'isHappyHour' => (bool) $codePromo->is_happy_hour,
                    'isStackable' => (bool) $codePromo->is_stackable,
                ];
            } else {
                if (! $restaurant->accepts_vouchers) {
                    throw ValidationException::withMessages([
                        'coupon_code' => ['This restaurant does not accept vouchers.'],
                    ]);
                }

                $couponResult = $this->legacyCoupons->validateAndCalculate(
                    rawCode: $normalizedCode,
                    subtotal: $remainingSubtotal,
                    customer: $customer,
                    channel: $channel,
                    fulfilment: $fulfilment,
                    lockForUpdate: $lockCoupon,
                );
                $coupon = $couponResult['coupon'];
                $couponDiscount = min((float) $couponResult['discount'], $remainingSubtotal);
                $remainingSubtotal = round(max($remainingSubtotal - $couponDiscount, 0.0), 2);
                if ($couponResult['freeDelivery']) {
                    $freeDelivery = true;
                    $freeDeliverySource = 'Coupon '.$coupon->code;
                }
            }
        }

        // 2. Evaluate automatic promotions (no code required) with deterministic priority + stacking
        $nonStackableApplied = $codeMatchedPromotion && ! ($primaryPromotion?->is_stackable ?? false);
        if ($coupon !== null && ! ($restaurant->promotions_allow_stacking ?? true)) {
            $nonStackableApplied = true;
        }

        $autoCandidates = $promotions->filter(static fn (Promotion $p): bool => ! filled($p->code));
        foreach ($autoCandidates as $promo) {
            $eligibility = $this->checkPromotionEligibility($promo, $restaurant, $customer, $loyaltyAccount, $getPriorOrderCount, $channel, $fulfilment, $subtotal, $nowTz);
            if (! $eligibility['eligible']) {
                continue;
            }

            if (! $promo->is_stackable || ! ($restaurant->promotions_allow_stacking ?? true)) {
                if ($nonStackableApplied) {
                    continue;
                }
            }

            $calc = $this->calculatePromotionSavings($promo, $lines, $remainingSubtotal, $baseDeliveryFee);
            $itemDiscount = min($calc['itemDiscount'], $remainingSubtotal);

            if ($itemDiscount <= 0 && ! $calc['freeDelivery']) {
                continue;
            }

            $remainingSubtotal = round(max($remainingSubtotal - $itemDiscount, 0.0), 2);
            $promotionDiscount = round($promotionDiscount + $itemDiscount, 2);
            $primaryPromotion ??= $promo;

            if ($calc['freeDelivery'] && ! $freeDelivery) {
                $freeDelivery = true;
                $freeDeliverySource = $promo->name;
            }

            if (! $promo->is_stackable) {
                $nonStackableApplied = true;
            }

            $appliedPromotions[] = [
                'promotionId' => $promo->id,
                'code' => null,
                'name' => $promo->name,
                'nameKm' => $promo->name_km,
                'type' => $promo->type instanceof PromotionType ? $promo->type->value : (string) $promo->type,
                'discountAmount' => round($itemDiscount, 2),
                'freeDelivery' => $calc['freeDelivery'],
                'isHappyHour' => (bool) $promo->is_happy_hour,
                'isStackable' => (bool) $promo->is_stackable,
            ];
        }

        // 3. Evaluate Loyalty Tier automatic benefits
        $tierDiscount = 0.0;
        $tier = $loyaltyAccount?->tier;
        if (($restaurant->loyalty_enabled ?? true) && $tier !== null && $tier->is_active) {
            if ((float) $tier->discount_percent > 0 && $remainingSubtotal > 0) {
                $tierDiscount = round($remainingSubtotal * ((float) $tier->discount_percent / 100.0), 2);
                $tierDiscount = min($tierDiscount, $remainingSubtotal);
                $remainingSubtotal = round(max($remainingSubtotal - $tierDiscount, 0.0), 2);
            }
            if ($tier->free_delivery && $fulfilment === FulfilmentType::Delivery && ! $freeDelivery) {
                $freeDelivery = true;
                $freeDeliverySource = $tier->name.' Tier Free Delivery';
            }
        }

        // 4. Evaluate Reserved Loyalty Reward Redemption if requested
        $loyaltyRedemption = null;
        $loyaltyDiscount = 0.0;
        if ($loyaltyRedemptionId !== null) {
            if ($customer === null) {
                throw ValidationException::withMessages(['loyalty_redemption_id' => ['Sign in to apply a loyalty reward redemption.']]);
            }

            /** @var ?LoyaltyRedemption $redemption */
            $redemption = LoyaltyRedemption::query()
                ->with(['reward.freeFood'])
                ->whereKey($loyaltyRedemptionId)
                ->first();

            if ($redemption === null
                || (int) $redemption->user_id !== (int) $customer->id
                || (int) $redemption->restaurant_id !== (int) $restaurant->id
                || $redemption->status !== LoyaltyRedemptionStatus::Reserved) {
                throw ValidationException::withMessages(['loyalty_redemption_id' => ['Selected loyalty reward redemption is invalid or already used.']]);
            }

            if ($redemption->expires_at !== null && $nowTz->gt($redemption->expires_at)) {
                throw ValidationException::withMessages(['loyalty_redemption_id' => ['Selected loyalty reward redemption has expired.']]);
            }

            $reward = $redemption->reward;
            if ($reward !== null && $subtotal < (float) $reward->minimum_order_amount) {
                throw ValidationException::withMessages([
                    'loyalty_redemption_id' => ['Reward requires a minimum order of $'.number_format((float) $reward->minimum_order_amount, 2).'.'],
                ]);
            }

            if ($reward !== null) {
                $rewardType = $reward->reward_type instanceof LoyaltyRewardType
                    ? $reward->reward_type
                    : LoyaltyRewardType::from((string) $reward->reward_type);

                if ($rewardType === LoyaltyRewardType::FreeDelivery) {
                    $freeDelivery = true;
                    $freeDeliverySource = $reward->title;
                } elseif ($rewardType === LoyaltyRewardType::FixedDiscount) {
                    $loyaltyDiscount = min((float) $reward->discount_value, $remainingSubtotal);
                } elseif ($rewardType === LoyaltyRewardType::PercentageDiscount) {
                    $raw = round($remainingSubtotal * ((float) $reward->discount_value / 100.0), 2);
                    if ($reward->max_discount_usd !== null) {
                        $raw = min($raw, (float) $reward->max_discount_usd);
                    }
                    $loyaltyDiscount = min($raw, $remainingSubtotal);
                } elseif ($rewardType === LoyaltyRewardType::FreeItem) {
                    $matching = collect($lines)->first(static fn (array $l): bool => (int) $l['food']->id === (int) $reward->free_food_id);
                    if ($matching === null) {
                        throw ValidationException::withMessages([
                            'loyalty_redemption_id' => ['Add the eligible free item to your cart to apply this reward.'],
                        ]);
                    }
                    $loyaltyDiscount = min((float) $matching['unitPrice'], $remainingSubtotal);
                }
            }

            $loyaltyDiscount = round($loyaltyDiscount, 2);
            $remainingSubtotal = round(max($remainingSubtotal - $loyaltyDiscount, 0.0), 2);
            $loyaltyRedemption = $redemption;
        }

        $totalDiscount = round(min($couponDiscount + $promotionDiscount + $tierDiscount + $loyaltyDiscount, $subtotal), 2);

        return [
            'coupon' => $coupon,
            'couponDiscount' => round($couponDiscount, 2),
            'promotion' => $primaryPromotion,
            'promotionDiscount' => round($promotionDiscount, 2),
            'appliedPromotions' => $appliedPromotions,
            'tier' => $tier,
            'tierDiscount' => round($tierDiscount, 2),
            'loyaltyRedemption' => $loyaltyRedemption,
            'loyaltyDiscount' => round($loyaltyDiscount, 2),
            'freeDelivery' => $freeDelivery,
            'freeDeliverySource' => $freeDeliverySource,
            'totalDiscount' => $totalDiscount,
            'breakdown' => [
                'couponCode' => $coupon?->code,
                'couponDiscount' => round($couponDiscount, 2),
                'promotions' => $appliedPromotions,
                'promotionDiscount' => round($promotionDiscount, 2),
                'tierCode' => $tier?->code,
                'tierName' => $tier?->name,
                'tierDiscount' => round($tierDiscount, 2),
                'loyaltyRedemptionCode' => $loyaltyRedemption?->redemption_code,
                'loyaltyDiscount' => round($loyaltyDiscount, 2),
                'freeDelivery' => $freeDelivery,
                'freeDeliverySource' => $freeDeliverySource,
                'totalDiscount' => $totalDiscount,
            ],
        ];
    }

    /**
     * Record promotion usages & finalize loyalty redemption atomically inside OrderService::placeOrder().
     *
     * @param  list<array<string, mixed>>  $appliedPromotions
     */
    public function commitOrderPromotionsAndRedemption(
        Order $order,
        array $appliedPromotions,
        ?LoyaltyRedemption $loyaltyRedemption,
        float $loyaltyDiscount,
        float $freeDeliverySavedUsd,
    ): void {
        foreach ($appliedPromotions as $applied) {
            $promoId = (int) ($applied['promotionId'] ?? 0);
            if ($promoId <= 0) {
                continue;
            }

            PromotionUsage::query()->firstOrCreate(
                ['promotion_id' => $promoId, 'order_id' => $order->id],
                [
                    'restaurant_id' => $order->restaurant_id,
                    'user_id' => $order->user_id,
                    'discount_amount_usd' => round((float) ($applied['discountAmount'] ?? 0), 2),
                    'free_delivery_saved_usd' => ! empty($applied['freeDelivery']) ? round($freeDeliverySavedUsd, 2) : 0.0,
                    'status' => 'APPLIED',
                    'used_at' => now(),
                ]
            );

            Promotion::query()->whereKey($promoId)->increment('usage_count');
        }

        if ($loyaltyRedemption !== null) {
            /** @var LoyaltyRedemption $locked */
            $locked = LoyaltyRedemption::query()->whereKey($loyaltyRedemption->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === LoyaltyRedemptionStatus::Reserved) {
                $locked->update([
                    'order_id' => $order->id,
                    'discount_amount_usd' => round($loyaltyDiscount, 2),
                    'status' => LoyaltyRedemptionStatus::Applied->value,
                    'applied_at' => now(),
                ]);
            }
        }
    }

    public function reverseOrderPromotionUsages(Order $order): void
    {
        $usages = PromotionUsage::query()
            ->where('order_id', $order->id)
            ->where('status', 'APPLIED')
            ->lockForUpdate()
            ->get();

        foreach ($usages as $usage) {
            $usage->update([
                'status' => 'REVERSED',
                'reversed_at' => now(),
            ]);

            Promotion::query()
                ->whereKey($usage->promotion_id)
                ->where('usage_count', '>', 0)
                ->decrement('usage_count');
        }
    }

    public function isActiveAtTime(Promotion $promo, CarbonInterface $nowTz): bool
    {
        if (! $promo->is_active) {
            return false;
        }
        if ($promo->starts_at !== null && $nowTz->lt($promo->starts_at)) {
            return false;
        }
        if ($promo->ends_at !== null && $nowTz->gt($promo->ends_at)) {
            return false;
        }

        $weekdays = (array) ($promo->active_weekdays ?? []);
        if ($weekdays !== []) {
            $isoDay = (int) $nowTz->dayOfWeekIso; // 1 = Mon .. 7 = Sun
            $normalized = array_map(static fn ($d): int => ((int) $d === 0) ? 7 : (int) $d, $weekdays);
            if (! in_array($isoDay, $normalized, true)) {
                return false;
            }
        }

        if (filled($promo->happy_hour_start_time) && filled($promo->happy_hour_end_time)) {
            $hhmm = $nowTz->format('H:i');
            $start = (string) $promo->happy_hour_start_time;
            $end = (string) $promo->happy_hour_end_time;
            if ($start <= $end) {
                if ($hhmm < $start || $hhmm > $end) {
                    return false;
                }
            } elseif ($hhmm < $start && $hhmm > $end) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{eligible: bool, reason: ?string}
     */
    private function checkPromotionEligibility(
        Promotion $promo,
        Restaurant $restaurant,
        ?User $customer,
        ?CustomerLoyaltyAccount $loyaltyAccount,
        callable $getPriorOrderCount,
        OrderChannel $channel,
        FulfilmentType $fulfilment,
        float $subtotal,
        CarbonInterface $nowTz,
        ?string $requireCodeMatch = null,
    ): array {
        if (! $this->isActiveAtTime($promo, $nowTz)) {
            return ['eligible' => false, 'reason' => 'This promotion is not active right now.'];
        }

        $channels = (array) ($promo->applicable_channels ?? []);
        if ($channels !== [] && ! in_array($channel->value, array_map('strval', $channels), true)) {
            return ['eligible' => false, 'reason' => 'Promotion is not valid on this order channel.'];
        }

        $fulfilments = (array) ($promo->applicable_fulfilments ?? []);
        if ($fulfilments !== [] && ! in_array($fulfilment->value, array_map('strval', $fulfilments), true)) {
            return ['eligible' => false, 'reason' => 'Promotion is not valid for this fulfilment method.'];
        }

        if ($subtotal < (float) $promo->minimum_order_amount) {
            return [
                'eligible' => false,
                'reason' => 'Minimum order of $'.number_format((float) $promo->minimum_order_amount, 2).' required for this promotion.',
            ];
        }

        if ($promo->usage_limit !== null && (int) $promo->usage_count >= (int) $promo->usage_limit) {
            return ['eligible' => false, 'reason' => 'Promotion usage limit has been reached.'];
        }

        if ($promo->usage_limit_per_customer !== null && $customer !== null) {
            $used = PromotionUsage::query()
                ->where('promotion_id', $promo->id)
                ->where('user_id', $customer->id)
                ->where('status', 'APPLIED')
                ->count();
            if ($used >= (int) $promo->usage_limit_per_customer) {
                return ['eligible' => false, 'reason' => 'You have already reached the usage limit for this promotion.'];
            }
        }

        if ($promo->requires_loyalty_member || $promo->min_loyalty_tier_id !== null) {
            if ($customer === null || ! ($restaurant->loyalty_enabled ?? true)) {
                return ['eligible' => false, 'reason' => 'This promotion requires an active loyalty membership.'];
            }
            if ($promo->min_loyalty_tier_id !== null) {
                $minTier = LoyaltyTier::query()->find($promo->min_loyalty_tier_id);
                $custPriority = (int) ($loyaltyAccount?->tier?->priority ?? 0);
                if ($minTier !== null && $custPriority < (int) $minTier->priority) {
                    return ['eligible' => false, 'reason' => "Requires {$minTier->name} loyalty tier or higher."];
                }
            }
        }

        if ($promo->new_customer_only) {
            if ($customer === null || $getPriorOrderCount() > 0) {
                return ['eligible' => false, 'reason' => 'This promotion is valid only for first-time customers.'];
            }
        }

        return ['eligible' => true, 'reason' => null];
    }

    /**
     * @param  list<array{food: Food, unitPrice: float, quantity: int, lineTotal: float}>  $lines
     * @return array{itemDiscount: float, freeDelivery: bool}
     */
    private function calculatePromotionSavings(Promotion $promo, array $lines, float $remainingSubtotal, float $baseDeliveryFee): array
    {
        $type = $promo->type instanceof PromotionType ? $promo->type : PromotionType::from((string) $promo->type);
        $scope = $promo->target_scope instanceof PromotionTargetScope ? $promo->target_scope : PromotionTargetScope::from((string) $promo->target_scope);
        $unit = $promo->discount_unit instanceof PromotionDiscountUnit ? $promo->discount_unit : PromotionDiscountUnit::from((string) $promo->discount_unit);

        if ($type === PromotionType::FreeDelivery || $scope === PromotionTargetScope::DeliveryFee || $unit === PromotionDiscountUnit::FreeDelivery) {
            return ['itemDiscount' => 0.0, 'freeDelivery' => true];
        }

        $targetFoodIds = array_map('intval', (array) ($promo->applicable_food_ids ?? []));
        $targetCatIds = array_map('intval', (array) ($promo->applicable_category_ids ?? []));

        $lineMatchesTarget = static function (array $line) use ($scope, $targetFoodIds, $targetCatIds): bool {
            /** @var Food $food */
            $food = $line['food'];
            if ($scope === PromotionTargetScope::Products || $targetFoodIds !== []) {
                if ($targetFoodIds !== [] && ! in_array((int) $food->id, $targetFoodIds, true)) {
                    return false;
                }
            }
            if ($scope === PromotionTargetScope::Categories || $targetCatIds !== []) {
                if ($targetCatIds !== [] && ! in_array((int) $food->menu_category_id, $targetCatIds, true)) {
                    return false;
                }
            }

            return true;
        };

        // Handle BOGO / Buy X Get Y cleanly on order items already in cart (zero duplicate BOM/stock deduction!)
        if (in_array($type, [PromotionType::Bogo, PromotionType::BuyXGetY], true) || $unit === PromotionDiscountUnit::FreeItem) {
            $buyQty = max((int) ($promo->buy_quantity ?? 1), 1);
            $getQty = max((int) ($promo->get_quantity ?? 1), 1);
            $getPct = min(max((float) ($promo->get_discount_percent ?? 100.0), 0.0), 100.0) / 100.0;
            $rewardIds = array_map('intval', (array) ($promo->reward_food_ids ?? []));

            $buyUnitPrices = [];
            $rewardUnitPrices = [];

            foreach ($lines as $line) {
                $qty = max((int) $line['quantity'], 0);
                $uPrice = max((float) $line['unitPrice'], 0.0);
                if ($lineMatchesTarget($line)) {
                    for ($i = 0; $i < $qty; $i++) {
                        $buyUnitPrices[] = $uPrice;
                    }
                }
                if ($rewardIds !== [] && in_array((int) $line['food']->id, $rewardIds, true)) {
                    for ($i = 0; $i < $qty; $i++) {
                        $rewardUnitPrices[] = $uPrice;
                    }
                }
            }

            $discount = 0.0;
            if ($rewardIds !== []) {
                $earnedFreeUnits = (int) floor(count($buyUnitPrices) / $buyQty) * $getQty;
                if ($earnedFreeUnits > 0 && $rewardUnitPrices !== []) {
                    sort($rewardUnitPrices);
                    foreach (array_slice($rewardUnitPrices, 0, $earnedFreeUnits) as $p) {
                        $discount += $p * $getPct;
                    }
                }
            } else {
                $groupSize = $buyQty + $getQty;
                $groups = (int) floor(count($buyUnitPrices) / $groupSize);
                if ($groups > 0) {
                    sort($buyUnitPrices);
                    foreach (array_slice($buyUnitPrices, 0, $groups * $getQty) as $p) {
                        $discount += $p * $getPct;
                    }
                }
            }

            $discount = round(min($discount, $remainingSubtotal), 2);
            if ($promo->max_discount_usd !== null) {
                $discount = min($discount, (float) $promo->max_discount_usd);
            }

            return ['itemDiscount' => $discount, 'freeDelivery' => false];
        }

        // Compute targeted subtotal (when product/category targeted, limit discount pool to matching items)
        $targetedSubtotal = 0.0;
        if ($targetFoodIds !== [] || $targetCatIds !== [] || in_array($scope, [PromotionTargetScope::Products, PromotionTargetScope::Categories], true)) {
            foreach ($lines as $line) {
                if ($lineMatchesTarget($line)) {
                    $targetedSubtotal += (float) $line['lineTotal'];
                }
            }
            $targetedSubtotal = round(min($targetedSubtotal, $remainingSubtotal), 2);
        } else {
            $targetedSubtotal = $remainingSubtotal;
        }

        if ($targetedSubtotal <= 0) {
            return ['itemDiscount' => 0.0, 'freeDelivery' => false];
        }

        if ($unit === PromotionDiscountUnit::FixedUsd || $type === PromotionType::FixedAmount) {
            $discount = round(min((float) $promo->discount_value, $targetedSubtotal), 2);
        } else {
            $pct = min(max((float) $promo->discount_value, 0.0), 100.0);
            $discount = round($targetedSubtotal * ($pct / 100.0), 2);
            if ($promo->max_discount_usd !== null) {
                $discount = min($discount, (float) $promo->max_discount_usd);
            }
        }

        return [
            'itemDiscount' => round(min($discount, $remainingSubtotal), 2),
            'freeDelivery' => false,
        ];
    }

    /**
     * @return list<int>|null
     */
    private function normalizeIntArray(mixed $vals): ?array
    {
        if (! is_array($vals) || $vals === []) {
            return null;
        }

        return array_values(array_unique(array_map('intval', $vals)));
    }

    /**
     * @return list<string>|null
     */
    private function normalizeStringArray(mixed $vals): ?array
    {
        if (! is_array($vals) || $vals === []) {
            return null;
        }

        return array_values(array_unique(array_filter(array_map(static fn ($v): string => trim((string) $v), $vals))));
    }

    /**
     * @return list<int>|null
     */
    private function normalizeWeekdays(mixed $vals): ?array
    {
        if (! is_array($vals) || $vals === []) {
            return null;
        }

        return array_values(array_unique(array_map(static fn ($d): int => ((int) $d === 0) ? 7 : max(min((int) $d, 7), 1), $vals)));
    }
}
