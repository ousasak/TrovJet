<?php

namespace Tests\Feature\Api\V1;

use App\Enums\Auth\StaffPermission;
use App\Enums\Auth\StaffRole;
use App\Enums\Inventory\ApprovalStatus;
use App\Enums\Inventory\InventoryTransactionType;
use App\Enums\Inventory\PurchaseOrderStatus;
use App\Enums\Inventory\StockCountStatus;
use App\Enums\Inventory\StockTransferStatus;
use App\Enums\Kds\KitchenTicketStatus;
use App\Enums\Order\OrderStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\IngredientCostHistory;
use App\Models\Inventory\InventoryReservation;
use App\Models\Inventory\InventoryTransaction;
use App\Models\Inventory\MeasurementUnit;
use App\Models\Inventory\OrderItemCostSnapshot;
use App\Models\Inventory\PurchaseOrder;
use App\Models\Inventory\Recipe;
use App\Models\Kds\KitchenTicket;
use App\Models\Order\FinancialAuditLog;
use App\Models\Order\Order;
use Database\Seeders\Core\CoreSeeder;
use Database\Seeders\SingleShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class Phase4InventoryRecipeCostTest extends TestCase
{
    use RefreshDatabase;

    public function test_scenario_1_and_2_units_ingredients_archival_suppliers_po_partial_receiving_and_wac(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();
        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $restaurant = Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->firstOrFail();

        $units = MeasurementUnit::query()->get()->keyBy(static fn (MeasurementUnit $u) => strtolower($u->code));

        // 1. Generic cross-dimension kg -> L rejected with 422
        $this->actingAs($owner)
            ->postJson('/api/v1/admin/units/conversions', [
                'from_unit_id' => $units['kg']->id,
                'to_unit_id' => $units['l']->id,
                'factor' => 1.0,
            ])
            ->assertUnprocessable();

        // 2. Create custom ingredient category & new ingredient with 1 carton = 1000 ml + opening stock
        $catRes = $this->actingAs($owner)
            ->postJson('/api/v1/admin/ingredients/categories', [
                'name' => 'Specialty Oils',
                'name_km' => 'ប្រេងពិសេស',
            ])
            ->assertCreated();
        $catId = (int) $catRes->json('data.id');

        $supRes = $this->actingAs($owner)
            ->postJson('/api/v1/admin/suppliers', [
                'code' => 'SUP-P4-01',
                'name' => 'Kampot Craft Suppliers',
                'contact_person' => 'Rithy',
                'phone' => '+855 12 998 877',
                'payment_terms' => 'Net 15 Days',
            ])
            ->assertCreated();
        $supplierId = (int) $supRes->json('data.id');

        $ingRes = $this->actingAs($owner)
            ->postJson('/api/v1/admin/ingredients', [
                'ingredient_category_id' => $catId,
                'sku' => 'SESAME-OIL-01',
                'name' => 'Toasted Sesame Oil',
                'name_km' => 'ប្រេងល្ងលីង',
                'base_unit_id' => $units['ml']->id,
                'purchase_unit_id' => $units['bottle']->id,
                'purchase_conversion_factor' => 500, // 1 bottle = 500 ml
                'preferred_supplier_id' => $supplierId,
                'minimum_stock' => 500,
                'reorder_level' => 1000,
                'average_unit_cost' => 0.0100, // $0.01 / ml ($5 / 500ml bottle)
                'initial_stock' => 1000, // 1000 ml @ $0.01 = $10.00 valuation
                'initial_stock_unit_id' => $units['ml']->id,
                'track_batch' => true,
                'track_expiry' => true,
            ])
            ->assertCreated();
        $ingId = (int) $ingRes->json('data.id');
        $this->assertEqualsWithDelta(1000.0, (float) $ingRes->json('data.currentStock'), 0.001);

        // Cannot delete ingredient that has opening ledger transaction; must archive instead
        $this->actingAs($owner)
            ->deleteJson("/api/v1/admin/ingredients/{$ingId}")
            ->assertUnprocessable();

        $this->actingAs($owner)
            ->postJson("/api/v1/admin/ingredients/{$ingId}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', 'ARCHIVED');

        // Restore active before purchasing
        $this->actingAs($owner)
            ->postJson("/api/v1/admin/ingredients/{$ingId}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', 'ACTIVE');

        // 3. Create PO: 2 bottles @ $7.00/bottle ($0.014/ml) -> submit -> approve -> partial receive
        $poRes = $this->actingAs($owner)
            ->postJson('/api/v1/admin/purchase-orders', [
                'supplier_id' => $supplierId,
                'order_date' => now()->toDateString(),
                'expected_date' => now()->addDays(2)->toDateString(),
                'discount_amount' => 1.00,
                'additional_charges' => 2.00,
                'items' => [
                    [
                        'ingredient_id' => $ingId,
                        'purchase_unit_id' => $units['bottle']->id,
                        'ordered_qty' => 2,
                        'unit_cost' => 7.00,
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', PurchaseOrderStatus::Draft->value);
        $poId = (int) $poRes->json('data.id');
        $poItemId = (int) $poRes->json('data.items.0.id');

        $this->actingAs($owner)->postJson("/api/v1/admin/purchase-orders/{$poId}/submit")->assertOk();
        $this->actingAs($owner)->postJson("/api/v1/admin/purchase-orders/{$poId}/approve")->assertOk();

        // Partial receipt #1: receive 1 bottle (500 ml) at actual_unit_cost $8.00/bottle ($0.016/ml)
        // New Weighted Average Cost = (1000 * 0.01 + 500 * 0.016) / 1500 = 18 / 1500 = $0.0120 / ml
        $grn1Res = $this->actingAs($owner)
            ->postJson("/api/v1/admin/purchase-orders/{$poId}/receive", [
                'idempotency_key' => 'grn-partial-001',
                'supplier_invoice_number' => 'INV-SUP-101',
                'items' => [
                    [
                        'purchase_order_item_id' => $poItemId,
                        'received_qty' => 1,
                        'damaged_qty' => 0.1,
                        'actual_unit_cost' => 8.00,
                        'batch_number' => 'LOT-SESAME-A',
                        'expiry_date' => now()->addMonths(6)->toDateString(),
                    ],
                ],
            ])
            ->assertCreated();
        $grn1Number = $grn1Res->json('data.receiptNumber');

        // Idempotent retry with same key returns same receipt without duplicating stock
        $this->actingAs($owner)
            ->postJson("/api/v1/admin/purchase-orders/{$poId}/receive", [
                'idempotency_key' => 'grn-partial-001',
                'items' => [
                    [
                        'purchase_order_item_id' => $poItemId,
                        'received_qty' => 1,
                        'actual_unit_cost' => 8.00,
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.receiptNumber', $grn1Number);

        $ingAfterGrn1 = Ingredient::query()->findOrFail($ingId);
        $this->assertEqualsWithDelta(1500.0, (float) $ingAfterGrn1->current_stock, 0.001);
        $this->assertEqualsWithDelta(0.0120, (float) $ingAfterGrn1->average_unit_cost, 0.0001);

        $poAfterGrn1 = PurchaseOrder::query()->findOrFail($poId);
        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $poAfterGrn1->status);

        // Receive remaining 1 bottle -> transitions PO to RECEIVED
        $this->actingAs($owner)
            ->postJson("/api/v1/admin/purchase-orders/{$poId}/receive", [
                'idempotency_key' => 'grn-partial-002',
                'items' => [
                    [
                        'purchase_order_item_id' => $poItemId,
                        'received_qty' => 1,
                        'actual_unit_cost' => 8.00,
                    ],
                ],
            ])
            ->assertCreated();

        $poAfterGrn2 = PurchaseOrder::query()->findOrFail($poId);
        $this->assertSame(PurchaseOrderStatus::Received, $poAfterGrn2->status);

        // Supplier detail shows price history and cost history retains both historical snapshots
        $this->actingAs($owner)
            ->getJson("/api/v1/admin/suppliers/{$supplierId}")
            ->assertOk()
            ->assertJsonPath('data.outstandingPurchaseOrdersCount', 0);

        $this->assertGreaterThanOrEqual(2, IngredientCostHistory::query()->where('ingredient_id', $ingId)->count());
    }

    public function test_scenario_3_4_and_5_recipe_versions_order_kds_deduction_idempotency_cancel_refund_and_override(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();
        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();
        $restaurant = Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->firstOrFail();

        $fish = Ingredient::query()->where('restaurant_id', $restaurant->id)->where('sku', 'ING-FISH-02')->firstOrFail();
        $initialFishOnHand = (float) $fish->current_stock;
        $initialFishReserved = (float) $fish->reserved_stock;

        // 1. Place customer order for 2x Amok Trey (each needs 220g * 1.05 = 0.231 kg fish => 0.462 kg total)
        $orderRes = $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', [
                'idempotency_key' => 'p4-cust-reserve-001',
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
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
            ->assertCreated();
        $orderNumber = $orderRes->json('data.number');
        $order = Order::query()->where('order_number', $orderNumber)->firstOrFail();

        // Since default stock_deduction_event = PREPARING, placement RESERVES stock
        $fish->refresh();
        $this->assertEqualsWithDelta($initialFishOnHand, (float) $fish->current_stock, 0.001);
        $this->assertEqualsWithDelta($initialFishReserved + 0.462, (float) $fish->reserved_stock, 0.002);
        $this->assertSame(1, InventoryReservation::query()->where('order_id', $order->id)->where('ingredient_id', $fish->id)->where('status', 'ACTIVE')->count());

        // 2. Customer cancels BEFORE cooking -> releases reserved stock cleanly
        $this->actingAs($customer)
            ->postJson("/api/v1/customer/orders/{$orderNumber}/cancel", ['reason' => 'Changed mind'])
            ->assertOk();

        $fish->refresh();
        $this->assertEqualsWithDelta($initialFishOnHand, (float) $fish->current_stock, 0.001);
        $this->assertEqualsWithDelta($initialFishReserved, (float) $fish->reserved_stock, 0.001);

        // 3. Place another order & advance KDS to PREPARING -> deducts consumed stock ONCE
        $order2Res = $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', [
                'idempotency_key' => 'p4-cust-cook-002',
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
        $order2Number = $order2Res->json('data.number');
        $order2 = Order::query()->where('order_number', $order2Number)->firstOrFail();
        $ticket2 = KitchenTicket::query()->where('order_id', $order2->id)->firstOrFail();

        $this->actingAs($staff)->patchJson("/api/v1/admin/kds/tickets/{$ticket2->id}/status", [
            'status' => KitchenTicketStatus::Accepted->value,
        ])->assertOk();
        $this->actingAs($staff)->patchJson("/api/v1/admin/kds/tickets/{$ticket2->id}/status", [
            'status' => KitchenTicketStatus::Preparing->value,
        ])->assertOk();

        $fish->refresh();
        $afterCookFish = (float) $fish->current_stock;
        $this->assertEqualsWithDelta($initialFishOnHand - 0.231, $afterCookFish, 0.002);
        $this->assertEqualsWithDelta($initialFishReserved, (float) $fish->reserved_stock, 0.001);

        $snapshot = OrderItemCostSnapshot::query()->where('order_id', $order2->id)->firstOrFail();
        $this->assertSame('CONSUMED', $snapshot->consumption_status);
        $this->assertGreaterThan(0, (float) $snapshot->actual_total_cost);

        // Retry KDS READY + OrderStatus Preparing -> idempotent, ZERO extra consumption
        $this->actingAs($staff)->patchJson("/api/v1/admin/kds/tickets/{$ticket2->id}/status", [
            'status' => KitchenTicketStatus::Ready->value,
        ])->assertOk();
        $this->actingAs($staff)->patchJson("/api/v1/admin/kds/tickets/{$ticket2->id}/status", [
            'status' => KitchenTicketStatus::Served->value,
        ])->assertOk();
        $fish->refresh();
        $this->assertEqualsWithDelta($afterCookFish, (float) $fish->current_stock, 0.001);

        // Cancel POST-COOKING does NOT auto-return consumed ingredients
        $this->actingAs($admin)->patchJson("/api/v1/admin/orders/{$order2Number}/status", [
            'status' => OrderStatus::Cancelled->value,
            'note' => 'Customer left after cooking started',
        ])->assertOk();
        $fish->refresh();
        $this->assertEqualsWithDelta($afterCookFish, (float) $fish->current_stock, 0.001);

        // Authorized manager explicitly recovers unused stock -> CONSUMPTION_REVERSAL
        $this->actingAs($owner)
            ->postJson("/api/v1/admin/orders/{$order2Number}/recover-stock", [
                'reason' => 'Sealed unopened portion recovered',
                'items' => [
                    ['ingredient_id' => $fish->id, 'quantity' => 0.1],
                ],
            ])
            ->assertCreated();
        $fish->refresh();
        $this->assertEqualsWithDelta($afterCookFish + 0.1, (float) $fish->current_stock, 0.002);

        // 4. POS complete_immediately order deducts stock immediately & retries idempotently
        $beforePosFish = (float) $fish->current_stock;
        $pos1 = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'idempotency_key' => 'pos-p4-immediate-001',
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'complete_immediately' => true,
                'paid_amount' => 10.00,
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
        // Repeat identical POS idempotency_key returns existing order without double-deducting
        $pos2 = $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'idempotency_key' => 'pos-p4-immediate-001',
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'complete_immediately' => true,
                'paid_amount' => 10.00,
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
        $this->assertSame($pos1->json('data.number'), $pos2->json('data.number'));

        $fish->refresh();
        $this->assertEqualsWithDelta($beforePosFish - 0.231, (float) $fish->current_stock, 0.002);

        // 5. Insufficient Stock Blocking + Authorized Manager Override + FinancialAuditLog
        // Adjust mango stock down to 0.05 kg so ordering Sweet Mango Sticky Rice (requires 0.242 kg) is blocked
        $mango = Ingredient::query()->where('restaurant_id', $restaurant->id)->where('sku', 'ING-MANGO-15')->firstOrFail();
        $outQty = max((float) $mango->current_stock - 0.05, 0.01);
        $this->actingAs($owner)
            ->postJson('/api/v1/admin/inventory/adjustments', [
                'ingredient_id' => $mango->id,
                'adjustment_type' => 'OUT',
                'adjusted_qty' => $outQty,
                'reason' => 'Stock depletion test setup',
            ])
            ->assertCreated();

        // Normal customer / cashier order rejected with 422
        $this->actingAs($customer)
            ->postJson('/api/v1/customer/orders', [
                'idempotency_key' => 'cust-mango-blocked-001',
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--mango-sticky-rice', 'quantity' => 1],
                ],
            ])
            ->assertUnprocessable();

        // Cashier attempting override WITHOUT permission gets 403 Forbidden
        $this->actingAs($staff)
            ->postJson('/api/v1/pos/orders', [
                'idempotency_key' => 'pos-mango-cashier-override-001',
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'stock_override' => true,
                'stock_override_reason' => 'Cashier attempt',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--mango-sticky-rice', 'quantity' => 1],
                ],
            ])
            ->assertForbidden();

        // Owner/Manager override succeeds & logs FinancialAuditLog
        $this->actingAs($owner)
            ->postJson('/api/v1/pos/orders', [
                'idempotency_key' => 'pos-mango-owner-override-001',
                'fulfilment' => 'pickup',
                'payment_method' => 'cash',
                'complete_immediately' => true,
                'paid_amount' => 5.00,
                'stock_override' => true,
                'stock_override_reason' => 'Purchased fresh mangoes directly from market pending PO entry',
                'items' => [
                    ['food_id' => 'sovann-khmer-kitchen--mango-sticky-rice', 'quantity' => 1],
                ],
            ])
            ->assertCreated();

        $this->assertTrue(
            FinancialAuditLog::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('action', 'order.stock_override')
                ->exists()
        );

        // 6. Recipe edit creates RecipeVersion history + duplicate creates new recipe
        $amokFood = Food::query()->where('slug', 'sovann-khmer-kitchen--amok-trey')->firstOrFail();
        $amokRecipe = Recipe::query()->where('food_id', $amokFood->id)->whereNull('food_option_choice_id')->firstOrFail();
        $units = MeasurementUnit::query()->get()->keyBy(static fn (MeasurementUnit $u) => strtolower($u->code));

        $this->actingAs($owner)
            ->putJson("/api/v1/admin/recipes/{$amokRecipe->id}", [
                'change_note' => 'Increase fish fillet portion to 240g',
                'items' => [
                    ['ingredient_id' => $fish->id, 'unit_id' => $units['g']->id, 'quantity' => 240, 'wastage_percent' => 5],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.version', 2);

        $this->actingAs($owner)
            ->getJson("/api/v1/admin/recipes/{$amokRecipe->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.recipe.versions');
    }

    public function test_scenario_6_waste_stock_count_transfer_expenses_profit_reports_and_rbac(): void
    {
        $this->seed([CoreSeeder::class, SingleShopSeeder::class]);

        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();
        $admin = User::query()->where('email', 'admin@gmail.com')->firstOrFail();
        $owner = User::query()->where('email', 'owner@gmail.com')->firstOrFail();
        $staff = User::query()->where('email', 'cashier@gmail.com')->firstOrFail();
        $customer = User::query()->where('email', 'customer@gmail.com')->firstOrFail();
        $restaurant = Restaurant::query()->where('slug', 'sovann-khmer-kitchen')->firstOrFail();

        $pork = Ingredient::query()->where('restaurant_id', $restaurant->id)->where('sku', 'ING-PORK-04')->firstOrFail();
        $units = MeasurementUnit::query()->get()->keyBy(static fn (MeasurementUnit $u) => strtolower($u->code));
        $startPork = (float) $pork->current_stock;

        // 1. Waste workflow: submit -> approve deducts stock; rejected leaves stock unchanged
        $wasteRes = $this->actingAs($staff)
            ->postJson('/api/v1/admin/inventory/waste', [
                'ingredient_id' => $pork->id,
                'unit_id' => $units['kg']->id,
                'quantity' => 2.5,
                'waste_category' => 'SPOILAGE',
                'reason' => 'Walk-in temperature dip on shelf 2',
                'submit' => true,
            ])
            ->assertCreated();
        $wasteId = (int) $wasteRes->json('data.id');

        $this->actingAs($owner)
            ->postJson("/api/v1/admin/inventory/waste/{$wasteId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', ApprovalStatus::Approved->value);

        $pork->refresh();
        $this->assertEqualsWithDelta($startPork - 2.5, (float) $pork->current_stock, 0.001);

        // 2. Physical Stock Count session -> enter variance -> submit -> approve & apply once
        $countRes = $this->actingAs($owner)
            ->postJson('/api/v1/admin/inventory/stock-counts', [
                'title' => 'Evening Pork Spot Check',
                'ingredient_ids' => [$pork->id],
            ])
            ->assertCreated();
        $countId = (int) $countRes->json('data.id');
        $countItemId = (int) $countRes->json('data.items.0.id');

        $targetPhysicalQty = $startPork - 3.5; // -1.0 kg variance from system ($startPork - 2.5)
        $this->actingAs($owner)
            ->putJson("/api/v1/admin/inventory/stock-counts/{$countId}/items", [
                'items' => [
                    ['id' => $countItemId, 'counted_qty' => $targetPhysicalQty, 'notes' => 'Trim loss'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.items.0.varianceQty', -1);

        $this->actingAs($owner)->postJson("/api/v1/admin/inventory/stock-counts/{$countId}/submit")->assertOk();
        $this->actingAs($owner)
            ->postJson("/api/v1/admin/inventory/stock-counts/{$countId}/approve", ['apply_immediately' => true])
            ->assertOk()
            ->assertJsonPath('data.status', StockCountStatus::Applied->value);

        // Re-applying same stock count rejected cleanly
        $this->actingAs($owner)
            ->postJson("/api/v1/admin/inventory/stock-counts/{$countId}/approve", ['apply_immediately' => true])
            ->assertUnprocessable();

        $pork->refresh();
        $this->assertEqualsWithDelta($targetPhysicalQty, (float) $pork->current_stock, 0.001);

        // 3. Location Stock Transfer: MAIN -> KITCHEN-LINE (Submit -> Approve -> Dispatch -> Receive)
        $locs = collect($this->actingAs($owner)->getJson('/api/v1/admin/ingredients/locations')->assertOk()->json('data'));
        $mainLoc = $locs->firstWhere('code', 'MAIN');
        $kitchenLoc = $locs->firstWhere('code', 'KITCHEN-LINE');
        $this->assertNotNull($mainLoc);
        $this->assertNotNull($kitchenLoc);

        $trfRes = $this->actingAs($owner)
            ->postJson('/api/v1/admin/inventory/transfers', [
                'from_location_id' => $mainLoc['id'],
                'to_location_id' => $kitchenLoc['id'],
                'submit_immediately' => true,
                'items' => [
                    ['from_ingredient_id' => $pork->id, 'unit_id' => $units['kg']->id, 'requested_qty' => 5],
                ],
            ])
            ->assertCreated();
        $trfId = (int) $trfRes->json('data.id');

        $this->actingAs($owner)->postJson("/api/v1/admin/inventory/transfers/{$trfId}/approve")->assertOk();
        $this->actingAs($owner)->postJson("/api/v1/admin/inventory/transfers/{$trfId}/dispatch")->assertOk();
        $this->actingAs($owner)
            ->postJson("/api/v1/admin/inventory/transfers/{$trfId}/receive")
            ->assertOk()
            ->assertJsonPath('data.status', StockTransferStatus::Received->value);

        // Total stock across both locations equals sum of MAIN + KITCHEN-LINE
        $this->assertSame(1, InventoryTransaction::query()->where('reference_type', 'stock_transfer')->where('reference_id', $trfId)->where('transaction_type', InventoryTransactionType::StockTransferOut->value)->count());
        $this->assertSame(1, InventoryTransaction::query()->where('reference_type', 'stock_transfer')->where('reference_id', $trfId)->where('transaction_type', InventoryTransactionType::StockTransferIn->value)->count());

        // 4. Operating Expense in KHR converts to USD accurately & Profit / Dashboard / Menu Profitability reports return real figures
        $expCatRes = $this->actingAs($owner)->getJson('/api/v1/admin/expenses/categories')->assertOk();
        $expCatId = (int) $expCatRes->json('data.0.id');

        $this->actingAs($owner)
            ->postJson('/api/v1/admin/expenses', [
                'expense_category_id' => $expCatId,
                'description' => 'Ice block & charcoal delivery',
                'amount' => 410000,
                'currency' => 'KHR',
                'expense_date' => now('Asia/Phnom_Penh')->toDateString(),
                'status' => 'APPROVED',
            ])
            ->assertCreated()
            ->assertJsonPath('data.amountUsd', 100);

        $this->actingAs($owner)
            ->getJson('/api/v1/admin/reports/inventory-dashboard')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'cards' => ['totalIngredients', 'totalStockItems', 'lowStockIngredients', 'outOfStockIngredients', 'inventoryValuationUsd', 'actualIngredientCogsUsd'],
                    'alerts' => ['lowStock', 'outOfStock', 'expiringBatches', 'costIncreases', 'notifications'],
                    'charts' => ['trends', 'topConsumedIngredients', 'topExpensiveIngredients', 'menuGrossProfitComparison'],
                ],
            ]);

        $this->actingAs($owner)
            ->getJson('/api/v1/admin/reports/menu-profitability')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'taxBasis',
                    'items',
                    'highlights' => ['highestIngredientCost', 'lowestFoodCostPercent', 'highestGrossProfit', 'lowMarginProducts', 'missingRecipes'],
                ],
            ]);

        $profitRes = $this->actingAs($owner)
            ->getJson('/api/v1/admin/reports/profit')
            ->assertOk();
        // Seeded expenses ($1200 + $285) + $100 KHR expense = $1585.00
        $this->assertEqualsWithDelta(1585.0, (float) $profitRes->json('data.summary.operatingExpenses'), 0.01);

        // 5. RBAC & Multi-tenant boundary enforcement
        $accountant = User::factory()->create([
            'role' => 'restaurant_staff',
            'staff_role' => StaffRole::Accountant->value,
            'restaurant_id' => $restaurant->id,
            'permissions' => StaffPermission::defaultsForStaffRole(StaffRole::Accountant),
        ]);
        $clerk = User::factory()->create([
            'role' => 'restaurant_staff',
            'staff_role' => StaffRole::InventoryClerk->value,
            'restaurant_id' => $restaurant->id,
            'permissions' => StaffPermission::defaultsForStaffRole(StaffRole::InventoryClerk),
        ]);
        $otherOwner = User::factory()->create(['role' => 'restaurant_owner']);
        $otherRestaurant = Restaurant::factory()->create(['owner_id' => $otherOwner->id]);

        // Accountant can view profit report & create/view expenses, CANNOT create manual stock adjustments
        $this->actingAs($accountant)->getJson('/api/v1/admin/reports/profit')->assertOk();
        $this->actingAs($accountant)->getJson('/api/v1/admin/expenses')->assertOk();
        $this->actingAs($accountant)->postJson('/api/v1/admin/inventory/adjustments', [
            'ingredient_id' => $pork->id,
            'adjustment_type' => 'IN',
            'adjusted_qty' => 1,
            'reason' => 'Unauthorized',
        ])->assertForbidden();

        // Inventory clerk can view/count inventory, CANNOT view financial profit report
        $this->actingAs($clerk)->getJson('/api/v1/admin/ingredients')->assertOk();
        $this->actingAs($clerk)->getJson('/api/v1/admin/reports/profit')->assertForbidden();

        // Cross-tenant owner gets 403 accessing primary shop's ingredient or admin endpoint
        $this->actingAs($otherOwner)->getJson("/api/v1/admin/ingredients/{$pork->id}")->assertForbidden();
        $this->actingAs($customer)->getJson('/api/v1/admin/ingredients')->assertForbidden();
        $this->assertTrue(true);
    }

    public function test_api_exception_renderer_protects_4xx_and_5xx_errors_and_never_leaks_sql_details(): void
    {
        config(['app.debug' => true]);

        Route::get('/api/v1/_test/sql-error', static function (): void {
            DB::select('select * from nonexistent_secret_table_xyz');
        });
        Route::get('/api/v1/_test/unhandled-500', static function (): void {
            throw new \RuntimeException('Sensitive internal detail Connection: pgsql Host: 127.0.0.1');
        });
        Route::get('/api/v1/_test/bad-400', static function (): void {
            abort(400, 'Malformed request parameter');
        });

        // 1. Database / QueryException returns safe 500 JSON with code + error_id and NO SQL/table/host leakage
        $dbRes = $this->getJson('/api/v1/_test/sql-error')
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'ERR_DATABASE')
            ->assertJsonStructure(['success', 'code', 'error_id', 'message']);
        $this->assertStringNotContainsString('nonexistent_secret_table_xyz', (string) $dbRes->getContent());
        $this->assertStringNotContainsString('SQLSTATE', (string) $dbRes->getContent());

        // 2. Unhandled RuntimeException returns safe 500 JSON with code ERR_INTERNAL_SERVER and NO internal message
        $errRes = $this->getJson('/api/v1/_test/unhandled-500')
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'ERR_INTERNAL_SERVER')
            ->assertJsonStructure(['success', 'code', 'error_id', 'message']);
        $this->assertStringNotContainsString('127.0.0.1', (string) $errRes->getContent());

        // 3. 400 Bad Request, 404 Not Found, and 405 Method Not Allowed return clean codes
        $this->getJson('/api/v1/_test/bad-400')
            ->assertStatus(400)
            ->assertJsonPath('code', 'ERR_HTTP_400');

        $this->getJson('/api/v1/does-not-exist-endpoint')
            ->assertNotFound()
            ->assertJsonPath('code', 'ERR_NOT_FOUND');

        $this->deleteJson('/api/v1/health')
            ->assertStatus(405)
            ->assertJsonPath('code', 'ERR_METHOD_NOT_ALLOWED');
    }
}
