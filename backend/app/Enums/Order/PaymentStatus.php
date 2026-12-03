<?php

namespace App\Enums\Order;

enum PaymentStatus: string
{
    case Unpaid = 'UNPAID';
    case Processing = 'PROCESSING';
    case PartiallyPaid = 'PARTIALLY_PAID';
    case Paid = 'PAID';
    case PartiallyRefunded = 'PARTIALLY_REFUNDED';
    case Refunded = 'REFUNDED';
    case Failed = 'FAILED';
}
