<?php

namespace Database\Seeders;

use App\Enums\Auth\StaffRole;
use App\Enums\Auth\UserRole;
use App\Enums\Catalog\CategoryKind;
use App\Enums\Catalog\CouponDiscountType;
use App\Enums\Catalog\DealSection;
use App\Enums\Catalog\RestaurantKind;
use App\Enums\Catalog\RestaurantStatus;
use App\Enums\Inventory\InventoryLocationType;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Enums\Order\PaymentTransactionStatus;
use App\Enums\Table\TableShape;
use App\Enums\Table\TableStatus;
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
use App\Models\Delivery\Delivery;
use App\Models\Delivery\DeliveryAssignment;
use App\Models\Delivery\DeliveryCodCollection;
use App\Models\Delivery\DeliveryZone;
use App\Models\Delivery\DriverProfile;
use App\Models\Inventory\Expense;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\InventoryLocation;
use App\Models\Inventory\Recipe;
use App\Models\Inventory\Supplier;
use App\Models\Loyalty\LoyaltyReward;
use App\Models\Order\CashRegister;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderPayment;
use App\Models\Order\OrderStatusHistory;
use App\Models\Promotion\Promotion;
use App\Models\Table\DiningTable;
use App\Models\Table\RestaurantFloor;
use App\Services\Delivery\DeliveryDispatchService;
use App\Services\Inventory\ExpenseService;
use App\Services\Inventory\IngredientService;
use App\Services\Inventory\InventoryLedgerService;
use App\Services\Inventory\RecipeService;
use App\Services\Inventory\SupplierService;
use App\Services\Inventory\UnitConversionService;
use App\Services\Kds\KdsService;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Promotion\ComboService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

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

            $waiter = User::query()->firstOrCreate(
                ['email' => 'waiter@gmail.com'],
                [
                    'name' => 'Vannak Keo (Waiter)',
                    'phone' => '+85512888003',
                    'role' => UserRole::RestaurantStaff->value,
                    'staff_role' => StaffRole::Waiter->value,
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
                    'dine_in_enabled' => true,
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
            if ($waiter->role === UserRole::RestaurantStaff && $waiter->restaurant_id === null) {
                $waiter->update(['restaurant_id' => $restaurant->id, 'staff_role' => $waiter->staff_role ?? StaffRole::Waiter->value]);
            }

            // Ensure default Restaurant Floors & Dining Tables exist
            $groundFloor = RestaurantFloor::query()->firstOrCreate(
                ['restaurant_id' => $restaurant->id, 'name' => 'Ground Floor'],
                ['name_km' => 'ជាន់ផ្ទាល់ដី', 'description' => 'Main dining hall', 'sort_order' => 0, 'is_active' => true]
            );
            $vipFloor = RestaurantFloor::query()->firstOrCreate(
                ['restaurant_id' => $restaurant->id, 'name' => 'VIP Room'],
                ['name_km' => 'បន្ទប់ VIP', 'description' => 'Private & group dining suites', 'sort_order' => 1, 'is_active' => true]
            );

            $tableSpecs = [
                ['floor' => $groundFloor, 'num' => 'A01', 'label' => 'Window 4-Top', 'cap' => 4, 'shape' => TableShape::Square->value, 'x' => 40, 'y' => 40, 'w' => 120, 'h' => 120],
                ['floor' => $groundFloor, 'num' => 'A02', 'label' => 'Cafe 2-Top', 'cap' => 2, 'shape' => TableShape::Round->value, 'x' => 200, 'y' => 40, 'w' => 105, 'h' => 105],
                ['floor' => $groundFloor, 'num' => 'A03', 'label' => 'Center 4-Top', 'cap' => 4, 'shape' => TableShape::Square->value, 'x' => 350, 'y' => 40, 'w' => 120, 'h' => 120],
                ['floor' => $groundFloor, 'num' => 'A04', 'label' => 'Family Table', 'cap' => 6, 'shape' => TableShape::Rectangle->value, 'x' => 40, 'y' => 210, 'w' => 180, 'h' => 115],
                ['floor' => $groundFloor, 'num' => 'A05', 'label' => 'Corner Booth', 'cap' => 4, 'shape' => TableShape::Round->value, 'x' => 260, 'y' => 210, 'w' => 120, 'h' => 120],
                ['floor' => $vipFloor, 'num' => 'B01', 'label' => 'VIP Suite 1', 'cap' => 8, 'shape' => TableShape::Group->value, 'x' => 50, 'y' => 50, 'w' => 200, 'h' => 130],
                ['floor' => $vipFloor, 'num' => 'B02', 'label' => 'VIP Round', 'cap' => 6, 'shape' => TableShape::Round->value, 'x' => 300, 'y' => 50, 'w' => 140, 'h' => 140],
            ];

            foreach ($tableSpecs as $spec) {
                DiningTable::query()->firstOrCreate(
                    ['restaurant_id' => $restaurant->id, 'table_number' => $spec['num']],
                    [
                        'floor_id' => $spec['floor']->id,
                        'display_label' => $spec['label'],
                        'capacity' => $spec['cap'],
                        'shape' => $spec['shape'],
                        'status' => TableStatus::Available->value,
                        'position_x' => $spec['x'],
                        'position_y' => $spec['y'],
                        'width' => $spec['w'],
                        'height' => $spec['h'],
                        'rotation' => 0,
                        'is_active' => true,
                        'qr_token' => 'TBL-SEED-'.$spec['num'],
                    ]
                );
            }

            // Ensure default Kitchen Stations & Cash Registers exist
            $stations = app(KdsService::class)->ensureDefaultStations($restaurant)->keyBy('code');
            $kitchenStation = $stations->get('kitchen');
            $beverageStation = $stations->get('beverage');
            $dessertStation = $stations->get('dessert');

            CashRegister::query()->firstOrCreate(
                ['restaurant_id' => $restaurant->id, 'code' => 'REG-01'],
                ['name' => 'Main Counter', 'is_active' => true]
            );
            CashRegister::query()->firstOrCreate(
                ['restaurant_id' => $restaurant->id, 'code' => 'REG-02'],
                ['name' => 'Counter #2', 'is_active' => true]
            );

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
                $defaultCategoryStation = $categoryName === 'Drinks & Desserts'
                    ? $beverageStation?->id
                    : $kitchenStation?->id;

                $menuCategory = MenuCategory::query()->firstOrCreate(
                    ['restaurant_id' => $restaurant->id, 'name' => $categoryName],
                    ['position' => $mcPosition++, 'active' => true, 'kitchen_station_id' => $defaultCategoryStation]
                );

                if ($menuCategory->kitchen_station_id === null && $defaultCategoryStation !== null) {
                    $menuCategory->update(['kitchen_station_id' => $defaultCategoryStation]);
                }

                foreach ($items as $item) {
                    $itemStationId = str_contains($item['slug'], 'mango-sticky-rice')
                        ? $dessertStation?->id
                        : null;

                    $food = Food::query()->firstOrCreate(
                        ['slug' => $item['slug']],
                        [
                            'restaurant_id' => $restaurant->id,
                            'menu_category_id' => $menuCategory->id,
                            'kitchen_station_id' => $itemStationId,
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

            $this->seedPhase4InventoryAndRecipes($restaurant);
            $this->seedPhase5Features($restaurant, $customer, $owner, $amok, $coffee);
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

        // Seed matching KDS ticket and payment ledger record for seeded orders
        app(KdsService::class)->syncTicketForOrder($order);

        if ($order->payment_status === PaymentStatus::Paid && ! OrderPayment::query()->where('order_id', $order->id)->exists()) {
            $method = $order->payment_method instanceof PaymentMethod ? $order->payment_method : PaymentMethod::from((string) $order->payment_method);
            OrderPayment::query()->create([
                'payment_number' => 'PAY-SEED-'.substr($orderNumber, -4),
                'order_id' => $order->id,
                'restaurant_id' => $restaurant->id,
                'payment_method' => $method->value,
                'provider' => $method === PaymentMethod::Cash ? 'cash' : 'bakong_khqr',
                'payment_reference' => 'SEED-'.$orderNumber,
                'amount' => (float) $order->total,
                'tendered_amount' => $order->paid_amount ?? (float) $order->total,
                'change_amount' => $order->change_amount ?? 0,
                'currency' => 'USD',
                'exchange_rate_snapshot' => (float) ($order->exchange_rate ?: 4100),
                'amount_khr' => round(((float) $order->total * (float) ($order->exchange_rate ?: 4100)) / 100) * 100,
                'status' => PaymentTransactionStatus::Paid->value,
                'refunded_amount' => 0,
                'paid_at' => $order->placed_at ?? now(),
                'verified_at' => $order->placed_at ?? now(),
                'verification_note' => 'Seeded verified payment',
            ]);
        }
    }

    private function seedPhase4InventoryAndRecipes(Restaurant $restaurant): void
    {
        $actor = User::query()
            ->whereIn('role', ['restaurant_owner', 'admin'])
            ->orderBy('id')
            ->first();

        if ($actor === null) {
            return;
        }

        $unitSvc = app(UnitConversionService::class);
        $ingSvc = app(IngredientService::class);
        $supSvc = app(SupplierService::class);
        $recipeSvc = app(RecipeService::class);
        $expenseSvc = app(ExpenseService::class);

        $units = $unitSvc->ensureSystemDefaults()->keyBy(static fn ($u) => strtolower((string) $u->code));
        $categories = $ingSvc->ensureDefaultCategories($restaurant)->keyBy('code');
        $defaultLocation = app(InventoryLedgerService::class)->ensureDefaultLocation($restaurant);
        $expenseCategories = $expenseSvc->ensureDefaultCategories($restaurant)->keyBy('code');

        InventoryLocation::query()->firstOrCreate(
            ['restaurant_id' => $restaurant->id, 'code' => 'KITCHEN-LINE'],
            [
                'name' => 'Kitchen Prep Line',
                'name_km' => 'ផ្នែករៀបចំផ្ទះបាយ',
                'type' => InventoryLocationType::Kitchen->value,
                'is_default' => false,
                'is_active' => true,
            ]
        );

        $suppliers = [];
        $supplierDefs = [
            'SUP-MKT01' => [
                'code' => 'SUP-MKT01',
                'name' => 'Phnom Penh Fresh Market Co.',
                'contact_person' => 'Sokha Pich',
                'phone' => '+855 12 456 789',
                'email' => 'sokha@freshmarket.kh',
                'address' => 'Orussey Market Street, Phnom Penh',
                'payment_terms' => 'Net 7 Days',
            ],
            'SUP-DRY02' => [
                'code' => 'SUP-DRY02',
                'name' => 'Kandal Agro & Dry Supply',
                'contact_person' => 'Dara Meas',
                'phone' => '+855 17 889 234',
                'email' => 'orders@kandalagro.kh',
                'address' => 'National Road 2, Ta Khmau, Kandal',
                'payment_terms' => 'Net 15 Days',
            ],
        ];

        foreach ($supplierDefs as $code => $def) {
            $existing = Supplier::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('code', $code)
                ->first();

            $suppliers[$code] = $existing ?? $supSvc->createSupplier($actor, array_merge($def, [
                'restaurant_slug' => $restaurant->slug,
            ]));
        }

        $ingredientDefs = [
            ['sku' => 'ING-RICE-01', 'cat' => 'dry_goods', 'name' => 'Jasmine Rice', 'name_km' => 'អង្ករផ្កាម្លិះ', 'base' => 'kg', 'purchase' => 'bag', 'factor' => 25, 'cost' => 1.40, 'min' => 25, 'reorder' => 50, 'stock' => 150, 'loc' => 'Dry Pantry A1', 'sup' => 'SUP-DRY02', 'exp' => false, 'batch' => false],
            ['sku' => 'ING-FISH-02', 'cat' => 'seafood', 'name' => 'Mekong Catfish Fillet', 'name_km' => 'សាច់ត្រីប្រាហ្វីឡេ', 'base' => 'kg', 'purchase' => 'kg', 'factor' => null, 'cost' => 4.80, 'min' => 10, 'reorder' => 20, 'stock' => 80, 'loc' => 'Chiller 1', 'sup' => 'SUP-MKT01', 'exp' => true, 'batch' => true],
            ['sku' => 'ING-BEEF-03', 'cat' => 'meat', 'name' => 'Cambodian Beef Tenderloin', 'name_km' => 'សាច់គោសុទ្ធ', 'base' => 'kg', 'purchase' => 'kg', 'factor' => null, 'cost' => 9.50, 'min' => 10, 'reorder' => 20, 'stock' => 90, 'loc' => 'Chiller 1', 'sup' => 'SUP-MKT01', 'exp' => true, 'batch' => true],
            ['sku' => 'ING-PORK-04', 'cat' => 'meat', 'name' => 'Pork Shoulder', 'name_km' => 'សាច់ជ្រូកស្មា', 'base' => 'kg', 'purchase' => 'kg', 'factor' => null, 'cost' => 5.20, 'min' => 10, 'reorder' => 20, 'stock' => 100, 'loc' => 'Chiller 1', 'sup' => 'SUP-MKT01', 'exp' => true, 'batch' => true],
            ['sku' => 'ING-CHICK-05', 'cat' => 'meat', 'name' => 'Chicken Breast & Wings', 'name_km' => 'សាច់មាន់ និងស្លាបមាន់', 'base' => 'kg', 'purchase' => 'kg', 'factor' => null, 'cost' => 3.60, 'min' => 12, 'reorder' => 25, 'stock' => 120, 'loc' => 'Chiller 1', 'sup' => 'SUP-MKT01', 'exp' => true, 'batch' => false],
            ['sku' => 'ING-EGG-06', 'cat' => 'dairy', 'name' => 'Duck & Chicken Eggs', 'name_km' => 'ស៊ុតមាន់/ទា', 'base' => 'pcs', 'purchase' => 'tray', 'factor' => 30, 'cost' => 0.14, 'min' => 60, 'reorder' => 120, 'stock' => 600, 'loc' => 'Cold Room B', 'sup' => 'SUP-MKT01', 'exp' => true, 'batch' => false],
            ['sku' => 'ING-NOODLE-07', 'cat' => 'dry_goods', 'name' => 'Fresh Rice Noodles', 'name_km' => 'គុយទាវស្រស់', 'base' => 'kg', 'purchase' => 'pack', 'factor' => 5, 'cost' => 1.60, 'min' => 10, 'reorder' => 25, 'stock' => 90, 'loc' => 'Dry Pantry A2', 'sup' => 'SUP-MKT01', 'exp' => false, 'batch' => false],
            ['sku' => 'ING-OIL-08', 'cat' => 'dry_goods', 'name' => 'Vegetable Cooking Oil', 'name_km' => 'ប្រេងឆា', 'base' => 'l', 'purchase' => 'bottle', 'factor' => 2, 'cost' => 2.10, 'min' => 10, 'reorder' => 20, 'stock' => 80, 'loc' => 'Dry Pantry B1', 'sup' => 'SUP-DRY02', 'exp' => false, 'batch' => false],
            ['sku' => 'ING-COCO-09', 'cat' => 'dairy', 'name' => 'Fresh Coconut Milk', 'name_km' => 'ខ្ទិះដូងស្រស់', 'base' => 'ml', 'purchase' => 'carton', 'factor' => 1000, 'cost' => 0.0028, 'min' => 3000, 'reorder' => 6000, 'stock' => 40000, 'loc' => 'Dry Pantry B2', 'sup' => 'SUP-DRY02', 'exp' => true, 'batch' => false],
            ['sku' => 'ING-PEPPER-10', 'cat' => 'seasonings', 'name' => 'Kampot Black Pepper & Spices', 'name_km' => 'ម្រេចកំពត និងគ្រឿងទេស', 'base' => 'g', 'purchase' => 'kg', 'factor' => null, 'cost' => 0.0180, 'min' => 1000, 'reorder' => 2500, 'stock' => 15000, 'loc' => 'Spice Rack', 'sup' => 'SUP-DRY02', 'exp' => false, 'batch' => false],
            ['sku' => 'ING-HERB-11', 'cat' => 'vegetables', 'name' => 'Kroeung & Fresh Herbs', 'name_km' => 'គ្រឿងបុក និងជីរស្រស់', 'base' => 'g', 'purchase' => 'kg', 'factor' => null, 'cost' => 0.0040, 'min' => 2000, 'reorder' => 4000, 'stock' => 25000, 'loc' => 'Produce Chiller', 'sup' => 'SUP-MKT01', 'exp' => false, 'batch' => false],
            ['sku' => 'ING-COFFEE-12', 'cat' => 'beverages', 'name' => 'Mondulkiri Roasted Coffee Beans', 'name_km' => 'គ្រាប់កាហ្វេមណ្ឌលគិរី', 'base' => 'g', 'purchase' => 'bag', 'factor' => 1000, 'cost' => 0.0160, 'min' => 2000, 'reorder' => 4000, 'stock' => 20000, 'loc' => 'Bar Counter', 'sup' => 'SUP-DRY02', 'exp' => false, 'batch' => false],
            ['sku' => 'ING-MILK-13', 'cat' => 'dairy', 'name' => 'Fresh Dairy Milk', 'name_km' => 'ទឹកដោះគោស្រស់', 'base' => 'ml', 'purchase' => 'carton', 'factor' => 1000, 'cost' => 0.0022, 'min' => 4000, 'reorder' => 8000, 'stock' => 45000, 'loc' => 'Bar Chiller', 'sup' => 'SUP-DRY02', 'exp' => true, 'batch' => false],
            ['sku' => 'ING-COND-14', 'cat' => 'dairy', 'name' => 'Sweetened Condensed Milk', 'name_km' => 'ទឹកដោះគោខាប់', 'base' => 'ml', 'purchase' => 'carton', 'factor' => 1000, 'cost' => 0.0032, 'min' => 3000, 'reorder' => 6000, 'stock' => 30000, 'loc' => 'Bar Pantry', 'sup' => 'SUP-DRY02', 'exp' => false, 'batch' => false],
            ['sku' => 'ING-MANGO-15', 'cat' => 'fruits', 'name' => 'Ripe Keo Romeat Mango', 'name_km' => 'ស្វាយកែវរមៀតទុំ', 'base' => 'kg', 'purchase' => 'kg', 'factor' => null, 'cost' => 1.80, 'min' => 5, 'reorder' => 20, 'stock' => 14, 'loc' => 'Produce Chiller', 'sup' => 'SUP-MKT01', 'exp' => true, 'batch' => false],
            ['sku' => 'ING-CUP-16', 'cat' => 'packaging', 'name' => 'Takeaway Cup & Lid Set', 'name_km' => 'កែវប្លាស្ទិក និងគម្រប', 'base' => 'pcs', 'purchase' => 'pack', 'factor' => 50, 'cost' => 0.0700, 'min' => 100, 'reorder' => 200, 'stock' => 1000, 'loc' => 'Packaging Shelf', 'sup' => 'SUP-DRY02', 'exp' => false, 'batch' => false],
        ];

        $ingredientsBySku = [];
        foreach ($ingredientDefs as $def) {
            $existingIng = Ingredient::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('sku', $def['sku'])
                ->first();

            if ($existingIng !== null) {
                $ingredientsBySku[$def['sku']] = $existingIng;

                continue;
            }

            $cat = $categories[$def['cat']] ?? $categories->first();
            $baseUnit = $units[$def['base']];
            $purchaseUnit = $units[$def['purchase']] ?? $baseUnit;
            $supplier = $suppliers[$def['sup']] ?? null;

            $ingredientsBySku[$def['sku']] = $ingSvc->createIngredient($actor, [
                'restaurant_slug' => $restaurant->slug,
                'ingredient_category_id' => $cat->id,
                'sku' => $def['sku'],
                'name' => $def['name'],
                'name_en' => $def['name'],
                'name_km' => $def['name_km'],
                'base_unit_id' => $baseUnit->id,
                'purchase_unit_id' => $purchaseUnit->id,
                'purchase_conversion_factor' => $def['factor'],
                'preferred_supplier_id' => $supplier?->id,
                'default_location_id' => $defaultLocation->id,
                'storage_location' => $def['loc'],
                'minimum_stock' => $def['min'],
                'reorder_level' => $def['reorder'],
                'average_unit_cost' => $def['cost'],
                'initial_stock' => $def['stock'],
                'initial_stock_unit_id' => $baseUnit->id,
                'initial_expiry_date' => $def['exp'] ? now()->addDays(7)->toDateString() : null,
                'initial_batch_number' => $def['batch'] ? 'SEED-LOT-01' : null,
                'track_expiry' => $def['exp'],
                'track_batch' => $def['batch'],
            ]);
        }

        $foodsBySlug = Food::query()->where('restaurant_id', $restaurant->id)->get()->keyBy('slug');
        $recipeDefs = [
            'sovann-khmer-kitchen--amok-trey' => [
                'name' => 'Amok Trey Standard Recipe',
                'items' => [
                    ['sku' => 'ING-FISH-02', 'qty' => 220, 'unit' => 'g', 'waste' => 5],
                    ['sku' => 'ING-COCO-09', 'qty' => 120, 'unit' => 'ml', 'waste' => 0],
                    ['sku' => 'ING-HERB-11', 'qty' => 35, 'unit' => 'g', 'waste' => 8],
                    ['sku' => 'ING-EGG-06', 'qty' => 1, 'unit' => 'pcs', 'waste' => 0],
                    ['sku' => 'ING-RICE-01', 'qty' => 180, 'unit' => 'g', 'waste' => 0],
                ],
            ],
            'sovann-khmer-kitchen--beef-lok-lak' => [
                'name' => 'Kampot Pepper Beef Lok Lak Recipe',
                'items' => [
                    ['sku' => 'ING-BEEF-03', 'qty' => 200, 'unit' => 'g', 'waste' => 5],
                    ['sku' => 'ING-RICE-01', 'qty' => 200, 'unit' => 'g', 'waste' => 0],
                    ['sku' => 'ING-PEPPER-10', 'qty' => 12, 'unit' => 'g', 'waste' => 0],
                    ['sku' => 'ING-OIL-08', 'qty' => 25, 'unit' => 'ml', 'waste' => 0],
                    ['sku' => 'ING-EGG-06', 'qty' => 1, 'unit' => 'pcs', 'waste' => 0],
                ],
            ],
            'sovann-khmer-kitchen--bai-sach-chrouk' => [
                'name' => 'Bai Sach Chrouk Breakfast Recipe',
                'items' => [
                    ['sku' => 'ING-PORK-04', 'qty' => 160, 'unit' => 'g', 'waste' => 5],
                    ['sku' => 'ING-RICE-01', 'qty' => 220, 'unit' => 'g', 'waste' => 0],
                    ['sku' => 'ING-EGG-06', 'qty' => 1, 'unit' => 'pcs', 'waste' => 0],
                    ['sku' => 'ING-HERB-11', 'qty' => 20, 'unit' => 'g', 'waste' => 5],
                ],
            ],
            'sovann-khmer-kitchen--kuy-teav-phnom-penh' => [
                'name' => 'Kuy Teav Phnom Penh Recipe',
                'items' => [
                    ['sku' => 'ING-NOODLE-07', 'qty' => 180, 'unit' => 'g', 'waste' => 2],
                    ['sku' => 'ING-PORK-04', 'qty' => 100, 'unit' => 'g', 'waste' => 5],
                    ['sku' => 'ING-HERB-11', 'qty' => 25, 'unit' => 'g', 'waste' => 5],
                ],
            ],
            'sovann-khmer-kitchen--khmer-iced-coffee' => [
                'name' => 'Phnom Penh Iced Coffee Recipe',
                'items' => [
                    ['sku' => 'ING-COFFEE-12', 'qty' => 22, 'unit' => 'g', 'waste' => 0],
                    ['sku' => 'ING-COND-14', 'qty' => 45, 'unit' => 'ml', 'waste' => 0],
                    ['sku' => 'ING-MILK-13', 'qty' => 60, 'unit' => 'ml', 'waste' => 0],
                    ['sku' => 'ING-CUP-16', 'qty' => 1, 'unit' => 'pcs', 'waste' => 0],
                ],
            ],
            'sovann-khmer-kitchen--brown-sugar-boba' => [
                'name' => 'Brown Sugar Boba Milk Recipe',
                'items' => [
                    ['sku' => 'ING-MILK-13', 'qty' => 220, 'unit' => 'ml', 'waste' => 0],
                    ['sku' => 'ING-COND-14', 'qty' => 25, 'unit' => 'ml', 'waste' => 0],
                    ['sku' => 'ING-CUP-16', 'qty' => 1, 'unit' => 'pcs', 'waste' => 0],
                ],
            ],
            'sovann-khmer-kitchen--grilled-lemongrass-chicken' => [
                'name' => 'Grilled Lemongrass Chicken & Rice Recipe',
                'items' => [
                    ['sku' => 'ING-CHICK-05', 'qty' => 250, 'unit' => 'g', 'waste' => 5],
                    ['sku' => 'ING-RICE-01', 'qty' => 200, 'unit' => 'g', 'waste' => 0],
                    ['sku' => 'ING-HERB-11', 'qty' => 30, 'unit' => 'g', 'waste' => 5],
                    ['sku' => 'ING-OIL-08', 'qty' => 20, 'unit' => 'ml', 'waste' => 0],
                ],
            ],
            'sovann-khmer-kitchen--mango-sticky-rice' => [
                'name' => 'Sweet Mango Sticky Rice Recipe',
                'items' => [
                    ['sku' => 'ING-MANGO-15', 'qty' => 220, 'unit' => 'g', 'waste' => 10],
                    ['sku' => 'ING-RICE-01', 'qty' => 160, 'unit' => 'g', 'waste' => 0],
                    ['sku' => 'ING-COCO-09', 'qty' => 80, 'unit' => 'ml', 'waste' => 0],
                ],
            ],
        ];

        foreach ($recipeDefs as $slug => $rDef) {
            /** @var ?Food $food */
            $food = $foodsBySlug[$slug] ?? null;
            if ($food === null) {
                continue;
            }

            $exists = Recipe::query()
                ->where('food_id', $food->id)
                ->whereNull('food_option_choice_id')
                ->exists();

            if ($exists) {
                continue;
            }

            $itemsPayload = [];
            foreach ($rDef['items'] as $line) {
                $ing = $ingredientsBySku[$line['sku']] ?? null;
                $unit = $units[strtolower($line['unit'])] ?? null;
                if ($ing === null || $unit === null) {
                    continue;
                }
                $itemsPayload[] = [
                    'ingredient_id' => $ing->id,
                    'unit_id' => $unit->id,
                    'quantity' => $line['qty'],
                    'wastage_percent' => $line['waste'],
                ];
            }

            if ($itemsPayload !== []) {
                $recipeSvc->createRecipe($actor, [
                    'restaurant_slug' => $restaurant->slug,
                    'food_id' => $food->id,
                    'name' => $rDef['name'],
                    'serving_size' => 1,
                    'yield_quantity' => 1,
                    'yield_unit' => 'serving',
                    'items' => $itemsPayload,
                ]);
            }
        }

        if (Expense::query()->where('restaurant_id', $restaurant->id)->doesntExist()) {
            $rentCat = $expenseCategories['rent'] ?? $expenseCategories->first();
            $elecCat = $expenseCategories['electricity'] ?? $expenseCategories->first();

            if ($rentCat !== null) {
                $expenseSvc->createExpense($actor, [
                    'restaurant_slug' => $restaurant->slug,
                    'expense_category_id' => $rentCat->id,
                    'description' => 'Monthly restaurant premises lease',
                    'amount' => 1200.00,
                    'currency' => 'USD',
                    'expense_date' => now()->startOfMonth()->toDateString(),
                    'payment_method' => 'bank_transfer',
                    'reference_number' => 'RENT-SEED-01',
                    'notes' => 'Primary dining space & kitchen rent',
                    'status' => 'APPROVED',
                ]);
            }

            if ($elecCat !== null) {
                $expenseSvc->createExpense($actor, [
                    'restaurant_slug' => $restaurant->slug,
                    'expense_category_id' => $elecCat->id,
                    'description' => 'Electricity & cold storage utility bill',
                    'amount' => 285.00,
                    'currency' => 'USD',
                    'expense_date' => now()->subDays(5)->toDateString(),
                    'payment_method' => 'bakong_khqr',
                    'reference_number' => 'EDC-SEED-02',
                    'notes' => 'Chiller & kitchen utilities',
                    'status' => 'APPROVED',
                ]);
            }
        }
    }

    private function seedPhase5Features(
        Restaurant $restaurant,
        User $customer,
        User $actor,
        Food $amok,
        Food $coffee,
    ): void {
        // 1. Delivery Zones (preserving central Phnom Penh $1.00 fee for baseline orders)
        $zones = [
            [
                'code' => 'ZONE-CENTRAL',
                'name' => 'Phnom Penh Central (Chamkar Mon / Daun Penh / Toul Kork)',
                'name_km' => 'តំបន់កណ្តាលរាជធានីភ្នំពេញ',
                'provinces' => ['Phnom Penh'],
                'cities' => ['Phnom Penh'],
                'districts' => ['Chamkar Mon', 'Daun Penh', 'Toul Kork', '7 Makara', 'Prampir Makara', 'BKK1', 'Boeung Keng Kang'],
                'fee_type' => 'FIXED',
                'delivery_fee' => 1.00,
                'free_delivery_threshold' => 20.00,
                'minimum_order_amount' => 3.00,
                'estimated_minutes' => 30,
                'priority' => 1,
            ],
            [
                'code' => 'ZONE-OUTER',
                'name' => 'Phnom Penh Outer (Sen Sok / Meanchey / Chbar Ampov)',
                'name_km' => 'តំបន់ជាយក្រុងភ្នំពេញ',
                'provinces' => ['Phnom Penh'],
                'cities' => ['Phnom Penh'],
                'districts' => ['Sen Sok', 'Meanchey', 'Chbar Ampov', 'Russey Keo', 'Por Senchey'],
                'fee_type' => 'ORDER_THRESHOLD',
                'delivery_fee' => 1.75,
                'free_delivery_threshold' => 25.00,
                'minimum_order_amount' => 5.00,
                'estimated_minutes' => 45,
                'priority' => 2,
            ],
            [
                'code' => 'ZONE-PP-METRO',
                'name' => 'Phnom Penh General Metro',
                'name_km' => 'តំបន់រាជធានីភ្នំពេញទូទៅ',
                'provinces' => [],
                'cities' => ['Phnom Penh'],
                'districts' => [],
                'fee_type' => 'FIXED',
                'delivery_fee' => 1.00,
                'free_delivery_threshold' => 20.00,
                'minimum_order_amount' => 3.00,
                'estimated_minutes' => 35,
                'priority' => 10,
            ],
        ];

        $zoneByCode = [];
        foreach ($zones as $zDef) {
            $zoneByCode[$zDef['code']] = DeliveryZone::query()->firstOrCreate(
                ['restaurant_id' => $restaurant->id, 'code' => $zDef['code']],
                array_merge($zDef, ['restaurant_id' => $restaurant->id, 'is_active' => true])
            );
        }

        // 2. Delivery Drivers
        $driver1User = User::query()->firstOrCreate(
            ['email' => 'driver@trovjet.com'],
            [
                'name' => 'Sokha Rider',
                'phone' => '+85512880011',
                'password' => Hash::make('Driver@1234'),
                'role' => UserRole::Driver->value,
                'restaurant_id' => $restaurant->id,
            ]
        );
        $driver1 = DriverProfile::query()->firstOrCreate(
            ['user_id' => $driver1User->id],
            [
                'restaurant_id' => $restaurant->id,
                'vehicle_type' => 'MOTORBIKE',
                'vehicle_plate' => 'PP-1A-8821',
                'availability_status' => 'AVAILABLE',
                'is_active' => true,
                'max_concurrent_deliveries' => 3,
            ]
        );

        $driver2User = User::query()->firstOrCreate(
            ['email' => 'driver2@trovjet.com'],
            [
                'name' => 'Vanna Express',
                'phone' => '+85512880022',
                'password' => Hash::make('Driver@1234'),
                'role' => UserRole::Driver->value,
                'restaurant_id' => $restaurant->id,
            ]
        );
        DriverProfile::query()->firstOrCreate(
            ['user_id' => $driver2User->id],
            [
                'restaurant_id' => $restaurant->id,
                'vehicle_type' => 'MOTORBIKE',
                'vehicle_plate' => 'PP-1B-4490',
                'availability_status' => 'AVAILABLE',
                'is_active' => true,
                'max_concurrent_deliveries' => 2,
            ]
        );

        // 3. Loyalty Program, Tiers & Rewards
        $loyalty = app(LoyaltyService::class);
        $loyalty->ensureProgramForRestaurant($restaurant);

        $rewardsDef = [
            [
                'code' => 'REW-2OFF',
                'title' => '$2.00 Off Your Order',
                'title_km' => 'បញ្ចុះតម្លៃ $2.00 លើការបញ្ជាទិញ',
                'description' => 'Redeem 200 loyalty points for a $2.00 order discount.',
                'description_km' => 'ប្តូរ ២០០ ពិន្ទុដើម្បីទទួលបានការបញ្ចុះតម្លៃ $2.00។',
                'reward_type' => 'FIXED_DISCOUNT',
                'points_cost' => 200,
                'discount_value' => 2.00,
                'minimum_order_amount' => 5.00,
            ],
            [
                'code' => 'REW-FREEDEL',
                'title' => 'Free Local Delivery',
                'title_km' => 'ដឹកជញ្ជូនឥតគិតថ្លៃ',
                'description' => 'Enjoy $0 delivery fee within covered zones.',
                'description_km' => 'ទទួលបានការដឹកជញ្ជូនឥតគិតថ្លៃក្នុងតំបន់សេវាកម្ម។',
                'reward_type' => 'FREE_DELIVERY',
                'points_cost' => 150,
                'discount_value' => 1.00,
                'minimum_order_amount' => 4.00,
            ],
            [
                'code' => 'REW-10PCT',
                'title' => '10% Member Privilege (Up to $5)',
                'title_km' => 'បញ្ចុះតម្លៃសមាជិក ១០%',
                'description' => 'Save 10% on any order above $8.',
                'description_km' => 'បញ្ចុះតម្លៃ ១០% សម្រាប់ការបញ្ជាទិញចាប់ពី $8 ឡើងទៅ។',
                'reward_type' => 'PERCENTAGE_DISCOUNT',
                'points_cost' => 300,
                'discount_value' => 10.00,
                'max_discount_usd' => 5.00,
                'minimum_order_amount' => 8.00,
            ],
        ];
        foreach ($rewardsDef as $rw) {
            LoyaltyReward::query()->firstOrCreate(
                ['restaurant_id' => $restaurant->id, 'code' => $rw['code']],
                array_merge($rw, ['restaurant_id' => $restaurant->id, 'is_active' => true])
            );
        }

        // 4. Promotions & Happy Hour (coded + targeted so baseline tests stay exact)
        $promoDefs = [
            [
                'code' => 'HAPPY15',
                'name' => 'Happy Hour 15% Off Drinks & Food',
                'name_km' => 'Happy Hour បញ្ចុះតម្លៃ ១៥%',
                'description' => 'Afternoon Happy Hour privilege between 14:00 and 17:00 Phnom Penh time.',
                'description_km' => 'កម្មវិធី Happy Hour បញ្ចុះតម្លៃ ១៥% ចាប់ពីម៉ោង ២ រសៀល ដល់ ៥ ល្ងាច។',
                'type' => 'HAPPY_HOUR',
                'target_scope' => 'ALL_ITEMS',
                'discount_unit' => 'PERCENTAGE',
                'discount_value' => 15.00,
                'max_discount_usd' => 6.00,
                'minimum_order_amount' => 4.00,
                'is_happy_hour' => true,
                'active_weekdays' => [1, 2, 3, 4, 5, 6, 7],
                'happy_hour_start_time' => '14:00',
                'happy_hour_end_time' => '17:00',
                'priority' => 5,
                'is_stackable' => true,
            ],
            [
                'code' => 'WELCOME10',
                'name' => 'Welcome 10% Promotion',
                'name_km' => 'ប្រូម៉ូសិនស្វាគមន៍ ១០%',
                'description' => '10% off orders of $6 or more using promo code WELCOME10.',
                'description_km' => 'បញ្ចុះតម្លៃ ១០% សម្រាប់ការបញ្ជាទិញចាប់ពី $6 ឡើងទៅ។',
                'type' => 'PERCENTAGE',
                'target_scope' => 'ALL_ITEMS',
                'discount_unit' => 'PERCENTAGE',
                'discount_value' => 10.00,
                'max_discount_usd' => 5.00,
                'minimum_order_amount' => 6.00,
                'is_happy_hour' => false,
                'priority' => 10,
                'is_stackable' => false,
            ],
        ];
        foreach ($promoDefs as $pr) {
            Promotion::query()->firstOrCreate(
                ['restaurant_id' => $restaurant->id, 'code' => $pr['code']],
                array_merge($pr, ['restaurant_id' => $restaurant->id, 'is_active' => true, 'show_banner' => true])
            );
        }

        // 5. Combo Meal backed by existing food_combo_items BOM
        $comboSlug = 'sovann-khmer-kitchen--khmer-signature-combo';
        if (! Food::query()->where('slug', $comboSlug)->exists()) {
            $combo = app(ComboService::class)->createCombo($actor, [
                'restaurant_slug' => $restaurant->slug,
                'menu_category_id' => $amok->menu_category_id,
                'sku' => 'SKK-COMBO-01',
                'name' => 'Khmer Signature Feast Combo',
                'description' => 'Fish Amok paired with iced milk coffee at special combo value.',
                'combo_description' => 'Includes 1x Fish Amok and 1x Iced Milk Coffee.',
                'price' => 6.90,
                'emoji' => '🍱',
                'image_url' => $amok->image_url,
                'available' => true,
                'components' => [
                    ['component_food_id' => $amok->id, 'quantity' => 1],
                    ['component_food_id' => $coffee->id, 'quantity' => 1],
                ],
            ]);
            $combo->update(['slug' => $comboSlug]);
        }

        // 6. Backfill deliveries & customer loyalty for seeded orders
        $centralZone = $zoneByCode['ZONE-CENTRAL'] ?? null;
        $order1 = Order::query()->where('order_number', 'F24-SOV-0001')->first();
        if ($order1 !== null) {
            if ($order1->delivery_zone_id === null && $centralZone !== null) {
                $order1->update(['delivery_zone_id' => $centralZone->id, 'delivery_zone_name' => $centralZone->name, 'estimated_delivery_minutes' => 30]);
            }
            if (! Delivery::query()->where('order_id', $order1->id)->exists()) {
                $del1 = Delivery::query()->create([
                    'restaurant_id' => $restaurant->id,
                    'order_id' => $order1->id,
                    'delivery_zone_id' => $centralZone?->id,
                    'driver_profile_id' => $driver1->id,
                    'driver_user_id' => $driver1User->id,
                    'tracking_code' => 'DLV-SEED-0001',
                    'status' => 'DELIVERED',
                    'delivery_fee' => (float) $order1->delivery_fee,
                    'estimated_minutes' => 30,
                    'estimated_delivery_at' => now()->subHours(2),
                    'customer_name' => $order1->customer_name,
                    'customer_phone' => $order1->customer_phone,
                    'delivery_address' => $order1->delivery_address,
                    'assigned_at' => now()->subHours(3)->addMinutes(12),
                    'driver_accepted_at' => now()->subHours(3)->addMinutes(14),
                    'picked_up_at' => now()->subHours(3)->addMinutes(18),
                    'on_the_way_at' => now()->subHours(3)->addMinutes(20),
                    'delivered_at' => now()->subHours(2)->subMinutes(35),
                ]);
                DeliveryAssignment::query()->create([
                    'delivery_id' => $del1->id,
                    'restaurant_id' => $restaurant->id,
                    'driver_profile_id' => $driver1->id,
                    'driver_user_id' => $driver1User->id,
                    'assigned_by_user_id' => $actor->id,
                    'assignment_mode' => 'MANUAL',
                    'status' => 'COMPLETED',
                    'assigned_at' => now()->subHours(3)->addMinutes(12),
                    'responded_at' => now()->subHours(3)->addMinutes(14),
                    'completed_at' => now()->subHours(2)->subMinutes(35),
                    'is_current' => false,
                ]);
                DeliveryCodCollection::query()->create([
                    'delivery_id' => $del1->id,
                    'restaurant_id' => $restaurant->id,
                    'order_id' => $order1->id,
                    'driver_user_id' => $driver1User->id,
                    'expected_amount' => (float) $order1->total,
                    'collected_amount' => (float) $order1->total,
                    'discrepancy_amount' => 0,
                    'status' => 'SETTLED',
                    'collected_at' => now()->subHours(2)->subMinutes(35),
                    'settled_at' => now()->subHours(2)->subMinutes(20),
                    'settled_by_user_id' => $actor->id,
                ]);
            }
            $loyalty->earnPointsForOrder($order1->refresh(), $actor);
        }

        $order3 = Order::query()->where('order_number', 'F24-SOV-0003')->first();
        if ($order3 !== null) {
            if ($order3->delivery_zone_id === null && $centralZone !== null) {
                $order3->update(['delivery_zone_id' => $centralZone->id, 'delivery_zone_name' => $centralZone->name, 'estimated_delivery_minutes' => 30]);
            }
            app(DeliveryDispatchService::class)->ensureForOrder($order3->fresh(['restaurant', 'user']), $customer);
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
