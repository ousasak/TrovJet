<?php

namespace Database\Seeders;

use App\Enums\Auth\UserRole;
use App\Enums\Catalog\CategoryKind;
use App\Enums\Catalog\CouponDiscountType;
use App\Enums\Catalog\DealSection;
use App\Enums\Catalog\RestaurantKind;
use App\Enums\Catalog\RestaurantStatus;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Category;
use App\Models\Catalog\City;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\Deal;
use App\Models\Catalog\ExchangeRate;
use App\Models\Catalog\Food;
use App\Models\Catalog\FoodAddon;
use App\Models\Catalog\FoodOptionChoice;
use App\Models\Catalog\FoodOptionGroup;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use App\Models\Customer\CustomerAddress;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderStatusHistory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Seeds the single primary store ("TrovJet") idempotently without
 * overwriting existing user credentials or creating duplicate shops/orders.
 *
 * Usage:
 *   php artisan db:seed
 *   php artisan db:seed --class=SingleShopSeeder
 */
class SingleShopSeeder extends Seeder
{
    public function run(): void
    {
        $imageMap = $this->loadImageMap();

        DB::transaction(function () use ($imageMap): void {
            // 1. Ensure city & categories exist
            $city = City::query()->firstOrCreate(
                ['name' => 'Phnom Penh'],
                ['position' => 0, 'active' => true]
            );

            $categoryDefinitions = [
                ['slug' => 'khmer', 'name' => 'Khmer', 'name_km' => 'ម្ហូបខ្មែរ', 'emoji' => '🍲', 'position' => 0],
                ['slug' => 'noodles', 'name' => 'Noodles', 'name_km' => 'គុយទាវ និងមី', 'emoji' => '🍜', 'position' => 1],
                ['slug' => 'drinks', 'name' => 'Drinks & Boba', 'name_km' => 'ភេសជ្ជៈ', 'emoji' => '🧋', 'position' => 2],
            ];

            $categoryIds = [];
            foreach ($categoryDefinitions as $cat) {
                $record = Category::query()->firstOrCreate(
                    ['slug' => $cat['slug']],
                    [
                        'name' => $cat['name'],
                        'name_km' => $cat['name_km'],
                        'emoji' => $cat['emoji'],
                        'kind' => CategoryKind::Cuisine->value,
                        'position' => $cat['position'],
                    ]
                );
                $categoryIds[] = $record->id;
            }

            // 2. Ensure exchange rate & coupons exist
            ExchangeRate::query()->firstOrCreate(
                [
                    'base_currency' => 'USD',
                    'quote_currency' => 'KHR',
                    'effective_from' => Carbon::parse('2026-01-01 00:00:00'),
                ],
                [
                    'rate' => (float) config('trovjet.khr_per_usd', 4100),
                    'active' => true,
                ]
            );

            $storeCoupon = Coupon::query()->updateOrCreate(
                ['code' => 'TROV15'],
                [
                    'description' => '15% off at TrovJet (min $5, max $4)',
                    'discount_type' => CouponDiscountType::Percent->value,
                    'value' => 15,
                    'minimum_order' => 5,
                    'maximum_discount' => 4,
                    'used_count' => 1,
                    'active' => true,
                ]
            );

            Coupon::query()->firstOrCreate(
                ['code' => 'FREEDEL'],
                [
                    'description' => 'Free delivery on orders over $5',
                    'discount_type' => CouponDiscountType::FreeDelivery->value,
                    'value' => 0,
                    'minimum_order' => 5,
                    'maximum_discount' => null,
                    'active' => true,
                ]
            );

            // 3. Create Store Owner, Cashier/POS Staff, and Customer accounts without overwriting passwords
            $owner = User::query()->firstOrCreate(
                ['email' => 'owner@gmail.com'],
                [
                    'name' => 'Sovann Meas',
                    'phone' => '+85512888001',
                    'role' => UserRole::RestaurantOwner->value,
                    'email_verified_at' => now(),
                    'password' => '12345678',
                ]
            );

            $staff = User::query()->firstOrCreate(
                ['email' => 'cashier@gmail.com'],
                [
                    'name' => 'Dara Sok (Cashier)',
                    'phone' => '+85512888002',
                    'role' => UserRole::RestaurantStaff->value,
                    'email_verified_at' => now(),
                    'password' => '12345678',
                ]
            );

            $customer = User::query()->firstOrCreate(
                ['email' => 'customer@gmail.com'],
                [
                    'name' => 'Bopha Chea',
                    'phone' => '+85512000002',
                    'role' => UserRole::Customer->value,
                    'email_verified_at' => now(),
                    'password' => '12345678',
                ]
            );

            // 4. Ensure single primary shop exists without overwriting admin edits on subsequent runs
            $existingShop = Restaurant::query()->where('is_primary', true)->first()
                ?? Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->first();
            if ($existingShop === null) {
                $restaurant = Restaurant::query()->create([
                    'slug' => 'sovann-khmer-kitchen',
                    'name' => 'TrovJet',
                    'kind' => RestaurantKind::Restaurant->value,
                    'status' => RestaurantStatus::Approved->value,
                    'is_primary' => true,
                    'description' => 'TrovJet (ត្រូវចិត្ត) — Fresh Khmer classics, noodle soups, and specialty coffee for delivery, pickup, and POS counter orders.',
                    'emoji' => '🍲',
                    'tint_from' => '#0F4C81',
                    'tint_to' => '#2563EB',
                    'logo_url' => null,
                    'rating' => 4.9,
                    'review_count' => 148,
                    'delivery_minutes' => 25,
                    'delivery_fee' => 1.00,
                    'minimum_order' => 3.00,
                    'service_fee' => 0.25,
                    'price_level' => 2,
                    'distance_km' => 1.10,
                    'is_open' => true,
                    'delivery_enabled' => true,
                    'pickup_enabled' => true,
                    'pos_enabled' => true,
                    'accepts_vouchers' => true,
                    'free_delivery_first_order' => true,
                    'promotion' => '15% off with TROV15',
                    'pickup_discount_percent' => 10,
                    'phone' => '[Placeholder] +855 00 000 000',
                    'email' => 'hello@trovjet.example',
                    'address' => '[Placeholder] Phnom Penh',
                    'city_id' => $city->id,
                    'owner_id' => $owner->id,
                    'opening_hours' => 'Daily 07:00 – 22:00',
                    'opening_time' => '07:00',
                    'closing_time' => '22:00',
                    'business_days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'],
                    'payment_methods' => ['cash', 'khqr', 'aba'],
                    'temporarily_closed' => false,
                    'enforce_opening_hours' => false,
                ]);
            } else {
                if (! $existingShop->is_primary) {
                    $existingShop->update(['is_primary' => true]);
                }
                $restaurant = $existingShop;
            }

            // Ensure no other restaurant claims is_primary
            Restaurant::query()
                ->where('id', '!=', $restaurant->id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);

            if ($staff->role === UserRole::RestaurantStaff && $staff->restaurant_id === null) {
                $staff->update(['restaurant_id' => $restaurant->id]);
            }

            $restaurant->categories()->syncWithoutDetaching($categoryIds);

            Deal::query()->firstOrCreate(
                ['key' => 'deal-sovann-opening'],
                [
                    'title' => 'Save 15% with TROV15',
                    'subtitle' => 'Fresh Khmer meals & drinks from TrovJet',
                    'restaurant_id' => $restaurant->id,
                    'section' => DealSection::Food->value,
                    'tint_from' => '#0F4C81',
                    'tint_to' => '#2563EB',
                    'emoji' => '🍲',
                    'active' => true,
                    'position' => 0,
                ]
            );

            // 5. Menu Categories & 12 Realistic Sample Foods
            $menuSpecs = [
                'Signature Khmer' => [
                    [
                        'slug' => 'sovann-khmer-kitchen--amok-trey',
                        'sku' => 'SKK-001',
                        'name' => 'Amok Trey (Fish Amok)',
                        'description' => 'Steamed coconut fish curry in banana leaf with fresh kroeung and jasmine rice.',
                        'price' => 5.50,
                        'discount_price' => null,
                        'emoji' => '🍲',
                        'image' => $imageMap['food-amok.png'],
                        'popular' => true,
                        'prep_minutes' => 15,
                        'option_groups' => [
                            [
                                'key' => 'portion',
                                'name' => 'Portion size',
                                'choices' => [
                                    ['key' => 'regular', 'name' => 'Regular', 'price_delta' => 0.00],
                                    ['key' => 'large', 'name' => 'Large', 'price_delta' => 1.50],
                                ],
                            ],
                            [
                                'key' => 'spice',
                                'name' => 'Spice level',
                                'choices' => [
                                    ['key' => 'mild', 'name' => 'Mild', 'price_delta' => 0.00],
                                    ['key' => 'medium', 'name' => 'Medium', 'price_delta' => 0.00],
                                    ['key' => 'spicy', 'name' => 'Spicy', 'price_delta' => 0.00],
                                ],
                            ],
                        ],
                        'addons' => [
                            ['key' => 'jasmine-rice', 'name' => 'Extra Jasmine Rice', 'price' => 0.50],
                            ['key' => 'fried-egg', 'name' => 'Crispy Fried Egg', 'price' => 0.50],
                        ],
                    ],
                    [
                        'slug' => 'sovann-khmer-kitchen--beef-lok-lak',
                        'sku' => 'SKK-002',
                        'name' => 'Kampot Pepper Beef Lok Lak',
                        'description' => 'Wok-seared tenderloin beef cubes with Kampot pepper lime dip and tomato rice.',
                        'price' => 6.50,
                        'discount_price' => 5.80,
                        'emoji' => '🥩',
                        'image' => $imageMap['food-lok-lak.png'],
                        'popular' => true,
                        'prep_minutes' => 15,
                        'option_groups' => [
                            [
                                'key' => 'doneness',
                                'name' => 'Beef doneness',
                                'choices' => [
                                    ['key' => 'medium', 'name' => 'Medium', 'price_delta' => 0.00],
                                    ['key' => 'well-done', 'name' => 'Well done', 'price_delta' => 0.00],
                                ],
                            ],
                        ],
                        'addons' => [
                            ['key' => 'fried-egg', 'name' => 'Fried Egg', 'price' => 0.50],
                            ['key' => 'extra-beef', 'name' => 'Extra Beef Portion', 'price' => 2.00],
                        ],
                    ],
                    [
                        'slug' => 'sovann-khmer-kitchen--bai-sach-chrouk',
                        'sku' => 'SKK-003',
                        'name' => 'Bai Sach Chrouk',
                        'description' => 'Charcoal-grilled marinated pork over broken rice with pickled vegetables and clear soup.',
                        'price' => 3.50,
                        'discount_price' => null,
                        'emoji' => '🍳',
                        'image' => $imageMap['food-breakfast.png'],
                        'popular' => false,
                        'prep_minutes' => 10,
                        'option_groups' => [
                            [
                                'key' => 'rice',
                                'name' => 'Rice style',
                                'choices' => [
                                    ['key' => 'broken', 'name' => 'Broken Rice', 'price_delta' => 0.00],
                                    ['key' => 'jasmine', 'name' => 'Jasmine Rice', 'price_delta' => 0.00],
                                ],
                            ],
                        ],
                        'addons' => [
                            ['key' => 'salted-egg', 'name' => 'Salted Egg', 'price' => 0.60],
                            ['key' => 'extra-pork', 'name' => 'Extra Grilled Pork', 'price' => 1.20],
                        ],
                    ],
                ],
                'Noodles & Soups' => [
                    [
                        'slug' => 'sovann-khmer-kitchen--kuy-teav-phnom-penh',
                        'sku' => 'SKK-004',
                        'name' => 'Kuy Teav Phnom Penh',
                        'description' => 'Rich pork and prawn broth rice noodle soup topped with minced pork, prawns, and herbs.',
                        'price' => 4.00,
                        'discount_price' => null,
                        'emoji' => '🍜',
                        'image' => $imageMap['food-noodles.png'],
                        'popular' => true,
                        'prep_minutes' => 12,
                        'option_groups' => [
                            [
                                'key' => 'style',
                                'name' => 'Serving style',
                                'choices' => [
                                    ['key' => 'soup', 'name' => 'With Broth (Soup)', 'price_delta' => 0.00],
                                    ['key' => 'dry', 'name' => 'Dry (Broth on Side)', 'price_delta' => 0.00],
                                ],
                            ],
                        ],
                        'addons' => [
                            ['key' => 'meatballs', 'name' => 'Beef Meatballs', 'price' => 1.00],
                            ['key' => 'fried-dough', 'name' => 'Crispy Breadstick', 'price' => 0.50],
                        ],
                    ],
                    [
                        'slug' => 'sovann-khmer-kitchen--nom-banh-chok',
                        'sku' => 'SKK-005',
                        'name' => 'Nom Banh Chok Samlor Khmer',
                        'description' => 'Traditional fermented rice noodles with fragrant green fish curry and crisp fresh greens.',
                        'price' => 3.25,
                        'discount_price' => null,
                        'emoji' => '🍜',
                        'image' => $imageMap['food-noodles.png'],
                        'popular' => false,
                        'prep_minutes' => 10,
                        'option_groups' => [],
                        'addons' => [
                            ['key' => 'extra-gravy', 'name' => 'Extra Fish Gravy', 'price' => 0.75],
                        ],
                    ],
                ],
                'Drinks & Desserts' => [
                    [
                        'slug' => 'sovann-khmer-kitchen--khmer-iced-coffee',
                        'sku' => 'SKK-006',
                        'name' => 'Phnom Penh Iced Coffee',
                        'description' => 'Slow-dripped dark roast coffee sweetened with condensed milk over crushed ice.',
                        'price' => 2.20,
                        'discount_price' => null,
                        'emoji' => '☕',
                        'image' => $imageMap['food-coffee.png'],
                        'popular' => true,
                        'prep_minutes' => 5,
                        'option_groups' => [
                            [
                                'key' => 'sweetness',
                                'name' => 'Sweetness',
                                'choices' => [
                                    ['key' => 'regular', 'name' => '100% Normal', 'price_delta' => 0.00],
                                    ['key' => 'less', 'name' => '70% Less Sweet', 'price_delta' => 0.00],
                                    ['key' => 'half', 'name' => '50% Half Sweet', 'price_delta' => 0.00],
                                ],
                            ],
                        ],
                        'addons' => [
                            ['key' => 'espresso-shot', 'name' => 'Extra Espresso Shot', 'price' => 0.80],
                        ],
                    ],
                    [
                        'slug' => 'sovann-khmer-kitchen--brown-sugar-boba',
                        'sku' => 'SKK-007',
                        'name' => 'Brown Sugar Boba Milk',
                        'description' => 'Fresh milk swirled with caramelized brown sugar syrup and warm tapioca pearls.',
                        'price' => 2.80,
                        'discount_price' => null,
                        'emoji' => '🧋',
                        'image' => $imageMap['food-boba.png'],
                        'popular' => false,
                        'prep_minutes' => 6,
                        'option_groups' => [
                            [
                                'key' => 'ice',
                                'name' => 'Ice level',
                                'choices' => [
                                    ['key' => 'normal', 'name' => 'Normal Ice', 'price_delta' => 0.00],
                                    ['key' => 'less', 'name' => 'Less Ice', 'price_delta' => 0.00],
                                ],
                            ],
                        ],
                        'addons' => [
                            ['key' => 'extra-boba', 'name' => 'Extra Boba Pearls', 'price' => 0.50],
                        ],
                    ],
                    [
                        'slug' => 'sovann-khmer-kitchen--mango-sticky-rice',
                        'sku' => 'SKK-008',
                        'name' => 'Sweet Mango Sticky Rice',
                        'description' => 'Ripe Keo Romeat mango served with warm coconut sticky rice and toasted sesame.',
                        'price' => 3.50,
                        'discount_price' => 3.00,
                        'emoji' => '🥭',
                        'image' => $imageMap['food-dessert.png'],
                        'popular' => false,
                        'prep_minutes' => 8,
                        'option_groups' => [],
                        'addons' => [],
                    ],
                    [
                        'slug' => 'sovann-khmer-kitchen--passion-iced-tea',
                        'sku' => 'SKK-009',
                        'name' => 'Fresh Passion Fruit Iced Tea',
                        'description' => 'Chilled jasmine green tea shaken with fresh local passion fruit pulp.',
                        'price' => 2.50,
                        'discount_price' => null,
                        'emoji' => '🍹',
                        'image' => $imageMap['food-boba.png'],
                        'popular' => false,
                        'prep_minutes' => 5,
                        'option_groups' => [],
                        'addons' => [],
                    ],
                ],
                'Grilled & Fried' => [
                    [
                        'slug' => 'sovann-khmer-kitchen--grilled-lemongrass-chicken',
                        'sku' => 'SKK-010',
                        'name' => 'Grilled Lemongrass Chicken & Rice',
                        'description' => 'Charcoal-grilled chicken marinated with aromatic Khmer lemongrass and steamed rice.',
                        'price' => 4.80,
                        'discount_price' => null,
                        'emoji' => '🍗',
                        'image' => $imageMap['food-bbq.png'],
                        'popular' => true,
                        'prep_minutes' => 15,
                        'option_groups' => [],
                        'addons' => [],
                    ],
                    [
                        'slug' => 'sovann-khmer-kitchen--crispy-fried-chicken-wings',
                        'sku' => 'SKK-011',
                        'name' => 'Kampot Pepper Fried Chicken Wings',
                        'description' => 'Golden crispy chicken wings tossed in roasted garlic and Kampot black pepper glaze.',
                        'price' => 4.50,
                        'discount_price' => null,
                        'emoji' => '🍗',
                        'image' => $imageMap['food-fried-chicken.png'],
                        'popular' => false,
                        'prep_minutes' => 12,
                        'option_groups' => [],
                        'addons' => [],
                    ],
                    [
                        'slug' => 'sovann-khmer-kitchen--fresh-spring-rolls',
                        'sku' => 'SKK-012',
                        'name' => 'Khmer Fresh Vegetable Spring Rolls',
                        'description' => 'Hand-wrapped rice paper rolls filled with seasonal herbs, glass noodles, and peanut dip.',
                        'price' => 3.00,
                        'discount_price' => null,
                        'emoji' => '🥗',
                        'image' => $imageMap['food-vegetarian.png'],
                        'popular' => false,
                        'prep_minutes' => 8,
                        'option_groups' => [],
                        'addons' => [],
                    ],
                ],
            ];

            /** @var array<string, Food> $foodsBySlug */
            $foodsBySlug = [];
            $mcPosition = 0;
            $foodPosition = 0;

            foreach ($menuSpecs as $categoryName => $items) {
                $menuCategory = MenuCategory::query()->firstOrCreate(
                    ['restaurant_id' => $restaurant->id, 'name' => $categoryName],
                    ['position' => $mcPosition++, 'active' => true]
                );

                foreach ($items as $item) {
                    $food = Food::query()->firstOrCreate(
                        ['slug' => $item['slug']],
                        [
                            'restaurant_id' => $restaurant->id,
                            'menu_category_id' => $menuCategory->id,
                            'sku' => $item['sku'],
                            'name' => $item['name'],
                            'description' => $item['description'],
                            'price' => $item['price'],
                            'discount_price' => $item['discount_price'],
                            'emoji' => $item['emoji'],
                            'image_url' => $item['image'],
                            'popular' => $item['popular'],
                            'available' => true,
                            'prep_minutes' => $item['prep_minutes'],
                            'position' => $foodPosition++,
                        ]
                    );

                    if ($food->wasRecentlyCreated) {
                        foreach ($item['option_groups'] as $gIndex => $groupSpec) {
                            $group = FoodOptionGroup::query()->create([
                                'food_id' => $food->id,
                                'key' => $groupSpec['key'],
                                'name' => $groupSpec['name'],
                                'required' => true,
                                'position' => $gIndex,
                            ]);

                            foreach ($groupSpec['choices'] as $cIndex => $choiceSpec) {
                                FoodOptionChoice::query()->create([
                                    'food_option_group_id' => $group->id,
                                    'key' => $choiceSpec['key'],
                                    'name' => $choiceSpec['name'],
                                    'price_delta' => $choiceSpec['price_delta'],
                                    'position' => $cIndex,
                                ]);
                            }
                        }

                        foreach ($item['addons'] as $aIndex => $addonSpec) {
                            FoodAddon::query()->create([
                                'food_id' => $food->id,
                                'key' => $addonSpec['key'],
                                'name' => $addonSpec['name'],
                                'price' => $addonSpec['price'],
                                'position' => $aIndex,
                            ]);
                        }
                    }

                    $foodsBySlug[$item['slug']] = $food;
                }
            }

            // 6. Customer Delivery Address
            $address = CustomerAddress::query()->firstOrCreate(
                [
                    'user_id' => $customer->id,
                    'label' => 'Home',
                ],
                [
                    'recipient_name' => 'Bopha Chea',
                    'phone' => '+85512000002',
                    'province' => 'Phnom Penh',
                    'city' => 'Phnom Penh',
                    'district' => 'Chamkar Mon',
                    'commune' => 'Toul Svay Prey 1',
                    'street' => 'St. 288',
                    'house_number' => 'No. 18',
                    'additional_info' => 'Blue gate near corner cafe',
                    'latitude' => 11.5476200,
                    'longitude' => 104.9163800,
                    'is_default' => true,
                ]
            );

            $addressSnapshot = [
                'id' => (string) $address->id,
                'label' => $address->label,
                'recipientName' => $address->recipient_name,
                'phone' => $address->phone,
                'province' => $address->province,
                'city' => $address->city,
                'district' => $address->district,
                'commune' => $address->commune,
                'street' => $address->street,
                'houseNumber' => $address->house_number,
                'additionalInfo' => $address->additional_info ?? '',
                'latitude' => $address->latitude,
                'longitude' => $address->longitude,
                'isDefault' => $address->is_default,
            ];

            // 7. Sample Selling Orders across Storefront Delivery, POS Counter Pickup, and Pending
            $amok = $foodsBySlug['sovann-khmer-kitchen--amok-trey'];
            $lokLak = $foodsBySlug['sovann-khmer-kitchen--beef-lok-lak'];
            $kuyTeav = $foodsBySlug['sovann-khmer-kitchen--kuy-teav-phnom-penh'];
            $coffee = $foodsBySlug['sovann-khmer-kitchen--khmer-iced-coffee'];

            $this->seedOrderIfMissing(
                orderNumber: 'F24-SOV-0001',
                restaurant: $restaurant,
                customer: $customer,
                coupon: $storeCoupon,
                attributes: [
                    'coupon_code' => $storeCoupon->code,
                    'customer_name' => $customer->name,
                    'customer_phone' => $customer->phone,
                    'channel' => OrderChannel::Storefront->value,
                    'fulfilment' => FulfilmentType::Delivery->value,
                    'payment_method' => PaymentMethod::Cash->value,
                    'payment_status' => PaymentStatus::Paid->value,
                    'status' => OrderStatus::Delivered->value,
                    'currency' => 'USD',
                    'exchange_rate' => 4100,
                    'subtotal' => 9.70,
                    'discount' => 1.46,
                    'delivery_fee' => 1.00,
                    'service_fee' => 0.25,
                    'total' => 9.49,
                    'paid_amount' => 10.00,
                    'change_amount' => 0.51,
                    'delivery_address' => $addressSnapshot,
                    'special_instructions' => 'Please include lime wedges and chili.',
                    'placed_at' => now()->subHours(3),
                ],
                items: [
                    [
                        'food' => $amok,
                        'unit_price' => 7.50,
                        'quantity' => 1,
                        'line_total' => 7.50,
                        'selections' => [
                            ['groupId' => 'portion', 'groupName' => 'Portion size', 'choiceId' => 'large', 'choiceName' => 'Large', 'priceDelta' => 1.50],
                            ['groupId' => 'spice', 'groupName' => 'Spice level', 'choiceId' => 'medium', 'choiceName' => 'Medium', 'priceDelta' => 0.00],
                        ],
                        'addons' => [
                            ['id' => 'jasmine-rice', 'name' => 'Extra Jasmine Rice', 'price' => 0.50],
                        ],
                        'note' => '',
                    ],
                    [
                        'food' => $coffee,
                        'unit_price' => 2.20,
                        'quantity' => 1,
                        'line_total' => 2.20,
                        'selections' => [
                            ['groupId' => 'sweetness', 'groupName' => 'Sweetness', 'choiceId' => 'less', 'choiceName' => '70% Less Sweet', 'priceDelta' => 0.00],
                        ],
                        'addons' => [],
                        'note' => 'Less ice',
                    ],
                ],
                timeline: [
                    ['status' => OrderStatus::Pending, 'actor' => $customer->id, 'note' => 'Customer placed storefront delivery order', 'at' => now()->subHours(3)],
                    ['status' => OrderStatus::Confirmed, 'actor' => $staff->id, 'note' => 'Confirmed by cashier', 'at' => now()->subHours(3)->addMinutes(2)],
                    ['status' => OrderStatus::Preparing, 'actor' => $staff->id, 'note' => 'Kitchen started preparation', 'at' => now()->subHours(3)->addMinutes(5)],
                    ['status' => OrderStatus::OutForDelivery, 'actor' => $staff->id, 'note' => 'Dispatched with rider', 'at' => now()->subHours(3)->addMinutes(18)],
                    ['status' => OrderStatus::Delivered, 'actor' => $owner->id, 'note' => 'Delivered and cash collected', 'at' => now()->subHours(2)->subMinutes(35)],
                ],
            );

            $this->seedOrderIfMissing(
                orderNumber: 'F24-SOV-0002',
                restaurant: $restaurant,
                customer: $customer,
                coupon: null,
                attributes: [
                    'coupon_code' => null,
                    'customer_name' => 'Walk-in Guest',
                    'customer_phone' => null,
                    'channel' => OrderChannel::Pos->value,
                    'fulfilment' => FulfilmentType::Pickup->value,
                    'payment_method' => PaymentMethod::Khqr->value,
                    'payment_status' => PaymentStatus::Paid->value,
                    'status' => OrderStatus::Preparing->value,
                    'currency' => 'USD',
                    'exchange_rate' => 4100,
                    'subtotal' => 10.30,
                    'discount' => 1.03,
                    'delivery_fee' => 0.00,
                    'service_fee' => 0.00,
                    'total' => 9.27,
                    'paid_amount' => 9.27,
                    'change_amount' => 0.00,
                    'delivery_address' => null,
                    'special_instructions' => 'POS Counter #2 - Pickup in 15 mins',
                    'placed_at' => now()->subMinutes(18),
                ],
                items: [
                    [
                        'food' => $lokLak,
                        'unit_price' => 6.30,
                        'quantity' => 1,
                        'line_total' => 6.30,
                        'selections' => [
                            ['groupId' => 'doneness', 'groupName' => 'Beef doneness', 'choiceId' => 'medium', 'choiceName' => 'Medium', 'priceDelta' => 0.00],
                        ],
                        'addons' => [
                            ['id' => 'fried-egg', 'name' => 'Fried Egg', 'price' => 0.50],
                        ],
                        'note' => '',
                    ],
                    [
                        'food' => $kuyTeav,
                        'unit_price' => 4.00,
                        'quantity' => 1,
                        'line_total' => 4.00,
                        'selections' => [
                            ['groupId' => 'style', 'groupName' => 'Serving style', 'choiceId' => 'soup', 'choiceName' => 'With Broth (Soup)', 'priceDelta' => 0.00],
                        ],
                        'addons' => [],
                        'note' => 'Extra spring onions',
                    ],
                ],
                timeline: [
                    ['status' => OrderStatus::Pending, 'actor' => $staff->id, 'note' => 'POS order created at counter', 'at' => now()->subMinutes(18)],
                    ['status' => OrderStatus::Confirmed, 'actor' => $staff->id, 'note' => 'KHQR payment verified', 'at' => now()->subMinutes(17)],
                    ['status' => OrderStatus::Preparing, 'actor' => $staff->id, 'note' => 'Cooking in kitchen', 'at' => now()->subMinutes(14)],
                ],
            );

            $this->seedOrderIfMissing(
                orderNumber: 'F24-SOV-0003',
                restaurant: $restaurant,
                customer: $customer,
                coupon: null,
                attributes: [
                    'coupon_code' => null,
                    'customer_name' => $customer->name,
                    'customer_phone' => $customer->phone,
                    'channel' => OrderChannel::Storefront->value,
                    'fulfilment' => FulfilmentType::Delivery->value,
                    'payment_method' => PaymentMethod::Cash->value,
                    'payment_status' => PaymentStatus::Unpaid->value,
                    'status' => OrderStatus::Pending->value,
                    'currency' => 'USD',
                    'exchange_rate' => 4100,
                    'subtotal' => 7.70,
                    'discount' => 0.00,
                    'delivery_fee' => 1.00,
                    'service_fee' => 0.25,
                    'total' => 8.95,
                    'delivery_address' => $addressSnapshot,
                    'special_instructions' => 'Call upon arrival at gate',
                    'placed_at' => now()->subMinutes(3),
                ],
                items: [
                    [
                        'food' => $amok,
                        'unit_price' => 5.50,
                        'quantity' => 1,
                        'line_total' => 5.50,
                        'selections' => [
                            ['groupId' => 'portion', 'groupName' => 'Portion size', 'choiceId' => 'regular', 'choiceName' => 'Regular', 'priceDelta' => 0.00],
                            ['groupId' => 'spice', 'groupName' => 'Spice level', 'choiceId' => 'mild', 'choiceName' => 'Mild', 'priceDelta' => 0.00],
                        ],
                        'addons' => [],
                        'note' => '',
                    ],
                    [
                        'food' => $coffee,
                        'unit_price' => 2.20,
                        'quantity' => 1,
                        'line_total' => 2.20,
                        'selections' => [
                            ['groupId' => 'sweetness', 'groupName' => 'Sweetness', 'choiceId' => 'regular', 'choiceName' => '100% Normal', 'priceDelta' => 0.00],
                        ],
                        'addons' => [],
                        'note' => '',
                    ],
                ],
                timeline: [
                    ['status' => OrderStatus::Pending, 'actor' => $customer->id, 'note' => 'Awaiting store confirmation', 'at' => now()->subMinutes(3)],
                ],
            );
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array{food: Food, unit_price: float, quantity: int, line_total: float, selections: list<array<string, mixed>>, addons: list<array<string, mixed>>, note: string}>  $items
     * @param  list<array{status: OrderStatus, actor: ?int, note: string, at: Carbon}>  $timeline
     */
    private function seedOrderIfMissing(
        string $orderNumber,
        Restaurant $restaurant,
        User $customer,
        ?Coupon $coupon,
        array $attributes,
        array $items,
        array $timeline,
    ): void {
        if (Order::query()->where('order_number', $orderNumber)->exists()) {
            return;
        }

        $order = Order::query()->create(array_merge($attributes, [
            'order_number' => $orderNumber,
            'restaurant_id' => $restaurant->id,
            'user_id' => $customer->id,
            'coupon_id' => $coupon?->id,
        ]));

        foreach ($items as $item) {
            OrderItem::query()->create([
                'order_id' => $order->id,
                'food_id' => $item['food']->id,
                'food_slug' => $item['food']->slug,
                'food_name' => $item['food']->name,
                'emoji' => $item['food']->emoji,
                'image_url' => $item['food']->image_url,
                'unit_price' => $item['unit_price'],
                'quantity' => $item['quantity'],
                'line_total' => $item['line_total'],
                'selections' => $item['selections'],
                'addons' => $item['addons'],
                'note' => $item['note'],
            ]);
        }

        foreach ($timeline as $entry) {
            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'status' => $entry['status']->value,
                'changed_by_user_id' => $entry['actor'],
                'note' => $entry['note'],
                'occurred_at' => $entry['at'],
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function loadImageMap(): array
    {
        $path = database_path('seeders/data/cloudinary_food_images.json');
        $cloudinary = File::exists($path) ? (json_decode(File::get($path), true) ?: []) : [];

        $filenames = [
            'food-amok.png',
            'food-lok-lak.png',
            'food-breakfast.png',
            'food-noodles.png',
            'food-coffee.png',
            'food-boba.png',
            'food-dessert.png',
            'food-bbq.png',
            'food-fried-chicken.png',
            'food-vegetarian.png',
        ];

        $map = [];
        foreach ($filenames as $filename) {
            $local = "/foods/white-bg/{$filename}";
            $map[$filename] = $cloudinary[$local] ?? $cloudinary[$filename] ?? $local;
        }

        return $map;
    }
}
