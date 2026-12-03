<?php

namespace App\Enums\Inventory;

enum ReservationState: string
{
    case Active = 'ACTIVE';
    case Consumed = 'CONSUMED';
    case Released = 'RELEASED';
}
