<?php

namespace App\Enums\Inventory;

enum InventoryLocationType: string
{
    case Storage = 'STORAGE';
    case ColdRoom = 'COLD_ROOM';
    case DryGoods = 'DRY_GOODS';
    case Kitchen = 'KITCHEN';
    case Bar = 'BAR';
}
