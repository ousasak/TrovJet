<?php

namespace Database\Seeders\Catalog;

use App\Enums\Catalog\CategoryKind;
use App\Enums\Catalog\RestaurantStatus;
use App\Models\Catalog\Category;
use App\Models\Catalog\City;
use App\Models\Catalog\Deal;
use App\Models\Catalog\Food;
use App\Models\Catalog\FoodAddon;
use App\Models\Catalog\FoodOptionChoice;
use App\Models\Catalog\FoodOptionGroup;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $catalogPath = database_path('seeders/data/catalog.json');

        if (! File::exists($catalogPath)) {
            throw new RuntimeException("Missing catalog seed file: {$catalogPath}");
        }

        /** @var array<string, mixed> $catalog */
        $catalog = json_decode(File::get($catalogPath), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($catalog): void {
            $cityNames = collect($catalog['cities'] ?? [])
                ->merge(collect($catalog['restaurants'] ?? [])->pluck('city'))
                ->filter()
                ->unique()
                ->values();

            /** @var array<string, City> $cityRecords */
            $cityRecords = [];
            foreach ($cityNames as $index => $cityName) {
                $cityRecords[$cityName] = City::query()->updateOrCreate(
                    ['name' => $cityName],
                    ['position' => $index, 'active' => true]
                );
            }

            /** @var array<string, Category> $categories */
            $categories = [];
            $kindMap = [
                'cuisines' => CategoryKind::Cuisine->value,
                'shopTypes' => CategoryKind::ShopType->value,
            ];

            foreach ($kindMap as $jsonKey => $kind) {
                foreach (($catalog[$jsonKey] ?? []) as $index => $row) {
                    $categories[$row['slug']] = Category::query()->updateOrCreate(
                        ['slug' => $row['slug']],
                        [
                            'name' => $row['name'],
                            'name_km' => $row['nameKm'],
                            'emoji' => $row['emoji'] ?? null,
                            'kind' => $kind,
                            'position' => $index,
                        ]
                    );
                }
            }

            /** @var array<string, Restaurant> $restaurants */
            $restaurants = [];
            foreach (($catalog['restaurants'] ?? []) as $row) {
                $city = $cityRecords[$row['city']] ?? null;

                $restaurant = Restaurant::query()->updateOrCreate(
                    ['slug' => $row['slug']],
                    [
                        'name' => $row['name'],
                        'kind' => $row['kind'],
                        'status' => RestaurantStatus::Approved->value,
                        'description' => $row['description'] ?? null,
                        'emoji' => $row['emoji'] ?? null,
                        'tint_from' => $row['tint'][0] ?? null,
                        'tint_to' => $row['tint'][1] ?? null,
                        'rating' => $row['rating'] ?? 0,
                        'review_count' => $row['reviewCount'] ?? 0,
                        'delivery_minutes' => $row['deliveryMinutes'] ?? 30,
                        'delivery_fee' => $row['deliveryFee'] ?? 0,
                        'minimum_order' => $row['minimumOrder'] ?? 0,
                        'price_level' => $row['priceLevel'] ?? 1,
                        'distance_km' => $row['distanceKm'] ?? null,
                        'is_open' => (bool) ($row['isOpen'] ?? true),
                        'accepts_vouchers' => (bool) ($row['acceptsVouchers'] ?? true),
                        'free_delivery_first_order' => (bool) ($row['freeDeliveryFirstOrder'] ?? false),
                        'promotion' => $row['promotion'] ?? null,
                        'pickup_discount_percent' => $row['pickupDiscountPercent'] ?? null,
                        'address' => $row['address'] ?? null,
                        'city_id' => $city?->id,
                        'opening_hours' => $row['openingHours'] ?? null,
                    ]
                );

                $categoryIds = collect($row['tags'] ?? [])
                    ->map(static fn (string $slug): ?int => $categories[$slug]?->id)
                    ->filter()
                    ->values()
                    ->all();

                $restaurant->categories()->sync($categoryIds);
                $restaurants[$row['slug']] = $restaurant;
            }

            $foodsByRestaurant = collect($catalog['foods'] ?? [])->groupBy('restaurantSlug');

            foreach ($foodsByRestaurant as $restaurantSlug => $rows) {
                $restaurant = $restaurants[$restaurantSlug] ?? null;

                if ($restaurant === null) {
                    continue;
                }

                $menuCategories = [];
                foreach ($rows->pluck('category')->unique()->values() as $mcIndex => $mcName) {
                    $menuCategories[$mcName] = MenuCategory::query()->updateOrCreate(
                        ['restaurant_id' => $restaurant->id, 'name' => $mcName],
                        ['position' => $mcIndex]
                    );
                }

                foreach ($rows->values() as $foodIndex => $row) {
                    $food = Food::query()->updateOrCreate(
                        ['slug' => $row['id']],
                        [
                            'restaurant_id' => $restaurant->id,
                            'menu_category_id' => $menuCategories[$row['category']]->id,
                            'name' => $row['name'],
                            'description' => $row['description'] ?? null,
                            'price' => $row['price'],
                            'discount_price' => $row['discountPrice'] ?? null,
                            'emoji' => $row['emoji'] ?? null,
                            'popular' => (bool) ($row['popular'] ?? false),
                            'available' => (bool) ($row['available'] ?? true),
                            'prep_minutes' => $row['prepMinutes'] ?? 15,
                            'position' => $foodIndex,
                        ]
                    );

                    $groupKeys = [];
                    foreach (($row['optionGroups'] ?? []) as $groupIndex => $groupRow) {
                        $group = FoodOptionGroup::query()->updateOrCreate(
                            ['food_id' => $food->id, 'key' => $groupRow['id']],
                            [
                                'name' => $groupRow['name'],
                                'required' => true,
                                'position' => $groupIndex,
                            ]
                        );

                        $choiceKeys = [];
                        foreach (($groupRow['choices'] ?? []) as $choiceIndex => $choiceRow) {
                            FoodOptionChoice::query()->updateOrCreate(
                                ['food_option_group_id' => $group->id, 'key' => $choiceRow['id']],
                                [
                                    'name' => $choiceRow['name'],
                                    'price_delta' => $choiceRow['priceDelta'] ?? 0,
                                    'position' => $choiceIndex,
                                ]
                            );
                            $choiceKeys[] = $choiceRow['id'];
                        }

                        if ($choiceKeys === []) {
                            $group->choices()->delete();
                        } else {
                            $group->choices()->whereNotIn('key', $choiceKeys)->delete();
                        }

                        $groupKeys[] = $groupRow['id'];
                    }

                    if ($groupKeys === []) {
                        $food->optionGroups()->delete();
                    } else {
                        $food->optionGroups()->whereNotIn('key', $groupKeys)->delete();
                    }

                    $addonKeys = [];
                    foreach (($row['addons'] ?? []) as $addonIndex => $addonRow) {
                        FoodAddon::query()->updateOrCreate(
                            ['food_id' => $food->id, 'key' => $addonRow['id']],
                            [
                                'name' => $addonRow['name'],
                                'price' => $addonRow['price'],
                                'position' => $addonIndex,
                            ]
                        );
                        $addonKeys[] = $addonRow['id'];
                    }

                    if ($addonKeys === []) {
                        $food->addons()->delete();
                    } else {
                        $food->addons()->whereNotIn('key', $addonKeys)->delete();
                    }
                }
            }

            $allDeals = array_merge($catalog['deals'] ?? [], $catalog['shopDeals'] ?? []);
            foreach ($allDeals as $dealIndex => $dealRow) {
                $restaurant = $restaurants[$dealRow['restaurantSlug']] ?? null;

                if ($restaurant === null) {
                    continue;
                }

                Deal::query()->updateOrCreate(
                    ['key' => $dealRow['id']],
                    [
                        'title' => $dealRow['title'],
                        'subtitle' => $dealRow['subtitle'] ?? null,
                        'section' => $dealRow['section'] ?? 'food',
                        'restaurant_id' => $restaurant->id,
                        'tint_from' => $dealRow['tint'][0] ?? null,
                        'tint_to' => $dealRow['tint'][1] ?? null,
                        'emoji' => $dealRow['emoji'] ?? null,
                        'active' => true,
                        'position' => $dealIndex,
                    ]
                );
            }
        });
    }
}
