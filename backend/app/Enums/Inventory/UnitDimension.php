<?php

namespace App\Enums\Inventory;

enum UnitDimension: string
{
    case Weight = 'WEIGHT';
    case Volume = 'VOLUME';
    case Count = 'COUNT';
    case Length = 'LENGTH';
    case Packaging = 'PACKAGING';
    case Other = 'OTHER';

    public function supportsGenericConversion(): bool
    {
        return in_array($this, [self::Weight, self::Volume, self::Count, self::Length], true);
    }
}
