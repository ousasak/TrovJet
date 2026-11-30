<?php

namespace App\Enums\Catalog;

enum CouponDiscountType: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';
    case FreeDelivery = 'free_delivery';
}
