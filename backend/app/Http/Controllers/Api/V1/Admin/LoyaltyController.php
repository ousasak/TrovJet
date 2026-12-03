<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\StaffPermission;
use App\Enums\Loyalty\LoyaltyCalculationBasis;
use App\Enums\Loyalty\LoyaltyRewardType;
use App\Enums\Loyalty\LoyaltyRoundingMode;
use App\Http\Controllers\Controller;
use App\Http\Resources\Loyalty\LoyaltyRewardResource;
use App\Models\Auth\User;
use App\Models\Loyalty\CustomerLoyaltyAccount;
use App\Models\Loyalty\LoyaltyReward;
use App\Models\Loyalty\LoyaltyTier;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Loyalty\LoyaltyService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LoyaltyController extends Controller
{
    public function program(
        Request $request,
        RestaurantScopeService $scope,
        StaffPermissionService $permissions,
        LoyaltyService $loyalty,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->query('restaurant_slug'));
        $permissions->authorize($actor, $restaurant, StaffPermission::LoyaltyView, StaffPermission::LoyaltyManage);

        $program = $loyalty->ensureProgramForRestaurant($restaurant);

        return ApiResponse::success(
            data: [
                'id' => $program->id,
                'restaurantId' => $program->restaurant_id,
                'restaurantSlug' => $restaurant->slug,
                'isActive' => (bool) $program->is_active,
                'name' => $program->name,
                'nameKm' => $program->name_km,
                'pointsPerUsd' => (float) $program->points_per_usd,
                'usdPerPoint' => (float) $program->usd_per_point,
                'minimumOrderToEarn' => (float) $program->minimum_order_to_earn,
                'minimumPointsToRedeem' => (int) $program->minimum_points_to_redeem,
                'maxRedemptionPercentOfOrder' => (float) $program->max_redemption_percent_of_order,
                'pointsExpiryDays' => $program->points_expiry_days,
                'roundingMode' => $program->rounding_mode?->value ?? (string) $program->rounding_mode,
                'calculationBasis' => $program->calculation_basis?->value ?? (string) $program->calculation_basis,
                'earnOnStorefront' => (bool) $program->earn_on_storefront,
                'earnOnPos' => (bool) $program->earn_on_pos,
                'earnOnDineIn' => (bool) $program->earn_on_dine_in,
                'allowPartialRedemption' => (bool) $program->allow_partial_redemption,
            ],
            message: 'Loyalty program settings loaded',
        );
    }

    public function updateProgram(Request $request, LoyaltyService $loyalty): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'name_km' => ['nullable', 'string', 'max:120'],
            'points_per_usd' => ['sometimes', 'numeric', 'min:0', 'max:10000'],
            'usd_per_point' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'minimum_order_to_earn' => ['sometimes', 'numeric', 'min:0'],
            'minimum_points_to_redeem' => ['sometimes', 'integer', 'min:0'],
            'max_redemption_percent_of_order' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'points_expiry_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'rounding_mode' => ['sometimes', 'string', Rule::enum(LoyaltyRoundingMode::class)],
            'calculation_basis' => ['sometimes', 'string', Rule::enum(LoyaltyCalculationBasis::class)],
            'earn_on_storefront' => ['sometimes', 'boolean'],
            'earn_on_pos' => ['sometimes', 'boolean'],
            'earn_on_dine_in' => ['sometimes', 'boolean'],
            'allow_partial_redemption' => ['sometimes', 'boolean'],
        ]);

        $program = $loyalty->updateProgram($actor, $validated);

        return ApiResponse::success(
            data: $program->toArray(),
            message: 'Loyalty program updated',
        );
    }

    public function tiers(Request $request, LoyaltyService $loyalty): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $tiers = $loyalty->listTiers($actor, $request->query('restaurant_slug'));

        return ApiResponse::success(
            data: $tiers->map(static fn (LoyaltyTier $t): array => [
                'id' => $t->id,
                'restaurantId' => $t->restaurant_id,
                'code' => $t->code,
                'name' => $t->name,
                'nameKm' => $t->name_km,
                'minLifetimeSpent' => (float) $t->min_lifetime_spent,
                'minLifetimePoints' => (int) $t->min_lifetime_points,
                'pointsMultiplier' => (float) $t->points_multiplier,
                'discountPercent' => (float) $t->discount_percent,
                'freeDelivery' => (bool) $t->free_delivery,
                'priority' => (int) $t->priority,
                'badgeColor' => $t->badge_color,
                'benefitsSummary' => $t->benefits_summary,
                'benefitsSummaryKm' => $t->benefits_summary_km,
                'isActive' => (bool) $t->is_active,
            ])->values()->all(),
            message: 'Loyalty tiers loaded',
        );
    }

    public function storeTier(Request $request, LoyaltyService $loyalty): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'code' => ['required', 'string', 'min:2', 'max:40'],
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'name_km' => ['nullable', 'string', 'max:80'],
            'min_lifetime_spent' => ['nullable', 'numeric', 'min:0'],
            'min_lifetime_points' => ['nullable', 'integer', 'min:0'],
            'points_multiplier' => ['nullable', 'numeric', 'min:1', 'max:20'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'free_delivery' => ['nullable', 'boolean'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:100'],
            'badge_color' => ['nullable', 'string', 'max:24'],
            'benefits_summary' => ['nullable', 'string', 'max:500'],
            'benefits_summary_km' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $tier = $loyalty->createTier($actor, $validated);

        return ApiResponse::success(data: $tier->toArray(), message: 'Loyalty tier created', status: 201);
    }

    public function updateTier(Request $request, LoyaltyTier $loyaltyTier, LoyaltyService $loyalty): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'name_km' => ['nullable', 'string', 'max:80'],
            'min_lifetime_spent' => ['sometimes', 'numeric', 'min:0'],
            'min_lifetime_points' => ['sometimes', 'integer', 'min:0'],
            'points_multiplier' => ['sometimes', 'numeric', 'min:1', 'max:20'],
            'discount_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'free_delivery' => ['sometimes', 'boolean'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'badge_color' => ['nullable', 'string', 'max:24'],
            'benefits_summary' => ['nullable', 'string', 'max:500'],
            'benefits_summary_km' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $tier = $loyalty->updateTier($actor, $loyaltyTier, $validated);

        return ApiResponse::success(data: $tier->toArray(), message: 'Loyalty tier updated');
    }

    public function rewards(
        Request $request,
        RestaurantScopeService $scope,
        StaffPermissionService $permissions,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $restaurant = $scope->resolveForActor($actor, $request->query('restaurant_slug'));
        $permissions->authorize($actor, $restaurant, StaffPermission::LoyaltyView, StaffPermission::LoyaltyManage);

        $rewards = LoyaltyReward::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['freeFood:id,slug,name,price,image_url', 'minTier:id,code,name,name_km,priority'])
            ->orderBy('points_cost')
            ->get();

        return ApiResponse::success(
            data: LoyaltyRewardResource::collection($rewards)->resolve($request),
            message: 'Loyalty rewards loaded',
        );
    }

    public function storeReward(Request $request, LoyaltyService $loyalty): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'code' => ['required', 'string', 'min:2', 'max:60'],
            'title' => ['required', 'string', 'min:2', 'max:140'],
            'title_km' => ['nullable', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:500'],
            'description_km' => ['nullable', 'string', 'max:500'],
            'reward_type' => ['required', 'string', Rule::enum(LoyaltyRewardType::class)],
            'points_cost' => ['required', 'integer', 'min:1'],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'max_discount_usd' => ['nullable', 'numeric', 'min:0'],
            'free_food_id' => ['nullable', 'integer', 'min:1'],
            'minimum_order_amount' => ['nullable', 'numeric', 'min:0'],
            'min_loyalty_tier_id' => ['nullable', 'integer', 'min:1'],
            'max_redemptions_total' => ['nullable', 'integer', 'min:1'],
            'max_redemptions_per_customer' => ['nullable', 'integer', 'min:1'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date'],
            'image_url' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $reward = $loyalty->createReward($actor, $validated);

        return ApiResponse::success(
            data: (new LoyaltyRewardResource($reward->load(['freeFood', 'minTier'])))->resolve($request),
            message: 'Loyalty reward created',
            status: 201,
        );
    }

    public function updateReward(Request $request, LoyaltyReward $loyaltyReward, LoyaltyService $loyalty): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'min:2', 'max:140'],
            'title_km' => ['nullable', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:500'],
            'description_km' => ['nullable', 'string', 'max:500'],
            'reward_type' => ['sometimes', 'string', Rule::enum(LoyaltyRewardType::class)],
            'points_cost' => ['sometimes', 'integer', 'min:1'],
            'discount_value' => ['sometimes', 'numeric', 'min:0'],
            'max_discount_usd' => ['nullable', 'numeric', 'min:0'],
            'free_food_id' => ['nullable', 'integer', 'min:1'],
            'minimum_order_amount' => ['sometimes', 'numeric', 'min:0'],
            'min_loyalty_tier_id' => ['nullable', 'integer', 'min:1'],
            'max_redemptions_total' => ['nullable', 'integer', 'min:1'],
            'max_redemptions_per_customer' => ['nullable', 'integer', 'min:1'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date'],
            'image_url' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $updated = $loyalty->updateReward($actor, $loyaltyReward, $validated);

        return ApiResponse::success(
            data: (new LoyaltyRewardResource($updated))->resolve($request),
            message: 'Loyalty reward updated',
        );
    }

    public function customers(
        Request $request,
        RestaurantScopeService $scope,
        StaffPermissionService $permissions,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        if (filled($request->query('restaurant_slug'))) {
            $restaurant = $scope->resolveForActor($actor, (string) $request->query('restaurant_slug'));
            $permissions->authorize($actor, $restaurant, StaffPermission::LoyaltyView);
            $restaurantIds = [$restaurant->id];
        } else {
            $permissions->authorizeAction($actor, StaffPermission::LoyaltyView);
            $restaurantIds = $scope->accessibleRestaurantIds($actor);
        }

        $query = CustomerLoyaltyAccount::query()
            ->when($restaurantIds !== null, fn ($q) => $q->whereIn('restaurant_id', $restaurantIds))
            ->when(filled($request->query('loyalty_tier_id')), fn ($q) => $q->where('loyalty_tier_id', (int) $request->query('loyalty_tier_id')))
            ->when(filled($request->query('q')), function ($q) use ($request): void {
                $pattern = '%'.addcslashes(trim((string) $request->query('q')), '%_\\').'%';
                $op = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
                $q->whereHas('user', fn ($uq) => $uq->where('name', $op, $pattern)->orWhere('email', $op, $pattern)->orWhere('phone', $op, $pattern));
            })
            ->with(['user:id,name,email,phone', 'tier:id,code,name,name_km,badge_color', 'restaurant:id,slug,name'])
            ->orderByDesc('lifetime_qualifying_spent')
            ->orderByDesc('points_balance');

        $paginator = $query->paginate(perPage: min(max((int) $request->query('per_page', 25), 1), 100));

        return ApiResponse::success(
            data: $paginator->getCollection()->map(static fn (CustomerLoyaltyAccount $acct): array => [
                'id' => $acct->id,
                'restaurantId' => $acct->restaurant_id,
                'restaurantName' => $acct->restaurant?->name,
                'userId' => $acct->user_id,
                'customerName' => $acct->user?->name,
                'customerEmail' => $acct->user?->email,
                'customerPhone' => $acct->user?->phone,
                'tier' => $acct->tier ? [
                    'id' => $acct->tier->id,
                    'code' => $acct->tier->code,
                    'name' => $acct->tier->name,
                    'nameKm' => $acct->tier->name_km,
                    'badgeColor' => $acct->tier->badge_color,
                ] : null,
                'pointsBalance' => (int) $acct->points_balance,
                'lifetimePointsEarned' => (int) $acct->lifetime_points_earned,
                'lifetimePointsRedeemed' => (int) $acct->lifetime_points_redeemed,
                'lifetimePointsExpired' => (int) $acct->lifetime_points_expired,
                'lifetimeQualifyingSpent' => (float) $acct->lifetime_qualifying_spent,
                'qualifyingOrdersCount' => (int) $acct->qualifying_orders_count,
                'lastActivityAt' => $acct->last_activity_at?->toIso8601String(),
            ])->values()->all(),
            message: 'Loyalty customers loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }

    public function showCustomer(
        Request $request,
        CustomerLoyaltyAccount $account,
        StaffPermissionService $permissions,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $account->loadMissing(['restaurant', 'user', 'tier']);
        $permissions->authorize($actor, $account->restaurant, StaffPermission::LoyaltyView);

        $transactions = LoyaltyTransaction::query()
            ->where('customer_loyalty_account_id', $account->id)
            ->with(['order:id,order_number', 'actor:id,name'])
            ->latest('occurred_at')
            ->limit(50)
            ->get();

        return ApiResponse::success(
            data: [
                'account' => $account,
                'transactions' => $transactions,
            ],
            message: 'Customer loyalty profile loaded',
        );
    }

    public function adjust(Request $request, CustomerLoyaltyAccount $account, LoyaltyService $loyalty): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'points_delta' => ['required', 'integer', 'not_in:0', 'between:-1000000,1000000'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $tx = $loyalty->adjustPoints($actor, $account, (int) $validated['points_delta'], (string) $validated['reason']);

        return ApiResponse::success(
            data: [
                'transaction' => $tx,
                'newBalance' => $tx->balance_after,
            ],
            message: 'Loyalty points adjusted',
        );
    }

    public function transactions(
        Request $request,
        RestaurantScopeService $scope,
        StaffPermissionService $permissions,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        if (filled($request->query('restaurant_slug'))) {
            $restaurant = $scope->resolveForActor($actor, (string) $request->query('restaurant_slug'));
            $permissions->authorize($actor, $restaurant, StaffPermission::LoyaltyView);
            $restaurantIds = [$restaurant->id];
        } else {
            $permissions->authorizeAction($actor, StaffPermission::LoyaltyView);
            $restaurantIds = $scope->accessibleRestaurantIds($actor);
        }

        $paginator = LoyaltyTransaction::query()
            ->when($restaurantIds !== null, fn ($q) => $q->whereIn('restaurant_id', $restaurantIds))
            ->when(filled($request->query('type')), fn ($q) => $q->where('type', (string) $request->query('type')))
            ->with(['user:id,name,email', 'order:id,order_number', 'actor:id,name'])
            ->latest('occurred_at')
            ->latest('id')
            ->paginate(perPage: min(max((int) $request->query('per_page', 30), 1), 100));

        return ApiResponse::success(
            data: $paginator->getCollection()->map(static fn (LoyaltyTransaction $tx): array => [
                'id' => $tx->id,
                'type' => $tx->type?->value ?? (string) $tx->type,
                'points' => (int) $tx->points,
                'balanceAfter' => (int) $tx->balance_after,
                'customerName' => $tx->user?->name,
                'customerEmail' => $tx->user?->email,
                'orderNumber' => $tx->order?->order_number,
                'actorName' => $tx->actor?->name,
                'description' => $tx->description,
                'expiresAt' => $tx->expires_at?->toIso8601String(),
                'occurredAt' => $tx->occurred_at?->toIso8601String(),
            ])->values()->all(),
            message: 'Loyalty transactions loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }
}
