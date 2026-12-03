<?php

namespace App\Integrations\Payments\Contracts;

use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use App\Models\Order\RefundTransaction;
use Illuminate\Http\Request;

interface PaymentGatewayInterface
{
    public function providerCode(): string;

    public function isConfigured(): bool;

    /**
     * @return array{
     *     configured: bool,
     *     provider: string,
     *     providerTransactionId: ?string,
     *     paymentReference: ?string,
     *     qrPayload: ?string,
     *     checkoutUrl: ?string,
     *     expiresAt: ?string,
     *     metadata: array<string, mixed>
     * }
     */
    public function createPaymentIntent(Order $order, OrderPayment $payment): array;

    /**
     * @return array{
     *     valid: bool,
     *     reason: ?string,
     *     providerTransactionId: ?string,
     *     paymentReference: ?string,
     *     amount: ?float,
     *     currency: ?string,
     *     status: ?string,
     *     payload: array<string, mixed>
     * }
     */
    public function verifyCallback(Request $request): array;

    /**
     * @return array{
     *     supported: bool,
     *     configured: bool,
     *     verified: bool,
     *     status: string,
     *     providerTransactionId: ?string,
     *     amount: ?float,
     *     currency: ?string,
     *     reason: ?string,
     *     metadata: array<string, mixed>
     * }
     */
    public function checkTransactionStatus(OrderPayment $payment): array;

    /**
     * @return array{
     *     supported: bool,
     *     configured: bool,
     *     status: string,
     *     providerRefundId: ?string,
     *     reason: ?string,
     *     metadata: array<string, mixed>
     * }
     */
    public function refundTransaction(OrderPayment $payment, RefundTransaction $refundTx): array;
}
