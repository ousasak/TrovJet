<?php

namespace App\Enums\Loyalty;

enum LoyaltyRoundingMode: string
{
    case Floor = 'FLOOR';
    case Round = 'ROUND';
    case Ceil = 'CEIL';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
