<?php

namespace App\Enums\Table;

enum SplitBillStatus: string
{
    case Unpaid = 'UNPAID';
    case Processing = 'PROCESSING';
    case PartiallyPaid = 'PARTIALLY_PAID';
    case Paid = 'PAID';
    case Voided = 'VOIDED';
}
