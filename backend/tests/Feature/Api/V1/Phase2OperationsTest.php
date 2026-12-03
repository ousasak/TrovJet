<?php

namespace Tests\Feature\Api\V1;

use App\Enums\Catalog\CouponDiscountType;
use App\Enums\Catalog\RestaurantStatus;
use App\Enums\Kds\KitchenItemStatus;
use App\Enums\Kds\KitchenTicketStatus;
use App\Enums\Order\CashMovementType;
use App\Enums\Order\CashShiftStatus;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Enums\Order\PaymentTransactionStatus;
use App\Enums\Order\RefundRequestStatus;
use App\Enums\Order\RefundTransactionStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\Food;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use App\Models\Kds\KitchenNotification;
use App\Models\Kds\KitchenTicket;
use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use App\Models\Order\RefundRequest;
use App\Models\Order\RefundTransaction;
use App\Services\Kds\KdsService;
use Database\Seeders\Core\CoreSeeder;
use Database\Seeders\SingleShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase2OperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_kds_routing_multi_station_lifecycle_timestamps_privacy_and_deduplication(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();

        // 1. Place a multi-station customer order (Amok -> kitchen, Iced Coffee -> beverage)
        $orderRes = $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', [
                'idempotency_key' => 'kds-multi-station-001',
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'special_instructions' => 'No peanuts please',
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey',
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'regular'],
                            ['group_id' => 'spice', 'choice_id' => 'mild'],
                        ],
                        'note' => 'Extra hot steam',
                    ],
                    [
                        'food_id' => 'sovann-khmer-kitchen--khmer-iced-coffee',
                        'quantity' => 2,
                        'selections' => [
                            ['group_id' => 'sweetness', 'choice_id' => 'less'],
                        ],
                        'note' => 'Less ice',
                    ],
                ],
            ])
            ->assertCreated();

        $orderId = (int) $orderRes->json('data.id');
        $orderNumber = $orderRes->json('data.number');

        // 2. Duplicate order event / syncTicketForOrder does NOT duplicate tickets
        $order = Order::query()->findOrFail($orderId);
        app(KdsService::class)->syncTicketForOrder($order, $staff);
        $this->assertSame(1, KitchenTicket::query()->where('order_id', $orderId)->count());

        // 3. KDS board shows ticket with station routing and NO customer email/phone/street address
        $boardRes = $this->actingAs($staff)
            ->getJson('/api/v1/admin/kds/board')
            ->assertOk();

        $ticket = collect($boardRes->json('data.tickets'))->firstWhere('orderNumber', $orderNumber);
        $this->assertNotNull($ticket);
        $this->assertSame(KitchenTicketStatus::New->value, $ticket['status']);
        $this->assertArrayNotHasKey('customerPhone', $ticket);
        $this->assertArrayNotHasKey('customerEmail', $ticket);
        $this->assertArrayNotHasKey('address', $ticket);
        $this->assertCount(2, $ticket['items']);

        $stations = collect($boardRes->json('data.stations'))->keyBy('code');
        $kitchenId = $stations['kitchen']['id'];
        $beverageId = $stations['beverage']['id'];

        $amokItem = collect($ticket['items'])->firstWhere('foodName', 'Amok Trey (Fish Amok)');
        $coffeeItem = collect($ticket['items'])->firstWhere('foodName', 'Phnom Penh Iced Coffee');
        $this->assertSame($kitchenId, $amokItem['stationId']);
        $this->assertSame($beverageId, $coffeeItem['stationId']);

        // 4. Invalid transition (NEW -> SERVED directly) is rejected
        $this->actingAs($staff)
            ->patchJson("/api/v1/admin/kds/items/{$coffeeItem['id']}/status", [
                'status' => KitchenItemStatus::Served->value,
            ])
            ->assertUnprocessable();

        // 5. Completing Beverage station ONLY does NOT mark entire ticket READY (Amok is still NEW)
        $this->actingAs($staff)
            ->patchJson("/api/v1/admin/kds/tickets/{$ticket['id']}/status", [
                'status' => KitchenTicketStatus::Accepted->value,
                'station_id' => $beverageId,
            ])
            ->assertOk();
        $this->actingAs($staff)
            ->patchJson("/api/v1/admin/kds/tickets/{$ticket['id']}/status", [
                'status' => KitchenTicketStatus::Preparing->value,
                'station_id' => $beverageId,
            ])
            ->assertOk();
        $afterDrinkReady = $this->actingAs($staff)
            ->patchJson("/api/v1/admin/kds/tickets/{$ticket['id']}/status", [
                'status' => KitchenTicketStatus::Ready->value,
                'station_id' => $beverageId,
            ])
            ->assertOk()
            ->json('data');

        $this->assertSame(KitchenTicketStatus::Preparing->value, $afterDrinkReady['status']);
        $this->assertSame(OrderStatus::Preparing->value, $afterDrinkReady['orderStatus']);
        // Kitchen updates NEVER mark payment as PAID
        $this->assertSame(PaymentStatus::Unpaid->value, $afterDrinkReady['paymentStatus']);

        // 6. Completing Food Kitchen item marks entire ticket READY and records authoritative timestamps
        $this->actingAs($staff)
            ->patchJson("/api/v1/admin/kds/items/{$amokItem['id']}/status", [
                'status' => KitchenItemStatus::Preparing->value,
            ])
            ->assertOk();
        $allReady = $this->actingAs($staff)
            ->patchJson("/api/v1/admin/kds/items/{$amokItem['id']}/status", [
                'status' => KitchenItemStatus::Ready->value,
            ])
            ->assertOk()
            ->json('data');

        $this->assertSame(KitchenTicketStatus::Ready->value, $allReady['status']);
        $this->assertNotNull($allReady['startedAt']);
        $this->assertNotNull($allReady['readyAt']);
        $this->assertSame(OrderStatus::Ready->value, $allReady['orderStatus']);
        $this->assertSame(PaymentStatus::Unpaid->value, $allReady['paymentStatus']);

        // 7. Staff override rejected (403); Manager override with reason allowed
        $this->actingAs($staff)
            ->patchJson("/api/v1/admin/kds/items/{$amokItem['id']}/status", [
                'status' => KitchenItemStatus::Preparing->value,
                'override' => true,
                'reason' => 'Re-heat requested',
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/kds/items/{$amokItem['id']}/status", [
                'status' => KitchenItemStatus::Preparing->value,
                'override' => true,
                'reason' => 'Re-heat requested by customer',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', KitchenTicketStatus::Preparing->value);

        // 8. Cross-restaurant isolation: Staff from Store A cannot access Store B KDS tickets
        $ownerB = User::factory()->owner()->create();
        $shopB = Restaurant::factory()->create([
            'slug' => 'siem-reap-grill',
            'name' => 'Siem Reap Grill',
            'status' => RestaurantStatus::Approved->value,
            'owner_id' => $ownerB->id,
            'is_primary' => false,
            'pos_enabled' => true,
        ]);
        $catB = MenuCategory::factory()->create(['restaurant_id' => $shopB->id]);
        $foodB = Food::factory()->create(['restaurant_id' => $shopB->id, 'menu_category_id' => $catB->id]);
        $orderB = Order::query()->create([
            'order_number' => 'F24-SRG-001',
            'restaurant_id' => $shopB->id,
            'channel' => 'pos',
            'fulfilment' => 'pickup',
            'payment_method' => 'cash',
            'payment_status' => 'UNPAID',
            'status' => 'PENDING',
            'subtotal' => 5.00,
            'total' => 5.00,
            'placed_at' => now(),
        ]);
        $orderB->items()->create([
            'food_id' => $foodB->id,
            'food_slug' => $foodB->slug,
            'food_name' => $foodB->name,
            'unit_price' => 5.00,
            'quantity' => 1,
            'line_total' => 5.00,
        ]);
        $ticketB = app(KdsService::class)->syncTicketForOrder($orderB);

        $this->actingAs($staff)
            ->patchJson("/api/v1/admin/kds/tickets/{$ticketB->id}/status", [
                'status' => KitchenTicketStatus::Accepted->value,
            ])
            ->assertForbidden();

        // 9. Customer order detail hides internal cashier/shift/payment-ledger fields
        $customerOrderRes = $this->actingAs($customer)
            ->getJson("/api/v1/customer/orders/{$orderNumber}")
            ->assertOk();
        $this->assertArrayNotHasKey('cashierId', $customerOrderRes->json('data'));
        $this->assertArrayNotHasKey('cashShiftId', $customerOrderRes->json('data'));
        $this->assertArrayNotHasKey('payments', $customerOrderRes->json('data'));
        $this->assertArrayNotHasKey('refundRequests', $customerOrderRes->json('data'));
    }

    public function test_item_level_cancellation_updates_kitchen_and_unpaid_order_totals(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();

        $posRes = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'khqr',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1], // $3.00
                    ['food_id' => 'sovann-khmer-kitchen--mango-sticky-rice', 'quantity' => 1], // $3.00
                ],
            ])
            ->assertCreated();

        $orderNumber = $posRes->json('data.number');
        $springRollLineId = $posRes->json('data.lines.0.id');

        $cancelledRes = $this->actingAs($staff)
            ->postJson("/api/v1/admin/orders/{$orderNumber}/items/{$springRollLineId}/cancel", [
                'reason' => 'Out of fresh rice paper',
            ])
            ->assertOk();

        $this->assertTrue($cancelledRes->json('data.lines.0.isCancelled'));
        $this->assertEquals(3.0, $cancelledRes->json('data.summary.total'));

        $ticketId = $cancelledRes->json('data.kitchenTicket.id');
        $ticketRes = $this->actingAs($staff)
            ->getJson("/api/v1/admin/kds/tickets/{$ticketId}")
            ->assertOk();
        $items = collect($ticketRes->json('data.items'));
        $this->assertSame(KitchenItemStatus::Cancelled->value, $items->firstWhere('foodName', 'Khmer Fresh Vegetable Spring Rolls')['status']);
        $this->assertSame(KitchenItemStatus::New->value, $items->firstWhere('foodName', 'Sweet Mango Sticky Rice')['status']);
    }

    public function test_payment_ledger_split_payments_khr_callbacks_and_authorization(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);
        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();
        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();

        config([
            'services.bakong.account_id' => 'trovjet@aclb',
            'services.bakong.api_token' => 'test-bakong-token',
            'services.bakong.webhook_secret' => 'bakong-secret-123',
        ]);

        // 1. Create unpaid POS order for $10.00 ($5.50? Let's use 2x $5.00 or Amok $5.50 + Spring Rolls $3.00 + Coffee $2.20 = $10.70, or 3x $3.00 = $9.00)
        $orderRes = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 3], // $9.00
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Unpaid->value);

        $orderNumber = $orderRes->json('data.number');

        // 2. Partial cash payment in KHR: 20,500 KHR tendered for 16,400 KHR ($4.00 at 4100) -> change 4,100 KHR
        $partialCashRes = $this->actingAs($staff)
            ->postJson("/api/v1/admin/orders/{$orderNumber}/payments", [
                'payment_method' => 'cash',
                'currency' => 'KHR',
                'amount' => 16400,
                'tendered_amount' => 20500,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', PaymentTransactionStatus::Paid->value)
            ->assertJsonPath('data.currency', 'KHR')
            ->assertJsonPath('data.amount', 4)
            ->assertJsonPath('data.changeAmount', 4100);

        // Order is now PARTIALLY_PAID with $5.00 outstanding
        $this->actingAs($staff)
            ->getJson("/api/v1/pos/orders/{$orderNumber}")
            ->assertOk()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::PartiallyPaid->value)
            ->assertJsonPath('data.outstandingBalance', 5);

        // 3. Overpayment beyond remaining balance ($6.00 > $5.00) is rejected
        $this->actingAs($staff)
            ->postJson("/api/v1/admin/orders/{$orderNumber}/payments", [
                'payment_method' => 'cash',
                'currency' => 'USD',
                'amount' => 6.00,
                'tendered_amount' => 6.00,
            ])
            ->assertUnprocessable();

        // 4. Create pending KHQR intent for remaining $5.00 -> generates EMVCo KHQR payload and stays PENDING
        $khqrRes = $this->actingAs($staff)
            ->postJson("/api/v1/admin/orders/{$orderNumber}/payments", [
                'payment_method' => 'khqr',
                'currency' => 'USD',
                'amount' => 5.00,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', PaymentTransactionStatus::Pending->value);

        $khqrPaymentId = $khqrRes->json('data.id');
        $khqrPaymentNumber = $khqrRes->json('data.paymentNumber');
        $this->assertNotEmpty($khqrRes->json('data.qrPayload'));

        // Pending payment is NOT counted in collected revenue
        $this->actingAs($admin)
            ->getJson('/api/v1/admin/payments?q='.$orderNumber)
            ->assertOk()
            ->assertJsonPath('meta.summary.collectedUsd', 4)
            ->assertJsonPath('meta.summary.pendingUsd', 5);

        // 5. Unprivileged cashier CANNOT manually verify digital payment (403)
        $this->actingAs($staff)
            ->postJson("/api/v1/admin/payments/{$khqrPaymentId}/verify", [
                'payment_reference' => 'FAKE-STAFF-REF',
            ])
            ->assertForbidden();

        // 6. Invalid callback signature is rejected
        $badPayload = json_encode([
            'payment_reference' => $khqrPaymentNumber,
            'transaction_id' => 'BAKONG-TX-001',
            'amount' => 5.00,
            'currency' => 'USD',
            'status' => 'PAID',
        ]);
        $this->call('POST', '/api/v1/payments/providers/bakong_khqr/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_BAKONG_SIGNATURE' => 'invalid-signature',
        ], $badPayload)->assertForbidden();

        // 7. Mismatched currency or amount in signed callback is rejected
        $wrongCurrencyPayload = json_encode([
            'payment_reference' => $khqrPaymentNumber,
            'transaction_id' => 'BAKONG-TX-WRONG-CUR',
            'amount' => 5.00,
            'currency' => 'KHR',
            'status' => 'PAID',
        ]);
        $sigWrongCur = hash_hmac('sha256', $wrongCurrencyPayload, 'bakong-secret-123');
        $this->call('POST', '/api/v1/payments/providers/bakong_khqr/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_BAKONG_SIGNATURE' => $sigWrongCur,
        ], $wrongCurrencyPayload)->assertUnprocessable();

        $wrongAmountPayload = json_encode([
            'payment_reference' => $khqrPaymentNumber,
            'transaction_id' => 'BAKONG-TX-WRONG-AMT',
            'amount' => 2.00,
            'currency' => 'USD',
            'status' => 'PAID',
        ]);
        $sigWrongAmt = hash_hmac('sha256', $wrongAmountPayload, 'bakong-secret-123');
        $this->call('POST', '/api/v1/payments/providers/bakong_khqr/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_BAKONG_SIGNATURE' => $sigWrongAmt,
        ], $wrongAmountPayload)->assertUnprocessable();

        // 8. Valid signed callback settles payment idempotently
        $validPayload = json_encode([
            'payment_reference' => $khqrPaymentNumber,
            'transaction_id' => 'BAKONG-TX-9001',
            'amount' => 5.00,
            'currency' => 'USD',
            'status' => 'PAID',
        ]);
        $validSig = hash_hmac('sha256', $validPayload, 'bakong-secret-123');

        $this->call('POST', '/api/v1/payments/providers/bakong_khqr/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_BAKONG_SIGNATURE' => $validSig,
        ], $validPayload)
            ->assertOk()
            ->assertJsonPath('data.status', PaymentTransactionStatus::Paid->value)
            ->assertJsonPath('data.providerTransactionId', 'BAKONG-TX-9001');

        // Duplicate identical callback is idempotent (no duplicate payment row)
        $this->call('POST', '/api/v1/payments/providers/bakong_khqr/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_BAKONG_SIGNATURE' => $validSig,
        ], $validPayload)->assertOk();

        $this->assertSame(2, OrderPayment::query()->whereHas('order', fn ($q) => $q->where('order_number', $orderNumber))->count());

        // Order is now fully PAID with $0.00 outstanding
        $this->actingAs($owner)
            ->getJson("/api/v1/pos/orders/{$orderNumber}")
            ->assertOk()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Paid->value)
            ->assertJsonPath('data.outstandingBalance', 0);

        // 9. Provider status polling using mocked HTTP works safely outside DB transactions
        Http::fake([
            'https://api-bakong.nbc.gov.kh/v1/check_transaction_by_md5' => Http::response([
                'responseCode' => 0,
                'data' => [
                    'hash' => 'BAKONG-HASH-POLL-01',
                    'amount' => 3.00,
                    'currency' => 'USD',
                    'fromAccountId' => 'bopha@aba',
                ],
            ], 200),
        ]);

        $pollOrder = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'khqr',
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]],
            ])
            ->assertCreated();
        $pollPaymentId = $pollOrder->json('data.payments.0.id');

        $this->actingAs($staff)
            ->postJson("/api/v1/admin/payments/{$pollPaymentId}/check-status")
            ->assertOk()
            ->assertJsonPath('data.payment.status', PaymentTransactionStatus::Paid->value)
            ->assertJsonPath('data.payment.providerTransactionId', 'BAKONG-HASH-POLL-01');
    }

    public function test_cashier_shift_lifecycle_reconciliation_dual_currency_and_closed_shift_locks(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);
        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $secondStaff = User::factory()->staff($staff->restaurant_id)->create();

        // 1. Cashier cannot impersonate another cashier when opening a shift
        $this->actingAs($staff)
            ->postJson('/api/v1/admin/cashier/shifts/open', [
                'cashier_user_id' => $secondStaff->id,
                'opening_float_usd' => 50.00,
                'opening_float_khr' => 200000,
            ])
            ->assertForbidden();

        // 2. Cashier opens shift with separate USD and KHR opening floats
        $openRes = $this->actingAs($staff)
            ->postJson('/api/v1/admin/cashier/shifts/open', [
                'opening_float_usd' => 50.00,
                'opening_float_khr' => 200000,
                'opening_notes' => 'Morning drawer float',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', CashShiftStatus::Open->value)
            ->assertJsonPath('data.openingFloatUsd', 50)
            ->assertJsonPath('data.openingFloatKhr', 200000);

        $shiftId = $openRes->json('data.id');
        $registerId = $openRes->json('data.register.id');

        // 3. Duplicate active shift on same register is prevented
        $this->actingAs($secondStaff)
            ->postJson('/api/v1/admin/cashier/shifts/open', [
                'cash_register_id' => $registerId,
                'opening_float_usd' => 20.00,
            ])
            ->assertUnprocessable();

        // 4. POS cash sale & pending QR sale during shift
        $cashSale = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'paid_amount' => 20.00,
                'complete_immediately' => true,
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 2]], // $6.00
            ])
            ->assertCreated()
            ->assertJsonPath('data.cashierId', $staff->id)
            ->assertJsonPath('data.cashShiftId', $shiftId);

        // KHR cash sale ($3.00 -> 12,300 KHR rounded to 100 = 12,300 KHR)
        $khrOrder = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]], // $3.00
            ])
            ->assertCreated();
        $this->actingAs($staff)
            ->postJson('/api/v1/admin/orders/'.$khrOrder->json('data.number').'/payments', [
                'payment_method' => 'cash',
                'currency' => 'KHR',
                'amount' => 12300,
                'tendered_amount' => 20000,
            ])
            ->assertCreated();

        // Pending QR sale must NOT enter expected cash or collected revenue
        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'khqr',
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]], // $3.00
            ])
            ->assertCreated();

        // 5. Cash-in allowed by cashier; Cash-out restricted to manager/owner
        $this->actingAs($staff)
            ->postJson("/api/v1/admin/cashier/shifts/{$shiftId}/movements", [
                'type' => CashMovementType::CashIn->value,
                'amount' => 10.00,
                'currency' => 'USD',
                'reason' => 'Extra change added',
            ])
            ->assertCreated();

        $this->actingAs($staff)
            ->postJson("/api/v1/admin/cashier/shifts/{$shiftId}/movements", [
                'type' => CashMovementType::CashOut->value,
                'amount' => 5.00,
                'currency' => 'USD',
                'reason' => 'Ice purchase',
            ])
            ->assertForbidden();

        $this->actingAs($owner)
            ->postJson("/api/v1/admin/cashier/shifts/{$shiftId}/movements", [
                'type' => CashMovementType::CashOut->value,
                'amount' => 5.00,
                'currency' => 'USD',
                'reason' => 'Ice purchase approved by manager',
            ])
            ->assertCreated();

        // 6. Unauthorized second cashier cannot view or close another cashier's shift
        $this->actingAs($secondStaff)
            ->getJson("/api/v1/admin/cashier/shifts/{$shiftId}")
            ->assertForbidden();

        $this->actingAs($secondStaff)
            ->postJson("/api/v1/admin/cashier/shifts/{$shiftId}/close", [
                'counted_cash_usd' => 60.00,
            ])
            ->assertForbidden();

        // Expected USD = 50 (float) + 6 (cash sale) + 10 (cash in) - 5 (cash out) = $61.00
        // Expected KHR = 200,000 (float) + 12,300 (KHR cash sale) = 212,300 KHR
        // Close with $59.50 USD (-$1.50 shortage) and 213,000 KHR (+700 KHR overage)
        $closeRes = $this->actingAs($staff)
            ->postJson("/api/v1/admin/cashier/shifts/{$shiftId}/close", [
                'counted_cash_usd' => 59.50,
                'counted_cash_khr' => 213000,
                'closing_notes' => 'Counted at end of shift',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', CashShiftStatus::Closed->value)
            ->assertJsonPath('data.expectedCashUsd', 61)
            ->assertJsonPath('data.countedCashUsd', 59.5)
            ->assertJsonPath('data.varianceUsd', -1.5)
            ->assertJsonPath('data.expectedCashKhr', 212300)
            ->assertJsonPath('data.countedCashKhr', 213000)
            ->assertJsonPath('data.varianceKhr', 700);

        // 7. Closed shift cannot accept additional orders, payments, or cash movements
        $this->actingAs($staff)
            ->postJson("/api/v1/admin/cashier/shifts/{$shiftId}/movements", [
                'type' => CashMovementType::CashIn->value,
                'amount' => 1.00,
                'currency' => 'USD',
                'reason' => 'Late entry',
            ])
            ->assertUnprocessable();

        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'cash_shift_id' => $shiftId,
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]],
            ])
            ->assertUnprocessable();

        // Manager reviews closed shift
        $this->actingAs($owner)
            ->postJson("/api/v1/admin/cashier/shifts/{$shiftId}/review", [
                'review_notes' => 'Shortage noted and verified',
            ])
            ->assertOk()
            ->assertJsonPath('data.reviewNotes', 'Shortage noted and verified');
    }

    public function test_refund_approval_separation_of_duties_cash_digital_and_coupon_restoration(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);
        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();

        Coupon::query()->create([
            'code' => 'REFUNDTEST',
            'description' => '$1 off over $5',
            'discount_type' => CouponDiscountType::Fixed->value,
            'value' => 1.00,
            'minimum_order' => 5.00,
            'used_count' => 0,
            'active' => true,
        ]);

        // Open cashier shift for cash refund tracking
        $shiftId = $this->actingAs($staff)
            ->postJson('/api/v1/admin/cashier/shifts/open', [
                'opening_float_usd' => 100.00,
            ])
            ->assertCreated()
            ->json('data.id');

        // 1. Cannot refund an UNPAID order
        $unpaidOrder = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'khqr',
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]],
            ])
            ->assertCreated();

        $this->actingAs($staff)
            ->postJson('/api/v1/admin/orders/'.$unpaidOrder->json('data.number').'/refund-requests', [
                'refund_type' => 'FULL',
                'reason' => 'Test unpaid',
            ])
            ->assertUnprocessable();

        // 2. Create paid POS cash order with REFUNDTEST coupon: 2x $3.00 = $6.00 - $1.00 = $5.00 total
        $paidOrderRes = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'coupon_code' => 'REFUNDTEST',
                'paid_amount' => 5.00,
                'complete_immediately' => true,
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 2]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.summary.total', 5);

        $orderNumber = $paidOrderRes->json('data.number');
        $this->assertSame(1, (int) Coupon::query()->where('code', 'REFUNDTEST')->value('used_count'));

        // 3. Cannot request refund exceeding refundable balance ($6.00 > $5.00)
        $this->actingAs($staff)
            ->postJson("/api/v1/admin/orders/{$orderNumber}/refund-requests", [
                'refund_type' => 'PARTIAL',
                'amount' => 6.00,
                'reason' => 'Too much',
            ])
            ->assertUnprocessable();

        // 4. Partial refund ($2.00) requested by cashier -> approved by owner -> executed
        $partialReq = $this->actingAs($staff)
            ->postJson("/api/v1/admin/orders/{$orderNumber}/refund-requests", [
                'refund_type' => 'PARTIAL',
                'amount' => 2.00,
                'reason' => 'One item cold',
                'idempotency_key' => 'ref-partial-001',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', RefundRequestStatus::PendingApproval->value);

        $partialId = $partialReq->json('data.id');

        // Cashier cannot approve their own request (403)
        $this->actingAs($staff)
            ->postJson("/api/v1/admin/refunds/{$partialId}/approve")
            ->assertForbidden();

        // Owner approves and executes partial refund
        $this->actingAs($owner)
            ->postJson("/api/v1/admin/refunds/{$partialId}/approve", ['notes' => 'Approved partial'])
            ->assertOk()
            ->assertJsonPath('data.status', RefundRequestStatus::Approved->value);

        $this->actingAs($owner)
            ->postJson("/api/v1/admin/refunds/{$partialId}/execute", ['cash_shift_id' => $shiftId])
            ->assertOk()
            ->assertJsonPath('data.status', RefundRequestStatus::Completed->value);

        // Duplicate execute is rejected
        $this->actingAs($owner)
            ->postJson("/api/v1/admin/refunds/{$partialId}/execute", ['cash_shift_id' => $shiftId])
            ->assertUnprocessable();

        // Partial refund does NOT restore coupon used_count! Order payment_status is PARTIALLY_REFUNDED
        $this->assertSame(1, (int) Coupon::query()->where('code', 'REFUNDTEST')->value('used_count'));
        $this->actingAs($owner)
            ->getJson("/api/v1/pos/orders/{$orderNumber}")
            ->assertOk()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::PartiallyRefunded->value)
            ->assertJsonPath('data.refundedAmount', 2);

        // 5. Remaining refundable is $3.00 -> Full refund of remaining $3.00 restores coupon ONCE
        $remainingReq = $this->actingAs($staff)
            ->postJson("/api/v1/admin/orders/{$orderNumber}/refund-requests", [
                'refund_type' => 'FULL',
                'reason' => 'Customer unsatisfied with replacement',
            ])
            ->assertCreated()
            ->assertJsonPath('data.amount', 3);

        $remId = $remainingReq->json('data.id');
        $this->actingAs($owner)->postJson("/api/v1/admin/refunds/{$remId}/approve")->assertOk();
        $this->actingAs($owner)->postJson("/api/v1/admin/refunds/{$remId}/execute", ['cash_shift_id' => $shiftId])
            ->assertOk()
            ->assertJsonPath('data.status', RefundRequestStatus::Completed->value)
            ->assertJsonPath('data.couponRestored', true);

        $this->assertSame(0, (int) Coupon::query()->where('code', 'REFUNDTEST')->value('used_count'));

        // Shift expected cash reflects $100 float + $5 cash sale - $2 cash refund - $3 cash refund = $100.00
        $this->actingAs($staff)
            ->getJson("/api/v1/admin/cashier/shifts/{$shiftId}")
            ->assertOk()
            ->assertJsonPath('data.metrics.cashSalesUsd', 5)
            ->assertJsonPath('data.metrics.cashRefundsUsd', 5)
            ->assertJsonPath('data.metrics.expectedCashUsd', 100);

        // 6. Digital refund stays PROCESSING/PENDING when provider lacks programmatic refund API, and failed provider refund does NOT count
        $qrOrder = $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'khqr',
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]],
            ])
            ->assertCreated();
        $qrPaymentId = $this->actingAs($owner)
            ->getJson('/api/v1/pos/orders/'.$qrOrder->json('data.number'))
            ->json('data.payments.0.id');

        $this->actingAs($owner)
            ->postJson("/api/v1/admin/payments/{$qrPaymentId}/verify", ['payment_reference' => 'KHQR-REF-TEST'])
            ->assertOk();

        $digitalRefReq = $this->actingAs($staff)
            ->postJson('/api/v1/admin/orders/'.$qrOrder->json('data.number').'/refund-requests', [
                'refund_type' => 'FULL',
                'reason' => 'Kitchen closed early',
            ])
            ->assertCreated();

        $digId = $digitalRefReq->json('data.id');
        $this->actingAs($owner)->postJson("/api/v1/admin/refunds/{$digId}/approve")->assertOk();
        $this->actingAs($owner)->postJson("/api/v1/admin/refunds/{$digId}/execute")
            ->assertOk()
            ->assertJsonPath('data.status', RefundRequestStatus::Processing->value)
            ->assertJsonPath('data.transactions.0.status', RefundTransactionStatus::Pending->value);

        // Order is still PAID (not REFUNDED) while digital refund is pending!
        $this->actingAs($owner)
            ->getJson('/api/v1/pos/orders/'.$qrOrder->json('data.number'))
            ->assertOk()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Paid->value);

        // Manager confirms manual bank refund reference -> completes refund
        $this->actingAs($owner)
            ->postJson("/api/v1/admin/refunds/{$digId}/complete-manual", [
                'provider_refund_id' => 'ABA-BANK-REF-7788',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', RefundRequestStatus::Completed->value);

        $this->actingAs($owner)
            ->getJson('/api/v1/pos/orders/'.$qrOrder->json('data.number'))
            ->assertOk()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Refunded->value);
    }

    public function test_audit_logs_and_daily_report_reconciliation(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);
        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();

        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'paid_amount' => 3.00,
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]],
            ])
            ->assertCreated();

        $auditRes = $this->actingAs($admin)
            ->getJson('/api/v1/admin/activity-logs?source=audit')
            ->assertOk();
        $this->assertNotEmpty($auditRes->json('data'));

        $today = Carbon::now('Asia/Phnom_Penh')->toDateString();
        $reportRes = $this->actingAs($admin)
            ->getJson("/api/v1/admin/reports?date_from={$today}&date_to={$today}")
            ->assertOk();

        $this->assertGreaterThan(0, $reportRes->json('data.paymentsLedger.settledTotalUsd'));
    }

    public function test_aba_payway_callback_signature_and_failed_provider_refund_isolation(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);
        config([
            'services.aba_payway.merchant_id' => 'TROVJET_ABA',
            'services.aba_payway.api_key' => 'aba-secret-key-xyz',
            'services.aba_payway.callback_secret' => 'aba-secret-key-xyz',
        ]);

        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();

        $orderRes = $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'aba',
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]],
            ])
            ->assertCreated();
        $orderNumber = $orderRes->json('data.number');

        $initRes = $this->actingAs($customer)
            ->postJson("/api/v1/customer/orders/{$orderNumber}/payments/initiate", [
                'payment_method' => 'aba',
                'currency' => 'USD',
            ])
            ->assertCreated()
            ->assertJsonPath('data.apiConfigured', true);

        $paymentNumber = $initRes->json('data.paymentNumber');
        $amountStr = number_format((float) $initRes->json('data.amount'), 2, '.', '');

        $badCallback = [
            'tran_id' => $paymentNumber,
            'status' => '0',
            'amount' => $amountStr,
            'currency' => 'USD',
            'apv' => 'ABA-APV-BAD',
        ];
        $this->postJson('/api/v1/payments/providers/aba_payway/callback', $badCallback, [
            'X-PayWay-Signature' => 'bad-sig',
        ])->assertForbidden();

        $validSig = hash_hmac('sha256', "{$paymentNumber}|0|{$amountStr}", 'aba-secret-key-xyz');
        $this->postJson('/api/v1/payments/providers/aba_payway/callback', [
            'tran_id' => $paymentNumber,
            'status' => '0',
            'amount' => $amountStr,
            'currency' => 'USD',
            'apv' => 'ABA-APV-9991',
        ], ['X-PayWay-Signature' => $validSig])
            ->assertOk()
            ->assertJsonPath('data.status', PaymentTransactionStatus::Paid->value)
            ->assertJsonPath('data.providerTransactionId', 'ABA-APV-9991');

        $order = Order::query()->where('order_number', $orderNumber)->firstOrFail();
        $payment = OrderPayment::query()->where('payment_number', $paymentNumber)->firstOrFail();

        // Failed provider refund transaction MUST NOT count toward refundedAmountValue or reduce collectedAmount
        $refundReq = RefundRequest::query()->create([
            'refund_number' => 'RF-TEST-FAILED-01',
            'order_id' => $order->id,
            'restaurant_id' => $order->restaurant_id,
            'order_payment_id' => $payment->id,
            'refund_type' => 'FULL',
            'refund_method' => PaymentMethod::Aba->value,
            'amount' => $payment->amount,
            'currency' => 'USD',
            'exchange_rate' => $order->exchange_rate_snapshot,
            'reason' => 'Simulated failed gateway refund',
            'status' => RefundRequestStatus::Failed,
            'requested_by_user_id' => $staff->id,
            'approved_by_user_id' => $owner->id,
            'approved_at' => now(),
        ]);

        RefundTransaction::query()->create([
            'refund_request_id' => $refundReq->id,
            'order_id' => $order->id,
            'order_payment_id' => $payment->id,
            'restaurant_id' => $order->restaurant_id,
            'refund_method' => PaymentMethod::Aba->value,
            'provider' => 'aba_payway',
            'amount' => $payment->amount,
            'currency' => 'USD',
            'status' => RefundTransactionStatus::Failed,
            'failure_reason' => 'Gateway declined reversal',
        ]);

        $order->refresh();
        $this->assertSame(0.0, $order->refundedAmountValue());
        $this->assertSame((float) $order->total, $order->collectedAmount());
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
    }

    public function test_kds_delayed_ticket_detection_and_notification_acknowledgement(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();

        $orderRes = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'paid_amount' => 3.00,
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]],
            ])
            ->assertCreated();

        $orderNumber = $orderRes->json('data.number');
        $ticket = KitchenTicket::query()
            ->whereHas('order', fn ($q) => $q->where('order_number', $orderNumber))
            ->firstOrFail();

        // Simulate elapsed time exceeding expected_prep_minutes without mutating ready_at
        $ticket->forceFill([
            'created_at' => now()->subMinutes($ticket->expected_prep_minutes + 12),
        ])->save();

        $board = $this->actingAs($staff)
            ->getJson('/api/v1/admin/kds/board')
            ->assertOk();

        $boardTicket = collect($board->json('data.tickets'))
            ->firstWhere('orderNumber', $orderNumber);
        $this->assertNotNull($boardTicket);
        $this->assertTrue($boardTicket['isDelayed']);
        $this->assertGreaterThan(0, $boardTicket['delayMinutes']);

        $notification = KitchenNotification::query()
            ->where('kitchen_ticket_id', $ticket->id)
            ->where('type', 'DELAYED_ORDER')
            ->first();
        $this->assertNotNull($notification);

        $this->actingAs($staff)
            ->postJson("/api/v1/admin/kds/notifications/{$notification->id}/ack")
            ->assertOk()
            ->assertJsonPath('data.acknowledgedAt', fn ($v) => ! empty($v));

        $this->assertNotNull($notification->fresh()->acknowledged_at);
    }

    public function test_pos_workflow_a_and_customer_storefront_workflow_b_end_to_end(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();

        // Workflow A: Open shift -> POS cash order -> KDS flow -> Served -> Delivered -> Close shift
        $shiftRes = $this->actingAs($staff)
            ->postJson('/api/v1/admin/cashier/shifts/open', [
                'opening_float_usd' => 50.00,
                'opening_float_khr' => 0,
            ])
            ->assertCreated();
        $shiftId = $shiftRes->json('data.id');

        $posOrderRes = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'paid_amount' => 3.00,
                'cash_shift_id' => $shiftId,
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Paid->value)
            ->assertJsonPath('data.cashShiftId', $shiftId);

        $posTicketId = KitchenTicket::query()
            ->whereHas('order', fn ($q) => $q->where('order_number', $posOrderRes->json('data.number')))
            ->value('id');

        $this->actingAs($staff)->patchJson("/api/v1/admin/kds/tickets/{$posTicketId}/status", ['status' => 'ACCEPTED'])->assertOk();
        $this->actingAs($staff)->patchJson("/api/v1/admin/kds/tickets/{$posTicketId}/status", ['status' => 'PREPARING'])->assertOk();
        $this->actingAs($staff)->patchJson("/api/v1/admin/kds/tickets/{$posTicketId}/status", ['status' => 'READY'])->assertOk();
        $this->actingAs($staff)->patchJson("/api/v1/admin/kds/tickets/{$posTicketId}/status", ['status' => 'SERVED'])
            ->assertOk()
            ->assertJsonPath('data.status', KitchenTicketStatus::Served->value)
            ->assertJsonPath('data.orderStatus', OrderStatus::Ready->value);

        $this->actingAs($staff)
            ->patchJson('/api/v1/pos/orders/'.$posOrderRes->json('data.number').'/status', [
                'status' => OrderStatus::Delivered->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Delivered->value);

        $this->actingAs($staff)
            ->postJson("/api/v1/admin/cashier/shifts/{$shiftId}/close", [
                'counted_cash_usd' => 53.00,
                'counted_cash_khr' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('data.varianceUsd', 0);

        // Workflow B: Customer storefront KHQR -> manager verify -> KDS ready & served
        $custOrderRes = $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'khqr',
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Unpaid->value);

        $custOrderNum = $custOrderRes->json('data.number');
        $custPaymentId = OrderPayment::query()
            ->whereHas('order', fn ($q) => $q->where('order_number', $custOrderNum))
            ->value('id');

        $this->actingAs($owner)
            ->postJson("/api/v1/admin/payments/{$custPaymentId}/verify", [
                'provider_reference' => 'KHQR-WF-B-01',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', PaymentTransactionStatus::Paid->value);

        $custTicketId = KitchenTicket::query()
            ->whereHas('order', fn ($q) => $q->where('order_number', $custOrderNum))
            ->value('id');

        $this->actingAs($staff)->patchJson("/api/v1/admin/kds/tickets/{$custTicketId}/status", ['status' => 'ACCEPTED'])->assertOk();
        $this->actingAs($staff)->patchJson("/api/v1/admin/kds/tickets/{$custTicketId}/status", ['status' => 'PREPARING'])->assertOk();
        $this->actingAs($staff)->patchJson("/api/v1/admin/kds/tickets/{$custTicketId}/status", ['status' => 'READY'])->assertOk();
        $this->actingAs($staff)->patchJson("/api/v1/admin/kds/tickets/{$custTicketId}/status", ['status' => 'SERVED'])
            ->assertOk()
            ->assertJsonPath('data.orderStatus', OrderStatus::Ready->value);

        $this->actingAs($staff)
            ->patchJson("/api/v1/pos/orders/{$custOrderNum}/status", [
                'status' => OrderStatus::Delivered->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Delivered->value);
    }
}
