<?php

namespace App\Enums\Kds;

enum KitchenTicketStatus: string
{
    case New = 'NEW';
    case Accepted = 'ACCEPTED';
    case Preparing = 'PREPARING';
    case Ready = 'READY';
    case Served = 'SERVED';
    case Cancelled = 'CANCELLED';
}
