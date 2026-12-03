<?php

namespace App\Enums\Kds;

enum KitchenItemStatus: string
{
    case New = 'NEW';
    case Accepted = 'ACCEPTED';
    case Preparing = 'PREPARING';
    case Ready = 'READY';
    case Served = 'SERVED';
    case Cancelled = 'CANCELLED';

    public function canTransitionTo(self $next): bool
    {
        if ($this === $next) {
            return false;
        }

        return match ($this) {
            self::New => in_array($next, [self::Accepted, self::Preparing, self::Cancelled], true),
            self::Accepted => in_array($next, [self::Preparing, self::Ready, self::Cancelled], true),
            self::Preparing => in_array($next, [self::Ready, self::Cancelled], true),
            self::Ready => in_array($next, [self::Served, self::Cancelled], true),
            self::Served, self::Cancelled => false,
        };
    }
}
