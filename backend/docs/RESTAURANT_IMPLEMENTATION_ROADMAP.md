# TrovJet — Commercial Restaurant Implementation Roadmap

**Audit Date:** 2026-11-30 *(Updated Post-Phases 0 & 1)*  
**Goal:** Transform TrovJet from a `27.3%` baseline (`34.0%` post-Phase 0, `42.6%` post-Phase 1) prototype/counter-MVP into a commercially reliable, Cambodia-ready restaurant & food shop operating platform without breaking working functionality.

---

## Phase Overview

| Phase | Target Outcome | Status | Priority | Complexity | Prerequisites |
|---|---|---|---|---|---|
| **Phase 0: Critical Integrity & Bug Fixes** | Fix broken calculations, timezone, security holes & lint errors | **COMPLETED (2026-11-30)** | **P0** | Low–Medium | None |
| **Phase 1: Customer Storefront Live Integration** | Real customer login, checkout, coupons, order tracking & Khmer i18n | **COMPLETED (2026-11-30)** | **P0** | Medium | Phase 0 |
| **Phase 2: Commercial POS, KDS & Shifts** | Dine-in/takeaway POS, KDS screen, Telegram alerts, KHQR & shift close | Pending | **P0** | High | Phase 0 |
| **Phase 3: Dine-In Tables & Thermal Printing** | Floor tables, open tabs, transfer/merge/split, 80mm receipt & KOT print | Pending | **P1** | Medium–High | Phase 2 |
| **Phase 4: Ingredients, Recipes (BOM) & Expenses** | Ingredient stock, units, dish/size recipes, auto-deduction, POs & P&L | Pending | **P0/P1** | High | Phase 2 |
| **Phase 5: Delivery Ops, Loyalty & Advanced Growth** | Delivery zones/drivers, combos, happy-hour rules, loyalty & AI forecasting | Pending | **P2/P3** | Medium–High | Phases 1–4 |

---

## Phase 0: Critical Integrity, Security & Localization Fixes — **COMPLETED (2026-11-30)**
**Goal:** Eliminate silent money/date bugs, security risks, and broken builds before adding features.

