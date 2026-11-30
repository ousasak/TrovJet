<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Enums\Catalog\CouponDiscountType;
use App\Enums\Order\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Catalog\Coupon;
use App\Models\Order\Order;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    public function validateCode(Request $request): JsonResponse
    {
        $code = strtoupper(trim((string) $request->input('code', '')));
        $subtotal = max((float) $request->input('subtotal', 0), 0.0);

        if ($code === '') {
            return ApiResponse::error(
                message: 'Please enter a promo code.',
                status: 422,
                errors: ['code' => ['Please enter a promo code.']],
            );
        }

        $coupon = Coupon::query()->where('code', $code)->first();

        if ($coupon === null || ! $coupon->active) {
            return ApiResponse::error(
                message: 'Coupon code is invalid or inactive.',
                status: 422,
                errors: ['code' => ['Coupon code is invalid or inactive.']],
            );
        }

        $now = now();
        if ($coupon->starts_at !== null && $coupon->starts_at->isAfter($now)) {
            return ApiResponse::error(
                message: 'Coupon is not active yet.',
                status: 422,
                errors: ['code' => ['Coupon is not active yet.']],
            );
        }

        if ($coupon->ends_at !== null && $coupon->ends_at->isBefore($now)) {
            return ApiResponse::error(
                message: 'Coupon has expired.',
                status: 422,
                errors: ['code' => ['Coupon has expired.']],
            );
        }

        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            return ApiResponse::error(
                message: 'Coupon usage limit has been reached.',
                status: 422,
                errors: ['code' => ['Coupon usage limit has been reached.']],
            );
        }

        $user = $request->user('sanctum');
        if ($coupon->usage_limit_per_user !== null && $user !== null) {
            $customerUses = Order::query()
                ->where('user_id', $user->id)
                ->where('coupon_id', $coupon->id)
                ->where('status', '!=', OrderStatus::Cancelled->value)
                ->count();

            if ($customerUses >= $coupon->usage_limit_per_user) {
                return ApiResponse::error(
                    message: 'You have already reached the usage limit for this coupon.',
                    status: 422,
                    errors: ['code' => ['You have already reached the usage limit for this coupon.']],
                );
            }
        }

        if ($subtotal < (float) $coupon->minimum_order) {
            return ApiResponse::error(
                message: 'Order does not meet minimum spend for this coupon.',
                status: 422,
                errors: ['code' => ['Order does not meet minimum spend for this coupon.']],
            );
        }

        $estimatedDiscount = 0.0;
        if ($coupon->discount_type === CouponDiscountType::Percent) {
            $estimatedDiscount = round($subtotal * ((float) $coupon->value / 100), 2);
            if ($coupon->maximum_discount !== null) {
                $estimatedDiscount = min($estimatedDiscount, (float) $coupon->maximum_discount);
            }
        } elseif ($coupon->discount_type === CouponDiscountType::Fixed) {
            $estimatedDiscount = min((float) $coupon->value, $subtotal);
        }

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
                'estimatedDiscount' => round($estimatedDiscount, 2),
            ],
            message: 'Coupon is valid',
        );
    }
}
