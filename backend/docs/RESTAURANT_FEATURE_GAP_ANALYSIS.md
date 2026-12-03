# TrovJet — Restaurant Feature Gap Analysis

**Audit Date:** 2026-12-01 *(Updated Post-Phase 3 Implementation)*  
**Scope:** Full-stack verification of `backend/` (Laravel 13), `admin-frontend/` (Next.js 16), and `user-frontend/` (Next.js 16) against real-world Restaurant & Food Shop operational requirements, updated after Phase 0, Phase 1, Phase 2 (KDS, Payment Ledger, Cashier Shifts, Refund/Void), and Phase 3 (Floors, Dining Tables, Interactive Floor Plan, Open Tabs, Transfers/Merges, Split Bills, Reservations, Waiter Workspace, Thermal Print CSS, Staff Permissions) implementation & PostgreSQL 16 verification.

---

## 1. Status & Priority Definitions

- **COMPLETE**: Implemented and verified working end-to-end (UI + API + Database).
- **PARTIAL**: Exists in part (e.g., backend-only, admin-only, missing critical sub-features, or static fallback).
- **BROKEN**: Exists in code/UI but produces wrong results, violates contracts, or fails integration.
- **MISSING**: Not implemented in schema, backend, or frontend.
- **UNVERIFIED**: Cannot verify with available static/unit-test evidence (requires live runtime, PostgreSQL, or physical hardware).

- **P0**: Critical — must fix before commercial food-shop launch.
- **P1**: High — important for daily restaurant operations.
- **P2**: Medium — improves speed, usability, and retention.
- **P3**: Optional — future or advanced enhancements.

---

## 2. Executive Tally (78 Audited Capabilities — Post-Phase 3)

| Status | Count | Share |
|---|---:|---:|
| **COMPLETE** | 43 | 55.13% |
| **PARTIAL** | 10 | 12.82% |
| **BROKEN** | 0 | 0.00% |
| **MISSING** | 23 | 29.49% |
| **UNVERIFIED** | 2 | 2.56% |
| **Total Audited Capabilities** | **78** | **100.00%** |

**Readiness Scoring Formula:**

$$\text{Readiness} = \frac{(43 \times 1.00) + (10 \times 0.40) + (0 \times 0.10) + (23 \times 0.00) + (2 \times 0.00)}{78} = \frac{47.00}{78} = \mathbf{60.3\%}$$

*(Up from **27.3%** baseline, **34.0%** post-Phase 0, **42.6%** post-Phase 1, and **51.8%** post-Phase 2. Phase 3 delivered full dine-in restaurant operations — floors, interactive floor plan, table lifecycle + cleaning gate, open tabs with multi-round POS/waiter orders, transfers/merges, split bills, reservations, waiter workspace, granular staff roles/permissions, and 80mm/58mm isolated thermal print CSS — verified on PostgreSQL 16. Remaining `MISSING` / `PARTIAL` items belong to **Phases 4–5**: Ingredient Inventory/Recipes/BOM, Purchasing, Expenses/P&L, Delivery Dispatch, Loyalty, Tax/VAT, counter order holding, customer QR self-ordering UI, physical ESC/POS printers, and live merchant payment credentials.)*

---

## 3. Module-by-Module Feature Gap Matrix

