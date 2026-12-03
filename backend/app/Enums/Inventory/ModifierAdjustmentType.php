<?php

namespace App\Enums\Inventory;

enum ModifierAdjustmentType: string
{
    case Add = 'ADD';
    case Remove = 'REMOVE';
    case Multiply = 'MULTIPLY';
    case Replace = 'REPLACE';
}
