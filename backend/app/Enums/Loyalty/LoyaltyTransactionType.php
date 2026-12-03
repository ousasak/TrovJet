<?php

namespace App\Enums\Loyalty;

enum LoyaltyTransactionType: string
{
    case Earned = 'EARNED';
    case Redeemed = 'REDEEMED';
    case Expired = 'EXPIRED';
    case Reversed = 'REVERSED';
    case ManualAdjustment = 'MANUAL_ADJUSTMENT';
    case Bonus = 'BONUS';
    case RefundReversal = 'REFUND_REVERSAL';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