| Module | Existing Feature | Current Status | Missing Feature / Defect | Business Impact | Priority |
|---|---|---|---|---|---|
| **A. Dashboard & Overview** | Today's revenue & order count (`DashboardController`, `app/page.tsx`) | **COMPLETE** | — *(Phase 0 fixed `Asia/Phnom_Penh` daily bounds & separated `bookedRevenue`, `collectedRevenue`, `outstandingBalance`, and `refundedAmount`)* | — | **P0** |
| **A. Dashboard & Overview** | 7-day daily revenue series (`DashboardController`, `RevenueBarChart`) | **PARTIAL** | Fixed tooltip unit (`orders`) & `bookedRevenue`/`collectedRevenue` series in `Asia/Phnom_Penh`; still lacks period-over-period comparison charts on dashboard | Limited trend comparison | **P2** |
| **A. Dashboard & Overview** | Order status counters (total, pending, active, delivered, cancelled) | **COMPLETE** | — | — | **P1** |
| **A. Dashboard & Overview** | Gross profit, net profit, total expenses KPIs | **MISSING** | No COGS, recipe cost, or operating expense tracking | Owner mistakes gross sales for profit | **P0** |
| **A. Dashboard & Overview** | Best-selling & popular food/drink rankings | **COMPLETE** | — | — | **P2** |
| **A. Dashboard & Overview** | Low-stock ingredient alerts | **MISSING** | No ingredient inventory module | Kitchen runs out of stock unexpectedly | **P0** |
| **A. Dashboard & Overview** | Sales by payment method | **PARTIAL** | Present in `/admin/reports`, absent from main Dashboard overview | Extra navigation needed at shift check | **P2** |
| **A. Dashboard & Overview** | Sales by cashier | **COMPLETE** | — *(Phase 2 added `paymentsLedger.byCashier` in `/admin/reports` & UI table)* | — | **P1** |
| **B. POS (Point of Sale)** | Fast product & SKU search (`pos/page.tsx`) | **COMPLETE** | — | — | **P1** |
| **B. POS (Point of Sale)** | Category tabs & food/beverage grid | **COMPLETE** | — | — | **P1** |
| **B. POS (Point of Sale)** | Product images, sizes/variants, add-ons, sugar/ice/spice options | **COMPLETE** | — *(Phase 0 enforces `required` option groups, ownership, duplicate prevention & DB pricing in `OrderService` + POS UI)* | — | **P1** |
| **B. POS (Point of Sale)** | Quantity adjustment (`+`/`-`) & clear cart | **COMPLETE** | — | — | **P1** |
| **B. POS (Point of Sale)** | Item-level & order-level notes | **COMPLETE** | — *(Phase 3 added inline per-line cart note inputs on `/pos` and `/waiter`, complementing item-level notes and order `special_instructions`)* | — | **P2** |
| **B. POS (Point of Sale)** | Coupon code application in POS | **COMPLETE** | — *(Phase 0 added `CouponValidationService`, `POST /pos/orders/preview`, Apply/Remove validation & live `changeDue` sync)* | — | **P0** |
| **B. POS (Point of Sale)** | POS channel & fulfilment handling | **COMPLETE** | — *(Phase 0 isolated `pickup_discount_percent` from POS & added Counter/Delivery; Phase 3 added `dine_in` fulfilment, live POS table/session picker, and `/waiter` workspace)* | — | **P0** |
| **B. POS (Point of Sale)** | Manual item/order discounts & complimentary void | **MISSING** | Only catalog `discount_price` and coupon codes exist; no ad-hoc cashier discount with reason/approval | Cannot handle VIP comps or damaged items | **P1** |
| **B. POS (Point of Sale)** | Tax (VAT) calculation | **MISSING** | No shop tax rate settings or tax computation (`orders.tax` absent; `split_bills.tax_amount` reserved at `0`) | Non-compliant receipts for VAT-registered shops | **P1** |
| **B. POS (Point of Sale)** | Service charge calculation | **PARTIAL** | `service_fee` applies to delivery only; `split_bills.service_charge` schema ready; no % dine-in service charge rule | Cannot charge dine-in service fee | **P2** |
| **B. POS (Point of Sale)** | Hold / park & resume orders | **MISSING** | Dine-in open tabs (`/tables/sessions`) cover seated tables, but takeaway/counter draft order parking is absent | Slows counter queue when takeaway customer pauses | **P1** |
| **B. POS (Point of Sale)** | Split bills & merge orders | **COMPLETE** | — *(Phase 2 added split-tender/partial `order_payments`; Phase 3 added `EQUAL`, `BY_ITEMS`, `CUSTOM_AMOUNT`, `BY_GUEST` split bills, `/split-bills`, and table merges)* | — | **P1** |
| **B. POS (Point of Sale)** | Cash payment & change calculation | **COMPLETE** | — *(Phase 2 added dual-currency USD & KHR cash tender/change with 100 KHR rounding in `PaymentLedgerService`)* | — | **P1** |
| **B. POS (Point of Sale)** | Non-cash & partial payments (KHQR/ABA/ACLEDA/Wing) | **PARTIAL** | Phase 2 added `order_payments` ledger, gateway adapters, HMAC webhooks, manager verification (`/payments`), and customer initiation/polling; live merchant gateway credentials remain `UNVERIFIED` in production | Safe manual + webhook architecture live; production secrets needed for live settlement | **P0** |
| **B. POS (Point of Sale)** | Receipt printing & reprinting | **PARTIAL** | Phase 3 added isolated `@media print` 80mm/58mm `ThermalReceiptModal` for preliminary bills, split bills, and final receipts; physical ESC/POS hardware daemon remains unbuilt | Thermal CSS isolation live; physical printer driver pending | **P1** |
| **B. POS (Point of Sale)** | POS refunds & cancellation with reason | **COMPLETE** | — *(Phase 2 added `refund_requests` / `refund_transactions`, dual-approval `/refunds`, cancel-order-with-reason, item cancellation, and coupon restoration on full refund)* | — | **P0** |
| **B. POS (Point of Sale)** | Cashier permission enforcement | **COMPLETE** | — *(Phase 0 added store isolation; Phase 3 added `StaffRole` Waiter/Cashier/Manager/Kitchen + 19 `StaffPermission`s enforced in `StaffPermissionService` & `/users`)* | — | **P1** |
| **C. Table Management** | Tables, capacities, floor status (Available/Occupied/Reserved/Cleaning) | **COMPLETE** | — *(Phase 3 implemented `restaurant_floors`, `dining_tables`, `/tables`, interactive `/tables/floor-plan`, `/tables/sessions`, `table_status_histories`, and explicit cleaning gate)* | — | **P0** |
| **C. Table Management** | Table reservations & walk-in table assignment | **COMPLETE** | — *(Phase 3 added `/reservations` calendar, overlap & capacity validation, reservation lifecycle, and walk-in open-tab seating)* | — | **P1** |
| **C. Table Management** | Transfer, merge tables & split table bills | **COMPLETE** | — *(Phase 3 added atomic `table_transfers`, `table_merges`, `split_bills`, `/waiter`, and `/split-bills`)* | — | **P1** |
| **C. Table Management** | QR code table ordering | **MISSING** | `dining_tables.qr_token` and `OrderChannel::QrTable` schema scaffolding exist, but customer QR menu/self-order UI is not built yet | Missed self-service dine-in efficiency | **P2** |
| **D. Menu & Products** | Menu categories CRUD & active toggle | **COMPLETE** | — | — | **P1** |
| **D. Menu & Products** | Product CRUD, variants/options, add-ons, SKU, images, prep time | **COMPLETE** | — | — | **P1** |
| **D. Menu & Products** | Combo meals & set menus | **MISSING** | No product bundle/combo entity | Cannot sell value meals or hot-pot sets | **P2** |
| **D. Menu & Products** | Seasonal menus, happy-hour pricing & product scheduling | **MISSING** | Only static `discount_price` and shop-level opening hours | Manual price edits required for happy hour | **P2** |
| **D. Menu & Products** | Availability toggle & out-of-stock handling | **PARTIAL** | Manual `available` toggle works, Phase 1 defaults `GET /api/v1/foods` to `available=true` & UI disables unavailable items; ingredient-driven auto-86ing awaits Phase 4 | Still no auto-86 from ingredient stock | **P1** |
| **E. Kitchen Display System** | Real-time KDS board (auto-receive, food/drink station split, modifiers, timers, ready alerts) | **COMPLETE** | — *(Phase 2 implemented `/kds` multi-station routing, item & ticket transitions, SLA delay detection, notifications, Web Audio chime, and 5s controlled polling; WebSocket push ready once `laravel/reverb` is installed)* | — | **P0** |
| **E. Kitchen Display System** | Kitchen Order Ticket (KOT) printing | **COMPLETE** | — *(Phase 2 added KOT browser print modal in `/kds`)* | — | **P1** |
| **F. Inventory & Ingredients** | Ingredient master, units & unit conversion (kg/g, L/ml, pcs) | **MISSING** | No `ingredients` or `units` tables | Cannot track raw kitchen stock | **P0** |
| **F. Inventory & Ingredients** | Stock receiving, adjustments, transfers & stock counts | **MISSING** | No stock ledger / movements | Shrinkage & theft undetected | **P0** |
| **F. Inventory & Ingredients** | Min stock levels, low-stock alerts, expiry & batch tracking | **MISSING** | Not implemented | Spoilage & stockouts | **P1** |
| **F. Inventory & Ingredients** | Stock valuation & inventory history | **MISSING** | Not implemented | No asset value visibility | **P1** |
| **G. Recipe & Food Cost** | Recipe / BOM per product & per variant/size | **MISSING** | No `recipes` / `recipe_items` schema | Cannot compute dish food cost | **P0** |
| **G. Recipe & Food Cost** | Recipe cost, food cost %, margin & wastage tracking | **MISSING** | Not implemented | Blind menu pricing | **P0** |
| **G. Recipe & Food Cost** | Auto ingredient deduction on completion & reversal on cancel/refund | **MISSING** | Not implemented | Stock never updates from sales | **P0** |
| **H. Purchasing & Suppliers** | Suppliers, purchase orders, approval, receiving, invoices & returns | **MISSING** | No purchasing tables or UI | Manual spreadsheets for procurement | **P1** |
| **I. Order Management** | Online storefront order placement (`user-frontend` -> Laravel API) | **COMPLETE** | — *(Phase 1 wired `checkout-view.tsx` to `POST /customer/orders/preview` & `POST /customer/orders` with `idempotency_key`, saved `address_id`, coupon & server totals)* | — | **P0** |
| **I. Order Management** | Customer order tracking & cancellation (`user-frontend` -> Laravel API) | **COMPLETE** | — *(Phase 1 wired `orders-list.tsx` + `order-detail.tsx` to `/customer/orders` with status filtering, 10s active polling & `PATCH /cancel`)* | — | **P0** |
| **I. Order Management** | POS counter order creation & management | **COMPLETE** | — *(Counter/Takeaway, Delivery, and Dine-In Table POS + Waiter flows all operate end-to-end with server quotes, table sessions & shift linkage)* | — | **P1** |
| **I. Order Management** | Order status history & lifecycle validation | **COMPLETE** | — *(Phase 2 added admin cancel-with-reason modal, item cancellation synced to KDS, and `financial_audit_logs`)* | — | **P1** |
| **I. Order Management** | Dine-in, phone & QR ordering channels | **PARTIAL** | `FulfilmentType::DineIn` complete end-to-end; `OrderChannel::Phone`/`QrTable` enums & PG CHECK constraints added; customer QR `/table/{token}` self-order & dedicated phone UI await future phase | Core dine-in complete; QR self-order UI deferred | **P0** |
| **J. Customer & Loyalty** | Customer registration, login & profile (`user-frontend` -> Laravel API) | **COMPLETE** | — *(Phase 1 wired `/auth/register`, email/Cambodian-phone `/auth/login`, `/auth/logout`, `/auth/me` session verification & `PUT /auth/password` + role isolation)* | — | **P0** |
| **J. Customer & Loyalty** | Customer saved addresses (`user-frontend` -> Laravel API) | **COMPLETE** | — *(Phase 1 wired `addresses-view.tsx` to `/customer/addresses` CRUD, single default & ownership enforcement)* | — | **P1** |
| **J. Customer & Loyalty** | Admin customer list & spend stats (`UserController`, `/users`) | **COMPLETE** | — | — | **P2** |
| **J. Customer & Loyalty** | Loyalty points, rewards, tiers, birthday promos & feedback | **MISSING** | Not implemented | Reduced repeat-customer retention | **P2** |
| **K. Payment & Finance** | Cash tendered & change calculation (`orders.paid_amount`, `change_amount`) | **COMPLETE** | — | — | **P1** |
| **K. Payment & Finance** | ABA KHQR / Bakong / ABA Pay / ACLEDA / Wing real payment verification | **PARTIAL** | Phase 2 implemented `BakongKhqrGateway`, `AbaPayWayGateway`, `AcledaGateway`, `WingGateway`, HMAC webhooks, HTTP-mocked polling, and manager manual verification (`/payments`); live production gateway settlement remains `UNVERIFIED` pending merchant credentials | Webhook & polling architecture ready; configure live secrets for auto-settlement | **P0** |
| **K. Payment & Finance** | Cash drawer, cash in/out, cashier shifts & daily reconciliation | **COMPLETE** | — *(Phase 2 implemented `cash_registers`, `cash_shifts`, `cash_movements`, USD/KHR variance reconciliation, closed-shift locks & manager review/reopen in `/cashier/shifts`)* | — | **P0** |
| **L. Staff & Employees** | Basic user roles (`admin`, `restaurant_owner`, `restaurant_staff`, `customer`) | **COMPLETE** | — *(Phase 3 added `staff_role` (`waiter`, `cashier`, `manager`, `kitchen`) + 19 granular `StaffPermission`s + `/users` editor; Inventory/Accountant roles deferred to Phase 4)* | — | **P1** |
| **L. Staff & Employees** | Shift scheduling, attendance & staff performance reports | **MISSING** | Not implemented | Manual HR tracking | **P2** |
| **L. Staff & Employees** | Comprehensive audit & activity logs (`ActivityLogController`) | **COMPLETE** | — *(Phase 2 added append-only `financial_audit_logs` with secret redaction & dual-source toggle in `/activity`)* | — | **P1** |
| **M. Expense & Profit** | Operating expenses (rent, utilities, salaries, packaging, marketing) & P&L | **MISSING** | No `expenses` table or profit calculation | Impossible to know if shop is profitable | **P0** |
| **N. Delivery & Online** | Online menu & restaurant discovery (`user-frontend`) | **COMPLETE** | — *(Phase 1 wired `marketplace.tsx`, `shops-view.tsx`, `categories/[slug]`, `search-results.tsx`, `restaurants/[slug]`, `foods/[id]`, `cart-panel.tsx`, `favorites-view.tsx`, and `partner-form.tsx` directly to `/api/v1/*` port `8007` with zero `lib/data.ts` production imports)* | — | **P0** |
| **N. Delivery & Online** | Delivery fee & free-delivery threshold configuration | **COMPLETE** | — | — | **P1** |
| **N. Delivery & Online** | Delivery zones, driver management, driver assignment & live tracking | **MISSING** | Only flat `delivery_fee` and `OUT_FOR_DELIVERY` status exist | No driver accountability or zone pricing | **P1** |
| **O. Promotions** | Coupon CRUD, validity window, min spend, max discount, per-user limits | **COMPLETE** | — *(Phase 0 fixed coupon `used_count` restoration on order cancellation)* | — | **P1** |
| **O. Promotions** | Combo promos, BOGO, happy-hour & customer-targeted promos | **MISSING** | Not implemented | Limited promotional toolkit | **P2** |
| **P. Reports & Analytics** | Sales summary, channel/payment breakdown, top items & CSV export | **PARTIAL** | Phase 0 fixed `Asia/Phnom_Penh` dates, Today/7d/30d presets, Today/Week/Month breakdowns & booked/collected/refunded CSV; Excel/PDF, category, profit, inventory & cashier reports deferred | Incomplete profit/inventory reporting | **P1** |
| **Q. Notifications** | Telegram alerts, in-app alerts, sound notifications, low-stock & daily summary | **PARTIAL** | Phase 2 added `kitchen_notifications` (`/kds`), Web Audio chime, and `TelegramNotificationService` (safe no-op without bot token); low-stock & scheduled daily summary alerts await Phase 4 | Kitchen/order alerts live; inventory alerts await Phase 4 | **P0** |
| **R. Localization & KH** | Admin dual-language `km`/`en` & Khmer fonts (`Noto_Sans_Khmer`) | **COMPLETE** | — | — | **P1** |
| **R. Localization & KH** | Storefront dual-language `km`/`en` (`user-frontend`) | **COMPLETE** | — *(Phase 1 defaulted `preferencesStore` & `<html lang="km">` to Khmer and moved all customer UI copy into 362 synchronized single-language `km.json` & `en.json` keys)* | — | **P0** |
| **R. Localization & KH** | Dual currency (USD/KHR) & configurable exchange rate | **COMPLETE** | — *(Phase 1 wired `user-frontend/lib/money.ts` & `Providers` to live `/storefront/bootstrap` `exchangeRate.rate` matching Admin/POS)* | — | **P1** |
| **R. Localization & KH** | Cambodia timezone (`Asia/Phnom_Penh`) consistency | **COMPLETE** | — *(Phase 0 updated `config/app.php`, `.env.example`, Dashboard, Reports, `OrderQueryService`, and `admin-frontend` formatting to `Asia/Phnom_Penh`)* | — | **P0** |
| **R. Localization & KH** | Local tax configuration (VAT / PLT) | **MISSING** | No tax fields or calculation | Non-compliant for registered businesses | **P1** |
| **S. UI/UX & Ops** | Admin responsive layout, Loading/Error/Empty states & form validation | **COMPLETE** | — | — | **P1** |
| **S. UI/UX & Ops** | Storefront code health & React lint (`user-frontend`) | **COMPLETE** | — *(Phase 0 resolved `react-hooks/set-state-in-effect` errors in `products-catalog.tsx` & `restaurant-view.tsx`; lint & `tsc` pass)* | — | **P0** |
| **S. UI/UX & Ops** | Dark mode & POS keyboard shortcuts | **MISSING** | Light theme only; no keyboard shortcuts in POS | Slower high-volume counter speed | **P3** |
| **Runtime Verification** | Live PostgreSQL 16 & production `.env` integration | **COMPLETE** | — *(Phase 3 verified all 50 PHPUnit tests / 954 assertions + 12 migrations (`migrate:fresh --seed` + idempotent re-seeding) + 19 PG CHECK constraints + partial unique indexes directly on PostgreSQL 16 `127.0.0.1:5433`)* | — | **P1** |
| **Runtime Verification** | Cloudinary storage & physical thermal printer compatibility | **UNVERIFIED** | `UploadController` writes to local `public` disk; `CloudinaryService` is CLI-only; no hardware printer test | Media & thermal printing unverified in production | **P1** |
| **Runtime Verification** | Live browser E2E flows across `user-frontend` + `admin-frontend` | **UNVERIFIED** | HTTP + Next.js SSR + PostgreSQL 16 E2E verified; no headless Playwright click-through UI test suite is installed yet | Interactive browser DOM regressions untested automatically | **P1** |
