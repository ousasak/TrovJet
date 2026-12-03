<?php

namespace App\Enums\Loyalty;

enum LoyaltyRewardType: string
{
    case FixedDiscount = 'FIXED_DISCOUNT';
    case PercentageDiscount = 'PERCENTAGE_DISCOUNT';
    case FreeItem = 'FREE_ITEM';
    case FreeDelivery = 'FREE_DELIVERY';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
