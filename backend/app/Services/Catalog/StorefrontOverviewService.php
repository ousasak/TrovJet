<?php

namespace App\Services\Catalog;

use App\Enums\Catalog\DealSection;
use App\Models\Catalog\Category;
use App\Models\Catalog\City;
use App\Models\Catalog\Deal;
use App\Models\Catalog\ExchangeRate;

class StorefrontOverviewService
{
    public function __construct(
        private readonly CurrentShopService $currentShop,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function bootstrap(): array
    {
        $deals = Deal::query()
            ->active()
            ->with('restaurant:id,slug')
            ->get();

        $rate = ExchangeRate::current();
        $primaryShop = $this->currentShop->resolve();

        if ($primaryShop !== null) {
            $primaryShop->loadCount('foods')->load([
                'menuCategories' => fn ($q) => $q->where('active', true)->withCount('foods'),
            ]);
        }

        return [
            'shop' => $primaryShop,
            'menuCategories' => $primaryShop?->menuCategories ?? collect(),
            'cities' => City::query()->active()->pluck('name')->values()->all(),
            'cuisines' => Category::query()->cuisines()->get(),
            'shopTypes' => Category::query()->shopTypes()->get(),
            'deals' => $deals->where('section', DealSection::Food)->values(),
            'shopDeals' => $deals->where('section', DealSection::Shop)->values(),
            'exchangeRate' => [
                'base' => $rate?->base_currency ?? 'USD',
                'quote' => $rate?->quote_currency ?? 'KHR',
                'rate' => $rate !== null ? (float) $rate->rate : (float) config('trovjet.khr_per_usd', 4100),
            ],
        ];
    }
}
