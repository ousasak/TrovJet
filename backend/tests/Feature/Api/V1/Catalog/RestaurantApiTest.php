<?php

namespace Tests\Feature\Api\V1\Catalog;

use App\Enums\Catalog\CategoryKind;
use App\Models\Catalog\Category;
use App\Models\Catalog\City;
use App\Models\Catalog\Food;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_filters_approved_restaurants_by_kind_and_computes_cover_and_count(): void
    {
        $city = City::factory()->create(['name' => 'Phnom Penh']);
        $category = Category::factory()->create([
            'slug' => 'khmer',
            'name' => 'Khmer',
            'name_km' => 'ម្ហូបខ្មែរ',
            'kind' => CategoryKind::Cuisine->value,
        ]);

        $restaurant = Restaurant::factory()->create([
            'slug' => 'mekong-kitchen',
            'name' => 'Mekong Kitchen',
            'city_id' => $city->id,
            'logo_url' => null,
        ]);
        $restaurant->categories()->attach($category->id);

        $menuCategory = MenuCategory::factory()->create([
            'restaurant_id' => $restaurant->id,
            'name' => 'Signature',
        ]);
        Food::factory()->create([
            'restaurant_id' => $restaurant->id,
            'menu_category_id' => $menuCategory->id,
            'image_url' => '/foods/white-bg/food-amok.png',
            'position' => 0,
        ]);

        Restaurant::factory()->shop()->create(['slug' => 'phnom-mart', 'name' => 'Phnom Mart']);
        Restaurant::factory()->pending()->create(['slug' => 'pending-bistro', 'name' => 'Pending Bistro']);

        $this->getJson('/api/v1/restaurants?kind=restaurant')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'mekong-kitchen')
            ->assertJsonPath('data.0.city', 'Phnom Penh')
            ->assertJsonPath('data.0.tags.0', 'khmer')
            ->assertJsonPath('data.0.imageUrl', '/foods/white-bg/food-amok.png')
            ->assertJsonPath('data.0.foodsCount', 1);
    }

    public function test_show_returns_restaurant_with_foods_and_menu_categories(): void
    {
        $restaurant = Restaurant::factory()->create(['slug' => 'mekong-kitchen']);
        $mains = MenuCategory::factory()->create(['restaurant_id' => $restaurant->id, 'name' => 'Mains', 'position' => 0]);
        $drinks = MenuCategory::factory()->create(['restaurant_id' => $restaurant->id, 'name' => 'Drinks', 'position' => 1]);

        Food::factory()->create([
            'restaurant_id' => $restaurant->id,
            'menu_category_id' => $mains->id,
            'slug' => 'mekong-kitchen--amok',
            'position' => 0,
        ]);
        Food::factory()->create([
            'restaurant_id' => $restaurant->id,
            'menu_category_id' => $drinks->id,
            'slug' => 'mekong-kitchen--iced-coffee',
            'position' => 1,
        ]);

        $this->getJson('/api/v1/restaurants/mekong-kitchen')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.slug', 'mekong-kitchen')
            ->assertJsonCount(2, 'data.foods')
            ->assertJsonPath('data.menuCategories', ['Mains', 'Drinks']);

        $this->getJson('/api/v1/restaurants/missing-slug')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Restaurant not found');
    }
}
