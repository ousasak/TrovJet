<?php

namespace App\Enums\Promotion;

enum PromotionDiscountUnit: string
{
    case Percentage = 'PERCENTAGE';
    case FixedUsd = 'FIXED_USD';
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
