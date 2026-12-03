# Phase 4 Implementation Report — Ingredient Inventory, Recipe / BOM, Food Cost & Profit Management

## 1. Executive Summary
Phase 4 delivers end-to-end raw ingredient inventory management, multi-unit & packaging/density conversions, supplier & purchase order receiving workflows, multi-level recipe / BOM costing (variations, modifiers, combo items, version history), automatic order/KDS stock reservation and deduction, physical stock counts, waste/adjustments, location/branch stock transfers, operating expense tracking, and true food-cost & operating-profit analytics across **TrovJet**.

All financial and conversion calculations execute server-side in Laravel 13 using `bcmath` precision and atomic database transactions (`DB::transaction()` + row locks via `lockForUpdate()`). All 16 Admin Frontend pages consume live Laravel API endpoints with full Khmer (`km`, default) and English (`en`) localization and USD + KHR dual currency display.

---

## 2. Architecture & Design Principles
- **Ledger-First Inventory Truth**: Every stock balance change writes an immutable `inventory_transactions` row with `before_qty`, `after_qty`, `unit_cost`, `total_cost`, reference metadata, actor attribution, and `idempotency_key` deduplication (`InventoryLedgerService`).
- **Reservation vs. Consumption Separation**:
  - `Available Stock = On-Hand Stock - Reserved Stock`.
  - Incoming Storefront / Dine-in orders reserve ingredients on placement unless the order enters the configured consumption stage immediately (`POS` `complete_immediately` or `stock_deduction_event = ORDER_PLACED`).
  - Moving tickets/items to kitchen preparation (`PREPARING`, default) idempotently consumes reserved ingredients into `RECIPE_CONSUMPTION` transactions and `order_item_cost_snapshots`.
- **Cross-Database Portability**: All migrations (`2026_12_01_200000_phase4_inventory_recipes_purchasing_expenses.php`), constraints, and reporting queries (`whereDate`, `ILIKE` vs `LIKE` driver detection) run consistently on both **PostgreSQL 16** and **SQLite**.

---

## 3. Database Schema Summary (`2026_12_01_200000_phase4_inventory_recipes_purchasing_expenses.php`)
### Modified Existing Tables
1. `restaurants`: `allow_negative_stock`, `block_order_on_insufficient_stock`, `auto_deduct_on_order`, `stock_deduction_event`, `tax_rate_percent`.
2. `foods`: `is_combo`.

### 31 New Phase 4 Tables
1. `measurement_units` & 2. `unit_conversions`
3. `ingredient_categories` & 4. `inventory_locations`
5. `suppliers` & 6. `supplier_ingredients`
7. `ingredients`, 8. `ingredient_conversions`, & 9. `ingredient_cost_histories`
10. `inventory_balances`, 11. `inventory_batches`, 12. `inventory_transactions`, & 13. `inventory_reservations`
14. `purchase_orders`, 15. `purchase_order_items`, 16. `goods_receipts`, & 17. `goods_receipt_items`
18. `recipes`, 19. `recipe_items`, 20. `recipe_versions`, 21. `recipe_modifiers`, 22. `food_combo_items`, & 23. `order_item_cost_snapshots`
24. `inventory_wastes` & 25. `inventory_adjustments`
26. `stock_counts` & 27. `stock_count_items`
28. `stock_transfers` & 29. `stock_transfer_items`
30. `expense_categories` & 31. `expenses`

---

## 4. Enums & Models Implemented
- **Auth Enums (`backend/app/Enums/Auth/`)**:
  - Added `StaffRole::InventoryClerk` (`inventory_clerk`) and `StaffRole::Accountant` (`accountant`).
  - Added 26 granular `StaffPermission` cases covering inventory, suppliers, purchasing, recipes, waste, counts, transfers, expenses, and reports.
- **Inventory Enums (`backend/app/Enums/Inventory/`)**:
  - `UnitDimension`, `IngredientStatus`, `InventoryTransactionType`, `SupplierStatus`, `PurchaseOrderStatus`, `DiscrepancyType`, `RecipeStatus`, `ModifierAdjustmentType`, `WasteCategory`, `ApprovalStatus`, `StockCountStatus`, `StockTransferStatus`, `InventoryLocationType`, `StockDeductionEvent`, `ReservationState`.
- **Models**: All 31 models created under `backend/app/Models/Inventory/` with proper relationships and casts; `Restaurant`, `Food`, `Order`, and `OrderItem` extended cleanly.

---

