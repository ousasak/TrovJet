<?php

namespace App\Enums\Inventory;

enum IngredientStatus: string
{
    case Active = 'ACTIVE';
    case Archived = 'ARCHIVED';
}
