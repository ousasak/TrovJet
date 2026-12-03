<?php

namespace App\Enums\Table;

enum ReservationStatus: string
{
    case Pending = 'PENDING';
    case Confirmed = 'CONFIRMED';
    case CheckedIn = 'CHECKED_IN';
    case Seated = 'SEATED';
    case Cancelled = 'CANCELLED';
    case NoShow = 'NO_SHOW';
    case Completed = 'COMPLETED';

    public function isActive(): bool
    {
        return in_array($this, [self::Pending, self::Confirmed, self::CheckedIn, self::Seated], true);
    }

    /**
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [
            self::Pending->value,
            self::Confirmed->value,
            self::CheckedIn->value,
            self::Seated->value,
        ];
    }

    public function canTransitionTo(self $next): bool
    {
        if ($this === $next) {
            return true;
        }

        return match ($this) {
            self::Pending => in_array($next, [self::Confirmed, self::CheckedIn, self::Seated, self::Cancelled, self::NoShow], true),
            self::Confirmed => in_array($next, [self::CheckedIn, self::Seated, self::Cancelled, self::NoShow], true),
            self::CheckedIn => in_array($next, [self::Seated, self::Cancelled, self::NoShow], true),
            self::Seated => in_array($next, [self::Completed], true),
            self::Cancelled, self::NoShow, self::Completed => false,
        };
    }
}
