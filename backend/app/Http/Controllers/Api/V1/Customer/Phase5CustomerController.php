<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Resources\Delivery\DeliveryResource;
use App\Http\Resources\Loyalty\LoyaltyRewardResource;
use App\Models\Auth\User;
use App\Models\Customer\CustomerAddress;
use App\Models\Loyalty\LoyaltyRedemption;
use App\Models\Loyalty\LoyaltyReward;
use App\Models\Order\Order;
use App\Services\Catalog\CurrentShopService;
use App\Services\Delivery\DeliveryZoneService;
use App\Services\Loyalty\LoyaltyService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class Phase5CustomerController extends Controller
{
    public function orderDelivery(Request $request, Order $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ((int) $order->user_id !== (int) $user->id && ! $user->isAdmin()) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $delivery = $order->delivery()
            ->with([
                'restaurant:id,slug,name,phone,address',
                'zone:id,name,name_km,estimated_minutes',
                'driver:id,name,phone',
                'driverProfile:id,user_id,vehicle_type,vehicle_plate,current_latitude,current_longitude,last_location_at',
                'statusHistories',
                'locations' => fn ($q) => $q->limit(10),
                'proofs',
                'codCollection',
            ])
            ->first();

        return ApiResponse::success(
            data: $delivery !== null ? (new DeliveryResource($delivery))->resolve($request) : null,
            message: $delivery !== null ? 'Delivery tracking loaded' : 'Delivery tracking not yet created',
        );
    }

    public function loyaltySummary(
        Request $request,
        CurrentShopService $currentShop,
        LoyaltyService $loyalty,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $currentShop->resolve($request->query('restaurant_slug'), requireApproved: true);
        $summary = $loyalty->customerSummary($restaurant, $user);

        return ApiResponse::success(
            data: [
                'restaurant' => $summary['restaurant'],
                'program' => $summary['program'],
                'account' => $summary['account'],
                'tiers' => $summary['tiers'],
                'nextTier' => $summary['nextTier'],
                'amountToNextTier' => $summary['amountToNextTier'],
                'rewards' => LoyaltyRewardResource::collection($summary['rewards'])->resolve($request),
                'redemptions' => $summary['redemptions']->map(static fn (LoyaltyRedemption $r): array => [
                    'id' => $r->id,
                    'redemptionCode' => $r->redemption_code,
                    'pointsSpent' => (int) $r->points_spent,
                    'discountAmountUsd' => (float) $r->discount_amount_usd,
                    'status' => $r->status?->value ?? (string) $r->status,
                    'reservedAt' => $r->reserved_at?->toIso8601String(),
                    'appliedAt' => $r->applied_at?->toIso8601String(),
                    'expiresAt' => $r->expires_at?->toIso8601String(),
                    'reward' => $r->reward ? [
                        'id' => $r->reward->id,
                        'code' => $r->reward->code,
                        'title' => $r->reward->title,
                        'titleKm' => $r->reward->title_km,
                        'rewardType' => $r->reward->reward_type?->value ?? (string) $r->reward->reward_type,
                        'minimumOrderAmount' => (float) $r->reward->minimum_order_amount,
                        'freeFoodSlug' => $r->reward->freeFood?->slug,
                    ] : null,
                ])->values()->all(),
                'transactions' => $summary['transactions']->map(static fn ($t): array => [
                    'id' => $t->id,
                    'type' => $t->type?->value ?? (string) $t->type,
                    'points' => (int) $t->points,
                    'balanceAfter' => (int) $t->balance_after,
                    'description' => $t->description,
                    'orderNumber' => $t->order?->order_number,
                    'expiresAt' => $t->expires_at?->toIso8601String(),
                    'occurredAt' => $t->occurred_at?->toIso8601String(),
                ])->values()->all(),
            ],
            message: 'Customer loyalty profile loaded',
        );
    }

    public function redeemReward(Request $request, LoyaltyReward $loyaltyReward, LoyaltyService $loyalty): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $redemption = $loyalty->redeemReward($user, $loyaltyReward);

        return ApiResponse::success(
            data: [
                'id' => $redemption->id,
                'redemptionCode' => $redemption->redemption_code,
                'pointsSpent' => (int) $redemption->points_spent,
                'discountAmountUsd' => (float) $redemption->discount_amount_usd,
                'status' => $redemption->status?->value ?? (string) $redemption->status,
                'expiresAt' => $redemption->expires_at?->toIso8601String(),
                'pointsBalanceAfter' => (int) ($redemption->account?->points_balance ?? 0),
                'reward' => (new LoyaltyRewardResource($redemption->reward))->resolve($request),
            ],
            message: 'Reward redeemed successfully',
            status: 201,
        );
    }

    public function cancelRedemption(Request $request, LoyaltyRedemption $loyaltyRedemption, LoyaltyService $loyalty): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $loyalty->cancelRedemption($user, $loyaltyRedemption);

        return ApiResponse::success(
            data: [
                'id' => $updated->id,
                'status' => $updated->status?->value ?? (string) $updated->status,
            ],
            message: 'Reward redemption cancelled and points restored',
        );
    }

    public function checkDeliveryZone(
        Request $request,
        CurrentShopService $currentShop,
        DeliveryZoneService $zones,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'subtotal' => ['nullable', 'numeric', 'min:0'],
            'address_id' => ['nullable', 'integer', 'min:1'],
            'address' => ['nullable', 'array'],
        ]);

        $restaurant = $currentShop->resolve($validated['restaurant_slug'] ?? null, requireApproved: true);
        $address = is_array($validated['address'] ?? null) ? $validated['address'] : null;

        if ($address === null && filled($validated['address_id'] ?? null)) {
            $saved = CustomerAddress::query()->where('user_id', $user->id)->find((int) $validated['address_id']);
            if ($saved === null) {
                return ApiResponse::error(message: 'Selected address does not belong to your account.', status: 422);
            }
            $address = [
                'province' => $saved->province,
                'city' => $saved->city,
                'district' => $saved->district,
                'commune' => $saved->commune,
                'latitude' => $saved->latitude,
                'longitude' => $saved->longitude,
            ];
        }

        $eval = $zones->evaluateAddressForRestaurant($restaurant, $address ?? [], (float) ($validated['subtotal'] ?? 0));

        return ApiResponse::success(
            data: [
                'eligible' => $eval['eligible'],
                'reason' => $eval['reason'],
                'message' => $eval['message'],
                'deliveryFee' => $eval['deliveryFee'],
                'minimumOrder' => $eval['minimumOrder'],
                'belowMinimumOrder' => $eval['belowMinimumOrder'],
                'estimatedMinutes' => $eval['estimatedMinutes'],
                'distanceKm' => $eval['distanceKm'],
                'zone' => $eval['zone'] !== null ? [
                    'id' => $eval['zone']->id,
                    'name' => $eval['zone']->name,
                    'nameKm' => $eval['zone']->name_km,
                    'freeDeliveryThreshold' => $eval['zone']->free_delivery_threshold,
                ] : null,
            ],
            message: 'Delivery zone checked',
        );
    }
}
