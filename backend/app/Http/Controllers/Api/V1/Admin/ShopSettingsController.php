<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateShopSettingsRequest;
use App\Http\Resources\Catalog\RestaurantResource;
use App\Models\Catalog\City;
use App\Models\Catalog\ExchangeRate;
use App\Services\Catalog\CurrentShopService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ShopSettingsController extends Controller
{
    public function show(Request $request, CurrentShopService $currentShop): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $shop = $currentShop->resolveForAdmin();
        $shop->loadCount('foods');

        return ApiResponse::success(
            data: (new RestaurantResource($shop))->resolve($request),
            message: 'Shop settings loaded',
        );
    }

    public function update(UpdateShopSettingsRequest $request, CurrentShopService $currentShop): JsonResponse
    {
        $shop = $currentShop->resolveForAdmin();
        $validated = $request->validated();

        $updated = DB::transaction(function () use ($shop, $validated): mixed {
            $exchangeRate = $validated['exchange_rate'] ?? null;
            unset($validated['exchange_rate']);

            $shop->fill($validated);
            $shop->save();

            if ($exchangeRate !== null) {
                $current = ExchangeRate::current();
                if ($current !== null) {
                    $current->update(['rate' => (float) $exchangeRate]);
                } else {
                    ExchangeRate::query()->create([
                        'base_currency' => 'USD',
                        'quote_currency' => 'KHR',
                        'rate' => (float) $exchangeRate,
                        'effective_from' => Carbon::now()->subMinute(),
                        'active' => true,
                    ]);
                }
            }

            return $shop->refresh()->load(['city', 'categories'])->loadCount('foods');
        });

        return ApiResponse::success(
            data: (new RestaurantResource($updated))->resolve($request),
            message: 'Shop settings updated',
        );
    }

    public function cities(Request $request): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $cities = City::query()
            ->active()
            ->get(['id', 'name'])
            ->map(static fn (City $city): array => [
                'id' => $city->id,
                'name' => $city->name,
            ])
            ->values()
            ->all();

        return ApiResponse::success(
            data: $cities,
            message: 'Cities loaded',
        );
    }
}
