<?php

namespace Tests\Feature\Api\V1\Catalog;

use App\Enums\Catalog\RestaurantStatus;
use App\Models\Catalog\Food;
use App\Models\Catalog\FoodAddon;
use App\Models\Catalog\FoodOptionChoice;
use App\Models\Catalog\FoodOptionGroup;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FoodApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_returns_only_approved_restaurant_foods_and_supports_filters(): void
    {
        $approved = Restaurant::factory()->create([
            'slug' => 'mekong-kitchen',
            'name' => 'Mekong Kitchen',
            'status' => RestaurantStatus::Approved->value,
        ]);
        $pending = Restaurant::factory()->pending()->create([
            'slug' => 'hidden-kitchen',
        ]);

        $approvedCat = MenuCategory::factory()->create([
            'restaurant_id' => $approved->id,
            'name' => 'Khmer Classics',
        ]);
        $pendingCat = MenuCategory::factory()->create([
            'restaurant_id' => $pending->id,
            'name' => 'Hidden',
        ]);

        Food::factory()->create([
            'restaurant_id' => $approved->id,
            'menu_category_id' => $approvedCat->id,
            'slug' => 'mekong-kitchen--fish-amok',
            'name' => 'Fish Amok',
            'description' => 'Steamed coconut curry',
            'price' => 5.50,
            'popular' => true,
        ]);

        Food::factory()->create([
            'restaurant_id' => $approved->id,
            'menu_category_id' => $approvedCat->id,
            'slug' => 'mekong-kitchen--beef-lok-lak',
            'name' => 'Beef Lok Lak',
            'description' => 'Kampot pepper beef',
            'price' => 6.00,
            'popular' => false,
        ]);

        Food::factory()->create([
            'restaurant_id' => $pending->id,
            'menu_category_id' => $pendingCat->id,
            'slug' => 'hidden-kitchen--secret-dish',
            'name' => 'Secret Dish',
            'popular' => true,
        ]);

        $response = $this->getJson('/api/v1/foods?popular=true&q=amok');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Foods loaded')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'mekong-kitchen--fish-amok')
            ->assertJsonPath('data.0.restaurantSlug', 'mekong-kitchen')
            ->assertJsonPath('data.0.category', 'Khmer Classics')
            ->assertJsonPath('data.0.price', 5.5)
            ->assertJsonPath('data.0.optionGroups', [])
            ->assertJsonPath('data.0.addons', [])
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.total_pages', 1);
    }

    public function test_show_returns_food_with_option_groups_and_addons(): void
    {
        $restaurant = Restaurant::factory()->create(['slug' => 'mekong-kitchen']);
        $menuCategory = MenuCategory::factory()->create([
            'restaurant_id' => $restaurant->id,
            'name' => 'Signature Dishes',
        ]);
        $food = Food::factory()->create([
            'restaurant_id' => $restaurant->id,
            'menu_category_id' => $menuCategory->id,
            'slug' => 'mekong-kitchen--fish-amok',
            'name' => 'Fish Amok',
            'price' => 5.50,
        ]);

        $group = FoodOptionGroup::query()->create([
            'food_id' => $food->id,
            'key' => 'spice',
            'name' => 'Spice level',
            'required' => true,
            'position' => 0,
        ]);
        FoodOptionChoice::query()->create([
            'food_option_group_id' => $group->id,
            'key' => 'medium',
            'name' => 'Medium',
            'price_delta' => 0,
            'position' => 0,
        ]);
        FoodAddon::query()->create([
            'food_id' => $food->id,
            'key' => 'extra-rice',
            'name' => 'Extra rice',
            'price' => 0.50,
            'position' => 0,
        ]);

        $this->getJson('/api/v1/foods/mekong-kitchen--fish-amok')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', 'mekong-kitchen--fish-amok')
            ->assertJsonPath('data.optionGroups.0.id', 'spice')
            ->assertJsonPath('data.optionGroups.0.choices.0.id', 'medium')
            ->assertJsonPath('data.addons.0.id', 'extra-rice')
            ->assertJsonPath('data.addons.0.price', 0.5);

        $this->getJson('/api/v1/foods/non-existent')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Food not found');
    }
}
