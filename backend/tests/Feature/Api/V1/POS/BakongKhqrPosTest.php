<?php

namespace Tests\Feature\Api\V1\POS;

use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Enums\Table\DiningSessionStatus;
use App\Enums\Table\TableStatus;
use App\Models\Auth\User;
use App\Models\Table\DiningTable;
use Database\Seeders\Core\CoreSeeder;
use Database\Seeders\SingleShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BakongKhqrPosTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_generates_acleda_bakong_emv_khqr_and_checks_status(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        config([
            'services.bakong.account_id' => 'khqr@aclb',
            'services.bakong.account_information' => '85520019493',
            'services.bakong.acquiring_bank' => 'ACLEDA',
            'services.bakong.mobile_number' => '0762825595',
            'services.bakong.merchant_name' => 'SAK OUSA',
            'services.bakong.merchant_city' => 'Phnom Penh',
            'services.bakong.bank_name' => 'ACLEDA Bank',
            'services.bakong.terminal_label' => 'POS-01',
            'services.bakong.api_token' => 'test-secret-token',
            'services.bakong.base_url' => 'https://api-bakong.nbc.gov.kh/v1',
        ]);

        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();

        $configResponse = $this->actingAs($staff)
            ->getJson('/api/v1/pos/khqr/config')
            ->assertOk()
            ->assertJsonPath('data.hasMerchantAccount', true)
            ->assertJsonPath('data.hasApiToken', true)
            ->assertJsonPath('data.accountId', 'khqr@aclb')
            ->assertJsonPath('data.acquiringBank', 'ACLEDA')
            ->assertJsonPath('data.bankName', 'ACLEDA Bank')
            ->assertJsonMissing(['api_token' => 'test-secret-token']);

        $this->assertArrayNotHasKey('apiToken', $configResponse->json('data'));

        $generateResponse = $this->actingAs($staff)
            ->postJson('/api/v1/pos/khqr/generate', [
                'amount' => 10.25,
                'currency' => 'USD',
                'bill_number' => 'POS-TEST-001',
            ])
            ->assertOk()
            ->assertJsonPath('data.accountId', 'khqr@aclb')
            ->assertJsonPath('data.acquiringBank', 'ACLEDA')
            ->assertJsonPath('data.amount', 10.25)
            ->assertJsonPath('data.currency', 'USD');

        $qr = (string) $generateResponse->json('data.qr');
        $md5 = (string) $generateResponse->json('data.md5');

        $this->assertNotEmpty($qr);
        $this->assertSame(32, strlen($md5));
        $this->assertSame($md5, md5($qr));
        $this->assertStringContainsString('khqr@aclb', $qr);
        $this->assertStringContainsString('85520019493', $qr);
        $this->assertStringContainsString('ACLEDA', $qr);
        $this->assertStringContainsString('POS-TEST-001', $qr);
        $this->assertStringContainsString('540510.25', $qr);

        Http::fake([
            'https://api-bakong.nbc.gov.kh/v1/check_transaction_by_md5' => Http::response([
                'responseCode' => 0,
                'responseMessage' => 'Success',
                'data' => [
                    'hash' => 'BAKONG-TX-ACLB-99',
                    'amount' => 10.25,
                    'currency' => 'USD',
                    'fromAccountId' => 'sokha@aclb',
                ],
            ], 200),
        ]);

        $this->actingAs($staff)
            ->postJson('/api/v1/pos/khqr/check', [
                'md5' => $md5,
            ])
            ->assertOk()
            ->assertJsonPath('data.isPaid', true)
            ->assertJsonPath('data.status', 'PAID')
            ->assertJsonPath('data.providerTransactionId', 'BAKONG-TX-ACLB-99')
            ->assertJsonPath('data.fromAccountId', 'sokha@aclb');
    }

    public function test_customer_cannot_access_pos_khqr_endpoints(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);
        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();

        $this->actingAs($customer)
            ->postJson('/api/v1/pos/khqr/generate', [
                'amount' => 5.00,
                'currency' => 'USD',
            ])
            ->assertForbidden();
    }

    public function test_pos_settles_unpaid_orders_across_methods_and_closes_dine_in_tab_with_khqr(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();

        $this->actingAs($owner)
            ->postJson('/api/v1/admin/cashier/shifts/open', [
                'opening_float_usd' => 100.00,
                'opening_float_khr' => 0,
            ])
            ->assertCreated();

        // 1. Order created as KHQR unpaid, then settled in Cash with change calculation
        $khqrOrder = $this->actingAs($owner)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'pickup',
                'payment_method' => 'khqr',
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]],
            ])
            ->assertCreated()
            ->json('data');

        $this->actingAs($owner)
            ->patchJson("/api/v1/pos/orders/{$khqrOrder['number']}/payment", [
                'payment_method' => PaymentMethod::Cash->value,
                'payment_status' => PaymentStatus::Paid->value,
                'paid_amount' => 10.00,
            ])
            ->assertOk()
            ->assertJsonPath('data.paymentMethod', PaymentMethod::Cash->value)
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Paid->value)
            ->assertJsonPath('data.changeAmount', 7);

        // 2. Delivery COD Cash order settled later via KHQR reference
        $codOrder = $this->actingAs($owner)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'delivery',
                'payment_method' => 'cash',
                'address' => ['street' => 'St 2004', 'city' => 'Phnom Penh', 'district' => 'Sen Sok'],
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1]],
            ])
            ->assertCreated()
            ->json('data');

        $this->actingAs($owner)
            ->patchJson("/api/v1/pos/orders/{$codOrder['number']}/payment", [
                'payment_method' => PaymentMethod::Khqr->value,
                'payment_status' => PaymentStatus::Paid->value,
                'paid_amount' => (float) $codOrder['summary']['total'],
                'payment_reference' => 'BAKONG-TX-COD-1',
            ])
            ->assertOk()
            ->assertJsonPath('data.paymentMethod', PaymentMethod::Khqr->value)
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Paid->value)
            ->assertJsonPath('data.paymentReference', 'BAKONG-TX-COD-1');

        // 3. Dine-in table session settled via KHQR and closed cleanly
        $table = DiningTable::query()->where('status', TableStatus::Available->value)->firstOrFail();

        $dineInOrder = $this->actingAs($owner)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'dine_in',
                'dining_table_id' => $table->id,
                'guest_count' => 2,
                'payment_method' => 'cash',
                'items' => [['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 2]],
            ])
            ->assertCreated()
            ->json('data');

        $sessionId = (int) $dineInOrder['diningSessionId'];

        $this->actingAs($owner)
            ->patchJson("/api/v1/pos/orders/{$dineInOrder['number']}/payment", [
                'payment_method' => PaymentMethod::Khqr->value,
                'payment_status' => PaymentStatus::Paid->value,
                'paid_amount' => (float) $dineInOrder['summary']['total'],
                'payment_reference' => 'BAKONG-TX-TAB-1',
            ])
            ->assertOk();

        $this->actingAs($owner)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/close", [])
            ->assertOk()
            ->assertJsonPath('data.status', DiningSessionStatus::Closed->value);
    }
}
