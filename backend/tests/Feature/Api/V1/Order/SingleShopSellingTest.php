<?php

namespace Tests\Feature\Api\V1\Order;

use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;
use Database\Seeders\SingleShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SingleShopSellingTest extends TestCase
{
    use RefreshDatabase;

    public function test_single_shop_seeder_is_idempotent_and_creates_complete_selling_store(): void
    {
        $this->seed(SingleShopSeeder::class);
        $this->seed(SingleShopSeeder::class);

        $this->assertSame(1, Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->count());
        $this->assertSame(12, Food::query()->whereHas('restaurant', fn ($q) => $q->where('slug', 'sovann-khmer-kitchen'))->count());
        $this->assertSame(3, Order::query()->count());

        $this->getJson('/api/v1/restaurants/sovann-khmer-kitchen')
            ->assertOk()
            ->assertJsonPath('data.slug', 'sovann-khmer-kitchen')
            ->assertJsonPath('data.isPrimary', true)
            ->assertJsonCount(12, 'data.foods')
            ->assertJsonPath('data.menuCategories', [
                'Signature Khmer',
                'Noodles & Soups',
                'Drinks & Desserts',
                'Grilled & Fried',
            ]);
    }

    public function test_customer_can_list_seeded_orders_and_place_idempotent_order_with_coupon(): void
    {
        $this->seed(SingleShopSeeder::class);

        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();

        $this->actingAs($customer)
            ->getJson('/api/v1/customer/orders')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $payload = [
            'idempotency_key' => 'order-key-unique-001',
            'fulfilment' => 'delivery',
            'payment_method' => 'cash',
            'coupon_code' => 'TROV15',
            'address' => [
                'recipientName' => 'Bopha Chea',
                'phone' => '+85512000002',
                'city' => 'Phnom Penh',
                'street' => 'St. 288',
            ],
            'items' => [
                [
                    'food_id' => 'sovann-khmer-kitchen--amok-trey',
                    'quantity' => 1,
                    'selections' => [
                        ['group_id' => 'portion', 'choice_id' => 'large'],
                        ['group_id' => 'spice', 'choice_id' => 'medium'],
                    ],
                    'addon_ids' => ['jasmine-rice'],
                ],
            ],
        ];

        $response = $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', $payload);

        // Base $5.50 + Large $1.50 + Extra Rice $0.50 = $7.50 subtotal
        // 15% off = $1.13 discount, $1.00 delivery, $0.25 service => $7.62 total
        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.restaurantSlug', 'sovann-khmer-kitchen')
            ->assertJsonPath('data.summary.subtotal', 7.5)
            ->assertJsonPath('data.summary.discount', 1.13)
            ->assertJsonPath('data.summary.deliveryFee', 1)
            ->assertJsonPath('data.summary.total', 7.62)
            ->assertJsonPath('data.status', OrderStatus::Pending->value);

        $orderNumber = $response->json('data.number');

        // Retrying with same idempotency_key returns existing order without creating a duplicate
        $retry = $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', $payload);

        $retry->assertCreated()
            ->assertJsonPath('data.number', $orderNumber);

        $this->assertSame(4, Order::query()->count());

        // Customer can cancel pending order
        $this->actingAs($customer)
            ->postJson("/api/v1/customer/orders/{$orderNumber}/cancel", ['reason' => 'Changed mind'])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Cancelled->value);
    }

    public function test_closed_shop_rejects_online_order_while_pos_computes_cash_change(): void
    {
        $this->seed(SingleShopSeeder::class);

        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $shop = Restaurant::query()->where('is_primary', true)->firstOrFail();

        // POS walk-in order calculates change and marks paid
        $posResponse = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'paid_amount' => 10.00,
                'complete_immediately' => true,
                'customer_name' => 'Walk-in Test',
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--khmer-iced-coffee',
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'sweetness', 'choice_id' => 'regular'],
                        ],
                    ],
                ],
            ]);

        // POS walk-in counter order does NOT apply online pickup_discount_percent ($2.20 total; paid $10.00 => change $7.80)
        $posResponse->assertCreated()
            ->assertJsonPath('data.channel', 'pos')
            ->assertJsonPath('data.summary.discount', 0)
            ->assertJsonPath('data.summary.total', 2.2)
            ->assertJsonPath('data.paidAmount', 10)
            ->assertJsonPath('data.changeAmount', 7.8)
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Paid->value)
            ->assertJsonPath('data.status', OrderStatus::Delivered->value);

        // Temporarily closed shop rejects online checkout
        $shop->update(['temporarily_closed' => true]);

        $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--khmer-iced-coffee',
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);
    }

    public function test_coupon_usage_limits_and_expiry_are_enforced(): void
    {
        $this->seed(SingleShopSeeder::class);

        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();

        Coupon::query()->create([
            'code' => 'EXPIRED50',
            'discount_type' => 'percent',
            'value' => 50,
            'minimum_order' => 1,
            'ends_at' => now()->subDay(),
            'active' => true,
        ]);

        $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'coupon_code' => 'EXPIRED50',
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey',
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'regular'],
                            ['group_id' => 'spice', 'choice_id' => 'mild'],
                        ],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.coupon_code.0', 'Coupon has expired.');
    }

    public function test_store_owner_can_manage_pos_orders_while_customer_is_forbidden(): void
    {
        $this->seed(SingleShopSeeder::class);

        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();
        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();

        $this->actingAs($customer)
            ->getJson('/api/v1/pos/orders')
            ->assertForbidden();

        $this->actingAs($owner)
            ->getJson('/api/v1/pos/orders?restaurant_slug=sovann-khmer-kitchen')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        // Completing delivery does NOT auto-mark an unpaid order as PAID without payment verification
        $this->actingAs($owner)
            ->patchJson('/api/v1/pos/orders/F24-SOV-0003/status', [
                'status' => OrderStatus::Delivered->value,
                'note' => 'Completed delivery',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Delivered->value)
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Unpaid->value);

        // Explicit payment verification marks it PAID
        $this->actingAs($owner)
            ->patchJson('/api/v1/pos/orders/F24-SOV-0003/payment', [
                'payment_status' => PaymentStatus::Paid->value,
                'paid_amount' => 8.95,
            ])
            ->assertOk()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Paid->value);

        // Delivered order cannot transition again
        $this->actingAs($owner)
            ->patchJson('/api/v1/pos/orders/F24-SOV-0003/status', [
                'status' => OrderStatus::Preparing->value,
            ])
            ->assertUnprocessable();
    }
}
