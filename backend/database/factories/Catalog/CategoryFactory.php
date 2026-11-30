<?php

namespace Database\Factories\Catalog;

use App\Enums\Catalog\CategoryKind;
use App\Models\Catalog\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'slug' => Str::slug($name),
            'name' => Str::title($name),
            'name_km' => Str::title($name),
            'emoji' => '🍲',
            'kind' => CategoryKind::Cuisine->value,
            'position' => 0,
        ];
    }
}
