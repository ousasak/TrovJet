<?php

namespace App\Observers\Catalog;

use App\Models\Catalog\Coupon;

class CouponObserver
{
    public function saving(Coupon $coupon): void
    {
        $coupon->code = strtoupper(trim((string) $coupon->code));
    }
}
