<?php

namespace App\Enums\Auth;

enum StaffRole: string
{
    case Waiter = 'waiter';
    case Cashier = 'cashier';
    case Manager = 'manager';
    case Kitchen = 'kitchen';
    case InventoryClerk = 'inventory_clerk';
    case Accountant = 'accountant';
}
