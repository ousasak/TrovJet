<?php

namespace App\Enums\Loyalty;

enum LoyaltyRedemptionStatus: string
{
    case Reserved = 'RESERVED';
    case Applied = 'APPLIED';
    case Cancelled = 'CANCELLED';
    case Expired = 'EXPIRED';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
