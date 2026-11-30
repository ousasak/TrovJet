<?php

namespace App\Services\Catalog;

use App\Enums\Catalog\CouponDiscountType;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Order\Order;
use Illuminate\Validation\ValidationException;

class CouponValidationService
{
    /**
     * Validate a coupon code and calculate its authoritative discount.
     *
     * @return array{coupon: Coupon, discount: float, freeDelivery: bool}
     *
     * @throws ValidationException
     */
    public function validateAndCalculate(
        string $rawCode,
        float $subtotal,
        ?User $customer = null,
        OrderChannel $channel = OrderChannel::Storefront,
        FulfilmentType $fulfilment = FulfilmentType::Delivery,
        bool $lockForUpdate = false,
    ): array {
        $code = strtoupper(trim($rawCode));

        if ($code === '') {
            throw ValidationException::withMessages([
                'coupon_code' => ['Please enter a promo code.'],
            ]);
        }

        $query = Coupon::query()->where('code', $code);
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $coupon = $query->first();

        if ($coupon === null || ! $coupon->active) {
            throw ValidationException::withMessages([
                'coupon_code' => ['Coupon code is invalid or inactive.'],
            ]);
        }

        $now = now();
        if ($coupon->starts_at !== null && $coupon->starts_at->isAfter($now)) {
            throw ValidationException::withMessages([
                'coupon_code' => ['Coupon is not active yet.'],
            ]);
        }

        if ($coupon->ends_at !== null && $coupon->ends_at->isBefore($now)) {
            throw ValidationException::withMessages([
                'coupon_code' => ['Coupon has expired.'],
            ]);
        }

        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            throw ValidationException::withMessages([
                'coupon_code' => ['Coupon usage limit has been reached.'],
            ]);
        }

        if ($coupon->usage_limit_per_user !== null && $customer !== null && $channel !== OrderChannel::Pos) {
            $customerUses = Order::query()
                ->where('user_id', $customer->id)
                ->where('coupon_id', $coupon->id)
                ->where('status', '!=', OrderStatus::Cancelled->value)
                ->count();

            if ($customerUses >= $coupon->usage_limit_per_user) {
                throw ValidationException::withMessages([
                    'coupon_code' => ['You have already reached the usage limit for this coupon.'],
                ]);
            }
        }

        if ($subtotal < (float) $coupon->minimum_order) {
            throw ValidationException::withMessages([
                'coupon_code' => ['Order does not meet minimum spend for this coupon.'],
            ]);
        }

        $discount = 0.0;
        $freeDelivery = false;

        if ($coupon->discount_type === CouponDiscountType::FreeDelivery) {
            if ($fulfilment !== FulfilmentType::Delivery) {
                throw ValidationException::withMessages([
                    'coupon_code' => ['Free delivery coupons apply to delivery orders only.'],
                ]);
            }
            $freeDelivery = true;
        } elseif ($coupon->discount_type === CouponDiscountType::Percent) {
            $discount = round($subtotal * ((float) $coupon->value / 100), 2);
            if ($coupon->maximum_discount !== null) {
                $discount = min($discount, (float) $coupon->maximum_discount);
            }
        } elseif ($coupon->discount_type === CouponDiscountType::Fixed) {
            $discount = round(min((float) $coupon->value, $subtotal), 2);
        }

        return [
            'coupon' => $coupon,
            'discount' => round(min($discount, $subtotal), 2),
            'freeDelivery' => $freeDelivery,
        ];
    }
}
