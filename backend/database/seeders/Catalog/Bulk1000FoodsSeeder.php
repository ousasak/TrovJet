<?php

namespace Database\Seeders\Catalog;

use App\Models\Catalog\Food;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

class Bulk1000FoodsSeeder extends Seeder
{
    private const TARGET = 1000;

    /**
     * @var list<array{0: string, 1: string, 2: string, 3: float, 4: string, 5: string}>
     */
    private const DISHES = [
        ['Fish Amok', 'Steamed coconut fish curry in banana leaf.', 'Khmer classics', 5.50, '🍲', 'amok'],
        ['Chicken Amok', 'Gentle coconut curry with chicken and kroeung.', 'Khmer classics', 5.00, '🍲', 'amok'],
        ['Prawn Amok', 'Amok with fresh prawns and lemongrass.', 'Khmer classics', 6.50, '🦐', 'amok'],
        ['Beef Lok Lak', 'Peppered beef cubes with lime-pepper dip.', 'Khmer classics', 5.90, '🥩', 'lok_lak'],
        ['Chicken Lok Lak', 'Wok-tossed chicken with Kampot pepper.', 'Khmer classics', 5.20, '🍗', 'lok_lak'],
        ['Samlor Korko', 'Traditional Cambodian mixed vegetable soup.', 'Khmer classics', 4.50, '🥣', 'amok'],
        ['Bai Sach Chrouk', 'Grilled pork with rice and pickles.', 'Breakfast', 3.50, '🍳', 'breakfast'],
        ['Nom Banh Chok', 'Khmer rice noodles with fish gravy.', 'Noodles', 3.20, '🍜', 'noodles'],
        ['Kuy Teav Phnom Penh', 'Pork broth rice noodle soup.', 'Noodles', 3.80, '🍜', 'noodles'],
        ['Beef Pho', 'Clear beef broth with flat rice noodles.', 'Noodles', 4.20, '🍜', 'noodles'],
        ['Chicken Pho', 'Light chicken noodle soup with herbs.', 'Noodles', 3.90, '🍜', 'noodles'],
        ['Pad Thai Prawn', 'Stir-fried rice noodles with prawns.', 'Thai', 5.50, '🍛', 'thai_curry'],
        ['Green Curry Chicken', 'Thai green curry with Thai basil.', 'Thai', 5.80, '🍛', 'thai_curry'],
        ['Red Curry Beef', 'Rich red curry with bamboo shoots.', 'Thai', 6.20, '🍛', 'thai_curry'],
        ['Tom Yum Goong', 'Spicy sour prawn soup.', 'Thai', 5.90, '🍜', 'noodles'],
        ['Som Tum', 'Green papaya salad with peanuts.', 'Thai', 3.80, '🥗', 'vegetarian'],
        ['Mango Sticky Rice', 'Sweet sticky rice with ripe mango.', 'Desserts', 3.50, '🥭', 'dessert'],
        ['Coconut Pudding', 'Chilled coconut milk pudding.', 'Desserts', 2.80, '🍮', 'dessert'],
        ['Chocolate Lava Cake', 'Warm cake with molten chocolate centre.', 'Desserts', 4.50, '🍰', 'dessert'],
        ['Tiramisu Cup', 'Coffee-soaked sponge dessert cup.', 'Desserts', 4.20, '🍰', 'dessert'],
        ['Classic Cheeseburger', 'Beef patty, cheddar, pickles, soft bun.', 'Burgers', 4.90, '🍔', 'burger'],
        ['Chicken Burger', 'Crispy chicken fillet burger.', 'Burgers', 4.50, '🍔', 'burger'],
        ['Double Smash Burger', 'Two smash patties with cheese.', 'Burgers', 6.50, '🍔', 'burger'],
        ['Spicy Chicken Burger', 'Crispy chicken with chilli mayo.', 'Burgers', 5.20, '🍔', 'burger'],
        ['Margherita Pizza', 'Tomato, mozzarella, fresh basil.', 'Pizza', 6.90, '🍕', 'pizza'],
        ['Pepperoni Pizza', 'Loaded pepperoni and mozzarella.', 'Pizza', 7.90, '🍕', 'pizza'],
        ['Seafood Pizza', 'Prawn, squid and mozzarella.', 'Pizza', 8.90, '🍕', 'pizza'],
        ['Hawaiian Pizza', 'Ham, pineapple and cheese.', 'Pizza', 7.50, '🍕', 'pizza'],
        ['BBQ Chicken Pizza', 'Smoky BBQ chicken pizza.', 'Pizza', 8.20, '🍕', 'pizza'],
        ['Brown Sugar Boba', 'Milk tea with brown sugar pearls.', 'Drinks', 2.80, '🧋', 'boba'],
        ['Matcha Latte', 'Ceremonial-grade matcha milk tea.', 'Drinks', 3.20, '🧋', 'boba'],
        ['Thai Milk Tea', 'Creamy Thai tea over ice.', 'Drinks', 2.50, '🧋', 'boba'],
        ['Passion Fruit Tea', 'Iced fruit tea with pulp.', 'Drinks', 2.60, '🧋', 'boba'],
        ['Iced Latte', 'Espresso with cold milk.', 'Coffee', 2.90, '☕', 'coffee'],
        ['Cappuccino', 'Espresso with steamed milk foam.', 'Coffee', 2.80, '☕', 'coffee'],
        ['Vietnamese Coffee', 'Strong drip coffee with condensed milk.', 'Coffee', 2.50, '☕', 'coffee'],
        ['Americano', 'Espresso with hot water.', 'Coffee', 2.20, '☕', 'coffee'],
        ['Korean BBQ Short Ribs', 'Marinated grilled galbi.', 'Korean', 9.90, '🥩', 'bbq'],
        ['Bulgogi Bowl', 'Sweet soy beef over rice.', 'Korean', 6.50, '🍖', 'bbq'],
        ['Bibimbap', 'Mixed rice bowl with egg and gochujang.', 'Korean', 5.90, '🥗', 'healthy'],
        ['Kimchi Fried Rice', 'Spicy kimchi rice with fried egg.', 'Korean', 4.80, '🍳', 'breakfast'],
        ['Salmon Nigiri Set', 'Fresh salmon nigiri platter.', 'Japanese', 8.50, '🍣', 'sushi'],
        ['California Roll', 'Crab stick, avocado cucumber roll.', 'Japanese', 5.50, '🍣', 'sushi'],
        ['Spicy Tuna Roll', 'Tuna roll with spicy mayo.', 'Japanese', 6.20, '🍣', 'sushi'],
        ['Chicken Teriyaki Bowl', 'Teriyaki chicken over steamed rice.', 'Japanese', 5.80, '🍱', 'healthy'],
        ['Ramen Tonkotsu', 'Pork bone broth ramen.', 'Japanese', 6.90, '🍜', 'noodles'],
        ['Crispy Fried Chicken', 'Golden fried chicken pieces.', 'Fried chicken', 5.50, '🍗', 'fried_chicken'],
        ['Chicken Wings (6)', 'Glazed chicken wings.', 'Fried chicken', 4.80, '🍗', 'fried_chicken'],
        ['Chicken Popcorn', 'Bite-size crispy chicken.', 'Fried chicken', 3.90, '🍗', 'fried_chicken'],
        ['Steamed Dumplings', 'Pork and chive dumplings.', 'Chinese', 4.20, '🥟', 'dumplings'],
        ['Xiao Long Bao', 'Soup dumplings with pork.', 'Chinese', 5.50, '🥟', 'dumplings'],
        ['Mapo Tofu', 'Sichuan spicy tofu with minced pork.', 'Chinese', 5.20, '🌶️', 'thai_curry'],
        ['Yangzhou Fried Rice', 'Classic Chinese fried rice.', 'Chinese', 4.00, '🍚', 'breakfast'],
        ['Char Siu Rice', 'BBQ pork roast over rice.', 'Chinese', 5.50, '🍖', 'bbq'],
        ['Caesar Salad', 'Romaine, parmesan, croutons.', 'Healthy', 4.50, '🥗', 'healthy'],
        ['Salmon Poke Bowl', 'Salmon, avocado, rice, edamame.', 'Healthy', 7.20, '🥗', 'healthy'],
        ['Quinoa Power Bowl', 'Quinoa, greens and roasted veg.', 'Healthy', 6.50, '🥗', 'healthy'],
        ['Avocado Toast', 'Smashed avocado on sourdough.', 'Breakfast', 4.20, '🥑', 'breakfast'],
        ['Eggs Benedict', 'Poached eggs, hollandaise, muffin.', 'Breakfast', 5.80, '🍳', 'breakfast'],
        ['Pancake Stack', 'Fluffy pancakes with maple syrup.', 'Breakfast', 4.50, '🥞', 'breakfast'],
        ['Tofu Buddha Bowl', 'Tofu, greens, grains and tahini.', 'Vegetarian', 5.90, '🥦', 'vegetarian'],
        ['Veggie Spring Rolls', 'Fresh rice paper rolls with herbs.', 'Vegetarian', 3.50, '🥗', 'vegetarian'],
        ['Mushroom Stir Fry', 'Mixed mushrooms with garlic sauce.', 'Vegetarian', 4.80, '🍄', 'vegetarian'],
        ['Butter Croissant', 'Flaky French-style croissant.', 'Bakery', 1.80, '🥐', 'bakery'],
        ['Baguette', 'Crispy Cambodian-French baguette.', 'Bakery', 1.20, '🥖', 'bakery'],
        ['Chocolate Donut', 'Soft donut with chocolate glaze.', 'Bakery', 1.50, '🍩', 'bakery'],
        ['Banana Bread Slice', 'Moist banana loaf slice.', 'Bakery', 2.00, '🍌', 'bakery'],
        ['Fresh Mango (1kg)', 'Keo Romeat mango season pack.', 'Grocery', 3.50, '🥭', 'grocery'],
        ['Mixed Salad Pack', 'Washed salad greens.', 'Grocery', 2.20, '🥬', 'grocery'],
        ['Farm Eggs (10)', 'Local free-range eggs.', 'Grocery', 2.80, '🥚', 'grocery'],
        ['Jasmine Rice 5kg', 'Premium Cambodian jasmine rice.', 'Grocery', 6.50, '🌾', 'grocery'],
        ['Chicken Satay', 'Grilled satay with peanut sauce.', 'Grilled', 4.50, '🍢', 'bbq'],
        ['Grilled Fish', 'Whole grilled fish with chilli dip.', 'Grilled', 7.50, '🐟', 'bbq'],
        ['Beef Skewers', 'Marinated beef skewers.', 'Grilled', 5.20, '🍢', 'bbq'],
        ['Laksa Bowl', 'Coconut curry noodle soup.', 'Noodles', 5.50, '🍜', 'noodles'],
        ['Wonton Noodle Soup', 'Clear broth with wonton and noodles.', 'Noodles', 4.50, '🍜', 'noodles'],
        ['Hainanese Chicken Rice', 'Poached chicken with fragrant rice.', 'Rice plates', 5.20, '🍗', 'healthy'],
        ['Nasi Goreng', 'Indonesian-style fried rice.', 'Rice plates', 4.50, '🍚', 'breakfast'],
        ['Garlic Butter Prawns', 'Prawns in garlic butter.', 'Seafood', 8.50, '🦐', 'lok_lak'],
        ['Crispy Soft Shell Crab', 'Fried soft shell crab.', 'Seafood', 7.90, '🦀', 'fried_chicken'],
        ['Lemon Cheesecake', 'Creamy lemon cheesecake slice.', 'Desserts', 4.00, '🍰', 'dessert'],
        ['Fresh Coconut Juice', 'Young coconut water with flesh.', 'Drinks', 2.00, '🥥', 'boba'],
        ['Smoothie Mango', 'Blended mango smoothie.', 'Drinks', 3.20, '🥭', 'boba'],
    ];

