<?php

namespace App\Integrations\Payments;

use App\Enums\Order\PaymentMethod;
use App\Integrations\Payments\Contracts\PaymentGatewayInterface;
use App\Integrations\Payments\Gateways\AbaPayWayGateway;
use App\Integrations\Payments\Gateways\AcledaGateway;
use App\Integrations\Payments\Gateways\BakongKhqrGateway;
use App\Integrations\Payments\Gateways\WingGateway;

class PaymentGatewayManager
{
    public function __construct(
        private readonly BakongKhqrGateway $bakongKhqr,
        private readonly AbaPayWayGateway $abaPayWay,
        private readonly AcledaGateway $acleda,
        private readonly WingGateway $wing,
    ) {}

    public function forMethod(PaymentMethod $method): ?PaymentGatewayInterface
    {
        return match ($method) {
            PaymentMethod::Khqr => $this->bakongKhqr,
            PaymentMethod::Aba => $this->abaPayWay,
            PaymentMethod::Acleda => $this->acleda,
            PaymentMethod::Wing => $this->wing,
            PaymentMethod::Cash => null,
        };
    }

    public function forProvider(string $provider): ?PaymentGatewayInterface
    {
        return match (strtolower(trim($provider))) {
            'bakong', 'bakong_khqr', 'khqr' => $this->bakongKhqr,
            'aba', 'aba_payway', 'payway' => $this->abaPayWay,
            'acleda' => $this->acleda,
            'wing' => $this->wing,
            default => null,
        };
    }

    public function providerCodeForMethod(PaymentMethod $method): string
    {
        return match ($method) {
            PaymentMethod::Cash => 'cash',
            PaymentMethod::Khqr => 'bakong_khqr',
            PaymentMethod::Aba => 'aba_payway',
            PaymentMethod::Acleda => 'acleda',
            PaymentMethod::Wing => 'wing',
        };
    }
}
