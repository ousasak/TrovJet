<?php

namespace Tests\Feature\Api\V1\Storefront;

use Database\Seeders\Catalog\CatalogSeeder;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BootstrapTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_bootstrap_returns_cities_categories_deals_and_exchange_rate(): void
    {
        $this->seed([
            CoreSeeder::class,
            CatalogSeeder::class,
        ]);

        $response = $this->getJson('/api/v1/storefront/bootstrap');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.exchangeRate.base', 'USD')
            ->assertJsonPath('data.exchangeRate.quote', 'KHR')
            ->assertJsonPath('data.exchangeRate.rate', 4100)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'cities',
                    'cuisines',
                    'shopTypes',
                    'deals',
                    'shopDeals',
                    'exchangeRate' => ['base', 'quote', 'rate'],
                ],
            ]);
    }
}
