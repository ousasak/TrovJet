<?php

namespace App\Enums\Delivery;

enum DeliveryCodStatus: string
{
    case Pending = 'PENDING';
    case Collected = 'COLLECTED';
    case Settled = 'SETTLED';
    case Discrepancy = 'DISCREPANCY';
    case Cancelled = 'CANCELLED';
    case NotApplicable = 'NOT_APPLICABLE';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
