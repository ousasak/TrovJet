# TrovJet — Complete Restaurant & Food Shop Business Readiness Audit

**Audit Date:** 2026-11-30 *(Updated Post-Phase 1 Remediation)*  
**Repository:** `TrovJet` (Single-shop & marketplace hybrid food ordering and store management platform)  
**Audit Type:** Full Architecture Audit + Phase 0 Integrity + Phase 1 Real Customer Storefront Integration Verification  
**Overall Commercial Readiness Score:** **42.6%** *(up from 27.3% baseline and 34.0% post-Phase 0: `26 COMPLETE`, `18 PARTIAL`, `0 BROKEN`, `32 MISSING`, `2 UNVERIFIED` across 78 audited capabilities; see [RESTAURANT_FEATURE_GAP_ANALYSIS.md](./RESTAURANT_FEATURE_GAP_ANALYSIS.md))*

---

## 1. Executive Verdict

**Can TrovJet currently operate a real commercial restaurant or food shop?**  
**Partial commercial readiness (Online Takeaway/Delivery & Counter POS) — NOT yet full commercial restaurant readiness.** Following Phases 0 and 1, BOTH the `user-frontend` Customer Storefront and the `admin-frontend` Admin/POS Console operate end-to-end against real Laravel 13 APIs and PostgreSQL 16 (with **0 `BROKEN`** modules remaining). However, full restaurant commercial operation still requires **Phases 2–5**: Bakong/ABA automated payment verification, Cashier Shifts, Kitchen Display System (KDS), Dine-In Tables, Ingredient Inventory/Recipes, and Expenses/P&L.

### Key Architectural Discovery: Unified Full-Stack Integration
1. **`backend/` (Laravel 13) + `admin-frontend/` (Next.js 16):** Integrated via `/api/v1/*`, Sanctum bearer tokens, TanStack Query, Zod, and dual-language (`km` default / `en`) UI supporting counter/takeaway & delivery POS sales, `Asia/Phnom_Penh` daily & booked-vs-collected reporting, server-quoted POS coupons, required food customization validation, `RestaurantStaff` store isolation, rate limits, and image MIME checks.
2. **`user-frontend/` (Next.js 16 — Integrated in Phase 1):** Connected end-to-end to `http://localhost:8007/api/v1` via typed Sanctum API client (`lib/api.ts` + `lib/auth-session.ts` with isolated `trovjet_customer_session` key). Dynamic storefront discovery, restaurant menus, dish details, search, favorites, customer auth (email or Cambodian phone login, register, logout, password change, `/auth/me` session verification), saved addresses CRUD, coupon validation, checkout preview/placement (`POST /api/v1/customer/orders/preview` & `/customer/orders`), order history filtering, 10s active status polling, Khmer-first `km` localization (`362` synchronized keys), and live `/storefront/bootstrap` `exchangeRate` are all live. Only temporary shopping cart items remain client-side until order submission.

---

## 2. Existing Technology Stack & Architecture

| Layer | Technology | Observed Entry Points |
|---|---|---|
| **Backend API** | PHP 8.3+, Laravel 13, Sanctum 4, Eloquent ORM | `backend/routes/api.php` (`/api/v1` endpoints incl. `/customer/orders/preview`, `PUT /auth/password`, role-isolated `/customer/*`, `/pos/*`, `/admin/*`) |
| **Database** | PostgreSQL 16 (`127.0.0.1:5433`, live PHPUnit + E2E verified), SQLite `:memory:` default | `backend/database/migrations/` (10 migration files, incl. `2026_11_30_100000_phase0_integrity_and_staff_isolation`) |
| **Admin & POS Console** | Next.js 16.3.7, React 19, TypeScript 5, Tailwind CSS 4, TanStack Query, Zod | `admin-frontend/app/` (`/` dashboard, `/pos`, `/orders`, `/foods`, `/categories`, `/coupons`, `/users`, `/reports`, `/activity`, `/settings`) |
| **Customer Storefront** | Next.js 16.3.7, React 19, TypeScript 5, Tailwind CSS 4, TanStack Query, Zod | `user-frontend/app/` (`/`, `/restaurants/[slug]`, `/foods/[id]`, `/categories/[slug]`, `/shops`, `/products`, `/cart`, `/checkout`, `/orders`, `/profile`, `/partner`) |
| **Integrations (Stubs)** | Cloudinary CLI command (`UploadFoodsToCloudinary`), empty `.gitkeep` placeholders for Payments & Telegram | `backend/app/Integrations/{Storage,Payments,Telegram}/` |

