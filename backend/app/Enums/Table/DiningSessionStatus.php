<?php

namespace App\Enums\Table;

enum DiningSessionStatus: string
{
    case Open = 'OPEN';
    case BillRequested = 'BILL_REQUESTED';
    case PaymentPending = 'PAYMENT_PENDING';
    case Closed = 'CLOSED';
    case Cancelled = 'CANCELLED';
    case Merged = 'MERGED';

    public function isActive(): bool
    {
        return in_array($this, [self::Open, self::BillRequested, self::PaymentPending], true);
    }

    /**
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [
            self::Open->value,
            self::BillRequested->value,
            self::PaymentPending->value,
        ];
    }
}