    /**
     * @var list<?string>
     */
    private const MODIFIERS = [
        null,
        'House Special',
        "Chef's Choice",
        'Signature',
        'Family Size',
        'Lunch Set',
        'Spicy',
        'Mild',
        'Extra Portion',
        'Premium',
        'Combo',
        'Value Pack',
        'Weekend Special',
        'Street Style',
        'Home Style',
        'Phnom Penh Style',
        'Siem Reap Style',
        'Large',
        'Regular',
        'Mini',
    ];

    public function run(): void
    {
        $restaurants = Restaurant::query()->orderBy('id')->get();

        if ($restaurants->isEmpty()) {
            throw new RuntimeException('No restaurants found. Run CatalogSeeder first.');
        }

        $cloudinaryMap = $this->loadCloudinaryMap();
        $imageByKey = $this->buildImageMap($cloudinaryMap);

        DB::transaction(function () use ($restaurants, $imageByKey): void {
            Food::query()->with('menuCategory')->chunkById(200, function ($foods) use ($imageByKey): void {
                foreach ($foods as $food) {
                    $desired = $this->imageForExisting($food, $imageByKey);

                    if ($food->image_url === $desired) {
                        continue;
                    }

                    if (str_starts_with((string) $food->image_url, 'http') && ! str_starts_with($desired, 'http')) {
                        continue;
                    }

                    $food->update(['image_url' => $desired]);
                }
            });

            $needed = self::TARGET - Food::query()->count();

            if ($needed <= 0) {
                return;
            }

            $existingSlugs = Food::query()->pluck('slug')->flip()->all();
            $menuCategoryCache = [];
            foreach (MenuCategory::query()->get(['id', 'restaurant_id', 'name']) as $mc) {
                $menuCategoryCache["{$mc->restaurant_id}|{$mc->name}"] = $mc->id;
            }
            $restaurantPositionCounters = Food::query()
                ->selectRaw('restaurant_id, COUNT(*) as cnt')
                ->groupBy('restaurant_id')
                ->pluck('cnt', 'restaurant_id')
                ->all();
            $restaurantMcCounters = MenuCategory::query()
                ->selectRaw('restaurant_id, COUNT(*) as cnt')
                ->groupBy('restaurant_id')
                ->pluck('cnt', 'restaurant_id')
                ->all();

            $created = 0;
            $index = 0;
            $restaurantCount = $restaurants->count();
            $dishCount = count(self::DISHES);
            $modifierCount = count(self::MODIFIERS);

            while ($created < $needed) {
                $restaurant = $restaurants[$index % $restaurantCount];
                $dish = self::DISHES[$index % $dishCount];
                $modifier = self::MODIFIERS[(int) floor($index / $dishCount) % $modifierCount];
                $variant = (int) floor($index / ($dishCount * $modifierCount)) + 1;

                [$name, $description, $categoryName, $price, $emoji, $imageKey] = $dish;
                $displayName = trim(implode(' ', array_filter([$modifier, $name])));
                if ($variant > 1) {
                    $displayName .= " #{$variant}";
                }

                $slug = "{$restaurant->slug}--".$this->slugify($displayName);

                if (! isset($existingSlugs[$slug])) {
                    $mcKey = "{$restaurant->id}|{$categoryName}";
                    if (! isset($menuCategoryCache[$mcKey])) {
                        $mcPosition = (int) ($restaurantMcCounters[$restaurant->id] ?? 0);
                        $menuCategory = MenuCategory::query()->create([
                            'restaurant_id' => $restaurant->id,
                            'name' => $categoryName,
                            'position' => $mcPosition,
                        ]);
                        $menuCategoryCache[$mcKey] = $menuCategory->id;
                        $restaurantMcCounters[$restaurant->id] = $mcPosition + 1;
                    }

                    $basePrice = round($price + (($index % 7) * 0.1), 2);
                    $discount = ($index % 11 === 0) ? round($basePrice * 0.85, 2) : null;
                    $position = (int) ($restaurantPositionCounters[$restaurant->id] ?? 0);

                    Food::query()->create([
                        'restaurant_id' => $restaurant->id,
                        'menu_category_id' => $menuCategoryCache[$mcKey],
                        'slug' => $slug,
                        'name' => $displayName,
                        'description' => $description,
                        'price' => $basePrice,
                        'discount_price' => $discount,
                        'emoji' => $emoji,
                        'popular' => $index % 17 === 0,
                        'available' => true,
                        'prep_minutes' => 10 + ($index % 4) * 5,
                        'position' => $position,
                        'image_url' => $imageByKey[$imageKey],
                    ]);

                    $existingSlugs[$slug] = true;
                    $restaurantPositionCounters[$restaurant->id] = $position + 1;
                    $created++;
                }

                $index++;
                if ($index > self::TARGET * 40) {
                    throw new RuntimeException('Could not generate enough unique foods.');
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    private function loadCloudinaryMap(): array
    {
        $path = database_path('seeders/data/cloudinary_food_images.json');

        if (! File::exists($path)) {
            return [];
        }

        $decoded = json_decode(File::get($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, string>  $cloudinaryMap
     * @return array<string, string>
     */
    private function buildImageMap(array $cloudinaryMap): array
    {
        $resolve = static function (string $filename) use ($cloudinaryMap): string {
            $local = "/foods/white-bg/{$filename}";

            return $cloudinaryMap[$local] ?? $cloudinaryMap[$filename] ?? $local;
        };

        return [
            'amok' => $resolve('food-amok.png'),
            'lok_lak' => $resolve('food-lok-lak.png'),
            'noodles' => $resolve('food-noodles.png'),
            'burger' => $resolve('food-burger.png'),
            'pizza' => $resolve('food-pizza.png'),
            'boba' => $resolve('food-boba.png'),
            'bbq' => $resolve('food-bbq.png'),
            'sushi' => $resolve('food-sushi.png'),
            'fried_chicken' => $resolve('food-fried-chicken.png'),
            'coffee' => $resolve('food-coffee.png'),
            'thai_curry' => $resolve('food-thai-curry.png'),
            'dumplings' => $resolve('food-dumplings.png'),
            'dessert' => $resolve('food-dessert.png'),
            'healthy' => $resolve('food-healthy.png'),
            'bakery' => $resolve('food-bakery.png'),
            'grocery' => $resolve('food-grocery.png'),
            'breakfast' => $resolve('food-breakfast.png'),
            'vegetarian' => $resolve('food-vegetarian.png'),
            'fries' => $resolve('food-fries.png'),
        ];
    }

    /**
     * @param  array<string, string>  $imageByKey
     */
    private function imageForExisting(Food $food, array $imageByKey): string
    {
        $text = strtolower(trim($food->name.' '.($food->menuCategory?->name ?? '')));

        $key = match (true) {
            preg_match('/amok|korko|khmer/', $text) === 1 => 'amok',
            preg_match('/lok lak|lok-lak/', $text) === 1 => 'lok_lak',
            preg_match('/noodle|pho|kuy|ramen|laksa|wonton/', $text) === 1 => 'noodles',
            preg_match('/burger/', $text) === 1 => 'burger',
            preg_match('/pizza/', $text) === 1 => 'pizza',
            preg_match('/boba|milk tea|tea|smoothie|juice|drink/', $text) === 1 => 'boba',
            preg_match('/bbq|grill|satay|galbi|bulgogi|skew/', $text) === 1 => 'bbq',
            preg_match('/sushi|nigiri|roll|sashimi/', $text) === 1 => 'sushi',
            preg_match('/fried chicken|wing|crispy chicken/', $text) === 1 => 'fried_chicken',
            preg_match('/coffee|latte|cappuccino|americano|espresso/', $text) === 1 => 'coffee',
            preg_match('/curry|pad thai|tom yum|thai/', $text) === 1 => 'thai_curry',
            preg_match('/dumpling|bao|wonton/', $text) === 1 => 'dumplings',
            preg_match('/dessert|cake|pudding|mango sticky|cheesecake|tiramisu/', $text) === 1 => 'dessert',
            preg_match('/salad|poke|healthy|quinoa|bowl/', $text) === 1 => 'healthy',
            preg_match('/croissant|baguette|bakery|donut|bread/', $text) === 1 => 'bakery',
            preg_match('/grocery|egg|rice 5|mango \(1|shampoo|market/', $text) === 1 => 'grocery',
            preg_match('/breakfast|pancake|benedict|toast|bai sach/', $text) === 1 => 'breakfast',
            preg_match('/veg|tofu|vegetarian|buddha/', $text) === 1 => 'vegetarian',
            default => 'healthy',
        };

        return $imageByKey[$key];
    }

    private function slugify(string $value): string
    {
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($value)) ?? '';

        return trim($slug, '-');
    }
}
