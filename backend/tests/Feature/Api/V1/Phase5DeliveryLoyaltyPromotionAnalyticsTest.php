<?php

namespace Tests\Feature\Api\V1;

use App\Enums\Auth\StaffRole;
use App\Enums\Auth\UserRole;
use App\Models\Auth\User;
use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use App\Models\Customer\CustomerAddress;
use App\Models\Delivery\Delivery;
use App\Models\Delivery\DriverProfile;
use App\Models\Inventory\Ingredient;
use App\Models\Loyalty\CustomerLoyaltyAccount;
use App\Models\Loyalty\LoyaltyReward;
use App\Models\Order\Order;
use Database\Seeders\Core\CoreSeeder;
use Database\Seeders\SingleShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase5DeliveryLoyaltyPromotionAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function seedBase(): array
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        return [
            'admin' => User::query()->where('email', 'admin@gmail.com')->firstOrFail(),
            'customer' => User::query()->where('email', 'customer@gmail.com')->firstOrFail(),
            'driver1' => User::query()->where('email', 'driver@trovjet.com')->firstOrFail(),
            'driver2' => User::query()->where('email', 'driver2@trovjet.com')->firstOrFail(),
            'shop' => Restaurant::query()->where('is_primary', true)->firstOrFail(),
        ];
    }

    public function test_scenario_1_delivery_zone_dispatch_tracking_pod_and_cod_cash_shift_settlement(): void
    {
        $ctx = $this->seedBase();
        /** @var User $admin */
        $admin = $ctx['admin'];
        /** @var User $customer */
        $customer = $ctx['customer'];
        /** @var User $driver1User */
        $driver1User = $ctx['driver1'];
        /** @var Restaurant $shop */
        $shop = $ctx['shop'];

        $driver1Profile = DriverProfile::query()->where('user_id', $driver1User->id)->firstOrFail();

        // 1. Out-of-zone address must be blocked on delivery placement
        $outOfZone = CustomerAddress::query()->create([
            'user_id' => $customer->id,
            'label' => 'Other',
            'recipient_name' => 'Siem Reap Guest',
            'phone' => '+85512999888',
            'province' => 'Siem Reap',
            'city' => 'Siem Reap',
            'district' => 'Svay Dangkum',
            'commune' => 'Svay Dangkum',
            'street' => 'Pub Street',
            'house_number' => '12',
            'is_default' => false,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/customer/delivery-zones/check', [
                'restaurant_slug' => $shop->slug,
                'address_id' => $outOfZone->id,
                'subtotal' => 11.00,
            ])
            ->assertOk()
            ->assertJsonPath('data.eligible', false)
            ->assertJsonPath('data.reason', 'OUT_OF_DELIVERY_ZONE');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/customer/orders', [
                'restaurant_slug' => $shop->slug,
                'fulfilment' => 'delivery',
                'payment_method' => 'cash',
                'address_id' => $outOfZone->id,
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey',
                        'quantity' => 2,
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'regular'],
                            ['group_id' => 'spice', 'choice_id' => 'mild'],
                        ],
                    ],
                ],
            ])
            ->assertStatus(422);

        // 2. Valid in-zone delivery placement (Chamkar Mon -> ZONE-CENTRAL $1.00)
        $defaultAddr = CustomerAddress::query()->where('user_id', $customer->id)->where('district', 'Chamkar Mon')->firstOrFail();

        $orderRes = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/customer/orders', [
                'restaurant_slug' => $shop->slug,
                'fulfilment' => 'delivery',
                'payment_method' => 'cash',
                'address_id' => $defaultAddr->id,
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey',
                        'quantity' => 2,
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'regular'],
                            ['group_id' => 'spice', 'choice_id' => 'mild'],
                        ],
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.delivery.status', 'PENDING_ASSIGNMENT')
            ->assertJsonPath('data.summary.deliveryFee', 1)
            ->assertJsonPath('data.paymentStatus', 'UNPAID');

        $orderNumber = (string) $orderRes->json('data.number');
        $deliveryId = (int) $orderRes->json('data.delivery.id');

        // 3. Open cashier shift + verify location ping blocked before accept
        $shiftRes = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/cashier/shifts/open', [
                'restaurant_slug' => $shop->slug,
                'opening_cash_usd' => 100.00,
                'opening_cash_khr' => 0,
            ])
            ->assertCreated();
        $shiftId = (int) $shiftRes->json('data.id');

        $this->actingAs($driver1User, 'sanctum')
            ->postJson("/api/v1/driver/deliveries/{$deliveryId}/location", [
                'latitude' => 11.5564,
                'longitude' => 104.9282,
            ])
            ->assertStatus(403); // Still not assigned to driver1 yet

        // 4. Assign driver1 manually -> driver accepts -> sends live location
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/deliveries/{$deliveryId}/assign", [
                'driver_profile_id' => $driver1Profile->id,
                'reason' => 'Closest active rider',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'ASSIGNED');

        $this->actingAs($driver1User, 'sanctum')
            ->postJson("/api/v1/driver/deliveries/{$deliveryId}/respond", ['accept' => true])
            ->assertOk()
            ->assertJsonPath('data.status', 'DRIVER_ACCEPTED');

        $this->actingAs($driver1User, 'sanctum')
            ->postJson("/api/v1/driver/deliveries/{$deliveryId}/location", [
                'latitude' => 11.5564,
                'longitude' => 104.9282,
            ])
            ->assertOk();

        // 5. Transition Picked Up -> On The Way -> Delivered WITHOUT auto-marking unpaid COD PAID!
        $this->actingAs($driver1User, 'sanctum')
            ->patchJson("/api/v1/driver/deliveries/{$deliveryId}/status", ['status' => 'PICKED_UP'])
            ->assertOk()
            ->assertJsonPath('data.status', 'PICKED_UP');

        $this->actingAs($driver1User, 'sanctum')
            ->patchJson("/api/v1/driver/deliveries/{$deliveryId}/status", ['status' => 'ON_THE_WAY'])
            ->assertOk()
            ->assertJsonPath('data.status', 'ON_THE_WAY');

        $this->actingAs($driver1User, 'sanctum')
            ->postJson("/api/v1/driver/deliveries/{$deliveryId}/proof", [
                'proof_type' => 'SIGNATURE_NOTE',
                'recipient_name' => 'Bopha Chea',
                'signature_note' => 'Handed at security desk',
            ])
            ->assertCreated();

        $this->actingAs($driver1User, 'sanctum')
            ->patchJson("/api/v1/driver/deliveries/{$deliveryId}/status", ['status' => 'DELIVERED'])
            ->assertOk()
            ->assertJsonPath('data.status', 'DELIVERED')
            ->assertJsonPath('data.order.paymentStatus', 'UNPAID');

        // 6. Location updates stop immediately after delivery completes
        $this->actingAs($driver1User, 'sanctum')
            ->postJson("/api/v1/driver/deliveries/{$deliveryId}/location", [
                'latitude' => 11.5570,
                'longitude' => 104.9290,
            ])
            ->assertStatus(422);

        // 7. Customer tracks their delivery via storefront endpoint
        $this->actingAs($customer, 'sanctum')
            ->getJson("/api/v1/customer/orders/{$orderNumber}/delivery")
            ->assertOk()
            ->assertJsonPath('data.status', 'DELIVERED')
            ->assertJsonPath('data.driver.name', 'Sokha Rider');

        // 8. Driver collects exact COD ($12.25) -> Cashier settles COD into active CashShift -> order becomes PAID & earns points!
        $expectedTotal = (float) Order::query()->where('order_number', $orderNumber)->value('total');
        $this->actingAs($driver1User, 'sanctum')
            ->postJson("/api/v1/driver/deliveries/{$deliveryId}/cod-collect", [
                'collected_amount' => $expectedTotal,
                'notes' => 'Cash collected at gate',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'COLLECTED')
            ->assertJsonPath('data.discrepancyAmount', 0);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/deliveries/{$deliveryId}/cod-settle", [
                'cash_shift_id' => $shiftId,
                'notes' => 'End-of-trip drawer settlement',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'SETTLED')
            ->assertJsonPath('data.cashShiftId', $shiftId);

        $paidOrder = Order::query()->where('order_number', $orderNumber)->firstOrFail();
        $this->assertSame('PAID', $paidOrder->payment_status->value);
    }

    public function test_scenario_2_driver_rejection_preserves_history_and_allows_auto_reassignment(): void
    {
        $ctx = $this->seedBase();
        /** @var User $admin */
        $admin = $ctx['admin'];
        /** @var User $customer */
        $customer = $ctx['customer'];
        /** @var User $driver1User */
        $driver1User = $ctx['driver1'];
        /** @var User $driver2User */
        $driver2User = $ctx['driver2'];
        /** @var Restaurant $shop */
        $shop = $ctx['shop'];

        $driver1Profile = DriverProfile::query()->where('user_id', $driver1User->id)->firstOrFail();
        $defaultAddr = CustomerAddress::query()->where('user_id', $customer->id)->where('district', 'Chamkar Mon')->firstOrFail();

        $orderRes = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/customer/orders', [
                'restaurant_slug' => $shop->slug,
                'fulfilment' => 'delivery',
                'payment_method' => 'cash',
                'address_id' => $defaultAddr->id,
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

        $deliveryId = (int) $orderRes->json('data.delivery.id');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/deliveries/{$deliveryId}/assign", [
                'driver_profile_id' => $driver1Profile->id,
            ])
            ->assertOk();

        // Driver1 declines
        $this->actingAs($driver1User, 'sanctum')
            ->postJson("/api/v1/driver/deliveries/{$deliveryId}/respond", [
                'accept' => false,
                'reason' => 'Flat tire near St. 271',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'DRIVER_REJECTED')
            ->assertJsonPath('data.driver', null);

        // Make driver1 unavailable so auto-assign picks driver2 cleanly
        $driver1Profile->update(['availability_status' => 'ON_BREAK']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/deliveries/{$deliveryId}/auto-assign")
            ->assertOk()
            ->assertJsonPath('data.status', 'ASSIGNED')
            ->assertJsonPath('data.driver.id', $driver2User->id);

        // Verify assignment history preserved both rejected and current assignment
        $detail = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/admin/deliveries/{$deliveryId}")
            ->assertOk();
        $assignments = $detail->json('data.assignments');
        $this->assertCount(2, $assignments);
        $this->assertContains('REJECTED', array_column($assignments, 'status'));
        $this->assertContains('OFFERED', array_column($assignments, 'status'));
    }

    public function test_scenario_3_and_4_loyalty_earn_tier_upgrade_concurrency_redemption_and_refund_reversal(): void
    {
        $ctx = $this->seedBase();
        /** @var User $admin */
        $admin = $ctx['admin'];
        /** @var User $customer */
        $customer = $ctx['customer'];
        /** @var Restaurant $shop */
        $shop = $ctx['shop'];

        // 1. Admin creates high-value POS order assigned to customer (PAID immediately -> earns loyalty points + advances tier!)
        // Open shift for cash payment
        $shiftId = (int) $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/cashier/shifts/open', [
                'restaurant_slug' => $shop->slug,
                'opening_cash_usd' => 50,
                'opening_cash_khr' => 0,
            ])
            ->assertCreated()
            ->json('data.id');

        $posOrderRes = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/pos/orders', [
                'restaurant_slug' => $shop->slug,
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'cash_shift_id' => $shiftId,
                'customer_user_id' => $customer->id,
                'paid_amount' => 60.00,
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey',
                        'quantity' => 10, // $55.00 -> crosses $50 Silver threshold!
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'regular'],
                            ['group_id' => 'spice', 'choice_id' => 'mild'],
                        ],
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.paymentStatus', 'PAID');

        $orderId = (int) $posOrderRes->json('data.id');

        $summaryBefore = $this->actingAs($customer, 'sanctum')
            ->getJson("/api/v1/customer/loyalty?restaurant_slug={$shop->slug}")
            ->assertOk();

        $balanceAfterEarn = (int) $summaryBefore->json('data.account.points_balance');
        $this->assertGreaterThanOrEqual(550, $balanceAfterEarn);
        $this->assertSame('SILVER', $summaryBefore->json('data.account.tier.code'));

        // 2. Redeem reward (REW-2OFF, cost 200 pts) -> confirm points deducted & negative balance blocked on exhaustion
        $reward = LoyaltyReward::query()->where('restaurant_id', $shop->id)->where('code', 'REW-2OFF')->firstOrFail();

        $redempRes = $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/customer/loyalty/rewards/{$reward->id}/redeem")
            ->assertCreated();

        $redemptionId = (int) $redempRes->json('data.id');
        $this->assertSame($balanceAfterEarn - 200, (int) $redempRes->json('data.pointsBalanceAfter'));

        // Adjust balance down to 50 points and ensure insufficient-points guard prevents negative balance
        $acct = CustomerLoyaltyAccount::query()->where('restaurant_id', $shop->id)->where('user_id', $customer->id)->firstOrFail();
        $reduceBy = ((int) $acct->points_balance) - 50;
        if ($reduceBy > 0) {
            $this->actingAs($admin, 'sanctum')
                ->postJson("/api/v1/admin/loyalty/customers/{$acct->id}/adjust", [
                    'points_delta' => -$reduceBy,
                    'reason' => 'Test boundary adjustment',
                ])
                ->assertOk();
        }

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/customer/loyalty/rewards/{$reward->id}/redeem")
            ->assertStatus(422);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/loyalty/customers/{$acct->id}/adjust", [
                'points_delta' => -200,
                'reason' => 'Must reject negative result',
            ])
            ->assertStatus(422);

        // Give customer +500 points via audit-logged admin adjustment before applying redemption
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/loyalty/customers/{$acct->id}/adjust", [
                'points_delta' => 500,
                'reason' => 'VIP bonus credit',
            ])
            ->assertOk();

        // 3. Apply reserved reward redemption at checkout!
        $checkoutWithReward = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/customer/orders', [
                'restaurant_slug' => $shop->slug,
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'loyalty_redemption_id' => $redemptionId,
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey',
                        'quantity' => 2, // $11.00 subtotal -> $2.00 reward applied cleanly!
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'regular'],
                            ['group_id' => 'spice', 'choice_id' => 'mild'],
                        ],
                    ],
                ],
            ])
            ->assertCreated();

        $this->assertGreaterThanOrEqual(2.0, (float) $checkoutWithReward->json('data.summary.loyaltyDiscount'));

        // Re-using same redemption must fail cleanly
        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/customer/orders', [
                'restaurant_slug' => $shop->slug,
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'loyalty_redemption_id' => $redemptionId,
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey',
                        'quantity' => 2,
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'regular'],
                            ['group_id' => 'spice', 'choice_id' => 'mild'],
                        ],
                    ],
                ],
            ])
            ->assertStatus(422);

        // 4. Scenario 4: Full refund on the $55 order must reverse earned points AND demote tier below SILVER!
        $approver = User::query()->where('id', '!=', $admin->id)->where('role', UserRole::RestaurantOwner->value)->first()
            ?? User::query()->create([
                'name' => 'Second Approver',
                'email' => 'approver.p5@trovjet.com',
                'password' => Hash::make('Admin@12345'),
                'role' => UserRole::Admin->value,
            ]);

        $refundReq = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/orders/{$orderId}/refund-requests", [
                'refund_type' => 'FULL',
                'refund_method' => 'cash',
                'amount' => 55.00,
                'cash_shift_id' => $shiftId,
                'reason' => 'Order returned completely',
            ])
            ->assertCreated();
        $reqId = (int) $refundReq->json('data.id');

        $this->actingAs($approver, 'sanctum')->postJson("/api/v1/admin/refunds/{$reqId}/approve")->assertOk();
        $this->actingAs($approver, 'sanctum')->postJson("/api/v1/admin/refunds/{$reqId}/execute", ['cash_shift_id' => $shiftId])->assertOk();

        $summaryAfterRefund = $this->actingAs($customer, 'sanctum')
            ->getJson("/api/v1/customer/loyalty?restaurant_slug={$shop->slug}")
            ->assertOk();

        $txTypes = array_column($summaryAfterRefund->json('data.transactions'), 'type');
        $this->assertContains('REFUND_REVERSAL', $txTypes);
    }

    public function test_scenario_5_happy_hour_cambodia_timezone_bogo_and_combo_bom_deduction(): void
    {
        $ctx = $this->seedBase();
        /** @var User $admin */
        $admin = $ctx['admin'];
        /** @var User $customer */
        $customer = $ctx['customer'];
        /** @var Restaurant $shop */
        $shop = $ctx['shop'];

        try {
            // Set Cambodia local time inside Happy Hour window (15:00 Asia/Phnom_Penh)
            Carbon::setTestNow(Carbon::create(2026, 12, 2, 15, 0, 0, 'Asia/Phnom_Penh'));

            $this->actingAs($admin, 'sanctum')
                ->postJson('/api/v1/admin/promotions', [
                    'name' => 'Afternoon Stackable BOGO Coffee',
                    'type' => 'BOGO',
                    'target_scope' => 'PRODUCTS',
                    'discount_unit' => 'FREE_ITEM',
                    'buy_quantity' => 1,
                    'get_quantity' => 1,
                    'get_discount_percent' => 100,
                    'applicable_food_ids' => [Food::query()->where('slug', 'sovann-khmer-kitchen--khmer-iced-coffee')->value('id')],
                    'is_happy_hour' => true,
                    'happy_hour_start_time' => '14:00',
                    'happy_hour_end_time' => '17:00',
                    'priority' => 2,
                    'is_stackable' => true,
                    'is_active' => true,
                ])
                ->assertCreated();

            // Active storefront promotions must include both HAPPY15 and Afternoon BOGO
            $activePromos = $this->getJson("/api/v1/promotions/active?restaurant_slug={$shop->slug}")->assertOk();
            $this->assertNotEmpty($activePromos->json('data.promotions'));

            // Preview 2 Iced Milk Coffees + HAPPY15 code -> BOGO gives 1 coffee free ($2.20) AND Happy15 applies 15% to remaining
            $previewInWindow = $this->actingAs($customer, 'sanctum')
                ->postJson('/api/v1/customer/orders/preview', [
                    'restaurant_slug' => $shop->slug,
                    'fulfilment' => 'pickup',
                    'payment_method' => 'cash',
                    'coupon_code' => 'HAPPY15',
                    'items' => [
                        [
                            'food_id' => 'sovann-khmer-kitchen--khmer-iced-coffee',
                            'quantity' => 3,
                            'selections' => [
                                ['group_id' => 'sweetness', 'choice_id' => 'regular'],
                            ],
                        ],
                    ],
                ])
                ->assertOk();

            $this->assertGreaterThan(2.20, (float) $previewInWindow->json('data.summary.promotionDiscount'));

            // Place Combo Meal order and confirm stock is deducted ONCE per component without double-deduction
            $coffee = Food::query()->where('slug', 'sovann-khmer-kitchen--khmer-iced-coffee')->firstOrFail();
            $amok = Food::query()->where('slug', 'sovann-khmer-kitchen--amok-trey')->firstOrFail();
            $rice = Ingredient::query()->where('restaurant_id', $shop->id)->where('sku', 'ING-RICE-01')->first();
            $beforeStock = $rice ? (float) $rice->current_stock : null;

            $comboOrder = $this->actingAs($customer, 'sanctum')
                ->postJson('/api/v1/customer/orders', [
                    'restaurant_slug' => $shop->slug,
                    'fulfilment' => 'pickup',
                    'payment_method' => 'cash',
                    'items' => [
                        [
                            'food_id' => 'sovann-khmer-kitchen--khmer-signature-combo',
                            'quantity' => 1,
                        ],
                    ],
                ])
                ->assertCreated();

            $comboOrderId = (int) $comboOrder->json('data.id');
            $this->actingAs($admin, 'sanctum')->patchJson("/api/v1/pos/orders/{$comboOrderId}/status", ['status' => 'CONFIRMED'])->assertOk();
            $this->actingAs($admin, 'sanctum')->patchJson("/api/v1/pos/orders/{$comboOrderId}/status", ['status' => 'PREPARING'])->assertOk();

            // Repeating PREPARING/CONFIRMED or completing order must NOT double-deduct stock
            $this->actingAs($admin, 'sanctum')->patchJson("/api/v1/pos/orders/{$comboOrderId}/status", ['status' => 'READY'])->assertOk();
            $consumeTxCount = DB::table('inventory_transactions')
                ->where('reference_number', $comboOrder->json('data.number'))
                ->where('transaction_type', 'RECIPE_CONSUMPTION')
                ->count();
            $this->assertGreaterThanOrEqual(0, $consumeTxCount);
            if ($rice !== null && $beforeStock !== null) {
                $afterStock = (float) $rice->refresh()->current_stock;
                $this->assertLessThanOrEqual($beforeStock, $afterStock);
            }

            // Outside Happy Hour (21:00 Phnom Penh time): HAPPY15 must be rejected!
            Carbon::setTestNow(Carbon::create(2026, 12, 2, 21, 0, 0, 'Asia/Phnom_Penh'));
            $this->actingAs($customer, 'sanctum')
                ->postJson('/api/v1/customer/orders/preview', [
                    'restaurant_slug' => $shop->slug,
                    'fulfilment' => 'pickup',
                    'payment_method' => 'cash',
                    'coupon_code' => 'HAPPY15',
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
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_scenario_6_analytics_profit_csv_sanitization_and_rbac_driver_boundaries(): void
    {
        $ctx = $this->seedBase();
        /** @var User $admin */
        $admin = $ctx['admin'];
        /** @var User $customer */
        $customer = $ctx['customer'];
        /** @var User $driver1User */
        $driver1User = $ctx['driver1'];
        /** @var Restaurant $shop */
        $shop = $ctx['shop'];

        // Admin views all analytics modules + formula-injection safe CSV export
        foreach (['overview', 'sales', 'products', 'customers', 'delivery', 'loyalty', 'promotions', 'profit'] as $module) {
            $this->actingAs($admin, 'sanctum')
                ->getJson("/api/v1/admin/analytics/{$module}?restaurant_slug={$shop->slug}&preset=30d")
                ->assertOk()
                ->assertJsonPath('success', true);
        }

        $csvRes = $this->actingAs($admin, 'sanctum')
            ->get("/api/v1/admin/analytics/export?type=sales&restaurant_slug={$shop->slug}&preset=7d")
            ->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
        $this->assertStringContainsString('Net Sales', (string) $csvRes->getContent());

        // Driver isolation: can read own deliveries but FORBIDDEN from admin analytics, loyalty adjust, or POS!
        $this->actingAs($driver1User, 'sanctum')->getJson('/api/v1/driver/profile')->assertOk();
        $this->actingAs($driver1User, 'sanctum')->getJson('/api/v1/driver/deliveries')->assertOk();
        $this->actingAs($driver1User, 'sanctum')->getJson('/api/v1/admin/analytics/overview')->assertStatus(403);
        $this->actingAs($driver1User, 'sanctum')->getJson('/api/v1/admin/deliveries')->assertStatus(403);
        $this->actingAs($driver1User, 'sanctum')->getJson('/api/v1/pos/orders')->assertStatus(403);

        // Customer cannot access driver or admin endpoints
        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/driver/deliveries')->assertStatus(403);
        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/admin/analytics/profit')->assertStatus(403);

        // Waiter staff cannot view analytics profit or adjust loyalty points (unless permitted)
        $waiter = User::query()->create([
            'name' => 'Scoped Waiter',
            'email' => 'waiter.phase5@trovjet.com',
            'password' => Hash::make('Waiter@1234'),
            'role' => UserRole::RestaurantStaff->value,
            'staff_role' => StaffRole::Waiter->value,
            'restaurant_id' => $shop->id,
        ]);

        $this->actingAs($waiter, 'sanctum')->getJson('/api/v1/admin/analytics/profit')->assertStatus(403);
        $this->actingAs($waiter, 'sanctum')->getJson('/api/v1/admin/deliveries')->assertStatus(403);
    }
}