---

## 3. Complete Business Feature Audit (Modules A–S)

### A. Dashboard & Business Overview
- **Implemented & Fixed (Phase 0):** `Admin/DashboardController` + `RevenueMetricsService` + `admin-frontend/app/page.tsx` compute Cambodia (`Asia/Phnom_Penh`) daily/7-day/weekly/monthly metrics with separated `bookedRevenue`, `collectedRevenue`, `outstandingBalance`, and `refundedAmount`, fixed chart tooltip units (`orders`), and render recent orders and top sellers.
- **Remaining Gaps (Phases 2–5):** No Gross Profit, Net Profit, COGS, Total Expenses, Low-Stock Ingredients, or UI breakdown of Sales by Cashier (though `orders.created_by_user_id` is now recorded in Phase 0).

### B. POS (Point of Sale)
- **Implemented & Fixed (Phase 0):** `admin-frontend/app/pos/page.tsx` provides SKU/name search, category tabs, product cards, required food option enforcement (UI + backend `OrderService`), real `/coupons/validate` Apply/Remove + live `POST /api/v1/pos/orders/preview` total & `changeDue` synchronization, explicit `Counter / Takeaway` vs `Delivery` mode isolated from online `pickup_discount_percent`, safe cash vs. pending digital payment handling (`khqr`/`aba`/`acleda`/`wing` stay `UNPAID`/`PENDING` without forged `mark_paid`), Exact cash button, and receipt modal.
- **Remaining Commercial POS Gaps (Phases 2–3):** Hold/park & resume orders, split bills, merge orders, split-tender payments (Cash + KHQR), mixed USD+KHR cash tender, manual item/order discounts, item notes on plain items without option groups, VAT/tax calculation, and isolated 58mm/80mm thermal receipt CSS.

### C. Restaurant Table Management
- **Implemented:** None (walk-in guest name string on POS only).
- **Missing:** Tables, zones/floors, capacity, status (`Available`, `Occupied`, `Reserved`, `Cleaning`), reservations, assign/transfer/merge tables, split table bills, and QR table ordering. **Zero dine-in capability.**

### D. Menu & Product Management
- **Implemented & Updated (Phases 0–1):** `Admin/FoodController`, `Admin/CategoryController`, `admin-frontend/app/foods/page.tsx`, `categories/page.tsx` provide full CRUD, SKU, pricing + discount price, prep minutes, image upload, availability & popular toggles, option groups/choices (`price_delta`, `required`), and add-ons. Public `GET /api/v1/foods` filters `available=true` by default, and unavailable dishes are rejected during order creation.
- **Remaining Gaps (Phases 4–5):** No combo meals/set menus, seasonal/happy-hour time-based pricing, or ingredient-stock auto-86ing.

### E. Kitchen Display System (KDS)
- **Implemented:** None. `/orders` polls every 15 seconds as an administrative table.
- **Missing:** Dedicated KDS screen, real-time WebSocket/SSE push (`BROADCAST_CONNECTION=log`), food vs. beverage station routing, prominent modifier/special-instruction tickets, prep-time SLA countdowns & delayed alerts, item-level `PREPARING`/`READY` state, waiter ready notifications, and Kitchen Order Ticket (KOT) printing.

### F. Inventory & Ingredient Management
- **Implemented:** **0%** — no tables, models, or UI exist for raw ingredients, units (`kg`, `g`, `L`, `ml`, `pcs`), unit conversions, stock receiving, adjustments, transfers, stock counts, minimum thresholds, expiry/batch tracking, or stock valuation.

### G. Recipe & Food Cost Management
- **Implemented:** **0%** — no recipe / Bill of Materials (BOM) linking `foods` (and option choices like Large vs Regular) to `ingredients`, no food cost %, no expected margin, no wastage tracking, and no automatic stock deduction on order completion or restoration on cancel/refund.

### H. Purchasing & Supplier Management
- **Implemented:** **0%** — no suppliers, purchase orders, approvals, goods receiving (full/partial), purchase invoices, supplier balances/payments, or purchase returns.

