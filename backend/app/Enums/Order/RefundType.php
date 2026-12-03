<?php

namespace App\Enums\Order;

enum RefundType: string
{
    case Full = 'FULL';
    case Partial = 'PARTIAL';
    case Void = 'VOID';
}
