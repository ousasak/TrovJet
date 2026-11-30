<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Enums\Catalog\CouponDiscountType;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Http\Controllers\Controller;
use App\Services\Catalog\CouponValidationService;
use App\Services\Catalog\CurrentShopService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CouponController extends Controller
{
    public function validateCode(
        Request $request,
        CouponValidationService $couponValidator,
        CurrentShopService $currentShop,
    ): JsonResponse {
        $code = (string) $request->input('code', '');
        $subtotal = max((float) $request->input('subtotal', 0), 0.0);
        $channel = OrderChannel::tryFrom((string) $request->input('channel', '')) ?? OrderChannel::Storefront;
        $fulfilment = FulfilmentType::tryFrom((string) $request->input('fulfilment', '')) ?? FulfilmentType::Delivery;

        if ($request->filled('restaurant_slug')) {
            $restaurant = $currentShop->resolve($request->string('restaurant_slug')->toString(), requireApproved: true);
            if ($restaurant === null) {
                throw ValidationException::withMessages([
                    'restaurant_slug' => ['Restaurant not found or unavailable.'],
                ]);
            }
            if (! $restaurant->accepts_vouchers) {
                throw ValidationException::withMessages([
                    'coupon_code' => ['This restaurant does not accept vouchers.'],
                ]);
            }
        }

        $result = $couponValidator->validateAndCalculate(
            rawCode: $code,
            subtotal: $subtotal,
            customer: $request->user('sanctum'),
            channel: $channel,
            fulfilment: $fulfilment,
            lockForUpdate: false,
        );

        $coupon = $result['coupon'];

        return ApiResponse::success(
            data: [
                'code' => $coupon->code,
                'description' => $coupon->description,
                'discountType' => $coupon->discount_type instanceof CouponDiscountType
                    ? $coupon->discount_type->value
                    : (string) $coupon->discount_type,
                'value' => (float) $coupon->value,
                'minimumOrder' => (float) $coupon->minimum_order,
                'maximumDiscount' => $coupon->maximum_discount !== null ? (float) $coupon->maximum_discount : null,
                'estimatedDiscount' => $result['discount'],
                'freeDelivery' => $result['freeDelivery'],
            ],
            message: 'Coupon is valid',
        );
    }
}