### I. Order Management (All Channels)
- **Implemented & Fixed (Phases 0–1):** `OrderService` + `OrderQueryService` + `OrderPolicy` + `user-frontend` checkout/orders support full end-to-end `storefront` and `pos` workflows with `POST /api/v1/customer/orders/preview` & `/customer/orders`, saved `address_id` ownership verification, server-authoritative totals, idempotency protection, active status polling & cancellation (`PATCH /cancel`), `DELIVERED != PAID` decoupling, coupon `used_count` restore, `RestaurantStaff` isolation, and `OrderStatusHistory`.
- **Remaining Missing (Phases 2–3):**
  - **Dine-in & Phone channels missing (P0 — Phase 3):** `FulfilmentType` lacks `dine_in`; `OrderChannel` lacks `phone` / `qr_table`.
  - **Admin cancel-reason modal (P1 — Phase 2):** Admin `/orders` has payment verification modal (`amount` + `reference`), but lacks a cancel-with-reason / refund action modal.

### J. Customer & Loyalty Management
- **Implemented & Fixed (Phase 1):** Real Sanctum customer registration (`role=customer` enforced), email or Cambodian phone login, logout revocation, `/auth/me` session reload verification, profile updates (`name`, `email`, `phone`), `PUT /auth/password` password updates, `/customer/addresses` CRUD, role isolation blocking `restaurant_staff` / `admin` from `/customer/*`, and Admin `/users` spend stats. *(Profile photo upload omitted since `users` has no avatar column.)*
- **Remaining Missing (Phase 5):** Loyalty points, reward tiers, birthday promos, and customer feedback do not exist.

### K. Payment & Financial Management
- **Implemented & Fixed (Phase 0):** Cash tendered & change (`paid_amount`, `change_amount`), `payment_reference`, `payment_verified_at`, `payment_verified_by_user_id`, `refunded_amount`, locked state transitions in `OrderService::updatePaymentStatus()` (blocking duplicate updates, `CANCELLED -> PAID`, `UNPAID/FAILED -> REFUNDED`, `PAID -> UNPAID/FAILED`, terminal `REFUNDED`, partial `< total` payments, and out-of-range refunds), plus `Verify Payment` modal in Admin `/orders`.
- **Remaining Critical Gaps (Phase 2):**
  - **No automated payment gateway integration (P0):** `app/Integrations/Payments/` contains only `.gitkeep`; digital payments (`khqr`/`aba`/`acleda`/`wing`) stay `UNPAID` until verified manually by staff.
  - **No cash drawer or shift management (P0):** No opening/closing float, cash-in/cash-out, cashier shift close, or daily Z-report reconciliation.

### L. Staff & Employee Management
- **Implemented & Fixed (Phase 0):** 4 roles (`admin`, `restaurant_owner`, `restaurant_staff`, `customer`), `users.restaurant_id` store binding, `User::canManageRestaurant()`, and `OrderPolicy` isolating `RestaurantStaff` strictly to their assigned `restaurant_id` across `/pos` and `/orders`.
- **Remaining Gaps:** No Chef/Kitchen, Waiter, Inventory, or Accountant roles; no shift scheduling, attendance, or login history; `ActivityLogController` only logs order status changes (no menu/price/coupon/settings/user audit log).

### M. Expense & Profit Management
- **Implemented:** **0%** — no expense categories (rent, electricity, water, internet, salaries, ingredients, packaging, delivery, maintenance, marketing), no COGS, and no P&L report.

### N. Delivery & Online Ordering
- **Implemented & Fixed (Phase 1):** Flat `delivery_fee`, `free_delivery_threshold`, `minimum_order`, `service_fee`, and `CustomerAddress` CRUD in backend; ALL `user-frontend` discovery/catalog routes (`marketplace.tsx`, `shops-view.tsx`, `categories/[slug]`, `search-results.tsx`, `restaurants/[slug]`, `foods/[id]`, `favorites-view.tsx`, `partner-form.tsx`, `cart-panel.tsx`, `sitemap.ts`) now fetch live Laravel APIs on port `8007` with proper loading/error/empty states and zero `lib/data.ts` production imports.
- **Remaining Gaps (Phase 5):** No delivery zones, rider/driver profiles, driver assignment, or live rider GPS tracking.

