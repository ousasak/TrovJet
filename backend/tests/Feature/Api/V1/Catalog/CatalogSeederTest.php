<?php

namespace Tests\Feature\Api\V1\Catalog;

use App\Models\Catalog\City;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\Deal;
use App\Models\Catalog\ExchangeRate;
use App\Models\Catalog\Food;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_is_idempotent_and_populates_single_primary_shop(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, City::query()->count());
        $this->assertSame(1, Restaurant::query()->count());
        $this->assertSame(1, Restaurant::query()->where('is_primary', true)->count());
        $this->assertSame(4, MenuCategory::query()->count());
        $this->assertSame(12, Food::query()->count());
        $this->assertSame(12, Food::query()->whereNotNull('image_url')->count());
        $this->assertSame(4, Coupon::query()->count());
        $this->assertSame(1, Deal::query()->count());
        $this->assertNotNull(ExchangeRate::current());

        $this->getJson('/api/v1/shop')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.slug', 'sovann-khmer-kitchen')
            ->assertJsonPath('data.isPrimary', true)
            ->assertJsonCount(12, 'data.foods');

        $this->getJson('/api/v1/foods?per_page=24')
            ->assertOk()
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.per_page', 24)
            ->assertJsonPath('meta.total_pages', 1);

        $this->getJson('/api/v1/products?per_page=24')
            ->assertOk()
            ->assertJsonPath('meta.total', 12);

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }
}