## 5. Backend Service Layer (`backend/app/Services/Inventory/`)
1. `UnitConversionService`: System metric seeding, same-dimension enforcement (`kg <-> L` blocked without explicit ingredient rule), ingredient packaging/density rules, `bcmath` conversion math, automatic recipe cost cache invalidation.
2. `InventoryLedgerService`: Single transactional ledger writer (`recordMovement`), `lockForUpdate()`, negative stock / insufficient stock policy enforcement, FIFO batch deduction (`inventory_batches`), moving weighted-average cost updates, low/out-of-stock notifications (`kitchen_notifications`).
3. `IngredientService`: Category/location defaults, ingredient CRUD, opening stock initialization, safe archive/restore (prevents deletion if ledger/recipe history exists).
4. `SupplierService`: Supplier CRUD, archive/restore, linked `supplier_ingredients` & purchase price history.
5. `PurchasingService`: Purchase order lifecycle (`DRAFT -> SUBMITTED -> APPROVED -> PARTIALLY_RECEIVED / RECEIVED / CLOSED` plus `REJECTED`/`CANCELLED`), partial receipts, discrepancy tracking (`SHORT/OVER/DAMAGED/REJECTED/PRICE_DIFF`), idempotent GRN creation, WAC recalculation preserving historical cost records.
6. `RecipeCostService`: Calculates ingredient cost, wastage %, yield cost per serving, option variation overrides, `ADD`/`MULTIPLY`/`REPLACE`/`EXCLUDE` modifier adjustments, combo meal expansion without double deduction, and incomplete-cost warning detection.
7. `RecipeService`: Recipe CRUD, immutable `recipe_versions` snapshotting on create/update, duplication, archival, modifier/combo syncing.
8. `StockDeductionService`: Integrated into `OrderService` and `KdsService` across Storefront, POS, and Dining Sessions. Handles reservation, idempotent preparation-stage consumption, pre-cook cancellation release, post-cook/refund non-auto-return, and manager-approved `recoverConsumedStock()` (`CONSUMPTION_REVERSAL`) with `FinancialAuditLog` audit trails for stock overrides.
9. `WasteAndAdjustmentService`: Waste `DRAFT -> SUBMITTED -> APPROVED / REJECTED` workflow and manual `IN`/`OUT` stock adjustments.
10. `StockCountService`: Physical stock count session generation, line variance calculation (`Counted - System`), one-time idempotent approval/reconciliation (`STOCK_COUNT_GAIN` / `STOCK_COUNT_LOSS`).
11. `StockTransferService`: Inter-location & cross-branch transfers (`DRAFT -> SUBMITTED -> APPROVED -> DISPATCHED -> RECEIVED`, `CANCELLED`) enforcing tenant authorization on both origin and destination.
12. `ExpenseService`: Configurable expense categories and USD/KHR operating expense creation, exchange-rate conversion, and approval/rejection.
13. `InventoryReportingService`: Generates `/admin/reports/inventory-dashboard`, `/admin/reports/menu-profitability`, `/admin/reports/ingredient-usage`, and `/admin/reports/profit`, plus extends `DashboardController` and `ReportController`.

---

## 6. API Controllers & Endpoints (`backend/routes/api.php`)
Registered inside `api/v1/admin` with `auth:sanctum` and `role:admin,restaurant_owner,restaurant_staff` (guarded per-action via `StaffPermissionService`):
- `UnitController`: `GET/POST admin/units`, `PUT admin/units/{unit}`, `GET/POST admin/units/conversions`, `POST/DELETE admin/ingredients/{ingredient}/conversions`
- `IngredientController`: categories, locations, ledger `transactions`, ingredients CRUD + `archive` + `cost-history`
- `SupplierController`: suppliers CRUD, `archive`, `ingredients` link/unlink
- `PurchaseOrderController`: PO CRUD, `submit`, `approve`, `reject`, `cancel`, `close`, `receive`
- `RecipeController`: recipes CRUD, `duplicate`, `archive`, `recalculate`, `foods/{food}/recipe-setup`, `recipe-modifiers`, `combo-items`
- `InventoryOperationsController`: `inventory/waste/*`, `inventory/adjustments`, `inventory/stock-counts/*`, `inventory/transfers/*`, `orders/{order}/recover-stock`
- `ExpenseController`: `expenses/categories`, `expenses/*` (`approve`, `reject`)
- `InventoryReportController`: `reports/inventory-dashboard`, `reports/menu-profitability`, `reports/ingredient-usage`, `reports/profit`
- `UploadController`: `POST admin/inventory/uploads/image` (`ingredients`, `waste`, `expenses`)

---