### O. Promotions & Marketing
- **Implemented & Fixed (Phase 0):** Coupons (`percent`, `fixed`, `free_delivery`), centralized `CouponValidationService`, min spend, max discount, validity dates, total & per-user limits, and automatic restoration of `coupon.used_count` on order cancellation (`Admin/CouponController`, `Catalog/CouponController`, `OrderService`).
- **Remaining Gaps:** No combo promotions, BOGO, happy-hour rules, or customer-targeted campaigns.

### P. Reports & Analytics
- **Implemented & Fixed (Phase 0):** `Admin/ReportController` + `RevenueMetricsService` + `admin-frontend/app/reports/page.tsx` with `Asia/Phnom_Penh` date boundaries, Today/7d/30d quick presets, Today/Week/Month breakdowns, `bookedRevenue` vs. `collectedRevenue` vs. `outstandingBalance` vs. `refundedAmount`, channel & payment breakdowns, top 15 products, print, and CSV export.
- **Remaining Gaps:** No Excel (`.xlsx`) or structured PDF export; no profit/COGS, category, cashier, inventory, waste, or expense reports.

### Q. Notifications & Automation
- **Implemented:** **0%** — `app/Integrations/Telegram/`, `app/Jobs/Order/`, `app/Listeners/Order/`, `app/Notifications/Order/` contain only `.gitkeep`. No Telegram bot alerts, no sound alert on incoming orders, no low-stock or daily summary notifications.

### R. Localization & Cambodia Readiness
- **Implemented & Fixed (Phases 0–1):** `backend/config/app.php` and `.env.example` default to `APP_TIMEZONE=Asia/Phnom_Penh`; backend, `admin-frontend`, and `user-frontend` (`formatDateTimeInCambodia`, `preferencesStore` default `km`, `<html lang="km">`) use clean single-language `km`/`en` dictionaries (`Noto_Sans_Khmer` + `362` synchronized `km.json`/`en.json` keys in `user-frontend`), live `/storefront/bootstrap` `exchangeRate.rate` in USD/KHR formatting, and `CambodianPhoneRule`.
- **Remaining Missing (Phase 2+):** No Cambodia VAT / Public Lighting Tax configuration.

### S. UI/UX & Operational Usability
- **Admin Console & Customer Storefront:** Clean, responsive, Loading/Error/Retry/Empty states, passes `eslint`, `tsc --noEmit`, and `next build` (`26` storefront routes). Missing dark mode and POS keyboard shortcuts (Phase 5).

---

## 4. Database, Backend & Security Audit

### Database & Transaction Integrity
- **Strengths:** PostgreSQL `CHECK` constraints on money (`>= 0`), percentages, enums, ratings, and `orders_refunded_amount_check`; `DB::transaction` + `lockForUpdate()` on order/payment updates and coupon usage; `idempotency_key` unique constraint; `orders.created_by_user_id`, `payment_verified_at`, `payment_verified_by_user_id`, `payment_reference`, and `users.restaurant_id` added via additive migration `2026_11_30_100000_phase0_integrity_and_staff_isolation`.
- **Remaining Weaknesses:**
  - Money uses `decimal(10, 2)` without `tax_amount`, `cogs_amount`, or `khr_total` snapshot, and `OrderService` uses PHP `float` arithmetic (`round((float) ..., 2)`).
  - **Zero soft deletes** (`SoftDeletes` missing on `foods`, `menu_categories`, `coupons`, `restaurants`, `users`, `orders`); `Admin/FoodController::destroy()` hard-deletes foods, nullifying `order_items.food_id`.
  - **No `inventory`, `recipes`, `tables`, `shifts`, `expenses`, `payments` (multi-tender transaction ledger), or `audit_logs` tables.**

