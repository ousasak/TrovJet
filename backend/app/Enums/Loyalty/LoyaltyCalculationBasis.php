<?php

namespace App\Enums\Loyalty;

enum LoyaltyCalculationBasis: string
{
    case SubtotalAfterDiscount = 'SUBTOTAL_AFTER_DISCOUNT';
    case NetPaidTotal = 'NET_PAID_TOTAL';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
