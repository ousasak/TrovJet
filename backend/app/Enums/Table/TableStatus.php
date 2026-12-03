<?php

namespace App\Enums\Table;

enum TableStatus: string
{
    case Available = 'AVAILABLE';
    case Reserved = 'RESERVED';
    case Occupied = 'OCCUPIED';
    case BillRequested = 'BILL_REQUESTED';
    case WaitingForCleaning = 'WAITING_FOR_CLEANING';
    case Inactive = 'INACTIVE';

    public function canTransitionTo(self $next): bool
    {
        if ($this === $next) {
            return true;
        }

        return match ($this) {
            self::Available => in_array($next, [self::Reserved, self::Occupied, self::Inactive], true),
            self::Reserved => in_array($next, [self::Occupied, self::Available, self::Inactive], true),
            self::Occupied => in_array($next, [self::BillRequested, self::WaitingForCleaning, self::Available], true),
            self::BillRequested => in_array($next, [self::Occupied, self::WaitingForCleaning], true),
            self::WaitingForCleaning => in_array($next, [self::Available, self::Inactive], true),
            self::Inactive => in_array($next, [self::Available], true),
        };
    }
}
