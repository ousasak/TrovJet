<?php

namespace App\Enums\Inventory;

enum StockTransferStatus: string
{
    case Draft = 'DRAFT';
    case Submitted = 'SUBMITTED';
    case Approved = 'APPROVED';
    case Dispatched = 'DISPATCHED';
    case Received = 'RECEIVED';
    case Cancelled = 'CANCELLED';
}
