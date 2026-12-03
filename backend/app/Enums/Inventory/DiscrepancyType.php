<?php

namespace App\Enums\Inventory;

enum DiscrepancyType: string
{
    case None = 'NONE';
    case Short = 'SHORT';
    case Over = 'OVER';
    case Damaged = 'DAMAGED';
    case Rejected = 'REJECTED';
    case PriceDiff = 'PRICE_DIFF';
}
