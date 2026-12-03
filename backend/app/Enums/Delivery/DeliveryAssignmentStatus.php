<?php

namespace App\Enums\Delivery;

enum DeliveryAssignmentStatus: string
{
    case Offered = 'OFFERED';
    case Accepted = 'ACCEPTED';
    case Rejected = 'REJECTED';
    case Reassigned = 'REASSIGNED';
    case Cancelled = 'CANCELLED';
    case Completed = 'COMPLETED';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
