<?php

namespace App\Http\Controllers\Api\V1\POS;

use App\Enums\Auth\UserRole;
use App\Http\Controllers\Controller;
use App\Integrations\Payments\Gateways\BakongKhqrGateway;
use App\Models\Auth\User;
use App\Services\Catalog\RestaurantScopeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BakongKhqrController extends Controller
{
    public function config(
        Request $request,
        RestaurantScopeService $scope,
        BakongKhqrGateway $gateway,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        if (! $this->canUsePos($user)) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $restaurant = $scope->resolveForActor($user, $request->input('restaurant_slug'));

        return ApiResponse::success(
            data: $gateway->publicConfig($restaurant->name),
            message: 'KHQR configuration loaded',
        );
    }

    public function generate(
        Request $request,
        RestaurantScopeService $scope,
        BakongKhqrGateway $gateway,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        if (! $this->canUsePos($user)) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'in:USD,KHR,usd,khr'],
            'bill_number' => ['nullable', 'string', 'max:50'],
            'restaurant_slug' => ['nullable', 'string', 'max:120'],
        ]);

        $restaurant = $scope->resolveForActor($user, $validated['restaurant_slug'] ?? null);

        $data = $gateway->generateDynamicKhqr(
            amount: (float) $validated['amount'],
            currency: strtoupper((string) ($validated['currency'] ?? 'USD')),
            billNumber: $validated['bill_number'] ?? null,
            fallbackMerchantName: $restaurant->name,
        );

        return ApiResponse::success(
            data: $data,
            message: 'KHQR generated successfully',
        );
    }

    public function check(
        Request $request,
        BakongKhqrGateway $gateway,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        if (! $this->canUsePos($user)) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $validated = $request->validate([
            'md5' => ['required', 'string', 'size:32'],
        ]);

        $result = $gateway->checkMd5Status($validated['md5']);

        return ApiResponse::success(
            data: [
                'isPaid' => (bool) ($result['verified'] ?? false),
                'configured' => (bool) ($result['configured'] ?? false),
                'status' => $result['status'] ?? 'PENDING',
                'providerTransactionId' => $result['providerTransactionId'] ?? null,
                'amount' => $result['amount'] ?? null,
                'currency' => $result['currency'] ?? null,
                'fromAccountId' => $result['metadata']['fromAccountId'] ?? null,
                'reason' => $result['reason'] ?? null,
            ],
            message: 'Bakong transaction status checked',
        );
    }

    private function canUsePos(User $user): bool
    {
        return in_array($user->role, [
            UserRole::Admin,
            UserRole::RestaurantOwner,
            UserRole::RestaurantStaff,
        ], true);
    }
}
