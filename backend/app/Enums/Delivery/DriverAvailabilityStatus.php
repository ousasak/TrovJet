<?php

namespace App\Enums\Delivery;

enum DriverAvailabilityStatus: string
{
    case Available = 'AVAILABLE';
    case Busy = 'BUSY';
    case OnBreak = 'ON_BREAK';
    case Offline = 'OFFLINE';
    case Suspended = 'SUSPENDED';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
