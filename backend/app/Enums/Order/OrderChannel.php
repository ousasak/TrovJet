<?php

namespace App\Enums\Order;

enum OrderChannel: string
{
    case Storefront = 'storefront';
    case Pos = 'pos';
    case Mobile = 'mobile';
    case Phone = 'phone';
    case QrTable = 'qr_table';
}
