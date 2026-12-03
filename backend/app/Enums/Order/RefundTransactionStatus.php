<?php

namespace App\Enums\Order;

enum RefundTransactionStatus: string
{
    case Pending = 'PENDING';
    case Processing = 'PROCESSING';
    case Success = 'SUCCESS';
    case Failed = 'FAILED';
}
