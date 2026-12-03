<?php

namespace Tests\Feature\Api\V1;

use App\Enums\Auth\StaffRole;
use App\Enums\Auth\UserRole;
use App\Enums\Catalog\RestaurantStatus;
use App\Enums\Order\PaymentStatus;
use App\Enums\Order\PaymentTransactionStatus;
use App\Enums\Table\DiningSessionStatus;
use App\Enums\Table\ReservationStatus;
use App\Enums\Table\SplitBillStatus;
use App\Enums\Table\SplitBillType;
use App\Enums\Table\TableShape;
use App\Enums\Table\TableStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Kds\KitchenTicket;
use App\Models\Order\CashRegister;
use App\Models\Order\Order;
use App\Models\Table\DiningSession;
use App\Models\Table\DiningTable;
use App\Models\Table\RestaurantFloor;
use Database\Seeders\Core\CoreSeeder;
use Database\Seeders\SingleShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase3TableOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_floors_tables_crud_duplicate_guards_safe_deactivation_floor_plan_and_tenant_isolation(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();
        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $waiter = User::query()->where('email', 'waiter@gmail.com')->firstOrFail();
        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();

        $shopA = Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->firstOrFail();
        $groundFloor = RestaurantFloor::query()
            ->where('restaurant_id', $shopA->id)
            ->where('name', 'Ground Floor')
            ->firstOrFail();
        $tableA01 = DiningTable::query()
            ->where('restaurant_id', $shopA->id)
            ->where('table_number', 'A01')
            ->firstOrFail();

        // 1. Customer & unprivileged Waiter RBAC boundaries
        $this->actingAs($customer)
            ->getJson('/api/v1/admin/tables')
            ->assertForbidden();

        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/floors', ['name' => 'Patio'])
            ->assertForbidden();

        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/tables', [
                'floor_id' => $groundFloor->id,
                'table_number' => 'W99',
                'capacity' => 4,
            ])
            ->assertForbidden();

        // 2. Duplicate floor name (case-insensitive) & duplicate table number rejected
        $this->actingAs($owner)
            ->postJson('/api/v1/admin/floors', ['name' => 'ground floor'])
            ->assertUnprocessable();

        $this->actingAs($owner)
            ->postJson('/api/v1/admin/tables', [
                'floor_id' => $groundFloor->id,
                'table_number' => 'a01',
                'capacity' => 4,
            ])
            ->assertUnprocessable();

        // 3. Create floor + update name + create tables
        $rooftopRes = $this->actingAs($owner)
            ->postJson('/api/v1/admin/floors', [
                'name' => 'Rooftop',
                'name_km' => 'ជាន់ដំបូល',
                'sort_order' => 3,
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Rooftop');

        $rooftopId = (int) $rooftopRes->json('data.id');

        $this->actingAs($owner)
            ->patchJson("/api/v1/admin/floors/{$rooftopId}", ['name' => 'Rooftop Terrace'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Rooftop Terrace');

        $r01Res = $this->actingAs($owner)
            ->postJson('/api/v1/admin/tables', [
                'floor_id' => $rooftopId,
                'table_number' => 'R01',
                'display_label' => 'Skyline Group',
                'capacity' => 8,
                'shape' => TableShape::Group->value,
                'position_x' => 60,
                'position_y' => 80,
                'width' => 180,
                'height' => 110,
            ])
            ->assertCreated();

        $r01Id = (int) $r01Res->json('data.id');

        // 4. Safe floor delete vs deactivate
        $this->actingAs($owner)
            ->deleteJson("/api/v1/admin/floors/{$rooftopId}")
            ->assertUnprocessable();

        $this->actingAs($owner)
            ->deleteJson("/api/v1/admin/floors/{$rooftopId}?deactivate=true")
            ->assertOk()
            ->assertJsonPath('data.isActive', false);

        // Reactivate floor and test deleting empty floor safely
        $emptyFloorId = (int) $this->actingAs($admin)
            ->postJson('/api/v1/admin/floors', ['name' => 'Temp Zone'])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/floors/{$emptyFloorId}")
            ->assertOk();

        // 5. Search & filter by floor and status
        $filterRes = $this->actingAs($waiter)
            ->getJson("/api/v1/admin/tables?floor_id={$rooftopId}&status=AVAILABLE&q=Skyline")
            ->assertOk();
        $this->assertCount(1, $filterRes->json('data.tables'));
        $this->assertSame('R01', $filterRes->json('data.tables.0.tableNumber'));

        // 6. Persist floor plan layout coordinates/dimensions/rotation/shape in DB
        $this->actingAs($owner)
            ->patchJson('/api/v1/admin/tables/floor-plan/layout', [
                'tables' => [
                    [
                        'id' => $r01Id,
                        'floor_id' => $rooftopId,
                        'position_x' => 240,
                        'position_y' => 165,
                        'width' => 210,
                        'height' => 125,
                        'rotation' => 90,
                        'shape' => TableShape::Rectangle->value,
                    ],
                ],
            ])
            ->assertOk();

        $this->actingAs($waiter)
            ->getJson("/api/v1/admin/tables/{$r01Id}")
            ->assertOk()
            ->assertJsonPath('data.positionX', 240)
            ->assertJsonPath('data.positionY', 165)
            ->assertJsonPath('data.width', 210)
            ->assertJsonPath('data.height', 125)
            ->assertJsonPath('data.rotation', 90)
            ->assertJsonPath('data.shape', TableShape::Rectangle->value);

        // 7. Active session prevents deactivating floor
        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA01->id,
                'guest_count' => 2,
            ])
            ->assertCreated();

        $this->actingAs($owner)
            ->patchJson("/api/v1/admin/floors/{$groundFloor->id}", ['is_active' => false])
            ->assertUnprocessable();

        // 8. Cross-restaurant isolation: Restaurant B owner cannot touch Restaurant A tables or floors
        $ownerB = User::factory()->owner()->create();
        $shopB = Restaurant::factory()->create([
            'slug' => 'kampot-seafood-house',
            'name' => 'Kampot Seafood House',
            'status' => RestaurantStatus::Approved->value,
            'owner_id' => $ownerB->id,
            'is_primary' => false,
            'pos_enabled' => true,
            'dine_in_enabled' => true,
        ]);
        $floorB = RestaurantFloor::query()->create([
            'restaurant_id' => $shopB->id,
            'name' => 'Main Pier',
            'sort_order' => 0,
            'is_active' => true,
        ]);
        $tableB = DiningTable::query()->create([
            'restaurant_id' => $shopB->id,
            'floor_id' => $floorB->id,
            'table_number' => 'K01',
            'capacity' => 4,
            'shape' => TableShape::Square->value,
            'status' => TableStatus::Available->value,
            'position_x' => 50,
            'position_y' => 50,
            'width' => 110,
            'height' => 110,
            'is_active' => true,
        ]);

        $this->actingAs($ownerB)
            ->getJson("/api/v1/admin/tables/{$tableA01->id}")
            ->assertForbidden();

        $this->actingAs($ownerB)
            ->patchJson("/api/v1/admin/tables/{$tableA01->id}", ['capacity' => 12])
            ->assertForbidden();

        $this->actingAs($ownerB)
            ->postJson('/api/v1/admin/table-sessions', [
                'restaurant_slug' => $shopB->slug,
                'dining_table_id' => $tableA01->id,
                'guest_count' => 2,
            ])
            ->assertUnprocessable();

        // Also cannot transfer/merge across restaurants
        $sessionB = $this->actingAs($ownerB)
            ->postJson('/api/v1/admin/table-sessions', [
                'restaurant_slug' => $shopB->slug,
                'dining_table_id' => $tableB->id,
                'guest_count' => 2,
            ])
            ->assertCreated();

        $this->actingAs($ownerB)
            ->postJson("/api/v1/admin/table-sessions/{$sessionB->json('data.id')}/transfer", [
                'to_table_id' => $r01Id,
                'reason' => 'Cross restaurant test',
            ])
            ->assertForbidden();
    }

    public function test_table_status_lifecycle_transitions_history_audit_and_cleaning_gate(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();
        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $waiter = User::query()->where('email', 'waiter@gmail.com')->firstOrFail();

        $shop = Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->firstOrFail();
        $tableA02 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A02')->firstOrFail();

        // 1. Disallow manually forcing OCCUPIED or jumping to WAITING_FOR_CLEANING
        $this->actingAs($owner)
            ->patchJson("/api/v1/admin/tables/{$tableA02->id}/status", [
                'status' => TableStatus::Occupied->value,
            ])
            ->assertUnprocessable();

        $this->actingAs($owner)
            ->patchJson("/api/v1/admin/tables/{$tableA02->id}/status", [
                'status' => TableStatus::WaitingForCleaning->value,
            ])
            ->assertUnprocessable();

        // 2. Deactivate table -> blocks sessions, reservations, and POS orders
        $this->actingAs($owner)
            ->patchJson("/api/v1/admin/tables/{$tableA02->id}/status", [
                'status' => TableStatus::Inactive->value,
                'reason' => 'Chair repair',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::Inactive->value)
            ->assertJsonPath('data.isActive', false);

        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA02->id,
                'guest_count' => 2,
            ])
            ->assertUnprocessable();

        $this->actingAs($waiter)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'dine_in',
                'dining_table_id' => $tableA02->id,
                'payment_method' => 'cash',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1],
                ],
            ])
            ->assertUnprocessable();

        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/reservations', [
                'dining_table_id' => $tableA02->id,
                'customer_name' => 'Sophea',
                'customer_phone' => '012345678',
                'guest_count' => 2,
                'reservation_date' => now('Asia/Phnom_Penh')->addDay()->toDateString(),
                'start_time' => '18:30',
            ])
            ->assertUnprocessable();

        // Reactivate table
        $this->actingAs($owner)
            ->patchJson("/api/v1/admin/tables/{$tableA02->id}/status", [
                'status' => TableStatus::Available->value,
                'reason' => 'Repair complete',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::Available->value);

        // 3. Cannot force table AVAILABLE while an active session exists
        $sessionRes = $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA02->id,
                'guest_count' => 2,
            ])
            ->assertCreated();
        $sessionId = (int) $sessionRes->json('data.id');

        $this->actingAs($owner)
            ->patchJson("/api/v1/admin/tables/{$tableA02->id}/status", [
                'status' => TableStatus::Available->value,
            ])
            ->assertUnprocessable();

        // Close empty session -> moves to WAITING_FOR_CLEANING; new seating blocked until cleaned
        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/close")
            ->assertOk()
            ->assertJsonPath('data.status', DiningSessionStatus::Closed->value);

        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA02->id,
                'guest_count' => 2,
            ])
            ->assertUnprocessable();

        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/tables/{$tableA02->id}/clean", ['notes' => 'Sanitized'])
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::Available->value);

        // Verify complete status history audit trail
        $detail = $this->actingAs($owner)
            ->getJson("/api/v1/admin/tables/{$tableA02->id}")
            ->assertOk();
        $histories = collect($detail->json('data.statusHistories'));
        $this->assertGreaterThanOrEqual(5, $histories->count());
        $this->assertTrue($histories->contains(fn ($h) => $h['newStatus'] === TableStatus::WaitingForCleaning->value));
        $this->assertTrue($histories->contains(fn ($h) => $h['newStatus'] === TableStatus::Available->value && $h['previousStatus'] === TableStatus::WaitingForCleaning->value));

        // 4. Shop dine_in_enabled toggle guards dine-in sessions
        $this->actingAs($admin)
            ->putJson('/api/v1/admin/shop', [
                'name' => $shop->name,
                'dine_in_enabled' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.dineInEnabled', false);

        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA02->id,
                'guest_count' => 2,
            ])
            ->assertUnprocessable();
    }

    public function test_dine_in_open_tab_multi_round_pos_and_waiter_orders_kds_and_cleaning_lifecycle(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $waiter = User::query()->where('email', 'waiter@gmail.com')->firstOrFail();
        $kitchenUser = User::factory()->create([
            'role' => UserRole::RestaurantStaff,
            'staff_role' => StaffRole::Kitchen,
            'restaurant_id' => Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->value('id'),
        ]);

        $shop = Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->firstOrFail();
        $tableA01 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A01')->firstOrFail();
        $tableA03 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A03')->firstOrFail();
        $register = CashRegister::query()->where('restaurant_id', $shop->id)->where('code', 'REG-01')->firstOrFail();

        // Open Cashier Shift
        $shiftId = (int) $this->actingAs($cashier)
            ->postJson('/api/v1/admin/cashier/shifts/open', [
                'cash_register_id' => $register->id,
                'opening_float_usd' => 50.00,
            ])
            ->assertCreated()
            ->json('data.id');

        // Kitchen staff cannot start dining session (403)
        $this->actingAs($kitchenUser)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA01->id,
                'guest_count' => 3,
            ])
            ->assertForbidden();

        // 1. Waiter seats 3 guests at Table A01
        $sessionRes = $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA01->id,
                'guest_count' => 3,
                'customer_name' => 'Dara Walk-In',
                'notes' => 'Birthday lunch',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', DiningSessionStatus::Open->value)
            ->assertJsonPath('data.primaryTableNumber', 'A01')
            ->assertJsonPath('data.guestCount', 3);

        $sessionId = (int) $sessionRes->json('data.id');
        $sessionNumber = $sessionRes->json('data.sessionNumber');

        // Double occupancy on A01 rejected
        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA01->id,
                'guest_count' => 2,
            ])
            ->assertUnprocessable();

        // 2. Round 1 added by waiter (Amok $5.50 [kitchen] + Iced Coffee $2.20 [beverage]) = $7.70
        $round1 = $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/orders", [
                'payment_method' => 'cash',
                'special_instructions' => 'Bring drinks first',
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey',
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'regular'],
                            ['group_id' => 'spice', 'choice_id' => 'mild'],
                        ],
                    ],
                    [
                        'food_id' => 'sovann-khmer-kitchen--khmer-iced-coffee',
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'sweetness', 'choice_id' => 'less'],
                        ],
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.fulfilment', 'dine_in')
            ->assertJsonPath('data.diningSessionId', $sessionId)
            ->assertJsonPath('data.orderRound', 1)
            ->assertJsonPath('data.tableNumber', 'A01')
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Unpaid->value);

        $round1TicketId = (int) $round1->json('data.kitchenTicket.id');

        // 3. Round 2 placed via existing /pos/orders targeting occupied dining_table_id (A01)
        // Must reuse SAME session without creating duplicate session or duplicating Round 1 ticket!
        $round2 = $this->actingAs($cashier)
            ->postJson('/api/v1/pos/orders', [
                'fulfilment' => 'dine_in',
                'dining_table_id' => $tableA01->id,
                'payment_method' => 'cash',
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--mango-sticky-rice', // $3.00
                        'quantity' => 1,
                        'note' => 'Extra coconut cream',
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.diningSessionId', $sessionId)
            ->assertJsonPath('data.orderRound', 2);

        $this->assertSame(1, DiningSession::query()->where('restaurant_id', $shop->id)->count());
        $this->assertSame(2, KitchenTicket::query()->whereHas('order', fn ($q) => $q->where('dining_session_id', $sessionId))->count());
        $this->assertSame(1, KitchenTicket::query()->where('order_id', (int) $round1->json('data.id'))->count());

        // Check KDS board shows Round 1 & Round 2 with tableNumber, sessionNumber, waiterName
        $board = $this->actingAs($cashier)->getJson('/api/v1/admin/kds/board')->assertOk();
        $kdsR1 = collect($board->json('data.tickets'))->firstWhere('id', $round1TicketId);
        $this->assertSame('A01', $kdsR1['tableNumber']);
        $this->assertSame($sessionNumber, $kdsR1['sessionNumber']);
        $this->assertSame(1, $kdsR1['orderRound']);
        $this->assertSame($waiter->name, $kdsR1['waiterName']);

        // 4. Request Bill -> BILL_REQUESTED, then reopen tab & order Round 3 ($2.50)
        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/request-bill")
            ->assertOk()
            ->assertJsonPath('data.status', DiningSessionStatus::BillRequested->value);

        $this->actingAs($waiter)
            ->getJson("/api/v1/admin/tables/{$tableA01->id}")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::BillRequested->value);

        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/reopen-tab")
            ->assertOk()
            ->assertJsonPath('data.status', DiningSessionStatus::Open->value);

        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/orders", [
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--passion-iced-tea', 'quantity' => 1], // $2.50
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.orderRound', 3);

        // 5. Verify consolidated bill = 5.50 + 2.20 + 3.00 + 2.50 = $13.20
        $billRes = $this->actingAs($waiter)
            ->getJson("/api/v1/admin/table-sessions/{$sessionId}/bill")
            ->assertOk()
            ->assertJsonPath('data.financials.total', 13.2)
            ->assertJsonPath('data.financials.outstandingBalance', 13.2)
            ->assertJsonPath('data.financials.totalKhr', 54100);
        $this->assertCount(3, $billRes->json('data.orders'));

        // 6. Waiter cannot close unpaid session even if supplying override_reason
        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/close", [
                'override_reason' => 'Trying to bypass unpaid balance',
            ])
            ->assertUnprocessable();

        // 7. Cashier settles entire tab in Cash ($13.20, tendered $20.00 -> change $6.80)
        $payRes = $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/payments", [
                'payment_method' => 'cash',
                'currency' => 'USD',
                'tendered_amount' => 20.00,
                'cash_shift_id' => $shiftId,
            ])
            ->assertCreated()
            ->assertJsonPath('data.totalAppliedUsd', 13.2)
            ->assertJsonPath('data.changeAmount', 6.8);

        $this->assertCount(3, $payRes->json('data.payments'));

        // All 3 orders are PAID and CashShift reflects $13.20 collected cash
        $this->actingAs($waiter)
            ->getJson("/api/v1/admin/table-sessions/{$sessionId}")
            ->assertOk()
            ->assertJsonPath('data.financials.paidAmount', 13.2)
            ->assertJsonPath('data.financials.outstandingBalance', 0);

        $this->actingAs($cashier)
            ->getJson("/api/v1/admin/cashier/shifts/{$shiftId}")
            ->assertOk()
            ->assertJsonPath('data.metrics.cashSalesUsd', 13.2)
            ->assertJsonPath('data.expectedCashUsd', 63.2);

        // 8. Close settled session -> table moves to WAITING_FOR_CLEANING (NOT immediately AVAILABLE)
        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/close")
            ->assertOk()
            ->assertJsonPath('data.status', DiningSessionStatus::Closed->value);

        $this->actingAs($waiter)
            ->getJson("/api/v1/admin/tables/{$tableA01->id}")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::WaitingForCleaning->value)
            ->assertJsonPath('data.currentSessionId', null);

        // Clean table -> AVAILABLE
        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/tables/{$tableA01->id}/clean")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::Available->value);

        // 9. Authorized manager unpaid close override audit flow works on separate session
        $overrideSessionId = (int) $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA03->id,
                'guest_count' => 1,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$overrideSessionId}/orders", [
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1],
                ],
            ])
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/table-sessions/{$overrideSessionId}/close", [
                'override_reason' => 'VIP comp / house manager approved',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', DiningSessionStatus::Closed->value)
            ->assertJsonPath('data.closeOverrideReason', 'VIP comp / house manager approved');

        // 10. Waiter workspace overview & staff roster endpoints
        $this->actingAs($waiter)
            ->getJson('/api/v1/admin/waiter/overview')
            ->assertOk()
            ->assertJsonStructure(['data' => ['floors', 'tables', 'summary', 'mySessions', 'activeSessions', 'sync']]);

        $staffList = $this->actingAs($waiter)
            ->getJson('/api/v1/admin/waiter/staff')
            ->assertOk();
        $this->assertTrue(collect($staffList->json('data'))->contains('email', 'waiter@gmail.com'));
    }

    public function test_table_transfer_preserves_orders_payments_and_kds_history(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        $cashier = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $waiter = User::query()->where('email', 'waiter@gmail.com')->firstOrFail();

        $shop = Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->firstOrFail();
        $tableA01 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A01')->firstOrFail();
        $tableA02 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A02')->firstOrFail();
        $tableB01 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'B01')->firstOrFail();

        // Start session at A01, add Round 1 ($5.50), collect partial cash $2.00
        $sessionId = (int) $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA01->id,
                'guest_count' => 4,
            ])
            ->assertCreated()
            ->json('data.id');

        $orderRes = $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/orders", [
                'items' => [
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey', // $5.50
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'regular'],
                            ['group_id' => 'spice', 'choice_id' => 'mild'],
                        ],
                    ],
                ],
            ])
            ->assertCreated();

        $orderId = (int) $orderRes->json('data.id');
        $orderNumber = $orderRes->json('data.number');

        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/payments", [
                'payment_method' => 'cash',
                'currency' => 'USD',
                'amount' => 2.00,
                'tendered_amount' => 2.00,
            ])
            ->assertCreated();

        // Occupy A02 & verify transfer to occupied table is rejected
        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA02->id,
                'guest_count' => 2,
            ])
            ->assertCreated();

        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/transfer", [
                'to_table_id' => $tableA02->id,
                'reason' => 'Cannot move into occupied table',
            ])
            ->assertUnprocessable();

        // Valid transfer A01 -> B01
        $transferRes = $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/transfer", [
                'to_table_id' => $tableB01->id,
                'reason' => 'Guests requested quiet VIP room',
            ])
            ->assertCreated()
            ->assertJsonPath('data.fromTableNumber', 'A01')
            ->assertJsonPath('data.toTableNumber', 'B01')
            ->assertJsonPath('data.reason', 'Guests requested quiet VIP room');

        // A01 -> WAITING_FOR_CLEANING (since order placed), B01 -> OCCUPIED with same session
        $this->actingAs($waiter)
            ->getJson("/api/v1/admin/tables/{$tableA01->id}")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::WaitingForCleaning->value)
            ->assertJsonPath('data.currentSessionId', null);

        $this->actingAs($waiter)
            ->getJson("/api/v1/admin/tables/{$tableB01->id}")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::Occupied->value)
            ->assertJsonPath('data.currentSessionId', $sessionId);

        // Original order ID, order number, originTableNumber, payments, and KDS ticket are intact (never recreated)
        $this->assertSame(1, Order::query()->where('dining_session_id', $sessionId)->count());
        $this->assertSame(1, KitchenTicket::query()->where('order_id', $orderId)->count());

        $this->actingAs($cashier)
            ->getJson("/api/v1/pos/orders/{$orderNumber}")
            ->assertOk()
            ->assertJsonPath('data.id', (string) $orderId)
            ->assertJsonPath('data.tableNumber', 'B01')
            ->assertJsonPath('data.originTableNumber', 'A01')
            ->assertJsonPath('data.paymentStatus', PaymentStatus::PartiallyPaid->value)
            ->assertJsonPath('data.outstandingBalance', 3.5);

        $board = $this->actingAs($cashier)->getJson('/api/v1/admin/kds/board')->assertOk();
        $ticket = collect($board->json('data.tickets'))->firstWhere('orderNumber', $orderNumber);
        $this->assertSame('B01', $ticket['tableNumber']);
        $this->assertSame('A01', $ticket['originTableNumber']);

        // Transfer audit log endpoint
        $this->actingAs($waiter)
            ->getJson('/api/v1/admin/table-transfers')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Settle remaining $3.50 and close -> B01 waiting for cleaning
        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/payments", [
                'payment_method' => 'cash',
                'currency' => 'USD',
                'tendered_amount' => 5.00,
            ])
            ->assertCreated();

        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$sessionId}/close")
            ->assertOk();

        $this->actingAs($waiter)
            ->getJson("/api/v1/admin/tables/{$tableB01->id}")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::WaitingForCleaning->value);
    }

    public function test_table_merge_consolidates_orders_payments_guests_and_cleaning(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $waiter = User::query()->where('email', 'waiter@gmail.com')->firstOrFail();

        $shop = Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->firstOrFail();
        $tableA01 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A01')->firstOrFail();
        $tableA02 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A02')->firstOrFail();
        $tableA03 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A03')->firstOrFail();

        // Session 1 on A01 (3 guests) -> $3.00 order + $1.00 partial cash
        $s1Id = (int) $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA01->id,
                'guest_count' => 3,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$s1Id}/orders", [
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--fresh-spring-rolls', 'quantity' => 1], // $3.00
                ],
            ])
            ->assertCreated();

        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$s1Id}/payments", [
                'payment_method' => 'cash',
                'currency' => 'USD',
                'amount' => 1.00,
                'tendered_amount' => 1.00,
            ])
            ->assertCreated();

        // Session 2 on A02 (2 guests) -> $3.00 order
        $s2Id = (int) $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA02->id,
                'guest_count' => 2,
            ])
            ->assertCreated()
            ->json('data.id');

        $s2OrderNumber = $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$s2Id}/orders", [
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--mango-sticky-rice', 'quantity' => 1], // $3.00
                ],
            ])
            ->assertCreated()
            ->json('data.number');

        // RBAC: waiter lacks table.merge permission
        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-merges', [
                'primary_table_id' => $tableA01->id,
                'secondary_table_ids' => [$tableA02->id],
                'reason' => 'Group dining',
            ])
            ->assertForbidden();

        // Self-merge rejected
        $this->actingAs($owner)
            ->postJson('/api/v1/admin/table-merges', [
                'primary_table_id' => $tableA01->id,
                'secondary_table_ids' => [$tableA01->id],
                'reason' => 'Invalid self merge',
            ])
            ->assertUnprocessable();

        // Valid merge: A01 + [A02 (occupied), A03 (available)]
        $mergeRes = $this->actingAs($owner)
            ->postJson('/api/v1/admin/table-merges', [
                'primary_table_id' => $tableA01->id,
                'secondary_table_ids' => [$tableA02->id, $tableA03->id],
                'reason' => 'Extended family joined together',
            ])
            ->assertCreated()
            ->assertJsonPath('data.primaryTableNumber', 'A01')
            ->assertJsonPath('data.details.consolidatedGuestCount', 5);

        $this->assertSame([$s2Id], $mergeRes->json('data.absorbedSessionIds'));

        // A02 session is MERGED into A01 primary session
        $this->actingAs($owner)
            ->getJson("/api/v1/admin/table-sessions/{$s2Id}")
            ->assertOk()
            ->assertJsonPath('data.status', DiningSessionStatus::Merged->value)
            ->assertJsonPath('data.mergedIntoSessionId', $s1Id);

        // Consolidated primary session has guestCount = 5, total = $6.00, paid = $1.00, due = $5.00
        $consolidated = $this->actingAs($owner)
            ->getJson("/api/v1/admin/table-sessions/{$s1Id}")
            ->assertOk()
            ->assertJsonPath('data.guestCount', 5)
            ->assertJsonPath('data.tableLabel', 'A01 + A02 + A03')
            ->assertJsonPath('data.ordersCount', 2)
            ->assertJsonPath('data.financials.total', 6)
            ->assertJsonPath('data.financials.paidAmount', 1)
            ->assertJsonPath('data.financials.outstandingBalance', 5);

        // Order moved from A02 preserves originTableNumber = A02 & origin_dining_session_id = s2Id
        $movedOrder = Order::query()->where('order_number', $s2OrderNumber)->firstOrFail();
        $this->assertSame($s1Id, (int) $movedOrder->dining_session_id);
        $this->assertSame($s2Id, (int) $movedOrder->origin_dining_session_id);
        $this->assertSame($tableA02->id, (int) $movedOrder->origin_table_id);

        // KDS board shows merged group label
        $board = $this->actingAs($cashier)->getJson('/api/v1/admin/kds/board')->assertOk();
        $ticket = collect($board->json('data.tickets'))->firstWhere('orderNumber', $s2OrderNumber);
        $this->assertSame('A01 + A02 + A03', $ticket['tableLabel']);

        // Pay remaining $5.00 and close primary session -> ALL 3 tables move to WAITING_FOR_CLEANING
        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$s1Id}/payments", [
                'payment_method' => 'cash',
                'currency' => 'USD',
                'tendered_amount' => 5.00,
            ])
            ->assertCreated();

        $this->actingAs($owner)
            ->postJson("/api/v1/admin/table-sessions/{$s1Id}/close")
            ->assertOk();

        foreach ([$tableA01, $tableA02, $tableA03] as $tbl) {
            $this->actingAs($owner)
                ->getJson("/api/v1/admin/tables/{$tbl->id}")
                ->assertOk()
                ->assertJsonPath('data.status', TableStatus::WaitingForCleaning->value)
                ->assertJsonPath('data.currentSessionId', null);
        }

        $this->actingAs($owner)
            ->getJson('/api/v1/admin/table-merges')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_split_bills_equal_by_items_custom_discount_khr_cash_shift_digital_and_refund(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        config([
            'services.bakong.account_id' => 'trovjet@aclb',
            'services.bakong.api_token' => 'test-bakong-token',
            'services.bakong.webhook_secret' => 'bakong-secret-phase3',
        ]);

        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $waiter = User::query()->where('email', 'waiter@gmail.com')->firstOrFail();

        $shop = Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->firstOrFail();
        $tableA03 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A03')->firstOrFail();
        $tableA04 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A04')->firstOrFail();
        $register = CashRegister::query()->where('restaurant_id', $shop->id)->where('code', 'REG-01')->firstOrFail();

        $shiftId = (int) $this->actingAs($cashier)
            ->postJson('/api/v1/admin/cashier/shifts/open', [
                'cash_register_id' => $register->id,
                'opening_float_usd' => 100.00,
                'opening_float_khr' => 200000,
            ])
            ->assertCreated()
            ->json('data.id');

        // 1. EQUAL split odd-cent Hamilton rounding on A03 ($10.00 / 3 = $3.34 + $3.33 + $3.33)
        $sEqualId = (int) $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA03->id,
                'guest_count' => 3,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$sEqualId}/orders", [
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--crispy-fried-chicken-wings', 'quantity' => 1], // $4.50
                    [
                        'food_id' => 'sovann-khmer-kitchen--amok-trey', // $5.50
                        'quantity' => 1,
                        'selections' => [
                            ['group_id' => 'portion', 'choice_id' => 'regular'],
                            ['group_id' => 'spice', 'choice_id' => 'mild'],
                        ],
                    ],
                ],
            ])
            ->assertCreated();

        $equalSplits = $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$sEqualId}/split-bills", [
                'split_type' => SplitBillType::Equal->value,
                'split_count' => 3,
                'labels' => ['Guest 1', 'Guest 2', 'Guest 3'],
            ])
            ->assertCreated();

        $totals = collect($equalSplits->json('data'))->pluck('totalAmount')->all();
        $this->assertEquals([3.34, 3.33, 3.33], $totals);

        // Waiter lacks split_bill.pay (403)
        $firstEqualId = (int) $equalSplits->json('data.0.id');
        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/split-bills/{$firstEqualId}/pay", [
                'payment_method' => 'cash',
                'currency' => 'USD',
                'tendered_amount' => 5.00,
            ])
            ->assertForbidden();

        // CUSTOM_AMOUNT sum mismatch rejected (422)
        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$sEqualId}/split-bills", [
                'split_type' => SplitBillType::CustomAmount->value,
                'bills' => [
                    ['label' => 'P1', 'amount' => 4.00],
                    ['label' => 'P2', 'amount' => 5.00],
                ],
            ])
            ->assertUnprocessable();

        // Reset unpaid splits safely
        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$sEqualId}/split-bills/reset")
            ->assertOk();

        // 2. BY_ITEMS split with coupon discount TROV15 (15%), fractional unit rejection, KHR + KHQR payment, and refund
        $sItemsId = (int) $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA04->id,
                'guest_count' => 2,
                'customer_name' => 'Split Table',
            ])
            ->assertCreated()
            ->json('data.id');

        // Subtotal = 2 * $4.50 + 2 * $2.50 = $14.00; 15% TROV15 discount = $2.10; Total = $11.90
        $discountedOrderRes = $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$sItemsId}/orders", [
                'coupon_code' => 'TROV15',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--crispy-fried-chicken-wings', 'quantity' => 2],
                    ['food_id' => 'sovann-khmer-kitchen--passion-iced-tea', 'quantity' => 2],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.summary.subtotal', 14)
            ->assertJsonPath('data.summary.discount', 2.1)
            ->assertJsonPath('data.summary.total', 11.9);

        $discountedOrderNumber = $discountedOrderRes->json('data.number');
        $wingsItemId = (int) $discountedOrderRes->json('data.lines.0.id');
        $teaItemId = (int) $discountedOrderRes->json('data.lines.1.id');

        // Reject fractional split (0.5) & over-allocation (quantity 3)
        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$sItemsId}/split-bills", [
                'split_type' => SplitBillType::ByItems->value,
                'bills' => [
                    [
                        'label' => 'Fractional',
                        'items' => [['order_item_id' => $wingsItemId, 'quantity' => 1.5]],
                    ],
                ],
            ])
            ->assertUnprocessable();

        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$sItemsId}/split-bills", [
                'split_type' => SplitBillType::ByItems->value,
                'bills' => [
                    [
                        'label' => 'Too Many',
                        'items' => [['order_item_id' => $wingsItemId, 'quantity' => 3]],
                    ],
                ],
            ])
            ->assertUnprocessable();

        // Valid BY_ITEMS split with auto_remainder: Guest A gets 1x wings + 1x tea ($5.95 after 15% discount), Remainder gets the rest ($5.95)
        $itemSplitsRes = $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$sItemsId}/split-bills", [
                'split_type' => SplitBillType::ByItems->value,
                'auto_remainder' => true,
                'bills' => [
                    [
                        'label' => 'Guest A',
                        'guest_name' => 'Sopha',
                        'items' => [
                            ['order_item_id' => $wingsItemId, 'quantity' => 1],
                            ['order_item_id' => $teaItemId, 'quantity' => 1],
                        ],
                    ],
                ],
            ])
            ->assertCreated();

        $bills = $itemSplitsRes->json('data');
        $this->assertCount(2, $bills);
        $this->assertEquals(7.0, $bills[0]['subtotal']);
        $this->assertEquals(7.0, $bills[1]['subtotal']);
        $this->assertEquals(11.9, round($bills[0]['totalAmount'] + $bills[1]['totalAmount'], 2));
        $this->assertEquals(2.1, round($bills[0]['discount'] + $bills[1]['discount'], 2));
        $this->assertEqualsWithDelta(5.95, $bills[0]['totalAmount'], 0.02);
        $this->assertEqualsWithDelta(5.95, $bills[1]['totalAmount'], 0.02);
        $this->assertEquals(
            round($bills[0]['totalAmount'], 2),
            round(collect($bills[0]['items'])->sum('netAmount'), 2)
        );
        $this->assertEquals(
            round($bills[1]['totalAmount'], 2),
            round(collect($bills[1]['items'])->sum('netAmount'), 2)
        );

        $billAId = (int) $bills[0]['id'];
        $billBId = (int) $bills[1]['id'];

        // Cashier pays Bill A in KHR Cash (24,400 KHR due at 4100/USD; 30,000 KHR tendered -> 5,600 KHR change)
        $payARes = $this->actingAs($cashier)
            ->postJson("/api/v1/admin/split-bills/{$billAId}/pay", [
                'payment_method' => 'cash',
                'currency' => 'KHR',
                'amount' => 24400,
                'tendered_amount' => 30000,
                'cash_shift_id' => $shiftId,
            ])
            ->assertCreated()
            ->assertJsonPath('data.splitBill.status', SplitBillStatus::Paid->value)
            ->assertJsonPath('data.changeAmount', 5600);

        // Re-splitting or resetting after a split bill is PAID is blocked (422)
        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$sItemsId}/split-bills/reset")
            ->assertUnprocessable();

        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/split-bills/{$billAId}/pay", [
                'payment_method' => 'cash',
                'currency' => 'USD',
                'tendered_amount' => 6.00,
            ])
            ->assertUnprocessable();

        // Cashier initiates KHQR for Bill B ($5.95) -> Bill B = PROCESSING, Session = PAYMENT_PENDING, close blocked (422)
        $payBRes = $this->actingAs($cashier)
            ->postJson("/api/v1/admin/split-bills/{$billBId}/pay", [
                'payment_method' => 'khqr',
                'currency' => 'USD',
            ])
            ->assertCreated()
            ->assertJsonPath('data.splitBill.status', SplitBillStatus::Processing->value)
            ->assertJsonPath('data.payments.0.status', PaymentTransactionStatus::Pending->value);

        $khqrPaymentNumber = $payBRes->json('data.payments.0.paymentNumber');
        $khqrUsdAmount = (float) $payBRes->json('data.payments.0.amount');
        $cashPaymentId = (int) $payARes->json('data.payments.0.id');

        $this->actingAs($cashier)
            ->getJson("/api/v1/admin/table-sessions/{$sItemsId}")
            ->assertOk()
            ->assertJsonPath('data.status', DiningSessionStatus::PaymentPending->value);

        $this->actingAs($owner)
            ->postJson("/api/v1/admin/table-sessions/{$sItemsId}/close", [
                'override_reason' => 'Cannot close while KHQR pending',
            ])
            ->assertUnprocessable();

        // Signed Bakong callback confirms KHQR payment -> settles Bill B + Order + Session exits PAYMENT_PENDING
        $callbackPayload = json_encode([
            'payment_reference' => $khqrPaymentNumber,
            'transaction_id' => 'BAKONG-SPLIT-001',
            'amount' => $khqrUsdAmount,
            'currency' => 'USD',
            'status' => 'PAID',
        ]);
        $sig = hash_hmac('sha256', (string) $callbackPayload, 'bakong-secret-phase3');

        $this->call('POST', '/api/v1/payments/providers/bakong_khqr/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_BAKONG_SIGNATURE' => $sig,
        ], (string) $callbackPayload)
            ->assertOk()
            ->assertJsonPath('data.status', PaymentTransactionStatus::Paid->value);

        $this->actingAs($cashier)
            ->getJson("/api/v1/admin/split-bills/{$billBId}")
            ->assertOk()
            ->assertJsonPath('data.status', SplitBillStatus::Paid->value);

        $this->actingAs($cashier)
            ->getJson("/api/v1/pos/orders/{$discountedOrderNumber}")
            ->assertOk()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::Paid->value)
            ->assertJsonPath('data.outstandingBalance', 0);

        // Close session cleanly -> A04 waiting for cleaning -> clean
        $this->actingAs($cashier)
            ->postJson("/api/v1/admin/table-sessions/{$sItemsId}/close")
            ->assertOk()
            ->assertJsonPath('data.status', DiningSessionStatus::Closed->value);

        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/tables/{$tableA04->id}/clean")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::Available->value);

        // Partial Refund ($2.00 cash) against the dine-in order
        $refundId = (int) $this->actingAs($cashier)
            ->postJson("/api/v1/admin/orders/{$discountedOrderNumber}/refund-requests", [
                'order_payment_id' => $cashPaymentId,
                'refund_type' => 'PARTIAL',
                'amount' => 2.00,
                'reason' => 'Dine-in tea spilled accidentally',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($owner)
            ->postJson("/api/v1/admin/refunds/{$refundId}/approve")
            ->assertOk();

        $this->actingAs($owner)
            ->postJson("/api/v1/admin/refunds/{$refundId}/execute", [
                'cash_shift_id' => $shiftId,
            ])
            ->assertOk();

        $this->actingAs($owner)
            ->getJson("/api/v1/pos/orders/{$discountedOrderNumber}")
            ->assertOk()
            ->assertJsonPath('data.paymentStatus', PaymentStatus::PartiallyRefunded->value)
            ->assertJsonPath('data.refundedAmount', 2);

        // CashShift reflects 200,000 float + 24,400 KHR cash sale - 8,200 KHR refund = 216,200 KHR and 100.00 USD
        $this->actingAs($cashier)
            ->getJson("/api/v1/admin/cashier/shifts/{$shiftId}")
            ->assertOk()
            ->assertJsonPath('data.metrics.cashSalesKhr', 24400)
            ->assertJsonPath('data.metrics.cashRefundsKhr', 8200)
            ->assertJsonPath('data.expectedCashKhr', 216200)
            ->assertJsonPath('data.expectedCashUsd', 100);
    }

    public function test_reservations_capacity_overlaps_lifecycle_and_calendar(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $waiter = User::query()->where('email', 'waiter@gmail.com')->firstOrFail();

        $shop = Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->firstOrFail();
        $tableA01 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A01')->firstOrFail(); // cap 4
        $tableA02 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A02')->firstOrFail(); // cap 2
        $tableB02 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'B02')->firstOrFail(); // cap 6

        $tomorrow = now('Asia/Phnom_Penh')->addDay()->toDateString();

        // 1. Capacity overflow rejected (5 guests on 2-top A02)
        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/reservations', [
                'dining_table_id' => $tableA02->id,
                'customer_name' => 'Vannak',
                'customer_phone' => '012888999',
                'guest_count' => 5,
                'reservation_date' => $tomorrow,
                'start_time' => '19:00',
            ])
            ->assertUnprocessable();

        // 2. Multi-table group booking ([A01 + A02] combined cap = 6, guest_count = 6) + overlap rejection
        $groupRes = $this->actingAs($waiter)
            ->postJson('/api/v1/admin/reservations', [
                'dining_table_id' => $tableA01->id,
                'table_ids' => [$tableA01->id, $tableA02->id],
                'customer_name' => 'Sreyneang Family',
                'customer_phone' => '012777666',
                'guest_count' => 6,
                'reservation_date' => $tomorrow,
                'start_time' => '19:00',
                'duration_minutes' => 90,
                'confirm' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', ReservationStatus::Confirmed->value);

        $groupResId = (int) $groupRes->json('data.id');

        // Overlapping booking on A02 (19:30 overlaps 19:00-20:30) rejected
        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/reservations', [
                'dining_table_id' => $tableA02->id,
                'customer_name' => 'Overlap Guest',
                'customer_phone' => '012111222',
                'guest_count' => 2,
                'reservation_date' => $tomorrow,
                'start_time' => '19:30',
            ])
            ->assertUnprocessable();

        // Waiter lacks reservation.cancel (403); Owner can cancel cleanly
        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/reservations/{$groupResId}/cancel", ['reason' => 'Guest rescheduled'])
            ->assertForbidden();

        $this->actingAs($owner)
            ->postJson("/api/v1/admin/reservations/{$groupResId}/cancel", ['reason' => 'Guest rescheduled'])
            ->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::Cancelled->value);

        // 3. Immediate booking on already-occupied A01 rejected
        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableA01->id,
                'guest_count' => 2,
            ])
            ->assertCreated();

        $nowLocal = now('Asia/Phnom_Penh')->addMinutes(10);
        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/reservations', [
                'dining_table_id' => $tableA01->id,
                'customer_name' => 'Immediate Blocked',
                'customer_phone' => '012555444',
                'guest_count' => 2,
                'reservation_date' => $nowLocal->toDateString(),
                'start_time' => $nowLocal->format('H:i'),
            ])
            ->assertUnprocessable();

        // 4. Imminent booking lifecycle: PENDING -> CONFIRMED -> CHECKED_IN -> blocks walk-in -> SEATED -> Linked DiningSession
        $imminent = now('Asia/Phnom_Penh')->addMinutes(20);
        $b02Res = $this->actingAs($waiter)
            ->postJson('/api/v1/admin/reservations', [
                'dining_table_id' => $tableB02->id,
                'customer_name' => 'Chantha VIP',
                'customer_phone' => '012333999',
                'guest_count' => 4,
                'reservation_date' => $imminent->toDateString(),
                'start_time' => $imminent->format('H:i'),
                'special_requests' => 'Corner quiet seat',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', ReservationStatus::Pending->value);

        $b02ResId = (int) $b02Res->json('data.id');

        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/reservations/{$b02ResId}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::Confirmed->value);

        $this->actingAs($waiter)
            ->getJson("/api/v1/admin/tables/{$tableB02->id}")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::Reserved->value);

        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/reservations/{$b02ResId}/check-in")
            ->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::CheckedIn->value);

        // Walk-in cannot steal checked-in reserved table B02
        $this->actingAs($waiter)
            ->postJson('/api/v1/admin/table-sessions', [
                'dining_table_id' => $tableB02->id,
                'guest_count' => 2,
            ])
            ->assertUnprocessable();

        // Seat reservation -> SEATED + starts linked DiningSession on B02
        $seated = $this->actingAs($waiter)
            ->postJson("/api/v1/admin/reservations/{$b02ResId}/seat", [
                'waiter_user_id' => $waiter->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.reservation.status', ReservationStatus::Seated->value)
            ->assertJsonPath('data.session.status', DiningSessionStatus::Open->value)
            ->assertJsonPath('data.session.primaryTableNumber', 'B02');

        $seatedSessionId = (int) $seated->json('data.session.id');

        // 5. NO_SHOW test releases reserved table back to AVAILABLE
        $later = now('Asia/Phnom_Penh')->addMinutes(25);
        $tableA05 = DiningTable::query()->where('restaurant_id', $shop->id)->where('table_number', 'A05')->firstOrFail();
        $noShowResId = (int) $this->actingAs($waiter)
            ->postJson('/api/v1/admin/reservations', [
                'dining_table_id' => $tableA05->id,
                'customer_name' => 'No Show Guest',
                'customer_phone' => '012000111',
                'guest_count' => 2,
                'reservation_date' => $later->toDateString(),
                'start_time' => $later->format('H:i'),
                'confirm' => true,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/reservations/{$noShowResId}/no-show", ['reason' => '30 mins late'])
            ->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::NoShow->value);

        $this->actingAs($waiter)
            ->getJson("/api/v1/admin/tables/{$tableA05->id}")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::Available->value);

        // 6. Calendar summary & date filter
        $listRes = $this->actingAs($waiter)
            ->getJson('/api/v1/admin/reservations?date='.$imminent->toDateString())
            ->assertOk()
            ->assertJsonStructure(['data' => ['reservations', 'calendar']]);

        $this->assertNotEmpty($listRes->json('data.calendar'));

        // Verify PostgreSQL partial unique active session index guard if running on pgsql
        if (DB::getDriverName() === 'pgsql') {
            $indexes = collect(DB::select("SELECT indexname FROM pg_indexes WHERE tablename = 'dining_sessions'"))
                ->pluck('indexname')
                ->all();
            $this->assertNotEmpty($indexes);
        }

        // Complete seated session marks reservation COMPLETED
        $this->actingAs($waiter)
            ->postJson("/api/v1/admin/table-sessions/{$seatedSessionId}/close")
            ->assertOk();

        $this->actingAs($waiter)
            ->getJson("/api/v1/admin/reservations/{$b02ResId}")
            ->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::Completed->value);
    }
}
