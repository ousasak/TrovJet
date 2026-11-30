<?php

namespace App\Enums\Order;

enum PaymentStatus: string
{
    case Unpaid = 'UNPAID';
    case Paid = 'PAID';
    case Refunded = 'REFUNDED';
    case Failed = 'FAILED';
}
