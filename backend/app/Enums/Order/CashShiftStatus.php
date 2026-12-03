<?php

namespace App\Enums\Order;

enum CashShiftStatus: string
{
    case Open = 'OPEN';
    case Closed = 'CLOSED';
}
