<?php

namespace Database\Factories\Catalog;

use App\Enums\Catalog\RestaurantKind;
use App\Enums\Catalog\RestaurantStatus;
use App\Models\Catalog\City;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Restaurant>
 */
class RestaurantFactory extends Factory
{
    protected $model = Restaurant::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'slug' => Str::slug($name),
            'name' => $name,
            'kind' => RestaurantKind::Restaurant->value,
            'status' => RestaurantStatus::Approved->value,
            'description' => fake()->sentence(),
            'emoji' => '🍽️',
            'tint_from' => '#00008B',
            'tint_to' => '#3B5BDB',
            'rating' => 4.7,
            'review_count' => 25,
            'delivery_minutes' => 25,
            'delivery_fee' => 1.00,
            'minimum_order' => 3.00,
            'price_level' => 2,
            'distance_km' => 1.50,
            'is_open' => true,
            'is_primary' => false,
            'delivery_enabled' => true,
            'pickup_enabled' => true,
            'pos_enabled' => true,
            'service_fee' => 0.25,
            'payment_methods' => ['cash', 'khqr', 'aba'],
            'business_days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'],
            'opening_time' => '08:00',
            'closing_time' => '22:00',
            'temporarily_closed' => false,
            'enforce_opening_hours' => false,
            'accepts_vouchers' => true,
            'free_delivery_first_order' => false,
            'promotion' => null,
            'pickup_discount_percent' => null,
            'address' => fake()->streetAddress(),
            'city_id' => City::factory(),
            'opening_hours' => '08:00 - 22:00',
            'logo_url' => null,
        ];
    }

    public function primary(): static
    {
        return $this->state(fn (): array => [
            'is_primary' => true,
        ]);
    }

    public function shop(): static
    {
        return $this->state(fn (): array => [
            'kind' => RestaurantKind::Shop->value,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (): array => [
            'status' => RestaurantStatus::Pending->value,
        ]);
    }
}
