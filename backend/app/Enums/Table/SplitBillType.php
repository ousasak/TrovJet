<?php

namespace App\Enums\Table;

enum SplitBillType: string
{
    case Equal = 'EQUAL';
    case ByItems = 'BY_ITEMS';
    case CustomAmount = 'CUSTOM_AMOUNT';
    case ByGuest = 'BY_GUEST';
}
