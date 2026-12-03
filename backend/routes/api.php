<?php

use App\Http\Controllers\Api\V1\Admin\ActivityLogController;
use App\Http\Controllers\Api\V1\Admin\AnalyticsController;
use App\Http\Controllers\Api\V1\Admin\CashierShiftController;
use App\Http\Controllers\Api\V1\Admin\CategoryController;
use App\Http\Controllers\Api\V1\Admin\ComboController;
use App\Http\Controllers\Api\V1\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\DeliveryController;
use App\Http\Controllers\Api\V1\Admin\DeliveryZoneController;
use App\Http\Controllers\Api\V1\Admin\DiningSessionController;
use App\Http\Controllers\Api\V1\Admin\DiningTableController;
use App\Http\Controllers\Api\V1\Admin\DriverController;
use App\Http\Controllers\Api\V1\Admin\ExpenseController;
use App\Http\Controllers\Api\V1\Admin\FloorController;
use App\Http\Controllers\Api\V1\Admin\FoodController as AdminFoodController;
use App\Http\Controllers\Api\V1\Admin\IngredientController;
use App\Http\Controllers\Api\V1\Admin\InventoryOperationsController;
use App\Http\Controllers\Api\V1\Admin\InventoryReportController;
use App\Http\Controllers\Api\V1\Admin\KdsController;
use App\Http\Controllers\Api\V1\Admin\LoyaltyController;
use App\Http\Controllers\Api\V1\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\V1\Admin\PaymentController;
use App\Http\Controllers\Api\V1\Admin\PromotionController;
use App\Http\Controllers\Api\V1\Admin\PurchaseOrderController;
use App\Http\Controllers\Api\V1\Admin\RecipeController;
use App\Http\Controllers\Api\V1\Admin\RefundController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\RestaurantController as AdminRestaurantController;
use App\Http\Controllers\Api\V1\Admin\ShopSettingsController;
use App\Http\Controllers\Api\V1\Admin\SplitBillController;
use App\Http\Controllers\Api\V1\Admin\SupplierController;
use App\Http\Controllers\Api\V1\Admin\TableReservationController;
use App\Http\Controllers\Api\V1\Admin\UnitController;
use App\Http\Controllers\Api\V1\Admin\UploadController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Admin\WaiterController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\ProfileController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Catalog\CouponController as CatalogCouponController;
use App\Http\Controllers\Api\V1\Catalog\FoodController as CatalogFoodController;
use App\Http\Controllers\Api\V1\Catalog\RestaurantController as CatalogRestaurantController;
use App\Http\Controllers\Api\V1\Catalog\ShopController;
use App\Http\Controllers\Api\V1\Customer\AddressController;
use App\Http\Controllers\Api\V1\Customer\OrderController as CustomerOrderController;
use App\Http\Controllers\Api\V1\Customer\Phase5CustomerController;
use App\Http\Controllers\Api\V1\Driver\DriverPortalController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\POS\BakongKhqrController as PosBakongKhqrController;
use App\Http\Controllers\Api\V1\POS\OrderController as PosOrderController;
use App\Http\Controllers\Api\V1\Storefront\CatalogOverviewController;
use App\Http\Controllers\Api\V1\Storefront\PromotionOverviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // HEALTH
    Route::get('health', [HealthController::class, 'show']);

    // AUTH
    Route::prefix('auth')->group(function (): void {
        Route::post('register', RegisterController::class)->middleware('throttle:auth-register');
        Route::post('login', [LoginController::class, 'store'])->middleware('throttle:auth-login');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('logout', [LoginController::class, 'destroy']);
            Route::get('me', [ProfileController::class, 'show']);
            Route::patch('me', [ProfileController::class, 'update']);
            Route::match(['put', 'patch'], 'password', [ProfileController::class, 'updatePassword'])
                ->middleware('throttle:auth-login');
        });
    });

    // CATALOG
    Route::get('shop', [ShopController::class, 'show']);
    Route::get('categories', [ShopController::class, 'categories']);
    Route::get('coupons/validate', [CatalogCouponController::class, 'validateCode'])
        ->middleware('throttle:coupon-validate');

    // Products & Foods (with backward-compatible aliases)
    Route::get('foods', [CatalogFoodController::class, 'index']);
    Route::get('foods/{id}', [CatalogFoodController::class, 'show']);
    Route::get('products', [CatalogFoodController::class, 'index']);
    Route::get('products/{id}', [CatalogFoodController::class, 'show']);

    // Preserved restaurant endpoints
    Route::get('restaurants', [CatalogRestaurantController::class, 'index']);
    Route::get('restaurants/{slug}', [CatalogRestaurantController::class, 'show']);

    // STOREFRONT
    Route::prefix('storefront')->group(function (): void {
        Route::get('bootstrap', CatalogOverviewController::class);
        Route::get('promotions/active', [PromotionOverviewController::class, 'activePromotions']);
        Route::get('combos', [PromotionOverviewController::class, 'activeCombos']);
        Route::get('delivery-zones', [PromotionOverviewController::class, 'deliveryZones']);
    });
    Route::get('promotions/active', [PromotionOverviewController::class, 'activePromotions']);
    Route::get('combos', [PromotionOverviewController::class, 'activeCombos']);
    Route::get('delivery-zones', [PromotionOverviewController::class, 'deliveryZones']);

    // CUSTOMER
    Route::prefix('customer')
        ->middleware(['auth:sanctum', 'role:customer'])
        ->group(function (): void {
            Route::get('orders', [CustomerOrderController::class, 'index']);
            Route::post('orders/preview', [CustomerOrderController::class, 'preview'])->middleware('throttle:order-write');
            Route::post('orders', [CustomerOrderController::class, 'store'])->middleware('throttle:order-write');
            Route::get('orders/{order}', [CustomerOrderController::class, 'show']);
            Route::get('orders/{order}/delivery', [Phase5CustomerController::class, 'orderDelivery']);
            Route::match(['post', 'patch'], 'orders/{order}/cancel', [CustomerOrderController::class, 'cancel'])
                ->middleware('throttle:order-write');
            Route::post('orders/{order}/payments/initiate', [CustomerOrderController::class, 'initiatePayment'])
                ->middleware('throttle:order-write');
            Route::post('orders/{order}/payments/{payment}/check-status', [CustomerOrderController::class, 'checkPaymentStatus']);

            Route::post('delivery-zones/check', [Phase5CustomerController::class, 'checkDeliveryZone']);

            Route::get('loyalty', [Phase5CustomerController::class, 'loyaltySummary']);
            Route::post('loyalty/rewards/{loyaltyReward}/redeem', [Phase5CustomerController::class, 'redeemReward'])->middleware('throttle:order-write');
            Route::post('loyalty/redemptions/{loyaltyRedemption}/cancel', [Phase5CustomerController::class, 'cancelRedemption']);

            Route::get('addresses', [AddressController::class, 'index']);
            Route::post('addresses', [AddressController::class, 'store']);
            Route::patch('addresses/{customerAddress}', [AddressController::class, 'update']);
            Route::delete('addresses/{customerAddress}', [AddressController::class, 'destroy']);
        });

    // POS
    Route::prefix('pos')
        ->middleware(['auth:sanctum', 'role:admin,restaurant_owner,restaurant_staff'])
        ->group(function (): void {
            Route::get('orders', [PosOrderController::class, 'index']);
            Route::post('orders/preview', [PosOrderController::class, 'preview']);
            Route::post('orders', [PosOrderController::class, 'store'])->middleware('throttle:order-write');
            Route::get('orders/{order}', [PosOrderController::class, 'show']);
            Route::patch('orders/{order}/status', [PosOrderController::class, 'updateStatus']);
            Route::patch('orders/{order}/payment', [PosOrderController::class, 'updatePayment']);
            Route::post('orders/{order}/items/{item}/cancel', [PosOrderController::class, 'cancelItem']);

            Route::get('khqr/config', [PosBakongKhqrController::class, 'config']);
            Route::post('khqr/generate', [PosBakongKhqrController::class, 'generate']);
            Route::post('khqr/check', [PosBakongKhqrController::class, 'check']);
        });

    // PAYMENT PROVIDER CALLBACKS (HMAC / Signature Authenticated)
    Route::post('payments/providers/{provider}/callback', [PaymentWebhookController::class, 'callback'])
        ->middleware('throttle:order-write');

    // RESTAURANT OPERATIONS (KDS, PAYMENTS, CASHIER SHIFTS, REFUNDS — Fine-grained RBAC in Controllers/Services)
    Route::prefix('admin')
        ->middleware(['auth:sanctum', 'role:admin,restaurant_owner,restaurant_staff'])
        ->group(function (): void {
            // Kitchen Display System (KDS)
            Route::get('kds/board', [KdsController::class, 'board']);
            Route::get('kds/stations', [KdsController::class, 'stations']);
            Route::post('kds/stations', [KdsController::class, 'storeStation']);
            Route::patch('kds/stations/{station}', [KdsController::class, 'updateStation']);
            Route::get('kds/tickets/{ticket}', [KdsController::class, 'showTicket']);
            Route::patch('kds/tickets/{ticket}/status', [KdsController::class, 'updateTicketStatus']);
            Route::patch('kds/tickets/{ticket}/priority', [KdsController::class, 'updateTicketPriority']);
            Route::patch('kds/items/{item}/status', [KdsController::class, 'updateItemStatus']);
            Route::post('kds/notifications/{notification}/ack', [KdsController::class, 'acknowledgeNotification']);

            // Order Item Cancellation & Order Payments Ledger
            Route::post('orders/{order}/items/{item}/cancel', [PosOrderController::class, 'cancelItem']);
            Route::post('orders/{order}/payments', [PaymentController::class, 'storeForOrder']);
            Route::post('orders/{order}/refund-requests', [RefundController::class, 'store']);

            // Payment Ledger & Verification
            Route::get('payments', [PaymentController::class, 'index']);
            Route::get('payments/{payment}', [PaymentController::class, 'show']);
            Route::post('payments/{payment}/verify', [PaymentController::class, 'verify']);
            Route::post('payments/{payment}/reject', [PaymentController::class, 'reject']);
            Route::post('payments/{payment}/check-status', [PaymentController::class, 'checkStatus']);

            // Cashier Registers, Shifts & Cash Movements
            Route::get('cashier/registers', [CashierShiftController::class, 'registers']);
            Route::get('cashier/shifts/current', [CashierShiftController::class, 'current']);
            Route::get('cashier/shifts', [CashierShiftController::class, 'index']);
            Route::post('cashier/shifts/open', [CashierShiftController::class, 'open']);
            Route::get('cashier/shifts/{shift}', [CashierShiftController::class, 'show']);
            Route::post('cashier/shifts/{shift}/close', [CashierShiftController::class, 'close']);
            Route::post('cashier/shifts/{shift}/review', [CashierShiftController::class, 'review']);
            Route::post('cashier/shifts/{shift}/reopen', [CashierShiftController::class, 'reopen']);
            Route::post('cashier/shifts/{shift}/movements', [CashierShiftController::class, 'recordMovement']);
            Route::get('cashier/movements', [CashierShiftController::class, 'movements']);

            // Refunds & Voids
            Route::get('refunds', [RefundController::class, 'index']);
            Route::get('refunds/{refundRequest}', [RefundController::class, 'show']);
            Route::post('refunds/{refundRequest}/approve', [RefundController::class, 'approve']);
            Route::post('refunds/{refundRequest}/reject', [RefundController::class, 'reject']);
            Route::post('refunds/{refundRequest}/execute', [RefundController::class, 'execute']);
            Route::post('refunds/{refundRequest}/complete-manual', [RefundController::class, 'completeManual']);

            // Phase 3: Floors, Dining Tables & Interactive Floor Plan
            Route::get('floors', [FloorController::class, 'index']);
            Route::post('floors', [FloorController::class, 'store']);
            Route::match(['put', 'patch'], 'floors/{floor}', [FloorController::class, 'update']);
            Route::delete('floors/{floor}', [FloorController::class, 'destroy']);

            Route::get('tables/transfers', [DiningTableController::class, 'transfers']);
            Route::get('tables/merges', [DiningTableController::class, 'merges']);
            Route::patch('tables/floor-plan/layout', [DiningTableController::class, 'saveLayout']);
            Route::get('tables', [DiningTableController::class, 'index']);
            Route::post('tables', [DiningTableController::class, 'store']);
            Route::get('tables/{table}', [DiningTableController::class, 'show']);
            Route::match(['put', 'patch'], 'tables/{table}', [DiningTableController::class, 'update']);
            Route::delete('tables/{table}', [DiningTableController::class, 'destroy']);
            Route::patch('tables/{table}/status', [DiningTableController::class, 'updateStatus']);
            Route::post('tables/{table}/clean', [DiningTableController::class, 'markCleaned']);

            // Table Transfers & Merges
            Route::get('table-transfers', [DiningTableController::class, 'transfers']);
            Route::post('table-transfers', [DiningSessionController::class, 'storeTransfer']);
            Route::get('table-merges', [DiningTableController::class, 'merges']);
            Route::post('table-merges', [DiningTableController::class, 'storeMerge']);

            // Dine-In Table Sessions / Open Tabs
            Route::get('table-sessions', [DiningSessionController::class, 'index']);
            Route::post('table-sessions', [DiningSessionController::class, 'store'])->middleware('throttle:order-write');
            Route::get('table-sessions/{session}', [DiningSessionController::class, 'show']);
            Route::patch('table-sessions/{session}', [DiningSessionController::class, 'update']);
            Route::post('table-sessions/{session}/orders', [DiningSessionController::class, 'addOrder'])->middleware('throttle:order-write');
            Route::post('table-sessions/{session}/request-bill', [DiningSessionController::class, 'requestBill']);
            Route::post('table-sessions/{session}/reopen-tab', [DiningSessionController::class, 'reopenTab']);
            Route::get('table-sessions/{session}/bill', [DiningSessionController::class, 'bill']);
            Route::post('table-sessions/{session}/payments', [DiningSessionController::class, 'recordPayment'])->middleware('throttle:order-write');
            Route::post('table-sessions/{session}/transfer', [DiningSessionController::class, 'transfer']);
            Route::post('table-sessions/{session}/merge', [DiningSessionController::class, 'merge']);
            Route::post('table-sessions/{session}/close', [DiningSessionController::class, 'close']);
            Route::post('table-sessions/{session}/cancel', [DiningSessionController::class, 'cancel']);

            // Split Bills
            Route::get('split-bills', [SplitBillController::class, 'index']);
            Route::post('table-sessions/{session}/split-bills', [SplitBillController::class, 'store']);
            Route::post('table-sessions/{session}/split-bills/reset', [SplitBillController::class, 'resetForSession']);
            Route::get('split-bills/{splitBill}', [SplitBillController::class, 'show']);
            Route::delete('split-bills/{splitBill}', [SplitBillController::class, 'destroy']);
            Route::post('split-bills/{splitBill}/pay', [SplitBillController::class, 'pay'])->middleware('throttle:order-write');

            // Table Reservations
            Route::get('reservations', [TableReservationController::class, 'index']);
            Route::post('reservations', [TableReservationController::class, 'store']);
            Route::get('reservations/{reservation}', [TableReservationController::class, 'show']);
            Route::match(['put', 'patch'], 'reservations/{reservation}', [TableReservationController::class, 'update']);
            Route::post('reservations/{reservation}/confirm', [TableReservationController::class, 'confirm']);
            Route::post('reservations/{reservation}/check-in', [TableReservationController::class, 'checkIn']);
            Route::post('reservations/{reservation}/seat', [TableReservationController::class, 'seat']);
            Route::post('reservations/{reservation}/cancel', [TableReservationController::class, 'cancel']);
            Route::post('reservations/{reservation}/no-show', [TableReservationController::class, 'noShow']);

            // Waiter Workspace
            Route::get('waiter/overview', [WaiterController::class, 'overview']);
            Route::get('waiter/staff', [WaiterController::class, 'staff']);

            // Phase 4: Staff-accessible image upload for ingredients, waste, expenses
            Route::post('inventory/uploads/image', [UploadController::class, 'store']);

            // Phase 4: Measurement Units & Conversions
            Route::get('units', [UnitController::class, 'index']);
            Route::post('units', [UnitController::class, 'store']);
            Route::get('units/conversions', [UnitController::class, 'conversions']);
            Route::post('units/conversions', [UnitController::class, 'storeConversion']);
            Route::put('units/{unit}', [UnitController::class, 'update']);

            // Phase 4: Ingredients, Categories, Locations & Ledger
            Route::get('ingredients/categories', [IngredientController::class, 'categories']);
            Route::post('ingredients/categories', [IngredientController::class, 'storeCategory']);
            Route::put('ingredients/categories/{category}', [IngredientController::class, 'updateCategory']);
            Route::get('ingredients/locations', [IngredientController::class, 'locations']);
            Route::get('ingredients/transactions', [IngredientController::class, 'transactions']);
            Route::get('ingredients', [IngredientController::class, 'index']);
            Route::post('ingredients', [IngredientController::class, 'store']);
            Route::get('ingredients/{ingredient}', [IngredientController::class, 'show']);
            Route::put('ingredients/{ingredient}', [IngredientController::class, 'update']);
            Route::patch('ingredients/{ingredient}', [IngredientController::class, 'update']);
            Route::post('ingredients/{ingredient}/archive', [IngredientController::class, 'archive']);
            Route::delete('ingredients/{ingredient}', [IngredientController::class, 'destroy']);
            Route::get('ingredients/{ingredient}/cost-history', [IngredientController::class, 'costHistory']);
            Route::post('ingredients/{ingredient}/conversions', [UnitController::class, 'upsertIngredientConversion']);
            Route::delete('ingredients/{ingredient}/conversions/{conversion}', [UnitController::class, 'destroyIngredientConversion']);

            // Phase 4: Suppliers
            Route::get('suppliers', [SupplierController::class, 'index']);
            Route::post('suppliers', [SupplierController::class, 'store']);
            Route::get('suppliers/{supplier}', [SupplierController::class, 'show']);
            Route::put('suppliers/{supplier}', [SupplierController::class, 'update']);
            Route::patch('suppliers/{supplier}', [SupplierController::class, 'update']);
            Route::post('suppliers/{supplier}/archive', [SupplierController::class, 'archive']);
            Route::post('suppliers/{supplier}/ingredients', [SupplierController::class, 'linkIngredient']);
            Route::delete('suppliers/{supplier}/ingredients/{ingredient}', [SupplierController::class, 'unlinkIngredient']);

            // Phase 4: Purchase Orders & Receiving
            Route::get('purchase-orders', [PurchaseOrderController::class, 'index']);
            Route::post('purchase-orders', [PurchaseOrderController::class, 'store']);
            Route::get('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show']);
            Route::put('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update']);
            Route::post('purchase-orders/{purchaseOrder}/submit', [PurchaseOrderController::class, 'submit']);
            Route::post('purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve']);
            Route::post('purchase-orders/{purchaseOrder}/reject', [PurchaseOrderController::class, 'reject']);
            Route::post('purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel']);
            Route::post('purchase-orders/{purchaseOrder}/close', [PurchaseOrderController::class, 'close']);
            Route::post('purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive']);

            // Phase 4: Recipes, Modifiers & Combo Items
            Route::get('recipes', [RecipeController::class, 'index']);
            Route::post('recipes', [RecipeController::class, 'store']);
            Route::get('recipes/{recipe}', [RecipeController::class, 'show']);
            Route::put('recipes/{recipe}', [RecipeController::class, 'update']);
            Route::patch('recipes/{recipe}', [RecipeController::class, 'update']);
            Route::post('recipes/{recipe}/duplicate', [RecipeController::class, 'duplicate']);
            Route::post('recipes/{recipe}/archive', [RecipeController::class, 'archive']);
            Route::post('recipes/{recipe}/recalculate', [RecipeController::class, 'recalculate']);
            Route::get('foods/{food}/recipe-setup', [RecipeController::class, 'foodSetup']);
            Route::put('foods/{food}/recipe-modifiers', [RecipeController::class, 'syncModifiers']);
            Route::put('foods/{food}/combo-items', [RecipeController::class, 'syncComboItems']);

            // Phase 4: Waste, Adjustments, Stock Counts, Transfers & Order Recovery
            Route::get('inventory/waste', [InventoryOperationsController::class, 'wasteIndex']);
            Route::post('inventory/waste', [InventoryOperationsController::class, 'wasteStore']);
            Route::post('inventory/waste/{waste}/submit', [InventoryOperationsController::class, 'wasteSubmit']);
            Route::post('inventory/waste/{waste}/approve', [InventoryOperationsController::class, 'wasteApprove']);
            Route::post('inventory/waste/{waste}/reject', [InventoryOperationsController::class, 'wasteReject']);

            Route::get('inventory/adjustments', [InventoryOperationsController::class, 'adjustmentIndex']);
            Route::post('inventory/adjustments', [InventoryOperationsController::class, 'adjustmentStore']);

            Route::get('inventory/stock-counts', [InventoryOperationsController::class, 'countIndex']);
            Route::post('inventory/stock-counts', [InventoryOperationsController::class, 'countStore']);
            Route::get('inventory/stock-counts/{stockCount}', [InventoryOperationsController::class, 'countShow']);
            Route::put('inventory/stock-counts/{stockCount}/items', [InventoryOperationsController::class, 'countUpdateItems']);
            Route::post('inventory/stock-counts/{stockCount}/submit', [InventoryOperationsController::class, 'countSubmit']);
            Route::post('inventory/stock-counts/{stockCount}/approve', [InventoryOperationsController::class, 'countApprove']);
            Route::post('inventory/stock-counts/{stockCount}/reject', [InventoryOperationsController::class, 'countReject']);

            Route::get('inventory/transfers', [InventoryOperationsController::class, 'transferIndex']);
            Route::post('inventory/transfers', [InventoryOperationsController::class, 'transferStore']);
            Route::get('inventory/transfers/{stockTransfer}', [InventoryOperationsController::class, 'transferShow']);
            Route::post('inventory/transfers/{stockTransfer}/submit', [InventoryOperationsController::class, 'transferSubmit']);
            Route::post('inventory/transfers/{stockTransfer}/approve', [InventoryOperationsController::class, 'transferApprove']);
            Route::post('inventory/transfers/{stockTransfer}/dispatch', [InventoryOperationsController::class, 'transferDispatch']);
            Route::post('inventory/transfers/{stockTransfer}/receive', [InventoryOperationsController::class, 'transferReceive']);
            Route::post('inventory/transfers/{stockTransfer}/cancel', [InventoryOperationsController::class, 'transferCancel']);

            Route::post('orders/{order}/recover-stock', [InventoryOperationsController::class, 'recoverOrderStock']);

            // Phase 4: Operating Expenses & Categories
            Route::get('expenses/categories', [ExpenseController::class, 'categories']);
            Route::post('expenses/categories', [ExpenseController::class, 'storeCategory']);
            Route::get('expenses', [ExpenseController::class, 'index']);
            Route::post('expenses', [ExpenseController::class, 'store']);
            Route::post('expenses/{expense}/approve', [ExpenseController::class, 'approve']);
            Route::post('expenses/{expense}/reject', [ExpenseController::class, 'reject']);

            // Phase 4: Inventory Dashboard & Food Cost / Profit Reports
            Route::get('reports/inventory-dashboard', [InventoryReportController::class, 'dashboard']);
            Route::get('reports/menu-profitability', [InventoryReportController::class, 'menuProfitability']);
            Route::get('reports/ingredient-usage', [InventoryReportController::class, 'ingredientUsage']);
            Route::get('reports/profit', [InventoryReportController::class, 'profitReport']);

            // Phase 5: Delivery Management, Zones & Drivers
            Route::get('deliveries', [DeliveryController::class, 'index']);
            Route::get('deliveries/{delivery}', [DeliveryController::class, 'show']);
            Route::post('deliveries/{delivery}/assign', [DeliveryController::class, 'assign']);
            Route::post('deliveries/{delivery}/auto-assign', [DeliveryController::class, 'autoAssign']);
            Route::patch('deliveries/{delivery}/status', [DeliveryController::class, 'updateStatus']);
            Route::post('deliveries/{delivery}/cod-collect', [DeliveryController::class, 'collectCod']);
            Route::post('deliveries/{delivery}/cod-settle', [DeliveryController::class, 'settleCod']);
            Route::post('deliveries/{delivery}/proof', [DeliveryController::class, 'submitProof']);

            Route::get('delivery-zones', [DeliveryZoneController::class, 'index']);
            Route::post('delivery-zones', [DeliveryZoneController::class, 'store']);
            Route::patch('delivery-zones/{deliveryZone}', [DeliveryZoneController::class, 'update']);
            Route::put('delivery-zones/{deliveryZone}', [DeliveryZoneController::class, 'update']);
            Route::delete('delivery-zones/{deliveryZone}', [DeliveryZoneController::class, 'destroy']);

            Route::get('drivers', [DriverController::class, 'index']);
            Route::post('drivers', [DriverController::class, 'store']);
            Route::get('drivers/{driverProfile}', [DriverController::class, 'show']);
            Route::patch('drivers/{driverProfile}', [DriverController::class, 'update']);
            Route::put('drivers/{driverProfile}', [DriverController::class, 'update']);
            Route::patch('drivers/{driverProfile}/availability', [DriverController::class, 'updateAvailability']);

            // Phase 5: Customer Loyalty Program, Tiers, Rewards & Ledger
            Route::get('loyalty/program', [LoyaltyController::class, 'program']);
            Route::put('loyalty/program', [LoyaltyController::class, 'updateProgram']);
            Route::patch('loyalty/program', [LoyaltyController::class, 'updateProgram']);
            Route::get('loyalty/tiers', [LoyaltyController::class, 'tiers']);
            Route::post('loyalty/tiers', [LoyaltyController::class, 'storeTier']);
            Route::patch('loyalty/tiers/{loyaltyTier}', [LoyaltyController::class, 'updateTier']);
            Route::get('loyalty/rewards', [LoyaltyController::class, 'rewards']);
            Route::post('loyalty/rewards', [LoyaltyController::class, 'storeReward']);
            Route::patch('loyalty/rewards/{loyaltyReward}', [LoyaltyController::class, 'updateReward']);
            Route::get('loyalty/customers', [LoyaltyController::class, 'customers']);
            Route::get('loyalty/customers/{account}', [LoyaltyController::class, 'showCustomer']);
            Route::post('loyalty/customers/{account}/adjust', [LoyaltyController::class, 'adjust']);
            Route::get('loyalty/transactions', [LoyaltyController::class, 'transactions']);

            // Phase 5: Promotions, Happy Hour & Combos
            Route::get('promotions', [PromotionController::class, 'index']);
            Route::post('promotions', [PromotionController::class, 'store']);
            Route::patch('promotions/{promotion}', [PromotionController::class, 'update']);
            Route::put('promotions/{promotion}', [PromotionController::class, 'update']);
            Route::delete('promotions/{promotion}', [PromotionController::class, 'destroy']);

            Route::get('combos', [ComboController::class, 'index']);
            Route::post('combos', [ComboController::class, 'store']);
            Route::patch('combos/{food}', [ComboController::class, 'update']);
            Route::put('combos/{food}', [ComboController::class, 'update']);

            // Phase 5: Business Analytics & Exports
            Route::get('analytics/overview', [AnalyticsController::class, 'overview']);
            Route::get('analytics/sales', [AnalyticsController::class, 'sales']);
            Route::get('analytics/products', [AnalyticsController::class, 'products']);
            Route::get('analytics/customers', [AnalyticsController::class, 'customers']);
            Route::get('analytics/delivery', [AnalyticsController::class, 'delivery']);
            Route::get('analytics/loyalty', [AnalyticsController::class, 'loyalty']);
            Route::get('analytics/promotions', [AnalyticsController::class, 'promotions']);
            Route::get('analytics/profit', [AnalyticsController::class, 'profit']);
            Route::get('analytics/export', [AnalyticsController::class, 'export']);
        });

    // DRIVER PORTAL (Strictly role:driver & own assigned deliveries)
    Route::prefix('driver')
        ->middleware(['auth:sanctum', 'role:driver'])
        ->group(function (): void {
            Route::get('profile', [DriverPortalController::class, 'profile']);
            Route::patch('availability', [DriverPortalController::class, 'updateAvailability']);
            Route::get('deliveries', [DriverPortalController::class, 'deliveries']);
            Route::get('deliveries/{delivery}', [DriverPortalController::class, 'showDelivery']);
            Route::post('deliveries/{delivery}/respond', [DriverPortalController::class, 'respond']);
            Route::patch('deliveries/{delivery}/status', [DriverPortalController::class, 'updateStatus']);
            Route::post('deliveries/{delivery}/location', [DriverPortalController::class, 'updateLocation']);
            Route::post('deliveries/{delivery}/proof', [DriverPortalController::class, 'submitProof']);
            Route::post('deliveries/{delivery}/cod-collect', [DriverPortalController::class, 'collectCod']);
        });

    // ADMIN
    Route::prefix('admin')
        ->middleware(['auth:sanctum', 'role:admin'])
        ->group(function (): void {
            Route::get('overview', DashboardController::class);

            // Single-Shop Settings & Uploads
            Route::get('shop', [ShopSettingsController::class, 'show']);
            Route::put('shop', [ShopSettingsController::class, 'update']);
            Route::patch('shop', [ShopSettingsController::class, 'update']);
            Route::get('cities', [ShopSettingsController::class, 'cities']);
            Route::post('uploads/image', [UploadController::class, 'store'])->middleware('throttle:admin-upload');

            // Products (foods + /products aliases)
            Route::get('foods', [AdminFoodController::class, 'index']);
            Route::post('foods', [AdminFoodController::class, 'store']);
            Route::get('foods/{id}', [AdminFoodController::class, 'show']);
            Route::put('foods/{id}', [AdminFoodController::class, 'update']);
            Route::patch('foods/{id}', [AdminFoodController::class, 'update']);
            Route::delete('foods/{id}', [AdminFoodController::class, 'destroy']);
            Route::patch('foods/{id}/toggle-available', [AdminFoodController::class, 'toggleAvailable']);
            Route::patch('foods/{id}/toggle-popular', [AdminFoodController::class, 'togglePopular']);

            Route::get('products', [AdminFoodController::class, 'index']);
            Route::post('products', [AdminFoodController::class, 'store']);
            Route::get('products/{id}', [AdminFoodController::class, 'show']);
            Route::put('products/{id}', [AdminFoodController::class, 'update']);
            Route::patch('products/{id}', [AdminFoodController::class, 'update']);
            Route::delete('products/{id}', [AdminFoodController::class, 'destroy']);
            Route::patch('products/{id}/toggle-available', [AdminFoodController::class, 'toggleAvailable']);
            Route::patch('products/{id}/toggle-popular', [AdminFoodController::class, 'togglePopular']);

            // Categories CRUD
            Route::get('categories', [CategoryController::class, 'index']);
            Route::post('categories', [CategoryController::class, 'store']);
            Route::put('categories/{category}', [CategoryController::class, 'update']);
            Route::patch('categories/{category}', [CategoryController::class, 'update']);
            Route::patch('categories/{category}/toggle', [CategoryController::class, 'toggle']);
            Route::delete('categories/{category}', [CategoryController::class, 'destroy']);

            // Coupons CRUD
            Route::get('coupons', [AdminCouponController::class, 'index']);
            Route::post('coupons', [AdminCouponController::class, 'store']);
            Route::put('coupons/{coupon}', [AdminCouponController::class, 'update']);
            Route::patch('coupons/{coupon}', [AdminCouponController::class, 'update']);
            Route::patch('coupons/{coupon}/toggle', [AdminCouponController::class, 'toggle']);
            Route::delete('coupons/{coupon}', [AdminCouponController::class, 'destroy']);

            // Orders
            Route::get('orders', [AdminOrderController::class, 'index']);
            Route::get('orders/{order}', [AdminOrderController::class, 'show']);
            Route::patch('orders/{order}/status', [AdminOrderController::class, 'updateStatus']);
            Route::patch('orders/{order}/payment', [AdminOrderController::class, 'updatePayment']);

            // Users & Customers
            Route::get('users', [UserController::class, 'index']);
            Route::post('users', [UserController::class, 'store']);
            Route::patch('users/{user}', [UserController::class, 'update']);

            // Reports & Audit Logs
            Route::get('reports', ReportController::class);
            Route::get('activity-logs', ActivityLogController::class);

            // Legacy restaurant admin endpoints preserved for backward compatibility
            Route::get('restaurants', [AdminRestaurantController::class, 'index']);
            Route::patch('restaurants/{restaurant}/status', [AdminRestaurantController::class, 'updateStatus']);
        });

    // MOBILE
    // Mobile client-specific API routes will be registered here when mobile client endpoints land.
});
