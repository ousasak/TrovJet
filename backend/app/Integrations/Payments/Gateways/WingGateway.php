<?php

namespace App\Integrations\Payments\Gateways;

class WingGateway extends AbstractHmacWebhookGateway
{
    public function providerCode(): string
    {
        return 'wing';
    }

    protected function configKey(): string
    {
        return 'wing';
    }
}
