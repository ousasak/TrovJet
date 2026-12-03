<?php

namespace App\Enums\Promotion;

enum PromotionType: string
{
    case Percentage = 'PERCENTAGE';
    case FixedAmount = 'FIXED_AMOUNT';
    case FreeDelivery = 'FREE_DELIVERY';
    case BuyXGetY = 'BUY_X_GET_Y';
    case Bogo = 'BOGO';
    case CategoryDiscount = 'CATEGORY_DISCOUNT';
    case ProductDiscount = 'PRODUCT_DISCOUNT';
    case HappyHour = 'HAPPY_HOUR';
    case MinimumSpend = 'MINIMUM_SPEND';
    case LoyaltyMember = 'LOYALTY_MEMBER';
    case NewCustomer = 'NEW_CUSTOMER';
    case CouponCode = 'COUPON_CODE';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
