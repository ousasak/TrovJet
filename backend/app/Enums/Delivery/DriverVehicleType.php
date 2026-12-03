<?php

namespace App\Enums\Delivery;

enum DriverVehicleType: string
{
    case Motorbike = 'MOTORBIKE';
    case Bicycle = 'BICYCLE';
    case Car = 'CAR';
    case Van = 'VAN';
    case Other = 'OTHER';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
