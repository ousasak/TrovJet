<?php

namespace App\Enums\Inventory;

enum SupplierStatus: string
{
    case Active = 'ACTIVE';
    case Archived = 'ARCHIVED';
}
