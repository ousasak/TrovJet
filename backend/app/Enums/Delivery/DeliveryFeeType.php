<?php

namespace App\Enums\Delivery;

enum DeliveryFeeType: string
{
    case Fixed = 'FIXED';
    case DistanceTiered = 'DISTANCE_TIERED';
    case OrderThreshold = 'ORDER_THRESHOLD';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
