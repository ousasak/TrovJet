<?php

namespace Tests\Feature\Api\V1\Customer;

use App\Enums\Auth\UserRole;
use App\Enums\Catalog\CouponDiscountType;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\Food;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use App\Models\Customer\CustomerAddress;
use Database\Seeders\SingleShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase1CustomerStorefrontTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_auth_lifecycle_email_or_phone_profile_password_and_role_isolation(): void
    {
        $this->seed(SingleShopSeeder::class);

        // 1. Register rejects mass-assigned admin role and validates Cambodian phone + password confirmation
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Sophea Lim',
            'email' => 'sophea@example.com',
            'phone' => 'invalid-phone',
            'password' => 'short',
            'password_confirmation' => 'mismatch',
            'role' => 'admin',
        ])->assertStatus(422);

        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Sophea Lim',
            'email' => 'Sophea@Example.com',
            'phone' => '012 777 888',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
            'role' => 'admin',
            'device_name' => 'trovjet-web',
        ])->assertCreated()
            ->assertJsonPath('data.user.email', 'sophea@example.com')
            ->assertJsonPath('data.user.phone', '012777888')
            ->assertJsonPath('data.user.role', UserRole::Customer->value);

        $token1 = $register->json('data.token');

        // 2. Profile read & update (name, email, phone) + createdAt timestamp
        $this->withToken($token1)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.name', 'Sophea Lim')
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'phone', 'role', 'createdAt']]);

        $this->withToken($token1)
            ->patchJson('/api/v1/auth/me', [
                'name' => 'Sophea Updated',
                'email' => 'sophea.new@example.com',
                'phone' => '+85512777889',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Sophea Updated')
            ->assertJsonPath('data.email', 'sophea.new@example.com')
            ->assertJsonPath('data.phone', '+85512777889');

        // Duplicate email / phone rejected
        $this->withToken($token1)
            ->patchJson('/api/v1/auth/me', ['email' => 'customer@gmail.com'])
            ->assertStatus(422);

        // 3. Password change requires current password & works for login via phone (012... variant)
        $this->withToken($token1)
            ->putJson('/api/v1/auth/password', [
                'current_password' => 'wrong-pass',
                'password' => 'newpass1234',
                'password_confirmation' => 'newpass1234',
            ])
            ->assertStatus(422);

        $this->withToken($token1)
            ->putJson('/api/v1/auth/password', [
                'current_password' => 'secret1234',
                'password' => 'newpass1234',
                'password_confirmation' => 'newpass1234',
            ])
            ->assertOk();

        // Logout revokes current token
        $this->withToken($token1)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        // Verify token was deleted from personal_access_tokens (and clear resolved guard cache before HTTP call)
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Login with Cambodian local 012 format matching stored +85512777889
        $phoneLogin = $this->postJson('/api/v1/auth/login', [
            'identifier' => '012 777 889',
            'password' => 'newpass1234',
            'device_name' => 'trovjet-web',
        ])->assertOk()
            ->assertJsonPath('data.user.email', 'sophea.new@example.com');

        // Wrong password returns 401
        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'sophea.new@example.com',
            'password' => 'secret1234',
        ])->assertUnauthorized();

        // 4. Role isolation: customer cannot access POS/Admin; restaurant staff/admin cannot access /customer/*
        $customerToken = $phoneLogin->json('data.token');
        $this->withToken($customerToken)->getJson('/api/v1/pos/orders')->assertForbidden();
        $this->withToken($customerToken)->getJson('/api/v1/admin/overview')->assertForbidden();

        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $this->actingAs($staff)->getJson('/api/v1/customer/orders')->assertForbidden();
        $this->actingAs($staff)->getJson('/api/v1/customer/addresses')->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->getJson('/api/v1/customer/orders')->assertForbidden();
    }

    public function test_catalog_restaurant_availability_and_voucher_eligibility_contracts(): void
    {
        $this->seed(SingleShopSeeder::class);

        $restaurant = Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->firstOrFail();
        $category = MenuCategory::query()->where('restaurant_id', $restaurant->id)->firstOrFail();

        Food::factory()->create([
            'restaurant_id' => $restaurant->id,
            'menu_category_id' => $category->id,
            'slug' => 'sovann-khmer-kitchen--out-of-stock',
            'name' => 'Sold Out Curry',
            'price' => 4.50,
            'available' => false,
        ]);

        // Pending / unapproved store is hidden from storefront list & detail
        Restaurant::factory()->pending()->create([
            'slug' => 'unapproved-shop',
            'name' => 'Unapproved Shop',
        ]);

        $this->getJson('/api/v1/restaurants?q=TrovJet')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'sovann-khmer-kitchen');

        $this->getJson('/api/v1/restaurants/unapproved-shop')->assertNotFound();

        // /foods excludes unavailable foods by default
        $foodsIndex = $this->getJson('/api/v1/foods?q=Sold+Out+Curry')->assertOk();
        $foodsIndex->assertJsonCount(0, 'data');

        // Coupons validate checks store accepts_vouchers flag
        $restaurant->update(['accepts_vouchers' => false]);
        $this->getJson('/api/v1/coupons/validate?code=TROV15&subtotal=20&fulfilment=delivery&restaurant_slug=sovann-khmer-kitchen')
            ->assertStatus(422);
    }

    public function test_customer_checkout_preview_authoritative_pricing_address_ownership_payment_and_tracking(): void
    {
        $this->seed(SingleShopSeeder::class);

        $customerA = User::query()->where('email', 'customer@gmail.com')->firstOrFail();
        $customerB = User::factory()->create(['email' => 'customer-b@example.com']);

        $foreignAddress = CustomerAddress::query()->create([
            'user_id' => $customerB->id,
            'label' => 'Home',
            'recipient_name' => 'Customer B',
            'phone' => '012999888',
            'province' => 'Phnom Penh',
            'city' => 'Phnom Penh',
            'district' => 'Toul Kork',
            'commune' => '',
            'street' => 'St. 315',
            'house_number' => '10',
            'is_default' => true,
        ]);

        $ownAddress = CustomerAddress::query()->where('user_id', $customerA->id)->firstOrFail();

        Coupon::query()->create([
            'code' => 'CUST5',
            'description' => '$2 off over $5',
            'discount_type' => CouponDiscountType::Fixed->value,
            'value' => 2.00,
            'minimum_order' => 5.00,
            'usage_limit' => 10,
            'usage_limit_per_user' => 1,
            'used_count' => 0,
            'active' => true,
        ]);

        // 1. Preview returns authoritative quote & indicates belowMinimumOrder without failing ($2.20 < $3.00 minimum)
        $this->actingAs($customerA)
            ->postJson('/api/v1/customer/orders/preview', [
                'restaurant_slug' => 'sovann-khmer-kitchen',
                'fulfilment' => 'delivery',
                'payment_method' => 'cash',
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--khmer-iced-coffee',
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'sweetness', 'choice_id' => 'regular'],
                        ],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.belowMinimumOrder', true)
            ->assertJsonPath('data.summary.subtotal', 2.2);

        // 2. Reject unavailable product and missing required food options
        Food::query()
            ->where('slug', 'sovann-khmer-kitchen--fresh-spring-rolls')
            ->update(['available' => false]);

        $this->actingAs($customerA)
            ->postJson('/api/v1/customer/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1],
                ],
            ])
            ->assertStatus(422);

        $this->actingAs($customerA)
            ->postJson('/api/v1/customer/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--amok-trey', 'quantity' => 1],
                ],
            ])
            ->assertStatus(422);

        // 3. Reject using another customer's saved address_id
        $this->actingAs($customerA)
            ->postJson('/api/v1/customer/orders', [
                'fulfilment' => 'delivery',
                'payment_method' => 'cash',
                'address_id' => $foreignAddress->id,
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
            ->assertStatus(422);

        // 4. Authoritative checkout with KHQR + forged price/total/mark_paid + owned address_id
        $preview = $this->actingAs($customerA)
            ->postJson('/api/v1/customer/orders/preview', [
                'restaurant_slug' => 'sovann-khmer-kitchen',
                'fulfilment' => 'delivery',
                'payment_method' => 'khqr',
                'coupon_code' => 'CUST5',
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey',
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'large'],
                            ['group_id' => 'spice', 'choice_id' => 'medium'],
                        ],
                    ],
                ],
            ])
            ->assertOk();

        // Coupon validation / preview does NOT increment used_count
        $this->assertSame(0, Coupon::query()->where('code', 'CUST5')->value('used_count'));

        // Amok ($5.50) + Large ($1.50) = $7.00 subtotal - $2.00 coupon + $1.00 delivery + $0.25 service = $6.25
        $preview->assertJsonPath('data.summary.subtotal', 7)
            ->assertJsonPath('data.summary.discount', 2)
            ->assertJsonPath('data.summary.deliveryFee', 1)
            ->assertJsonPath('data.summary.serviceFee', 0.25)
            ->assertJsonPath('data.summary.total', 6.25);

        $idempotencyKey = 'phase1-order-idemp-1';
        $checkout = $this->actingAs($customerA)
            ->postJson('/api/v1/customer/orders', [
                'restaurant_slug' => 'sovann-khmer-kitchen',
                'idempotency_key' => $idempotencyKey,
                'fulfilment' => 'delivery',
                'payment_method' => PaymentMethod::Khqr->value,
                'coupon_code' => 'CUST5',
                'address_id' => $ownAddress->id,
                'mark_paid' => true,
                'paid_amount' => 999,
                'total' => 0.01,
                'discount' => 99,
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey',
                        'quantity' => 1,
                        'price' => 0.01,
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'large'],
                            ['group_id' => 'spice', 'choice_id' => 'medium'],
                        ],
                    ],
                ],
            ])
            ->assertCreated();

        $checkout->assertJsonPath('data.summary.total', 6.25)
            ->assertJsonPath('data.summary.discount', 2)
            ->assertJsonPath('data.paymentMethod', PaymentMethod::Khqr->value)
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Unpaid->value)
            ->assertJsonPath('data.status', OrderStatus::Pending->value)
            ->assertJsonPath('data.address.street', $ownAddress->street);

        $orderNumber = $checkout->json('data.number');
        $this->assertSame(1, Coupon::query()->where('code', 'CUST5')->value('used_count'));

        // Idempotency retry returns same order and never double-charges coupon
        $this->actingAs($customerA)
            ->postJson('/api/v1/customer/orders', [
                'restaurant_slug' => 'sovann-khmer-kitchen',
                'idempotency_key' => $idempotencyKey,
                'fulfilment' => 'delivery',
                'payment_method' => PaymentMethod::Khqr->value,
                'coupon_code' => 'CUST5',
                'address_id' => $ownAddress->id,
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey',
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'large'],
                            ['group_id' => 'spice', 'choice_id' => 'medium'],
                        ],
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.number', $orderNumber);

        $this->assertSame(1, Coupon::query()->where('code', 'CUST5')->value('used_count'));

        // Other customer cannot hijack idempotency_key or read/cancel Customer A's order
        $this->actingAs($customerB)
            ->postJson('/api/v1/customer/orders', [
                'restaurant_slug' => 'sovann-khmer-kitchen',
                'idempotency_key' => $idempotencyKey,
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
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
            ->assertStatus(422);

        $this->actingAs($customerB)->getJson("/api/v1/customer/orders/{$orderNumber}")->assertForbidden();
        $this->actingAs($customerB)->patchJson("/api/v1/customer/orders/{$orderNumber}/cancel")->assertForbidden();

        // 5. Cash storefront order remains UNPAID / PENDING and status filter on order history works
        $cashOrder = $this->actingAs($customerB)
            ->postJson('/api/v1/customer/orders', [
                'restaurant_slug' => 'sovann-khmer-kitchen',
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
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
            ->assertCreated();

        $cashOrder->assertJsonPath('data.paymentStatus', PaymentStatus::Unpaid->value)
            ->assertJsonPath('data.status', OrderStatus::Pending->value);

        $this->actingAs($customerB)
            ->getJson('/api/v1/customer/orders?status=PENDING')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.number', $cashOrder->json('data.number'));

        // Inactive/closed shop rejects new online orders
        Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->update(['temporarily_closed' => true]);
        $this->actingAs($customerB)
            ->postJson('/api/v1/customer/orders', [
                'restaurant_slug' => 'sovann-khmer-kitchen',
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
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
            ->assertStatus(422);

        $this->assertDatabaseHas('orders', [
            'order_number' => $orderNumber,
            'user_id' => $customerA->id,
        ]);
    }
}
