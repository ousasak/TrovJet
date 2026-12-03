<?php

namespace App\Integrations\Payments\Gateways;

use App\Integrations\Payments\Contracts\PaymentGatewayInterface;
use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use App\Models\Order\RefundTransaction;
use Illuminate\Http\Request;

abstract class AbstractHmacWebhookGateway implements PaymentGatewayInterface
{
    abstract protected function configKey(): string;

    public function isConfigured(): bool
    {
        $cfg = $this->configKey();

        return filled(config("services.{$cfg}.merchant_id"))
            && filled(config("services.{$cfg}.api_key"));
    }

    public function createPaymentIntent(Order $order, OrderPayment $payment): array
    {
        return [
            'configured' => $this->isConfigured(),
            'provider' => $this->providerCode(),
            'providerTransactionId' => null,
            'paymentReference' => $payment->payment_number,
            'qrPayload' => null,
            'checkoutUrl' => null,
            'expiresAt' => now()->addMinutes(15)->toIso8601String(),
            'metadata' => ['apiVerificationConfigured' => $this->isConfigured()],
        ];
    }

    public function verifyCallback(Request $request): array
    {
        $cfg = $this->configKey();
        $secret = (string) (config("services.{$cfg}.webhook_secret") ?: config("services.{$cfg}.api_key") ?: '');
        if ($secret === '') {
            return [
                'valid' => false,
                'reason' => "{$this->providerCode()} webhook credentials are not configured.",
                'providerTransactionId' => null,
                'paymentReference' => null,
                'amount' => null,
                'currency' => null,
                'status' => null,
                'payload' => [],
            ];
        }

        $signature = (string) ($request->header('X-Signature') ?? '');
        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            return [
                'valid' => false,
                'reason' => "Invalid {$this->providerCode()} callback signature.",
                'providerTransactionId' => null,
                'paymentReference' => null,
                'amount' => null,
                'currency' => null,
                'status' => null,
                'payload' => [],
            ];
        }

        $data = $request->all();

        return [
            'valid' => true,
            'reason' => null,
            'providerTransactionId' => isset($data['transaction_id']) ? (string) $data['transaction_id'] : null,
            'paymentReference' => isset($data['payment_reference']) ? (string) $data['payment_reference'] : null,
            'amount' => isset($data['amount']) ? (float) $data['amount'] : null,
            'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            'status' => isset($data['status']) ? strtoupper((string) $data['status']) : 'PAID',
            'payload' => $data,
        ];
    }

    public function checkTransactionStatus(OrderPayment $payment): array
    {
        return [
            'supported' => false,
            'configured' => $this->isConfigured(),
            'verified' => false,
            'status' => 'PENDING',
            'providerTransactionId' => null,
            'amount' => null,
            'currency' => null,
            'reason' => "{$this->providerCode()} status polling API requires merchant credentials and live gateway endpoint.",
            'metadata' => [],
        ];
    }

    public function refundTransaction(OrderPayment $payment, RefundTransaction $refundTx): array
    {
        return [
            'supported' => false,
            'configured' => $this->isConfigured(),
            'status' => 'PENDING',
            'providerRefundId' => null,
            'reason' => "{$this->providerCode()} requires manual bank refund and manager confirmation.",
            'metadata' => ['manualRequired' => true],
        ];
    }
}
