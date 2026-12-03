<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Order\OrderPaymentResource;
use App\Services\Order\PaymentLedgerService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function callback(
        Request $request,
        string $provider,
        PaymentLedgerService $ledger,
    ): JsonResponse {
        $payment = $ledger->handleProviderCallback($provider, $request);

        return ApiResponse::success(
            data: (new OrderPaymentResource($payment))->resolve($request),
            message: 'Callback processed',
        );
    }
}
