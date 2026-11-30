# TrovJet — Restaurant Feature Gap Analysis

**Audit Date:** 2026-11-30 *(Updated Post-Phase 1 Remediation)*  
**Scope:** Full-stack verification of `backend/` (Laravel 13), `admin-frontend/` (Next.js 16), and `user-frontend/` (Next.js 16) against real-world Restaurant & Food Shop operational requirements, updated after Phase 0 and Phase 1 implementation & PostgreSQL 16 verification.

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

## 2. Executive Tally (78 Audited Capabilities — Post-Phase 1)

| Status | Count | Share |
|---|---:|---:|
| **COMPLETE** | 26 | 33.33% |
| **PARTIAL** | 18 | 23.08% |
| **BROKEN** | 0 | 0.00% |
| **MISSING** | 32 | 41.03% |
| **UNVERIFIED** | 2 | 2.56% |
| **Total Audited Capabilities** | **78** | **100.00%** |

**Readiness Scoring Formula:**

$$\text{Readiness} = \frac{(26 \times 1.00) + (18 \times 0.40) + (0 \times 0.10) + (32 \times 0.00) + (2 \times 0.00)}{78} = \frac{33.20}{78} = \mathbf{42.6\%}$$

*(Up from **27.3%** pre-Phase 0 and **34.0%** post-Phase 0. All **0** remaining `BROKEN` defects are eliminated: online storefront customer auth, addresses, coupon validation, checkout preview/placement, order tracking, Khmer localization, Admin/POS integrity, and live PostgreSQL 16 verification are operational. Remaining `MISSING` / `PARTIAL` rows belong to **Phases 2–5**: Bakong/ABA webhooks, KDS, cashier shifts, dine-in tables, ingredient inventory/recipes, and expenses/P&L.)*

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
| **A. Dashboard & Overview** | Sales by cashier | **PARTIAL** | Phase 0 added & populated `orders.created_by_user_id` and `payment_verified_by_user_id`; Dashboard/Reports per-cashier aggregation deferred to Phase 2 | No UI cashier leaderboard yet | **P1** |
| **B. POS (Point of Sale)** | Fast product & SKU search (`pos/page.tsx`) | **COMPLETE** | — | — | **P1** |
| **B. POS (Point of Sale)** | Category tabs & food/beverage grid | **COMPLETE** | — | — | **P1** |
| **B. POS (Point of Sale)** | Product images, sizes/variants, add-ons, sugar/ice/spice options | **COMPLETE** | — *(Phase 0 enforces `required` option groups, ownership, duplicate prevention & DB pricing in `OrderService` + POS UI)* | — | **P1** |
| **B. POS (Point of Sale)** | Quantity adjustment (`+`/`-`) & clear cart | **COMPLETE** | — | — | **P1** |
| **B. POS (Point of Sale)** | Item-level & order-level notes | **PARTIAL** | Items without options/addons skip modal, so cashier cannot add item notes on plain items or edit notes in cart | Special kitchen requests missed | **P2** |
| **B. POS (Point of Sale)** | Coupon code application in POS | **COMPLETE** | — *(Phase 0 added `CouponValidationService`, `POST /pos/orders/preview`, Apply/Remove validation & live `changeDue` sync)* | — | **P0** |
| **B. POS (Point of Sale)** | POS channel & fulfilment handling | **PARTIAL** | Phase 0 isolated `pickup_discount_percent` from POS & added explicit `Counter/Takeaway` vs `Delivery` selector; Dine-In fulfilment deferred to Phase 3 | No Dine-In POS mode yet | **P0** |
| **B. POS (Point of Sale)** | Manual item/order discounts & complimentary void | **MISSING** | Only catalog `discount_price` and coupon codes exist; no ad-hoc cashier discount with reason/approval | Cannot handle VIP comps or damaged items | **P1** |
| **B. POS (Point of Sale)** | Tax (VAT) calculation | **MISSING** | No tax rate settings or `tax_amount` on `orders` | Non-compliant receipts for VAT-registered shops | **P1** |
| **B. POS (Point of Sale)** | Service charge calculation | **PARTIAL** | `service_fee` applies to delivery only; no dine-in % service charge | Cannot charge dine-in service fee | **P2** |
| **B. POS (Point of Sale)** | Hold / park & resume orders | **MISSING** | No draft/held order state in DB or POS UI | Slows counter queue when customer pauses | **P1** |
| **B. POS (Point of Sale)** | Split bills & merge orders | **MISSING** | Single order / single payment record only | Cannot split group bills | **P1** |
| **B. POS (Point of Sale)** | Cash payment & change calculation | **PARTIAL** | Fixed coupon `changeDue` sync & Exact cash quick-fill in Phase 0; mixed USD+KHR cash tender remains deferred | Common Cambodia dual-currency checkout friction | **P1** |
| **B. POS (Point of Sale)** | Non-cash & partial payments (KHQR/ABA/ACLEDA/Wing) | **PARTIAL** | Phase 0 removed forged `mark_paid`, holds digital payments `UNPAID`/`PENDING`, rejects `< total` partial payments & adds `Verify Payment` modal; live Bakong/ABA webhook deferred to Phase 2 | Manual bank transfer verification needed | **P0** |
| **B. POS (Point of Sale)** | Receipt printing & reprinting | **PARTIAL** | Browser `window.print()` modal works, but lacks 58mm/80mm thermal CSS isolation and ESC/POS support | Prints full admin page layout on desktop | **P1** |
| **B. POS (Point of Sale)** | POS refunds & cancellation with reason | **PARTIAL** | Phase 0 hardened `updatePaymentStatus` state transitions & `refunded_amount` bounds + coupon count restore on cancel; Admin cancel-reason/refund UI modal deferred to Phase 2 | Admin refund UI still limited to payment modal | **P0** |
| **B. POS (Point of Sale)** | Cashier permission enforcement | **PARTIAL** | Phase 0 enforced `users.restaurant_id` + `OrderPolicy` store isolation; granular Cashier/Waiter/Discount-PIN permissions deferred | Coarse per-action permissions | **P1** |
| **C. Table Management** | Tables, capacities, floor status (Available/Occupied/Reserved/Cleaning) | **MISSING** | No `tables` table or UI | Blocks all dine-in restaurant operations | **P0** |
| **C. Table Management** | Table reservations & walk-in table assignment | **PARTIAL** | Walk-in guest name supported on POS, no table link or reservations | Cannot manage seated dining | **P1** |
| **C. Table Management** | Transfer, merge tables & split table bills | **MISSING** | Not implemented | Required for dine-in, BBQ/Hot Pot | **P1** |
| **C. Table Management** | QR code table ordering | **MISSING** | Not implemented | Missed self-service dine-in efficiency | **P2** |
| **D. Menu & Products** | Menu categories CRUD & active toggle | **COMPLETE** | — | — | **P1** |
| **D. Menu & Products** | Product CRUD, variants/options, add-ons, SKU, images, prep time | **COMPLETE** | — | — | **P1** |
| **D. Menu & Products** | Combo meals & set menus | **MISSING** | No product bundle/combo entity | Cannot sell value meals or hot-pot sets | **P2** |
| **D. Menu & Products** | Seasonal menus, happy-hour pricing & product scheduling | **MISSING** | Only static `discount_price` and shop-level opening hours | Manual price edits required for happy hour | **P2** |
| **D. Menu & Products** | Availability toggle & out-of-stock handling | **PARTIAL** | Manual `available` toggle works, Phase 1 defaults `GET /api/v1/foods` to `available=true` & UI disables unavailable items; ingredient-driven auto-86ing awaits Phase 4 | Still no auto-86 from ingredient stock | **P1** |
| **E. Kitchen Display System** | Real-time KDS board (auto-receive, food/drink station split, modifiers, timers, ready alerts) | **MISSING** | No KDS route, no WebSocket/Reverb (`BROADCAST_CONNECTION=log`), only 15s polling on `/orders` | Kitchen cannot manage prep queue live | **P0** |
| **E. Kitchen Display System** | Kitchen Order Ticket (KOT) printing | **MISSING** | No kitchen ticket print view or station routing | Kitchen relies on verbal handoff or full receipts | **P1** |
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
| **I. Order Management** | POS counter order creation & management | **PARTIAL** | Counter/Takeaway & Delivery POS flows work with server quotes & address validation; Dine-In POS flow deferred to Phase 3 | No Dine-In POS mode yet | **P1** |
| **I. Order Management** | Order status history & lifecycle validation | **PARTIAL** | Phase 0 removed forced `PAID` on `DELIVERED` & added payment verification modal; Admin cancel-reason modal deferred to Phase 2 | Weak cancellation reason UX in Admin | **P1** |
| **I. Order Management** | Dine-in, phone & QR ordering channels | **MISSING** | `FulfilmentType` only `delivery|pickup`; `Mobile` controller empty | Missing core restaurant channels | **P0** |
| **J. Customer & Loyalty** | Customer registration, login & profile (`user-frontend` -> Laravel API) | **COMPLETE** | — *(Phase 1 wired `/auth/register`, email/Cambodian-phone `/auth/login`, `/auth/logout`, `/auth/me` session verification & `PUT /auth/password` + role isolation)* | — | **P0** |
| **J. Customer & Loyalty** | Customer saved addresses (`user-frontend` -> Laravel API) | **COMPLETE** | — *(Phase 1 wired `addresses-view.tsx` to `/customer/addresses` CRUD, single default & ownership enforcement)* | — | **P1** |
| **J. Customer & Loyalty** | Admin customer list & spend stats (`UserController`, `/users`) | **COMPLETE** | — | — | **P2** |
| **J. Customer & Loyalty** | Loyalty points, rewards, tiers, birthday promos & feedback | **MISSING** | Not implemented | Reduced repeat-customer retention | **P2** |
| **K. Payment & Finance** | Cash tendered & change calculation (`orders.paid_amount`, `change_amount`) | **COMPLETE** | — | — | **P1** |
| **K. Payment & Finance** | ABA KHQR / Bakong / ABA Pay / ACLEDA / Wing real payment verification | **MISSING** | `app/Integrations/Payments/` only has `.gitkeep`; `user-frontend` marks them "Coming soon" | Cannot accept verified digital payments | **P0** |
| **K. Payment & Finance** | Cash drawer, cash in/out, cashier shifts & daily reconciliation | **MISSING** | No `shifts` or `cash_movements` tables | Cannot balance register at closing | **P0** |
| **L. Staff & Employees** | Basic user roles (`admin`, `restaurant_owner`, `restaurant_staff`, `customer`) | **PARTIAL** | CRUD exists in `/users`, but lacks Chef/Kitchen, Waiter, Inventory, Accountant roles & branch scoping | Overly coarse permissions | **P1** |
| **L. Staff & Employees** | Shift scheduling, attendance & staff performance reports | **MISSING** | Not implemented | Manual HR tracking | **P2** |
| **L. Staff & Employees** | Comprehensive audit & activity logs (`ActivityLogController`) | **PARTIAL** | Logs `OrderStatusHistory` only; menu, price, coupon, user, and settings changes are unlogged | No audit trail for price/admin tampering | **P1** |
| **M. Expense & Profit** | Operating expenses (rent, utilities, salaries, packaging, marketing) & P&L | **MISSING** | No `expenses` table or profit calculation | Impossible to know if shop is profitable | **P0** |
| **N. Delivery & Online** | Online menu & restaurant discovery (`user-frontend`) | **COMPLETE** | — *(Phase 1 wired `marketplace.tsx`, `shops-view.tsx`, `categories/[slug]`, `search-results.tsx`, `restaurants/[slug]`, `foods/[id]`, `cart-panel.tsx`, `favorites-view.tsx`, and `partner-form.tsx` directly to `/api/v1/*` port `8007` with zero `lib/data.ts` production imports)* | — | **P0** |
| **N. Delivery & Online** | Delivery fee & free-delivery threshold configuration | **COMPLETE** | — | — | **P1** |
| **N. Delivery & Online** | Delivery zones, driver management, driver assignment & live tracking | **MISSING** | Only flat `delivery_fee` and `OUT_FOR_DELIVERY` status exist | No driver accountability or zone pricing | **P1** |
| **O. Promotions** | Coupon CRUD, validity window, min spend, max discount, per-user limits | **COMPLETE** | — *(Phase 0 fixed coupon `used_count` restoration on order cancellation)* | — | **P1** |
| **O. Promotions** | Combo promos, BOGO, happy-hour & customer-targeted promos | **MISSING** | Not implemented | Limited promotional toolkit | **P2** |
| **P. Reports & Analytics** | Sales summary, channel/payment breakdown, top items & CSV export | **PARTIAL** | Phase 0 fixed `Asia/Phnom_Penh` dates, Today/7d/30d presets, Today/Week/Month breakdowns & booked/collected/refunded CSV; Excel/PDF, category, profit, inventory & cashier reports deferred | Incomplete profit/inventory reporting | **P1** |
| **Q. Notifications** | Telegram alerts, in-app alerts, sound notifications, low-stock & daily summary | **MISSING** | `Integrations/Telegram/`, `Jobs/Order/`, `Listeners/Order/`, `Notifications/Order/` all contain `.gitkeep` only | Staff miss incoming online orders | **P0** |
| **R. Localization & KH** | Admin dual-language `km`/`en` & Khmer fonts (`Noto_Sans_Khmer`) | **COMPLETE** | — | — | **P1** |
| **R. Localization & KH** | Storefront dual-language `km`/`en` (`user-frontend`) | **COMPLETE** | — *(Phase 1 defaulted `preferencesStore` & `<html lang="km">` to Khmer and moved all customer UI copy into 362 synchronized single-language `km.json` & `en.json` keys)* | — | **P0** |
| **R. Localization & KH** | Dual currency (USD/KHR) & configurable exchange rate | **COMPLETE** | — *(Phase 1 wired `user-frontend/lib/money.ts` & `Providers` to live `/storefront/bootstrap` `exchangeRate.rate` matching Admin/POS)* | — | **P1** |
| **R. Localization & KH** | Cambodia timezone (`Asia/Phnom_Penh`) consistency | **COMPLETE** | — *(Phase 0 updated `config/app.php`, `.env.example`, Dashboard, Reports, `OrderQueryService`, and `admin-frontend` formatting to `Asia/Phnom_Penh`)* | — | **P0** |
| **R. Localization & KH** | Local tax configuration (VAT / PLT) | **MISSING** | No tax fields or calculation | Non-compliant for registered businesses | **P1** |
| **S. UI/UX & Ops** | Admin responsive layout, Loading/Error/Empty states & form validation | **COMPLETE** | — | — | **P1** |
| **S. UI/UX & Ops** | Storefront code health & React lint (`user-frontend`) | **COMPLETE** | — *(Phase 0 resolved `react-hooks/set-state-in-effect` errors in `products-catalog.tsx` & `restaurant-view.tsx`; lint & `tsc` pass)* | — | **P0** |
| **S. UI/UX & Ops** | Dark mode & POS keyboard shortcuts | **MISSING** | Light theme only; no keyboard shortcuts in POS | Slower high-volume counter speed | **P3** |
| **Runtime Verification** | Live PostgreSQL 16 Docker & production `.env` integration | **COMPLETE** | — *(Phase 1 ran all 34 PHPUnit tests / 466 assertions + live SSR + HTTP E2E customer flow directly against PostgreSQL 16 on `127.0.0.1:5433`)* | — | **P1** |
| **Runtime Verification** | Cloudinary storage & physical thermal printer compatibility | **UNVERIFIED** | `UploadController` writes to local `public` disk; `CloudinaryService` is CLI-only; no hardware printer test | Media & thermal printing unverified in production | **P1** |
| **Runtime Verification** | Live browser E2E flows across `user-frontend` + `admin-frontend` | **UNVERIFIED** | HTTP + Next.js SSR + PostgreSQL 16 E2E verified; no headless Playwright click-through UI test suite is installed yet | Interactive browser DOM regressions untested automatically | **P1** |