### Security & Production Readiness
1. **Rate Limiting (Fixed in Phase 0):** Named rate limiters `auth-login` (`10/min` email+IP, `30/min` IP), `auth-register` (`5/min`), `coupon-validate` (`20/min`), `order-write` (`30/min`), and `admin-upload` (`30/min`) enforced in `routes/api.php`.
2. **SVG Upload XSS Risk (Fixed in Phase 0):** `Admin/UploadController` & `image-upload.tsx` reject `svg`, validate `jpeg/png/webp/gif` MIME + extensions (`max:4096`), and verify binary dimensions via `getimagesize()`.
3. **Store Staff Isolation (Fixed in Phase 0):** `users.restaurant_id` + `OrderPolicy` + `OrderService`/`OrderQueryService` restrict `RestaurantStaff` strictly to their assigned store (`fail closed` if unassigned).
4. **Delivery Address Validation (Fixed in Phase 0):** `PlaceOrderRequest` validates nested `address.*` string fields with `required_if:fulfilment,delivery`.
5. **Remaining Runtime & Ops Gaps:** Queue driver (`QUEUE_CONNECTION=database`) has no worker configured in `docker-compose.yml`; no automated database backup script; `UploadController` stores locally instead of Cloudinary (`CloudinaryService` is CLI-only).

---

## 5. Remaining Priorities & Next Phases

### 1. Remaining Commercial Blockers Before Full Production Launch (Phases 2–5)
1. **Real ABA KHQR / Bakong Payment Verification & Ledger (`Phase 2`):** Implement `payments` transaction table + Bakong KHQR generation and webhook/polling verification plus Cashier Shift Open/Close cash reconciliation and Admin refund/cancel modals.
2. **Kitchen Display System (KDS) & Live Order Alerts (`Phase 2 / 4`):** Dedicated `/kds` screen with sound + Telegram bot alerts (`Integrations/Telegram`), food/drink station grouping, modifier prominence, and prep timers.
3. **Dine-In Table & Floor Management (`Phase 3`):** Table grid (`Available`, `Occupied`, `Reserved`, `Cleaning`), attach POS orders to tables, transfer/merge tables, split bills, and hold/resume orders.
4. **Ingredient Inventory, Recipes (BOM) & Expenses (`Phase 4`):** Ingredient stock with unit conversions, dish recipes/COGS, automatic deduction/reversal, suppliers/POs, VAT configuration, and operating expenses / P&L.
5. **Automated Browser E2E Suite & Cloud Storage (`Phase 5`):** Add Playwright browser E2E suite, configure queue worker + PostgreSQL backups, and wire Cloudinary uploads in `UploadController`.

### 2. Features That Improve Daily Operations (P1)
6. **Dine-In Table & Floor Management:** Simple table grid (`Available`, `Occupied`, `Reserved`, `Cleaning`), attach POS orders to tables, transfer/merge tables, and split bills.
7. **Thermal Receipt & Kitchen Ticket (KOT) Print Templates:** Dedicated `@media print` 80mm/58mm receipt & station KOT layouts (with optional ESC/POS bridge).
8. **Tax (VAT) Configuration & Expense Ledger:** Configurable inclusive/exclusive VAT plus daily expense recording (rent, utilities, salaries, market purchases).

### 3. Features That Increase Business Profitability (P1–P2)
9. **Ingredient Inventory & Recipe (BOM) Costing:** Ingredient stock with unit conversions (`kg↔g`, `L↔ml`), dish/size recipes, automatic COGS & food cost %, and automatic stock deduction/reversal on order completion/cancellation.
10. **Supplier & Purchase Order Receiving:** Track suppliers, POs, goods receiving (updating weighted average ingredient cost), and low-stock Telegram/dashboard alerts.
11. **Combo Meals, Happy-Hour Scheduling & Customer Loyalty:** Meal bundles, time-windowed happy-hour pricing, and phone-number points/rewards for repeat customers.

### 4. Advanced Restaurant Management Features (P2–P3)
12. **QR Code Self-Ordering at Tables:** Scan table QR → load live menu → submit dine-in order directly to KDS/POS.
13. **Delivery Zones & Driver Dispatch:** Distance/zone fee rules, in-house rider accounts, and live status handoff.
14. **Multi-Branch & Granular RBAC Matrix:** Separate permissions for Owner, Manager, Cashier, Waiter, Chef, Inventory Clerk, and Accountant.

### 5. Future AI-Powered Features (P3 — Post-Launch Only)
15. **Daily Demand & Prep Forecasting:** Predict ingredient prep quantities (rice, meat, coffee) by day-of-week and weather to cut spoilage.
16. **Menu Engineering & Margin Assistant:** Flag high-popularity / low-margin dishes and suggest price or portion adjustments based on live recipe cost.
17. **Bilingual Khmer/English Receipt & Menu Auto-Translation Helper:** Assist shop owners in keeping `km`/`en` catalog names synchronized.
