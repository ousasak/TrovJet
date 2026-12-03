<?php

namespace App\Enums\Order;

enum FulfilmentType: string
{
    case Delivery = 'delivery';
    case Pickup = 'pickup';
    case DineIn = 'dine_in';
}
