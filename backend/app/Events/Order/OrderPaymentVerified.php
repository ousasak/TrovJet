<?php

namespace App\Events\Order;

use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderPaymentVerified
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly OrderPayment $payment,
    ) {}
}
