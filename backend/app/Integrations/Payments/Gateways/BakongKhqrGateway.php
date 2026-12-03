<?php

namespace App\Integrations\Payments\Gateways;

use App\Integrations\Payments\Contracts\PaymentGatewayInterface;
use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use App\Models\Order\RefundTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class BakongKhqrGateway implements PaymentGatewayInterface
{
    public function providerCode(): string
    {
        return 'bakong_khqr';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.bakong.account_id'))
            && filled(config('services.bakong.api_token'));
    }

    public function hasQrMerchantAccount(): bool
    {
        return filled(config('services.bakong.account_id'));
    }

    /**
     * Return public merchant KHQR metadata (never exposes secret tokens).
     *
     * @return array<string, mixed>
     */
    public function publicConfig(?string $fallbackMerchantName = null): array
    {
        $accountId = trim((string) config('services.bakong.account_id', ''));
        $accountInfo = trim((string) config('services.bakong.account_information', ''));
        $acquiringBank = trim((string) config('services.bakong.acquiring_bank', ''));
        if ($acquiringBank === '' && str_ends_with(strtolower($accountId), '@aclb')) {
            $acquiringBank = 'ACLEDA';
        }

        $bankName = trim((string) config('services.bakong.bank_name', ''));
        if ($bankName === '') {
            $bankName = strcasecmp($acquiringBank, 'ACLEDA') === 0 ? 'ACLEDA Bank' : 'Bakong KHQR';
        }

        $merchantName = trim((string) config('services.bakong.merchant_name', ''));
        if ($merchantName === '') {
            $merchantName = $fallbackMerchantName ?: 'TrovJet';
        }

        $merchantCity = trim((string) config('services.bakong.merchant_city', 'Phnom Penh')) ?: 'Phnom Penh';
        $mobileNumber = trim((string) config('services.bakong.mobile_number', ''));
        $terminalLabel = trim((string) config('services.bakong.terminal_label', 'POS-01')) ?: 'POS-01';

        return [
            'hasMerchantAccount' => $accountId !== '',
            'hasApiToken' => filled(config('services.bakong.api_token')),
            'configured' => $this->isConfigured(),
            'accountId' => $accountId !== '' ? $accountId : null,
            'accountInformation' => $accountInfo !== '' ? $accountInfo : null,
            'acquiringBank' => $acquiringBank !== '' ? $acquiringBank : null,
            'bankName' => $bankName,
            'merchantName' => $merchantName,
            'merchantCity' => $merchantCity,
            'mobileNumber' => $mobileNumber !== '' ? $mobileNumber : null,
            'terminalLabel' => $terminalLabel,
        ];
    }

    /**
     * Generate an EMVCo compliant dynamic Bakong/ACLEDA KHQR payload + MD5 hash.
     *
     * @return array<string, mixed>
     */
    public function generateDynamicKhqr(
        float $amount,
        string $currency = 'USD',
        ?string $billNumber = null,
        ?string $fallbackMerchantName = null,
        int $ttlMinutes = 5,
    ): array {
        $cfg = $this->publicConfig($fallbackMerchantName);
        $normalizedCurrency = strtoupper(trim($currency)) === 'KHR' ? 'KHR' : 'USD';
        $resolvedBill = trim((string) ($billNumber ?: 'KHQR-'.strtoupper(substr(uniqid('', true), -6))));
        $expiresAt = now()->addMinutes($ttlMinutes);

        if (! $cfg['hasMerchantAccount']) {
            return [
                ...$cfg,
                'qr' => null,
                'md5' => null,
                'amount' => $normalizedCurrency === 'KHR' ? (float) round($amount) : round($amount, 2),
                'currency' => $normalizedCurrency,
                'billNumber' => $resolvedBill,
                'expiresAt' => $expiresAt->toIso8601String(),
            ];
        }

        $currencyCode = $normalizedCurrency === 'KHR' ? '116' : '840';
        $formattedAmount = $normalizedCurrency === 'KHR'
            ? (string) ((int) round($amount))
            : number_format($amount, 2, '.', '');

        $nowMs = (string) round(microtime(true) * 1000);
        $expMs = (string) (round(microtime(true) * 1000) + ($ttlMinutes * 60 * 1000));

        $qrPayload = $this->buildEmvKhqrPayload(
            accountId: (string) $cfg['accountId'],
            merchantName: (string) $cfg['merchantName'],
            merchantCity: (string) $cfg['merchantCity'],
            currencyCode: $currencyCode,
            amount: $formattedAmount,
            billNumber: $resolvedBill,
            accountInformation: $cfg['accountInformation'],
            acquiringBank: $cfg['acquiringBank'],
            mobileNumber: $cfg['mobileNumber'],
            terminalLabel: (string) $cfg['terminalLabel'],
            createdTimestampMs: $nowMs,
            expiresTimestampMs: $expMs,
        );

        return [
            ...$cfg,
            'qr' => $qrPayload,
            'md5' => md5($qrPayload),
            'amount' => (float) $formattedAmount,
            'currency' => $normalizedCurrency,
            'billNumber' => $resolvedBill,
            'expiresAt' => $expiresAt->toIso8601String(),
        ];
    }

    public function createPaymentIntent(Order $order, OrderPayment $payment): array
    {
        $amountValue = $payment->currency === 'KHR'
            ? (float) ($payment->amount_khr ?? ($payment->amount * $payment->exchange_rate_snapshot))
            : (float) $payment->amount;

        $generated = $this->generateDynamicKhqr(
            amount: $amountValue,
            currency: (string) $payment->currency,
            billNumber: $payment->payment_number,
            fallbackMerchantName: $order->restaurant?->name ?? 'TrovJet',
            ttlMinutes: 15,
        );

        return [
            'configured' => $generated['configured'],
            'provider' => $this->providerCode(),
            'providerTransactionId' => null,
            'paymentReference' => $payment->payment_number,
            'qrPayload' => $generated['qr'],
            'checkoutUrl' => null,
            'expiresAt' => $generated['expiresAt'],
            'metadata' => [
                'qrGenerated' => $generated['qr'] !== null,
                'md5' => $generated['md5'],
                'acquiringBank' => $generated['acquiringBank'],
                'bankName' => $generated['bankName'],
                'apiVerificationConfigured' => $generated['configured'],
            ],
        ];
    }

    public function verifyCallback(Request $request): array
    {
        $secret = (string) config('services.bakong.webhook_secret', '');
        if ($secret === '') {
            return [
                'valid' => false,
                'reason' => 'Bakong webhook secret is not configured.',
                'providerTransactionId' => null,
                'paymentReference' => null,
                'amount' => null,
                'currency' => null,
                'status' => null,
                'payload' => [],
            ];
        }

        $signature = (string) ($request->header('X-Bakong-Signature') ?? $request->header('X-Signature') ?? '');
        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        if ($signature === '' || ! hash_equals($expected, $signature)) {
            return [
                'valid' => false,
                'reason' => 'Invalid Bakong callback signature.',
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
            'providerTransactionId' => isset($data['transaction_id']) ? (string) $data['transaction_id'] : (isset($data['hash']) ? (string) $data['hash'] : null),
            'paymentReference' => isset($data['payment_reference']) ? (string) $data['payment_reference'] : (isset($data['bill_number']) ? (string) $data['bill_number'] : null),
            'amount' => isset($data['amount']) ? (float) $data['amount'] : null,
            'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            'status' => isset($data['status']) ? strtoupper((string) $data['status']) : 'PAID',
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
                'reason' => 'Bakong API credentials (BAKONG_ACCOUNT_ID / BAKONG_API_TOKEN) are not configured.',
                'metadata' => [],
            ];
        }

        $md5 = $payment->metadata['md5'] ?? ($payment->qr_payload ? md5($payment->qr_payload) : null);
        if (! $md5) {
            return [
                'supported' => true,
                'configured' => true,
                'verified' => false,
                'status' => 'PENDING',
                'providerTransactionId' => null,
                'amount' => null,
                'currency' => null,
                'reason' => 'No KHQR MD5 hash available for Bakong verification.',
                'metadata' => [],
            ];
        }

        return $this->checkMd5Status((string) $md5);
    }

    /**
     * Poll NBC Bakong Open API /v1/check_transaction_by_md5 using QR MD5 hash.
     *
     * @return array<string, mixed>
     */
    public function checkMd5Status(string $md5): array
    {
        $token = (string) config('services.bakong.api_token', '');
        if ($token === '') {
            return [
                'supported' => true,
                'configured' => false,
                'verified' => false,
                'status' => 'PENDING',
                'providerTransactionId' => null,
                'amount' => null,
                'currency' => null,
                'reason' => 'Bakong API token (BAKONG_API_TOKEN) is not configured.',
                'metadata' => [],
            ];
        }

        $rawBaseUrl = rtrim((string) config('services.bakong.base_url', 'https://api-bakong.nbc.gov.kh'), '/');
        $baseUrl = (string) preg_replace('#/v1$#', '', $rawBaseUrl);

        try {
            $response = Http::timeout(10)
                ->withToken($token)
                ->post("{$baseUrl}/v1/check_transaction_by_md5", ['md5' => $md5]);

            if (! $response->successful()) {
                return [
                    'supported' => true,
                    'configured' => true,
                    'verified' => false,
                    'status' => 'PENDING',
                    'providerTransactionId' => null,
                    'amount' => null,
                    'currency' => null,
                    'reason' => "Bakong API returned HTTP {$response->status()}.",
                    'metadata' => ['httpStatus' => $response->status()],
                ];
            }

            $body = $response->json() ?? [];
            $responseCode = $body['responseCode'] ?? null;
            $txData = is_array($body['data'] ?? null) ? $body['data'] : [];

            if ((int) $responseCode !== 0 || empty($txData['hash'])) {
                return [
                    'supported' => true,
                    'configured' => true,
                    'verified' => false,
                    'status' => 'PENDING',
                    'providerTransactionId' => null,
                    'amount' => null,
                    'currency' => null,
                    'reason' => (string) ($body['responseMessage'] ?? 'Transaction not yet settled in Bakong.'),
                    'metadata' => ['responseCode' => $responseCode],
                ];
            }

            return [
                'supported' => true,
                'configured' => true,
                'verified' => true,
                'status' => 'PAID',
                'providerTransactionId' => (string) $txData['hash'],
                'amount' => isset($txData['amount']) ? (float) $txData['amount'] : null,
                'currency' => isset($txData['currency']) ? strtoupper((string) $txData['currency']) : null,
                'reason' => null,
                'metadata' => ['fromAccountId' => $txData['fromAccountId'] ?? null],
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
                'reason' => 'Bakong verification request failed: '.$e->getMessage(),
                'metadata' => [],
            ];
        }
    }

    public function refundTransaction(OrderPayment $payment, RefundTransaction $refundTx): array
    {
        // Bakong KHQR push-payments do not support programmatic merchant-initiated refunds via Open API.
        return [
            'supported' => false,
            'configured' => $this->isConfigured(),
            'status' => 'PENDING',
            'providerRefundId' => null,
            'reason' => 'Bakong KHQR requires manual bank transfer refund and manager confirmation.',
            'metadata' => ['manualRequired' => true],
        ];
    }

    private function buildEmvKhqrPayload(
        string $accountId,
        string $merchantName,
        string $merchantCity,
        string $currencyCode,
        string $amount,
        string $billNumber,
        ?string $accountInformation = null,
        ?string $acquiringBank = null,
        ?string $mobileNumber = null,
        string $terminalLabel = 'POS-01',
        ?string $createdTimestampMs = null,
        ?string $expiresTimestampMs = null,
    ): string {
        $tlv = static function (string $tag, string $value): string {
            $len = str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT);

            return "{$tag}{$len}{$value}";
        };

        $safeCut = static fn (string $value, int $maxBytes): string => mb_strcut($value, 0, $maxBytes, 'UTF-8');

        // Tag 29: Individual / Bakong + Acquiring Bank (e.g., khqr@aclb + account info + ACLEDA)
        $merchantInfo = $tlv('00', $accountId);
        if (filled($accountInformation)) {
            $merchantInfo .= $tlv('01', trim((string) $accountInformation));
        }
        if (filled($acquiringBank)) {
            $merchantInfo .= $tlv('02', trim((string) $acquiringBank));
        }

        // Tag 62: Additional Data (bill number, optional phone, store & terminal label)
        $additionalData = $tlv('01', $safeCut($billNumber, 25));
        if (filled($mobileNumber)) {
            $additionalData .= $tlv('02', $safeCut(trim((string) $mobileNumber), 25));
        }
        $additionalData .= $tlv('03', $safeCut($merchantName, 25));
        $additionalData .= $tlv('07', $safeCut($terminalLabel, 25));

        $payloadWithoutCrc =
            $tlv('00', '01')
            .$tlv('01', '12')
            .$tlv('29', $merchantInfo)
            .$tlv('52', '5999')
            .$tlv('53', $currencyCode)
            .$tlv('54', $amount)
            .$tlv('58', 'KH')
            .$tlv('59', $safeCut($merchantName, 25))
            .$tlv('60', $safeCut($merchantCity, 15))
            .$tlv('62', $additionalData);

        if (filled($createdTimestampMs) && filled($expiresTimestampMs)) {
            $timestampData = $tlv('00', (string) $createdTimestampMs).$tlv('01', (string) $expiresTimestampMs);
            $payloadWithoutCrc .= $tlv('99', $timestampData);
        }

        $payloadWithoutCrc .= '6304';

        return $payloadWithoutCrc.$this->crc16Ccitt($payloadWithoutCrc);
    }

    private function crc16Ccitt(string $data): string
    {
        $crc = 0xFFFF;
        $length = strlen($data);
        for ($i = 0; $i < $length; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($j = 0; $j < 8; $j++) {
                if (($crc & 0x8000) !== 0) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