## 7. Seeded Realistic Data (`SingleShopSeeder`)
`SingleShopSeeder` idempotently populates:
- System measurement units (`kg`, `g`, `mg`, `L`, `ml`, `pcs`, `bottle`, `box`, `bag`, `pack`, `tray`, `carton`) + standard conversions (`kg <-> g`, `g <-> mg`, `L <-> ml`).
- Default ingredient categories & two locations (`MAIN` Main Storage + `KITCHEN-LINE` Kitchen Prep Line).
- 2 Suppliers (`SUP-MKT01` Phnom Penh Fresh Market Co., `SUP-DRY02` Kandal Agro & Dry Supply).
- 16 Realistic Cambodian kitchen & cafe ingredients with packaging conversions, opening stock ledger transactions, and cost histories.
- 8 Signature menu recipes (`Amok Trey`, `Kampot Pepper Beef Lok Lak`, `Bai Sach Chrouk`, `Kuy Teav Phnom Penh`, `Phnom Penh Iced Coffee`, `Brown Sugar Boba Milk`, `Grilled Lemongrass Chicken`, `Sweet Mango Sticky Rice`).
- Default expense categories & 2 initial approved operating expenses.

---

## 8. Admin Frontend Pages (`admin-frontend/app/`)
- `/inventory`: Real API Inventory Dashboard (KPI cards, SVG trends bar chart, top consumed list, live Low/Out/Expiring/Cost-change alerts).
- `/inventory/ingredients` & `/inventory/ingredients/[id]`: Full Ingredient CRUD, image upload, filters, balances by location, batches, custom conversions, ledger & cost history.
- `/inventory/categories`: Configurable ingredient category management.
- `/inventory/units`: Measurement unit and generic/ingredient conversion manager.
- `/inventory/transactions`: Full immutable ledger browser with type/date/ingredient/search filters.
- `/inventory/waste`: Waste logging, photo attachment, submit/approve/reject workflow.
- `/inventory/adjustments`: Manual `IN`/`OUT` stock adjustment ledger with reasons.
- `/inventory/stock-counts`: Physical count session worksheet with inline variance calculation and one-time stock reconciliation.
- `/inventory/transfers`: Location stock transfer workflow.
- `/suppliers`: Supplier directory, link/unlink ingredients, price history.
- `/purchases`: PO multi-line builder, approval workflow, partial goods receiving modal with damaged/rejected qty, batch/expiry & invoice tracking.
- `/recipes` & `/recipes/cost-analysis`: Recipe/BOM builder, version history, duplicate/archive, modifier & combo editor, missing-cost alert banners, menu profitability ranking.
- `/expenses`: Operating expenses & categories with USD/KHR support & receipt attachments.
- `/reports/profit`: Complete P&L statement (Net Sales, Actual COGS, Gross Profit, OpEx, Operating Profit), calculation basis disclosure, date presets, and CSV export.
- Enhanced existing pages: `/settings` (stock deduction & tax policy), `/foods` (`isCombo` + recipe link), `/users` (`inventory_clerk`, `accountant`), `/pos` (authorized manager stock override + reason), `/waiter` (shortage errors), `/` & `/reports` (inventory & profit strips).

---

## 9. Verification Results
- **PHPUnit (SQLite `:memory:`)**: All unit & feature suites passed cleanly after final backend edits (**56 tests, 56 passed, 1,094 assertions**).
- **PHPUnit (PostgreSQL 16 `127.0.0.1:5433` `food24kh_test`)**: `migrate:fresh --seed`, repeated `db:seed` idempotency, and full PHPUnit suite passed cleanly (**56 tests, 56 passed, 1,095 assertions**).
- **Laravel Pint**: `./vendor/bin/pint --test` passed with 0 formatting issues.
- **Admin Frontend**: `npm run lint`, `npx tsc --noEmit`, and `npm run build` passed cleanly (42/42 Next.js App Router pages compiled).
- **User Frontend**: `npm run lint`, `npx tsc --noEmit`, and `npm run build` passed cleanly (26/26 Next.js App Router routes compiled).

- **Global Error Hardening**: `App\Exceptions\ApiExceptionRenderer`, `App\Support\ApiResponse::error()`, `admin-frontend/lib/api.ts`, `admin-frontend/components/ui/state-views.tsx`, and `user-frontend/lib/api.ts` catch all 4xx/5xx/SQL exceptions, suppress internal `SQLSTATE`/connection/table/stack details even when `APP_DEBUG=true`, return standardized error codes (`ERR_DATABASE`, `ERR_INTERNAL_SERVER`, `ERR_VALIDATION`, `ERR_FORBIDDEN`, `ERR_NOT_FOUND`, `ERR_HTTP_*`) with traceable `error_id` references, and display safe localized UI notices.
