<?php

namespace App\Enums\Inventory;

enum RecipeStatus: string
{
    case Active = 'ACTIVE';
    case Archived = 'ARCHIVED';
}
