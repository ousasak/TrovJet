<?php

namespace App\Integrations\Payments\Gateways;

use App\Integrations\Payments\Contracts\PaymentGatewayInterface;
use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use App\Models\Order\RefundTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AbaPayWayGateway implements PaymentGatewayInterface
{
    public function providerCode(): string
    {
        return 'aba_payway';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.aba_payway.merchant_id'))
            && filled(config('services.aba_payway.api_key'));
    }

    public function createPaymentIntent(Order $order, OrderPayment $payment): array
    {
        if (! $this->isConfigured()) {
            return [
                'configured' => false,
                'provider' => $this->providerCode(),
                'providerTransactionId' => null,
                'paymentReference' => $payment->payment_number,
                'qrPayload' => null,
                'checkoutUrl' => null,
                'expiresAt' => now()->addMinutes(15)->toIso8601String(),
                'metadata' => ['apiVerificationConfigured' => false],
            ];
        }

        $merchantId = (string) config('services.aba_payway.merchant_id');
        $apiKey = (string) config('services.aba_payway.api_key');
        $baseUrl = rtrim((string) config('services.aba_payway.base_url'), '/');
        $reqTime = now('UTC')->format('YmdHis');
        $tranId = $payment->payment_number;
        $amount = number_format((float) $payment->amount, 2, '.', '');
        $currency = $payment->currency;

        $b4hash = $reqTime.$merchantId.$tranId.$amount.$currency;
        $hash = base64_encode(hash_hmac('sha512', $b4hash, $apiKey, true));

        return [
            'configured' => true,
            'provider' => $this->providerCode(),
            'providerTransactionId' => null,
            'paymentReference' => $tranId,
            'qrPayload' => null,
            'checkoutUrl' => "{$baseUrl}/api/payment-gateway/v1/payments/purchase",
            'expiresAt' => now()->addMinutes(15)->toIso8601String(),
            'metadata' => [
                'req_time' => $reqTime,
                'merchant_id' => $merchantId,
                'tran_id' => $tranId,
                'amount' => $amount,
                'currency' => $currency,
                'hash' => $hash,
                'apiVerificationConfigured' => true,
            ],
        ];
    }

    public function verifyCallback(Request $request): array
    {
        $secret = (string) (config('services.aba_payway.callback_secret') ?: config('services.aba_payway.api_key') ?: '');
        if ($secret === '') {
            return [
                'valid' => false,
                'reason' => 'ABA PayWay credentials are not configured.',
                'providerTransactionId' => null,
                'paymentReference' => null,
                'amount' => null,
                'currency' => null,
                'status' => null,
                'payload' => [],
            ];
        }

        $signature = (string) ($request->header('X-PayWay-Signature') ?? $request->input('hash') ?? '');
        $data = $request->all();
        $tranId = (string) ($data['tran_id'] ?? $data['payment_reference'] ?? '');
        $status = (string) ($data['status'] ?? '');
        $amountStr = (string) ($data['amount'] ?? '');

        $expectedHmac = hash_hmac('sha256', "{$tranId}|{$status}|{$amountStr}", $secret);
        $expectedPayWayHash = base64_encode(hash_hmac('sha512', "{$tranId}{$status}{$amountStr}", $secret, true));

        if ($signature === '' || (! hash_equals($expectedHmac, $signature) && ! hash_equals($expectedPayWayHash, $signature))) {
            return [
                'valid' => false,
                'reason' => 'Invalid ABA PayWay callback signature.',
                'providerTransactionId' => null,
                'paymentReference' => null,
                'amount' => null,
                'currency' => null,
                'status' => null,
                'payload' => [],
            ];
        }

        $normalizedStatus = match (strtolower($status)) {
            '0', 'approved', 'paid', 'success' => 'PAID',
            'failed', 'declined', 'cancelled' => 'FAILED',
            default => strtoupper($status ?: 'PENDING'),
        };

        return [
            'valid' => true,
            'reason' => null,
            'providerTransactionId' => isset($data['apv']) ? (string) $data['apv'] : (isset($data['transaction_id']) ? (string) $data['transaction_id'] : $tranId),
            'paymentReference' => $tranId !== '' ? $tranId : null,
            'amount' => isset($data['amount']) ? (float) $data['amount'] : null,
            'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            'status' => $normalizedStatus,
            'payload' => $data,
        ];
    }

    public function checkTransactionStatus(OrderPayment $payment): array
    {
        if (! $this->isConfigured()) {
            return [
                'supported' => true,
                'configured' => false,
                'verified' => false,
                'status' => 'PENDING',
                'providerTransactionId' => null,
                'amount' => null,
                'currency' => null,
                'reason' => 'ABA PayWay merchant credentials are not configured.',
                'metadata' => [],
            ];
        }

        $merchantId = (string) config('services.aba_payway.merchant_id');
        $apiKey = (string) config('services.aba_payway.api_key');
        $baseUrl = rtrim((string) config('services.aba_payway.base_url'), '/');
        $reqTime = now('UTC')->format('YmdHis');
        $tranId = $payment->payment_number;
        $hash = base64_encode(hash_hmac('sha512', $reqTime.$merchantId.$tranId, $apiKey, true));

        try {
            $response = Http::timeout(10)->post("{$baseUrl}/api/payment-gateway/v1/payments/check-transaction-2", [
                'req_time' => $reqTime,
                'merchant_id' => $merchantId,
                'tran_id' => $tranId,
                'hash' => $hash,
            ]);

            if (! $response->successful()) {
                return [
                    'supported' => true,
                    'configured' => true,
                    'verified' => false,
                    'status' => 'PENDING',
                    'providerTransactionId' => null,
                    'amount' => null,
                    'currency' => null,
                    'reason' => "ABA PayWay returned HTTP {$response->status()}.",
                    'metadata' => ['httpStatus' => $response->status()],
                ];
            }

            $body = $response->json() ?? [];
            $statusCode = (string) ($body['data']['payment_status'] ?? $body['status']['code'] ?? '');
            $isPaid = in_array(strtoupper($statusCode), ['APPROVED', 'PAID', '0', '00'], true);

            return [
                'supported' => true,
                'configured' => true,
                'verified' => $isPaid,
                'status' => $isPaid ? 'PAID' : 'PENDING',
                'providerTransactionId' => isset($body['data']['apv']) ? (string) $body['data']['apv'] : null,
                'amount' => isset($body['data']['total_amount']) ? (float) $body['data']['total_amount'] : null,
                'currency' => isset($body['data']['payment_currency']) ? strtoupper((string) $body['data']['payment_currency']) : null,
                'reason' => $isPaid ? null : 'Transaction not yet approved by ABA PayWay.',
                'metadata' => ['paymentStatusCode' => $statusCode],
            ];
        } catch (\Throwable $e) {
            return [
                'supported' => true,
                'configured' => true,
                'verified' => false,
                'status' => 'PENDING',
                'providerTransactionId' => null,
                'amount' => null,
                'currency' => null,
                'reason' => 'ABA PayWay check failed: '.$e->getMessage(),
                'metadata' => [],
            ];
        }
    }

    public function refundTransaction(OrderPayment $payment, RefundTransaction $refundTx): array
    {
        if (! $this->isConfigured()) {
            return [
                'supported' => true,
                'configured' => false,
                'status' => 'PENDING',
                'providerRefundId' => null,
                'reason' => 'ABA PayWay credentials are not configured; process refund manually.',
                'metadata' => ['manualRequired' => true],
            ];
        }

        $merchantId = (string) config('services.aba_payway.merchant_id');
        $apiKey = (string) config('services.aba_payway.api_key');
        $baseUrl = rtrim((string) config('services.aba_payway.base_url'), '/');
        $reqTime = now('UTC')->format('YmdHis');
        $tranId = $payment->payment_number;
        $refundAmount = number_format((float) $refundTx->amount, 2, '.', '');
        $hash = base64_encode(hash_hmac('sha512', $reqTime.$merchantId.$tranId.$refundAmount, $apiKey, true));

        try {
            $response = Http::timeout(10)->post("{$baseUrl}/api/payment-gateway/v1/payments/refund", [
                'req_time' => $reqTime,
                'merchant_id' => $merchantId,
                'tran_id' => $tranId,
                'refund_amount' => $refundAmount,
                'hash' => $hash,
            ]);

            if (! $response->successful()) {
                return [
                    'supported' => true,
                    'configured' => true,
                    'status' => 'FAILED',
                    'providerRefundId' => null,
                    'reason' => "ABA PayWay refund HTTP {$response->status()}.",
                    'metadata' => ['httpStatus' => $response->status()],
                ];
            }

            $body = $response->json() ?? [];
            $code = (string) ($body['status']['code'] ?? '');
            $ok = in_array($code, ['0', '00'], true);

            return [
                'supported' => true,
                'configured' => true,
                'status' => $ok ? 'SUCCESS' : 'FAILED',
                'providerRefundId' => isset($body['data']['refund_id']) ? (string) $body['data']['refund_id'] : null,
                'reason' => $ok ? null : (string) ($body['status']['message'] ?? 'ABA PayWay refund rejected.'),
                'metadata' => ['code' => $code],
            ];
        } catch (\Throwable $e) {
            return [
                'supported' => true,
                'configured' => true,
                'status' => 'FAILED',
                'providerRefundId' => null,
                'reason' => 'ABA PayWay refund request error: '.$e->getMessage(),
                'metadata' => [],
            ];
        }
    }
}
