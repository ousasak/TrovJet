<?php

namespace App\Enums\Inventory;

enum StockDeductionEvent: string
{
    case Confirmed = 'CONFIRMED';
    case Preparing = 'PREPARING';
    case Delivered = 'DELIVERED';
}
