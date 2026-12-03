<?php

namespace App\Enums\Table;

enum ReservationSource: string
{
    case WalkIn = 'walk_in';
    case Phone = 'phone';
    case Staff = 'staff';
    case Online = 'online';
}
