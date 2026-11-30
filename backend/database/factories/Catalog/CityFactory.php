<?php

namespace Database\Factories\Catalog;

use App\Models\Catalog\City;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<City>
 */
class CityFactory extends Factory
{
    protected $model = City::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city(),
            'position' => 0,
            'active' => true,
        ];
    }
}
