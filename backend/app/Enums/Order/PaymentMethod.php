<?php

namespace App\Enums\Order;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Khqr = 'khqr';
    case Aba = 'aba';
    case Acleda = 'acleda';
    case Wing = 'wing';
}
