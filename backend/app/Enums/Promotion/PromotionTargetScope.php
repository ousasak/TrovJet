<?php

namespace App\Enums\Promotion;

enum PromotionTargetScope: string
{
    case AllItems = 'ALL_ITEMS';
    case Categories = 'CATEGORIES';
    case Products = 'PRODUCTS';
    case DeliveryFee = 'DELIVERY_FEE';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
