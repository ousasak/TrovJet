<?php

namespace Database\Factories\Catalog;

use App\Models\Catalog\Food;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Food>
 */
class FoodFactory extends Factory
{
    protected $model = Food::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'restaurant_id' => Restaurant::factory(),
            'menu_category_id' => fn (array $attributes) => MenuCategory::factory()->create([
                'restaurant_id' => $attributes['restaurant_id'],
            ])->id,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'name' => Str::title($name),
            'description' => fake()->sentence(),
            'price' => 5.50,
            'discount_price' => null,
            'emoji' => '🍲',
            'image_url' => '/foods/white-bg/food-amok.png',
            'popular' => false,
            'available' => true,
            'prep_minutes' => 15,
            'position' => 0,
        ];
    }
}