### Work Items
1. **Cambodia Timezone & Revenue Accuracy (`backend/` & `admin-frontend/`)** — `[x] Done`
   - Set `'timezone' => env('APP_TIMEZONE', 'Asia/Phnom_Penh')` in `backend/config/app.php` and `.env.example`, and anchored `DashboardController`, `ReportController`, `OrderQueryService`, and `admin-frontend` (`CAMBODIA_TIMEZONE`, `RevenueBarChart`, `reports/page.tsx`) in `Asia/Phnom_Penh`. *(Note: PostgreSQL connection config uses Laravel's default DB session handling; migrations ran against PG 16 without issue.)*
   - Added `RevenueMetricsService` separating `bookedRevenue`, `collectedRevenue` (`PAID`), `outstandingBalance`, and `refundedAmount` across Dashboard, Reports, period breakdowns (`today`/`week`/`month`), and CSV exports.
2. **Order & Payment Integrity (`backend/app/Services/Order/OrderService.php`)** — `[x] Done`
   - Enforced `food_option_groups.required = true`, group/choice ownership, duplicate checks, and authoritative DB pricing during `placeOrder()` & `previewOrder()`; updated `FoodOptionGroupResource` and `admin-frontend` `/foods`.
   - Rejected `< total` partial payments and forged `mark_paid`; digital payments (`khqr`/`aba`/`acleda`/`wing`) remain `UNPAID` until verified; tightened `updatePaymentStatus()` with row locks and refund bounds.
   - Stopped forcing `payment_status = PAID` when `OrderStatus::Delivered` completes.
   - Restored `coupon.used_count` cleanly (`where('used_count', '>', 0)`) on order cancellation (`updateStatus(CANCELLED)` & `cancelByCustomer()`).
   - Added `created_by_user_id`, `payment_reference`, `payment_verified_at`, `payment_verified_by_user_id`, and `refunded_amount` via additive migration `2026_11_30_100000_phase0_integrity_and_staff_isolation`. *(Explicit `cancellation_reason` UI remains scoped to Phase 2.)*
3. **POS Logic Fixes (`admin-frontend/app/pos/page.tsx` & `orders/page.tsx`)** — `[x] Done`
   - Added `CouponValidationService`, `POST /api/v1/pos/orders/preview` sharing `prepareQuote()`, Apply/Remove coupon validation via `GET /api/v1/coupons/validate`, automatic coupon invalidation on cart/fulfilment changes, and live synced `estimatedTotal` & `changeDue`.
   - Isolated `pickup_discount_percent` to non-`Pos` channels (`OrderService::prepareQuote()`), and added explicit `Counter / Takeaway` (`pickup`) vs `Delivery` (`delivery` + address fields) selector in POS. *(Full `dine_in` table fulfilment remains scoped to Phase 3.)*
   - Removed automatic `mark_paid: true` on non-cash methods (`khqr`/`aba`/`acleda`/`wing`); added `Exact` cash helper and `Verify Payment` modal in `/orders`.
4. **Security Hardening (`backend/` & `admin-frontend/`)** — `[x] Done`
   - Added rate limiters `auth-login`, `auth-register`, `coupon-validate`, `order-write`, and `admin-upload` in `AppServiceProvider` + `routes/api.php`.
   - Rejected `svg` in `Admin/UploadController` & `image-upload.tsx`, enforcing image MIME + `getimagesize()`.
   - Added `users.restaurant_id` foreign key + `OrderPolicy` + `OrderService`/`OrderQueryService` store scoping for `RestaurantStaff`, plus store assignment in `/users`.
   - Validated nested `address.*` fields with `required_if:fulfilment,delivery` in `PlaceOrderRequest`.
   - Fixed `RevenueBarChart` tooltip unit (`dashboard.ordersCountUnit`).
5. **Fix `user-frontend` Lint Failures** — `[x] Done`
   - Resolved both `react-hooks/set-state-in-effect` errors in `products-catalog.tsx` and `restaurant-view.tsx`.

### Verified Acceptance Criteria
- `php artisan test --testdox` (`31 tests, 393 assertions`), `./vendor/bin/pint --test`, `admin-frontend` `npm run lint` + `tsc --noEmit`, `user-frontend` `npm run lint` + `tsc --noEmit`, and PostgreSQL 16 migration `2026_11_30_100000_phase0_integrity_and_staff_isolation` all passed.
- Verified by `Phase0IntegrityTest`: POS coupon preview/application & `changeDue` accuracy, pickup-discount isolation on POS counter orders, `Asia/Phnom_Penh` midnight sales boundaries, digital `UNPAID` hold until verified, `required` option enforcement, `RestaurantStaff` cross-store 403 isolation, and rate limiting + unsafe SVG/PHP-disguised upload rejection.

---

## Phase 1: Customer Storefront Live Integration — **COMPLETED (2026-11-30)**
**Goal:** Replace `localStorage` and static `lib/data.ts` prototypes in `user-frontend/` with live Laravel API integration and full Khmer localization.

### Work Items
1. **Unified API Client (`user-frontend/lib/api.ts`, `lib/env.ts`, `lib/auth-session.ts`, `.env.example`)** — `[x] Done`
   - Updated default API base URL to `http://localhost:8007/api/v1` (removing all `localhost:3000` defaults) with customer-isolated session key `trovjet_customer_session`.
   - Added typed `api.get/post/put/patch/delete`, `ApiClientError` (`401`/`403`/`404`/`422`/`429`/`500`), Bearer auth header injection, auto-401 clearing, `resolveBackendMediaUrl()`, and TanStack Query `Providers`.
2. **Real Customer Auth, Profile & Addresses (`backend/` & `user-frontend/`)** — `[x] Done`
   - Updated `LoginRequest`/`AuthService` for email OR Cambodian phone login, added `CambodianPhoneRule` on `RegisterRequest`/`UpdateProfileRequest`, added `PUT/PATCH /api/v1/auth/password`, and enforced `role:customer` on `/api/v1/customer/*`.
   - Wired `auth-form.tsx`, `AuthHydrator` (`/auth/me` session reload verification), `profile-form.tsx` (edit name/email/phone + change password + `createdAt`), and `addresses-view.tsx` (`GET|POST|PATCH|DELETE /api/v1/customer/addresses`).
3. **Real Checkout, Coupons & Live Order Tracking** — `[x] Done`
   - Added `POST /api/v1/customer/orders/preview`, `address_id` ownership verification in `OrderService`, `?status=` filter on `GET /customer/orders`, `accepts_vouchers` coupon guard, and per-customer `idempotency_key` isolation.
   - Wired `checkout-view.tsx` (`address_id` or inline address creation, real `/coupons/validate`, live `/customer/orders/preview` quote sync, safe `idempotency_key`, pending non-cash payments, cart preserved on error), `orders-list.tsx` (status filters + pagination), and `order-detail.tsx` (10s polling stopping at terminal states, reorder, `PATCH /cancel`).
4. **Remove Static Fallback Catalog** — `[x] Done`
   - Replaced all production `lib/data.ts` imports across `marketplace.tsx`, `shops-view.tsx`, `categories/[slug]`, `search-results.tsx`, `restaurants/[slug]` (`dynamic = 'force-dynamic'`, `catalog-server.ts`), `foods/[id]`, `cart-panel.tsx`, `favorites-view.tsx`, `partner-form.tsx`, and `sitemap.ts`; synced dynamic `exchangeRate` from `/api/v1/storefront/bootstrap`.
5. **Khmer-First Localization (`user-frontend`)** — `[x] Done`
   - Defaulted `preferencesStore` and `<html lang="km">` to Khmer (`km`) with `362` synchronized single-language keys in `lib/locales/km.json` & `en.json`.

### Verified Acceptance Criteria
- `php artisan test --testdox` passed **34 tests, 466 assertions** on both SQLite `:memory:` and live **PostgreSQL 16** (`127.0.0.1:5433`), `./vendor/bin/pint --test` passed, `admin-frontend` lint/`tsc` passed, `user-frontend` `npm run lint` + `tsc --noEmit` + `npm run build` (`26` routes) passed, and live SSR + HTTP customer order E2E succeeded against PostgreSQL 16.

---

## Phase 2: Commercial POS, KDS, KHQR & Shift Closing (Weeks 4–6)
**Goal:** Make daily counter + kitchen + financial closing ready for a real café, beverage shop, or takeaway kitchen.

### Work Items
1. **Kitchen Display System (`/kds` in `admin-frontend`) & Real-Time Alerts**
   - Configure Laravel Reverb / WebSockets (or 3-second polling fallback + audio chime) to push new `PENDING`/`CONFIRMED` orders immediately to `/kds`.
   - Group items by station (Kitchen vs. Drink Bar), highlight modifiers/notes, show elapsed prep timers vs. `prep_minutes`, and allow `PREPARING` → `READY` transitions.
   - Implement `Integrations/Telegram` + queued `OrderPlaced` notification so owners/cashiers receive instant Telegram alerts on new online orders.
2. **Payment Ledger & Verified ABA KHQR / Bakong Integration**
   - Add `order_payments` table (`order_id`, `method`, `amount`, `currency`, `reference`, `status`, `verified_by`, `paid_at`) supporting split tender and partial payments.
   - Implement Bakong KHQR payload generation + verification callback/polling in `Integrations/Payments/`.
   - Add structured **Refunds & Voids** workflow (`refunds` / negative payment ledger, manager PIN/role approval, mandatory reason).
3. **Commercial POS Enhancements**
   - Hold/park orders (server-persisted `DRAFT`/`HELD` orders or open tabs), edit item notes on any item, manual item/order discount with reason & role cap, and dual-currency (USD + KHR) cash tender calculator.
4. **Cashier Shifts & Daily Reconciliation (`cash_shifts`, `cash_movements`)**
   - Open shift (opening float USD/KHR), Cash In / Cash Out (petty cash), Close shift (blind cash count vs. expected cash, KHQR total, refunds, variance report).
5. **Tax (VAT) Configuration**
   - Shop-level VAT rate & inclusive/exclusive setting stored on `restaurants` and snapshotted onto `orders.tax_amount`.

### Acceptance Criteria
- Cashier opens a shift with float, rings up held/split/cash+KHQR orders, kitchen sees tickets in real time on `/kds` with audio alert, and closing shift produces an accurate cash variance + payment reconciliation report.

---

## Phase 3: Dine-In Tables & Thermal Printing (Weeks 7–8)
**Goal:** Unlock full dine-in restaurants, BBQ/hot pot, and cafés with table service.

### Work Items
1. **Table & Floor Schema (`dining_areas`, `dining_tables`, `table_reservations`)**
   - Table number, capacity, status (`available`, `occupied`, `reserved`, `cleaning`), linked active `order_id`.
   - Add `dine_in` to `FulfilmentType` and `qr_table` / `phone` to `OrderChannel`.
2. **POS Table Workflow**
   - Visual table map in `admin-frontend/app/tables/page.tsx` and POS table picker: open tab, add rounds to existing table order, transfer table, merge tables, split bill by item or equal share, and release table upon payment.
3. **Thermal Receipt (80mm/58mm) & Kitchen Ticket (KOT) Printing**
   - Dedicated print stylesheet (`@page { size: 80mm auto; margin: 0; }`) isolating receipt/KOT content from `AdminShell`, plus optional local ESC/POS print agent bridge.
4. **QR Table Self-Ordering (Optional P2 within phase)**
   - `/table/{token}` route in `user-frontend` submitting `dine_in` orders directly to the table's open tab + KDS.

### Acceptance Criteria
- Waiter seats guests at Table 5, sends 2 rounds to KDS, transfers guests to Table 8, splits bill 50/50 (cash + KHQR), prints 80mm receipt, and Table 8 returns to `available`.

---

## Phase 4: Ingredient Inventory, Recipes (BOM), Purchasing & P&L (Weeks 9–12)
**Goal:** Enable accurate food cost, COGS, stock control, and true net profit reporting.

### Work Items
1. **Ingredients & Units (`units`, `unit_conversions`, `ingredients`, `stock_movements`)**
   - Track raw materials (`kg`, `g`, `L`, `ml`, `pcs`), weighted-average cost, minimum stock threshold, expiry/batch dates, manual adjustments, and physical stock counts.
2. **Recipes / BOM (`recipes`, `recipe_ingredients`)**
   - Link each `Food` (and size/option variant, e.g., Large vs. Regular) to ingredient quantities + wastage %.
   - Auto-compute dish cost, food cost %, and expected gross margin inside `/foods`.
3. **Automatic Stock Deduction & Reversal**
   - Transactional stock deduction on order confirmation/completion (`OrderService`), automatic reversal or wastage logging on cancellation/refund, and auto-flagging low-stock / out-of-stock dishes.
4. **Suppliers & Purchasing (`suppliers`, `purchase_orders`, `purchase_order_items`, `supplier_payments`)**
   - Create POs, receive full/partial deliveries, update ingredient weighted average cost & recipe costs, and track unpaid supplier invoices.
5. **Operating Expenses & True P&L (`expense_categories`, `expenses`)**
   - Record rent, electricity, water, internet, salaries, packaging, marketing; upgrade Dashboard & `/reports` with **Gross Profit (`Revenue - COGS`)**, **Net Profit (`Gross Profit - OpEx`)**, **Food Cost %**, and Excel/PDF exports.

### Acceptance Criteria
- Receiving a chicken & rice PO updates stock and recalculates Chicken Rice dish cost; selling 10 plates deducts `1.5 kg` chicken & `2 kg` rice; cancelling 1 order restores stock or logs waste; `/reports` displays true Gross & Net Profit.

---

## Phase 5: Delivery Dispatch, Loyalty & Growth (Weeks 13+)
**Goal:** Scale multi-channel ordering, delivery logistics, and customer retention.

### Work Items
1. **Delivery Zones & Driver Dispatch:** Polygon/district delivery fees, rider user role, driver assignment, and live delivery status tracking.
2. **Combos, Happy Hour & Loyalty:** Bundle meals, scheduled price rules, points earned per USD spent, reward redemption, and customer feedback ratings.
3. **Granular RBAC & Audit Logs:** Dedicated permissions for Owner, Manager, Cashier, Waiter, Chef, Inventory Clerk, and Accountant; full `audit_logs` for price, menu, coupon, setting, and login events.
4. **Automated Tests & Production Ops:** Add Playwright E2E tests across both frontends, configure queue worker + PostgreSQL `pg_dump` backups in Docker/CI, and move uploads to Cloudinary/S3.
