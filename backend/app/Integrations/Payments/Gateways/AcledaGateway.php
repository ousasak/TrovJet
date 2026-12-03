<?php

namespace App\Integrations\Payments\Gateways;

class AcledaGateway extends AbstractHmacWebhookGateway
{
    public function providerCode(): string
    {
        return 'acleda';
    }

    protected function configKey(): string
    {
        return 'acleda';
    }
}
