<?php

namespace App\Enums\Inventory;

enum StockCountStatus: string
{
    case Draft = 'DRAFT';
    case Submitted = 'SUBMITTED';
    case Approved = 'APPROVED';
    case Applied = 'APPLIED';
    case Rejected = 'REJECTED';
}
