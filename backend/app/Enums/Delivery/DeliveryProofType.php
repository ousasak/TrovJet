<?php

namespace App\Enums\Delivery;

enum DeliveryProofType: string
{
    case Photo = 'PHOTO';
    case SignatureNote = 'SIGNATURE_NOTE';
    case Pin = 'PIN';
    case Other = 'OTHER';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
