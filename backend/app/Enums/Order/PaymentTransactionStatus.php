<?php

namespace App\Enums\Order;

enum PaymentTransactionStatus: string
{
    case Pending = 'PENDING';
    case Processing = 'PROCESSING';
    case Paid = 'PAID';
    case Failed = 'FAILED';
    case Voided = 'VOIDED';
    case PartiallyRefunded = 'PARTIALLY_REFUNDED';
    case Refunded = 'REFUNDED';

    public function isSettled(): bool
    {
        return in_array($this, [self::Paid, self::PartiallyRefunded, self::Refunded], true);
    }

    public function isTerminalFailure(): bool
    {
        return in_array($this, [self::Failed, self::Voided], true);
    }
}
