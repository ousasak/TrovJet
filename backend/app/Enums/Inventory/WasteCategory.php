<?php

namespace App\Enums\Inventory;

enum WasteCategory: string
{
    case Spoilage = 'SPOILAGE';
    case Expired = 'EXPIRED';
    case Burned = 'BURNED';
    case PrepMistake = 'PREP_MISTAKE';
    case Spillage = 'SPILLAGE';
    case DamagedPackaging = 'DAMAGED_PACKAGING';
    case Other = 'OTHER';
}
