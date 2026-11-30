<?php

namespace Tests\Feature\Api\V1\Order;

use App\Enums\Catalog\CouponDiscountType;
use App\Enums\Catalog\RestaurantStatus;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\Food;
use App\Models\Catalog\FoodAddon;
use App\Models\Catalog\FoodOptionChoice;
use App\Models\Catalog\FoodOptionGroup;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;
use Database\Seeders\Core\CoreSeeder;
use Database\Seeders\SingleShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase0IntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_cash_qr_bank_and_partial_payment_integrity(): void
    {
        $this->seed(SingleShopSeeder::class);
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();

        // 1. POS Cash Sale with valid paid_amount marks PAID & DELIVERED and calculates change
        $cashRes = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'paid_amount' => 5.00,
                'complete_immediately' => true,
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1], // $3.00
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Paid->value)
            ->assertJsonPath('data.status', OrderStatus::Delivered->value)
            ->assertJsonPath('data.paidAmount', 5)
            ->assertJsonPath('data.changeAmount', 2)
            ->assertJsonPath('data.createdByUserId', $staff->id);

        $cashOrderNumber = $cashRes->json('data.number');

        // 2. POS KHQR order MUST stay UNPAID and PENDING even if mark_paid & complete_immediately are forged
        $qrRes = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'khqr',
                'mark_paid' => true,
                'complete_immediately' => true,
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.paymentMethod', PaymentMethod::Khqr->value)
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Unpaid->value)
            ->assertJsonPath('data.status', OrderStatus::Pending->value)
            ->assertJsonPath('data.outstandingBalance', 3);

        $qrOrderNumber = $qrRes->json('data.number');

        // 3. POS Bank transfer (ABA) MUST stay UNPAID and PENDING until verified
        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'aba',
                'mark_paid' => true,
                'paid_amount' => 3.00,
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.paymentMethod', PaymentMethod::Aba->value)
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Unpaid->value)
            ->assertJsonPath('data.status', OrderStatus::Pending->value);

        // 4. Cash partial payment (< total) is rejected with 422
        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'paid_amount' => 1.50,
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_amount']);

        // 5. Partial non-cash payment remains UNPAID and cannot be marked PAID with < total
        $partialQr = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'khqr',
                'paid_amount' => 1.00,
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Unpaid->value)
            ->assertJsonPath('data.paidAmount', 1);

        $this->actingAs($staff)
            ->patchJson('/api/v1/pos/orders/'.$partialQr->json('data.number').'/payment', [
                'payment_status' => PaymentStatus::Paid->value,
                'paid_amount' => 1.00,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_amount']);

        // 6. Delivering an unpaid QR order does NOT force payment_status to PAID
        $this->actingAs($staff)
            ->patchJson("/api/v1/pos/orders/{$qrOrderNumber}/status", [
                'status' => OrderStatus::Delivered->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Delivered->value)
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Unpaid->value);

        // 7. Verifying QR payment with exact amount & reference succeeds; duplicate update fails; revert fails
        $this->actingAs($staff)
            ->patchJson("/api/v1/pos/orders/{$qrOrderNumber}/payment", [
                'payment_status' => PaymentStatus::Paid->value,
                'paid_amount' => 3.00,
                'payment_reference' => 'KHQR-998877',
            ])
            ->assertOk()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Paid->value)
            ->assertJsonPath('data.paymentReference', 'KHQR-998877')
            ->assertJsonPath('data.outstandingBalance', 0);

        // Duplicate PAID update blocked
        $this->actingAs($staff)
            ->patchJson("/api/v1/pos/orders/{$qrOrderNumber}/payment", [
                'payment_status' => PaymentStatus::Paid->value,
            ])
            ->assertUnprocessable();

        // Reverting PAID -> UNPAID blocked
        $this->actingAs($staff)
            ->patchJson("/api/v1/pos/orders/{$qrOrderNumber}/payment", [
                'payment_status' => PaymentStatus::Unpaid->value,
            ])
            ->assertUnprocessable();

        // Refunding an UNPAID order blocked
        $this->actingAs($staff)
            ->patchJson('/api/v1/pos/orders/'.$partialQr->json('data.number').'/payment', [
                'payment_status' => PaymentStatus::Refunded->value,
            ])
            ->assertUnprocessable();

        // Refunding a PAID order succeeds and terminal REFUNDED blocks further transitions
        $this->actingAs($staff)
            ->patchJson("/api/v1/pos/orders/{$cashOrderNumber}/payment", [
                'payment_status' => PaymentStatus::Refunded->value,
                'refunded_amount' => 3.00,
            ])
            ->assertOk()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Refunded->value)
            ->assertJsonPath('data.refundedAmount', 3);

        $this->actingAs($staff)
            ->patchJson("/api/v1/pos/orders/{$cashOrderNumber}/payment", [
                'payment_status' => PaymentStatus::Paid->value,
            ])
            ->assertUnprocessable();
    }

    public function test_pos_coupon_preview_usage_limits_isolation_and_cancellation_restore(): void
    {
        $this->seed(SingleShopSeeder::class);
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();

        Coupon::query()->create([
            'code' => 'LIMITED2',
            'description' => '$1 off orders over $3',
            'discount_type' => CouponDiscountType::Fixed->value,
            'value' => 1.00,
            'minimum_order' => 3.00,
            'usage_limit' => 1,
            'used_count' => 0,
            'active' => true,
        ]);

        // Online pickup order receives 10% pickup discount ($3.00 -> $0.30 off => $2.70)
        $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.summary.discount', 0.3)
            ->assertJsonPath('data.summary.total', 2.7);

        // POS quote preview with LIMITED2 shows exact $1 discount and NO online pickup discount
        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders/preview', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'coupon_code' => 'LIMITED2',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.subtotal', 3)
            ->assertJsonPath('data.summary.discount', 1)
            ->assertJsonPath('data.summary.total', 2);

        // FREEDEL is rejected on counter pickup because no delivery applies
        $this->actingAs($staff)
            ->getJson('/api/v1/coupons/validate?code=FREEDEL&subtotal=10&channel=pos&fulfilment=pickup')
            ->assertUnprocessable();

        // Create POS order consuming LIMITED2 (usage_limit = 1)
        $posOrder = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'coupon_code' => 'LIMITED2',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.summary.discount', 1)
            ->assertJsonPath('data.summary.total', 2);

        // Second use fails usage_limit
        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'coupon_code' => 'LIMITED2',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.coupon_code.0', 'Coupon usage limit has been reached.');

        // Cancelling the POS order restores coupon used_count so it can be used again
        $this->actingAs($staff)
            ->patchJson('/api/v1/pos/orders/'.$posOrder->json('data.number').'/status', [
                'status' => OrderStatus::Cancelled->value,
                'note' => 'Customer changed order',
            ])
            ->assertOk();

        $this->assertSame(0, (int) Coupon::query()->where('code', 'LIMITED2')->value('used_count'));
    }

    public function test_required_food_option_validation_and_authoritative_pricing(): void
    {
        $this->seed(SingleShopSeeder::class);
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();

        $shop = Restaurant::query()->where('is_primary', true)->firstOrFail();
        $category = MenuCategory::query()->where('restaurant_id', $shop->id)->firstOrFail();

        $customFood = Food::factory()->create([
            'restaurant_id' => $shop->id,
            'menu_category_id' => $category->id,
            'slug' => 'sovann-khmer-kitchen--custom-tea',
            'name' => 'Custom Milk Tea',
            'price' => 2.50,
            'available' => true,
        ]);

        $reqGroup = FoodOptionGroup::query()->create([
            'food_id' => $customFood->id,
            'key' => 'size',
            'name' => 'Size',
            'required' => true,
            'position' => 0,
        ]);
        FoodOptionChoice::query()->create([
            'food_option_group_id' => $reqGroup->id,
            'key' => 'large',
            'name' => 'Large',
            'price_delta' => 1.00,
            'position' => 0,
        ]);

        $optGroup = FoodOptionGroup::query()->create([
            'food_id' => $customFood->id,
            'key' => 'topping-note',
            'name' => 'Ice Style',
            'required' => false,
            'position' => 1,
        ]);
        FoodOptionChoice::query()->create([
            'food_option_group_id' => $optGroup->id,
            'key' => 'normal-ice',
            'name' => 'Normal Ice',
            'price_delta' => 0.00,
            'position' => 0,
        ]);

        $otherFood = Food::factory()->create([
            'restaurant_id' => $shop->id,
            'menu_category_id' => $category->id,
            'slug' => 'sovann-khmer-kitchen--other-dish',
        ]);
        $otherGroup = FoodOptionGroup::query()->create([
            'food_id' => $otherFood->id,
            'key' => 'spice',
            'name' => 'Spice',
            'required' => true,
            'position' => 0,
        ]);
        FoodOptionChoice::query()->create([
            'food_option_group_id' => $otherGroup->id,
            'key' => 'hot',
            'name' => 'Hot',
            'price_delta' => 0.00,
            'position' => 0,
        ]);
        FoodAddon::query()->create([
            'food_id' => $customFood->id,
            'key' => 'pearls',
            'name' => 'Pearls',
            'price' => 0.50,
            'position' => 0,
        ]);

        // Missing required group rejected
        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'items' => [
                    ['food_id' => $customFood->slug, 'quantity' => 1],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.selections']);

        // Option belonging to another product rejected
        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'items' => [
                    [
                        'food_id' => $customFood->slug,
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'size', 'choice_id' => 'large'],
                            ['group_id' => 'spice', 'choice_id' => 'hot'],
                        ],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.selections']);

        // Duplicate group selection rejected
        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'items' => [
                    [
                        'food_id' => $customFood->slug,
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'size', 'choice_id' => 'large'],
                            ['group_id' => 'size', 'choice_id' => 'large'],
                        ],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.selections']);

        // Duplicate addon rejected
        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'items' => [
                    [
                        'food_id' => $customFood->slug,
                        'quantity' => 1,
                        'selections' => [['group_id' => 'size', 'choice_id' => 'large']],
                        'addon_ids' => ['pearls', 'pearls'],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.addon_ids']);

        // Valid required group + omitted optional group succeeds with authoritative DB total ($2.50 + $1.00 + $0.50 = $4.00)
        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'paid_amount' => 4.00,
                'items' => [
                    [
                        'food_id' => $customFood->slug,
                        'quantity' => 1,
                        'selections' => [['group_id' => 'size', 'choice_id' => 'large']],
                        'addon_ids' => ['pearls'],
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.summary.total', 4);
    }

    public function test_restaurant_staff_cannot_access_or_modify_another_store_orders(): void
    {
        $this->seed(SingleShopSeeder::class);

        $shopA = Restaurant::query()->where('is_primary', true)->firstOrFail();
        $staffA = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();

        $ownerB = User::factory()->owner()->create();
        $shopB = Restaurant::factory()->create([
            'slug' => 'kampot-bistro',
            'name' => 'Kampot Bistro',
            'status' => RestaurantStatus::Approved->value,
            'owner_id' => $ownerB->id,
            'is_primary' => false,
            'pos_enabled' => true,
        ]);
        $catB = MenuCategory::factory()->create(['restaurant_id' => $shopB->id]);
        $foodB = Food::factory()->create([
            'restaurant_id' => $shopB->id,
            'menu_category_id' => $catB->id,
            'slug' => 'kampot-bistro--crab-rice',
        ]);

        $orderB = Order::query()->create([
            'order_number' => 'F24-STOREB-01',
            'restaurant_id' => $shopB->id,
            'channel' => OrderChannel::Pos->value,
            'fulfilment' => 'pickup',
            'payment_method' => PaymentMethod::Cash->value,
            'payment_status' => PaymentStatus::Unpaid->value,
            'status' => OrderStatus::Pending->value,
            'subtotal' => 5.50,
            'total' => 5.50,
            'placed_at' => now(),
        ]);

        $unassignedStaff = User::factory()->staff(null)->create();

        // Staff A list excludes Store B orders
        $listRes = $this->actingAs($staffA)
            ->getJson('/api/v1/pos/orders')
            ->assertOk();
        $numbers = collect($listRes->json('data'))->pluck('number')->all();
        $this->assertNotContains('F24-STOREB-01', $numbers);

        // Staff A cannot view, update status, update payment, or place POS order for Store B
        $this->actingAs($staffA)->getJson('/api/v1/pos/orders/'.$orderB->order_number)->assertForbidden();
        $this->actingAs($staffA)->patchJson('/api/v1/pos/orders/'.$orderB->order_number.'/status', ['status' => 'CONFIRMED'])->assertForbidden();
        $this->actingAs($staffA)->patchJson('/api/v1/pos/orders/'.$orderB->order_number.'/payment', ['payment_status' => 'PAID'])->assertForbidden();
        $this->actingAs($staffA)->postJson('/api/v1/pos/orders', [
            'restaurant_slug' => $shopB->slug,
            'fulfilment' => 'pickup',
            'payment_method' => 'cash',
            'items' => [['food_id' => $foodB->slug, 'quantity' => 1]],
        ])->assertForbidden();

        // Unassigned staff fails closed (empty list & 403 on mutations)
        $this->actingAs($unassignedStaff)->getJson('/api/v1/pos/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($unassignedStaff)->getJson('/api/v1/pos/orders/F24-SOV-0001')->assertForbidden();
        $this->actingAs($unassignedStaff)->postJson('/api/v1/pos/orders', [
            'fulfilment' => 'pickup',
            'payment_method' => 'cash',
            'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]],
        ])->assertForbidden();
    }

    public function test_cambodia_timezone_midnight_boundaries_and_booked_vs_collected_revenue(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);
        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();
        $shop = Restaurant::query()->where('is_primary', true)->firstOrFail();

        // Clear seeded orders to test exact Cambodia midnight boundaries cleanly
        Order::query()->delete();

        $this->assertSame('Asia/Phnom_Penh', config('app.timezone'));

        // Freeze time at 2026-11-30 10:00:00 Asia/Phnom_Penh
        Carbon::setTestNow(Carbon::create(2026, 11, 30, 10, 0, 0, 'Asia/Phnom_Penh'));

        // 1. Yesterday 23:30 ICT (= 16:30 UTC): MUST belong to 2026-11-29, NOT 2026-11-30
        Order::query()->create([
            'order_number' => 'F24-TZ-YEST',
            'restaurant_id' => $shop->id,
            'channel' => OrderChannel::Pos->value,
            'fulfilment' => 'pickup',
            'payment_method' => PaymentMethod::Cash->value,
            'payment_status' => PaymentStatus::Paid->value,
            'status' => OrderStatus::Delivered->value,
            'subtotal' => 20.00,
            'total' => 20.00,
            'paid_amount' => 50.00,
            'change_amount' => 30.00, // Change must NOT inflate collected revenue!
            'placed_at' => Carbon::create(2026, 11, 29, 23, 30, 0, 'Asia/Phnom_Penh'),
        ]);

        // 2. Today 00:30 ICT (= 2026-11-29 17:30 UTC): MUST belong to 2026-11-30 in Cambodia!
        // Paid Cash order: $10.00 (paid $20, change $10 -> collected = $10.00)
        Order::query()->create([
            'order_number' => 'F24-TZ-TODAY-PAID',
            'restaurant_id' => $shop->id,
            'channel' => OrderChannel::Pos->value,
            'fulfilment' => 'pickup',
            'payment_method' => PaymentMethod::Cash->value,
            'payment_status' => PaymentStatus::Paid->value,
            'status' => OrderStatus::Delivered->value,
            'subtotal' => 10.00,
            'total' => 10.00,
            'paid_amount' => 20.00,
            'change_amount' => 10.00,
            'placed_at' => Carbon::create(2026, 11, 30, 0, 30, 0, 'Asia/Phnom_Penh'),
        ]);

        // 3. Today UNPAID QR order: $8.00 -> Booked = $8.00, Collected = $0.00, Outstanding = $8.00
        Order::query()->create([
            'order_number' => 'F24-TZ-TODAY-QR',
            'restaurant_id' => $shop->id,
            'channel' => OrderChannel::Pos->value,
            'fulfilment' => 'pickup',
            'payment_method' => PaymentMethod::Khqr->value,
            'payment_status' => PaymentStatus::Unpaid->value,
            'status' => OrderStatus::Pending->value,
            'subtotal' => 8.00,
            'total' => 8.00,
            'placed_at' => Carbon::create(2026, 11, 30, 8, 15, 0, 'Asia/Phnom_Penh'),
        ]);

        // 4. Today CANCELLED order: $50.00 -> Excluded from Booked & Collected & Outstanding
        Order::query()->create([
            'order_number' => 'F24-TZ-TODAY-CANC',
            'restaurant_id' => $shop->id,
            'channel' => OrderChannel::Storefront->value,
            'fulfilment' => 'delivery',
            'payment_method' => PaymentMethod::Cash->value,
            'payment_status' => PaymentStatus::Unpaid->value,
            'status' => OrderStatus::Cancelled->value,
            'subtotal' => 50.00,
            'total' => 50.00,
            'placed_at' => Carbon::create(2026, 11, 30, 9, 0, 0, 'Asia/Phnom_Penh'),
        ]);

        // 5. Today REFUNDED order: $4.00 -> Excluded from Booked & Collected & Outstanding, tracked in refundedAmount
        Order::query()->create([
            'order_number' => 'F24-TZ-TODAY-REF',
            'restaurant_id' => $shop->id,
            'channel' => OrderChannel::Pos->value,
            'fulfilment' => 'pickup',
            'payment_method' => PaymentMethod::Cash->value,
            'payment_status' => PaymentStatus::Refunded->value,
            'status' => OrderStatus::Delivered->value,
            'subtotal' => 4.00,
            'total' => 4.00,
            'paid_amount' => 4.00,
            'refunded_amount' => 4.00,
            'placed_at' => Carbon::create(2026, 11, 30, 9, 30, 0, 'Asia/Phnom_Penh'),
        ]);

        // Dashboard Overview assertions
        $overview = $this->actingAs($admin)
            ->getJson('/api/v1/admin/overview')
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Asia/Phnom_Penh')
            ->assertJsonPath('data.today.date', '2026-11-30')
            ->assertJsonPath('data.today.orders', 4)
            ->assertJsonPath('data.today.bookedRevenue', 18) // $10 + $8
            ->assertJsonPath('data.today.collectedRevenue', 10) // $10 PAID only
            ->assertJsonPath('data.today.outstandingBalance', 8) // $8 UNPAID QR
            ->assertJsonPath('data.today.refundedAmount', 4)
            ->assertJsonPath('data.orders.bookedRevenue', 38) // $20 + $10 + $8
            ->assertJsonPath('data.orders.collectedRevenue', 30) // $20 + $10
            ->assertJsonPath('data.orders.outstandingBalance', 8);

        $series = collect($overview->json('data.revenueSeries'))->keyBy('date');
        $this->assertSame(20, $series->get('2026-11-29')['bookedRevenue']);
        $this->assertSame(18, $series->get('2026-11-30')['bookedRevenue']);
        $this->assertSame(10, $series->get('2026-11-30')['collectedRevenue']);

        // ReportController assertions for 2026-11-30 only + weekly/monthly periods
        $this->actingAs($admin)
            ->getJson('/api/v1/admin/reports?date_from=2026-11-30&date_to=2026-11-30')
            ->assertOk()
            ->assertJsonPath('data.summary.bookedRevenue', 18)
            ->assertJsonPath('data.summary.collectedRevenue', 10)
            ->assertJsonPath('data.summary.outstandingBalance', 8)
            ->assertJsonPath('data.summary.refundedAmount', 4)
            ->assertJsonPath('data.periods.today.bookedRevenue', 18)
            ->assertJsonPath('data.periods.month.bookedRevenue', 38)
            ->assertJsonPath('data.periods.month.collectedRevenue', 30);

        Carbon::setTestNow();
    }

    public function test_api_security_rate_limiting_and_unsafe_upload_rejection(): void
    {
        Storage::fake('public');
        $this->seed(CoreSeeder::class);

        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();

        // 1. SVG and spoofed active-content uploads are rejected (422)
        $svgUpload = UploadedFile::fake()->createWithContent(
            'xss.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/uploads/image', [
                'image' => $svgUpload,
                'folder' => 'foods',
            ])
            ->assertUnprocessable();

        $spoofedPng = UploadedFile::fake()->createWithContent('fake.png', '<html><script>alert(1)</script></html>');
        $this->actingAs($admin)
            ->postJson('/api/v1/admin/uploads/image', [
                'image' => $spoofedPng,
                'folder' => 'foods',
            ])
            ->assertUnprocessable();

        // Valid raster PNG succeeds
        $validPng = UploadedFile::fake()->image('valid.png', 100, 100);
        $this->actingAs($admin)
            ->postJson('/api/v1/admin/uploads/image', [
                'image' => $validPng,
                'folder' => 'foods',
            ])
            ->assertCreated();

        // 2. Login rate limiting enforces 429 Too Many Requests after 10 attempts per minute
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'rate-limit-check@example.com',
                'password' => 'wrongpass',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'rate-limit-check@example.com',
            'password' => 'wrongpass',
        ])->assertTooManyRequests()
            ->assertJsonPath('success', false);

        // 3. Coupon validation rate limiting enforces 429 Too Many Requests after 20 attempts per minute
        for ($i = 0; $i < 20; $i++) {
            $this->getJson('/api/v1/coupons/validate?code=TROV10&subtotal=20')
                ->assertOk();
        }

        $this->getJson('/api/v1/coupons/validate?code=TROV10&subtotal=20')
            ->assertTooManyRequests()
            ->assertJsonPath('success', false);
    }
}
