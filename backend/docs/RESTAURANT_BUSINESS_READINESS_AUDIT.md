# TrovJet — Complete Restaurant & Food Shop Business Readiness Audit

**Audit Date:** 2026-12-01 *(Updated Post-Phase 3 Implementation)*  
**Repository:** `TrovJet` (Single-shop & marketplace hybrid food ordering and store management platform)  
**Audit Type:** Full Architecture Audit + Phase 0 Integrity + Phase 1 Storefront + Phase 2 KDS/Payments/Shifts/Refunds + Phase 3 Dine-In Table Operations Verification  
**Overall Commercial Readiness Score:** **60.3%** *(up from 27.3% baseline, 34.0% post-Phase 0, 42.6% post-Phase 1, and 51.8% post-Phase 2: `43 COMPLETE`, `10 PARTIAL`, `0 BROKEN`, `23 MISSING`, `2 UNVERIFIED` across 78 audited capabilities; see [RESTAURANT_FEATURE_GAP_ANALYSIS.md](./RESTAURANT_FEATURE_GAP_ANALYSIS.md))*

---

## 1. Executive Verdict

**Can TrovJet currently operate a real commercial restaurant or food shop?**  
**Commercial readiness achieved for Dine-In Table Service, Takeaway/Delivery Counter POS, Multi-Station KDS, Shift Cash Reconciliation, Split Bills, Payment Ledger, and Refunds — NOT yet Inventory/BOM Costing or P&L.** Following Phases 0–3, TrovJet supports restaurant floors, interactive drag/resize floor plans, table lifecycles with cleaning sign-off, walk-in and reserved open tabs with multi-round POS/waiter orders, atomic table transfers and group merges, deterministic bill splitting (`EQUAL`/`BY_ITEMS`/`CUSTOM_AMOUNT`/`BY_GUEST`), 80mm/58mm thermal print layouts, multi-station KDS tickets, split/partial USD & KHR payment ledgers, gateway HMAC webhooks, cashier shifts, dual-approval refunds, and immutable financial audit logs verified on PostgreSQL 16 (with **0 `BROKEN`** modules remaining). Ingredient inventory/recipes (BOM) and operating expense P&L still await **Phases 4–5**.

### Key Architectural Discovery: Unified Full-Stack Integration
1. **`backend/` (Laravel 13) + `admin-frontend/` (Next.js 16):** Integrated via `/api/v1/*`, Sanctum bearer tokens, TanStack Query, Zod, and dual-language (`km` default / `en`) UI supporting POS + `dine_in` table selection (`/pos`), floors & tables (`/tables`), interactive floor plan (`/tables/floor-plan`), open tabs (`/tables/sessions`), waiter workspace (`/waiter`), reservations (`/reservations`), split bills (`/split-bills`), multi-station KDS (`/kds`), payment ledger (`/payments`), cashier shifts (`/cashier/shifts`), refunds (`/refunds`), activity/audit logs (`/activity`), and `Asia/Phnom_Penh` reports (`/reports`).
2. **`user-frontend/` (Next.js 16 — Integrated in Phase 1 & Extended in Phases 2–3):** Connected end-to-end to `http://localhost:8007/api/v1` via typed Sanctum API client (`lib/api.ts` + `lib/auth-session.ts` with isolated `trovjet_customer_session` key). Dynamic storefront discovery, restaurant menus, dish details, search, favorites, customer auth, saved addresses, coupon validation, checkout preview/placement, order tracking with extended Phase 2–3 `dine_in` + table number display and payment statuses (`PROCESSING`, `PARTIALLY_PAID`, `PARTIALLY_REFUNDED`), digital payment initiation & status check (`/customer/orders/{order}/payments/initiate` & `/check-status`), Khmer-first `km` localization, and live `/storefront/bootstrap` `exchangeRate` are all live. Only temporary shopping cart items remain client-side until order submission.

---

## 2. Existing Technology Stack & Architecture

| Layer | Technology | Observed Entry Points |
|---|---|---|
| **Backend API** | PHP 8.3+, Laravel 13, Sanctum 4, Eloquent ORM | `backend/routes/api.php` (`/api/v1` endpoints incl. `/admin/floors`, `/admin/tables/*`, `/admin/table-sessions/*`, `/admin/table-transfers`, `/admin/table-merges`, `/admin/split-bills/*`, `/admin/reservations/*`, `/admin/waiter/*`, `/admin/kds/*`, `/admin/payments/*`, `/admin/cashier/*`, `/admin/refunds/*`, `/payments/providers/{provider}/callback`, `/customer/orders/{order}/payments/*`) |
| **Database** | PostgreSQL 16 (`127.0.0.1:5433`, live PHPUnit verified), SQLite `:memory:` default | `backend/database/migrations/` (12 migration files, incl. `2026_12_01_100000_phase3_tables_sessions_reservations_split_bills`) |
| **Admin & POS Console** | Next.js 16.3.7, React 19, TypeScript 5, Tailwind CSS 4, TanStack Query, Zod | `admin-frontend/app/` (`/` dashboard, `/pos`, `/tables`, `/tables/floor-plan`, `/tables/sessions`, `/waiter`, `/reservations`, `/split-bills`, `/kds`, `/orders`, `/payments`, `/cashier/shifts`, `/refunds`, `/foods`, `/categories`, `/coupons`, `/users`, `/reports`, `/activity`, `/settings`) |
| **Customer Storefront** | Next.js 16.3.7, React 19, TypeScript 5, Tailwind CSS 4, TanStack Query, Zod | `user-frontend/app/` (`/`, `/restaurants/[slug]`, `/foods/[id]`, `/categories/[slug]`, `/shops`, `/products`, `/cart`, `/checkout`, `/orders`, `/profile`, `/partner`) |
| **Integrations** | Gateway adapters (`BakongKhqrGateway`, `AbaPayWayGateway`, `AcledaGateway`, `WingGateway`), `TelegramNotificationService`, `CloudinaryService` CLI | `backend/app/Integrations/{Storage,Payments,Telegram}/` |

---

## 3. Complete Business Feature Audit (Modules A–S)

### A. Dashboard & Business Overview
- **Implemented & Fixed (Phase 0):** `Admin/DashboardController` + `RevenueMetricsService` + `admin-frontend/app/page.tsx` compute Cambodia (`Asia/Phnom_Penh`) daily/7-day/weekly/monthly metrics with separated `bookedRevenue`, `collectedRevenue`, `outstandingBalance`, and `refundedAmount`, fixed chart tooltip units (`orders`), and render recent orders and top sellers.
- **Remaining Gaps (Phases 2–5):** No Gross Profit, Net Profit, COGS, Total Expenses, Low-Stock Ingredients, or UI breakdown of Sales by Cashier (though `orders.created_by_user_id` is now recorded in Phase 0).

### B. POS (Point of Sale)
- **Implemented & Fixed (Phases 0–3):** `admin-frontend/app/pos/page.tsx` provides SKU/name search, category tabs, product cards, required food option enforcement (UI + backend `OrderService`), inline per-line item notes, real `/coupons/validate` Apply/Remove + live `POST /api/v1/pos/orders/preview` total & `changeDue` synchronization, explicit `Counter / Takeaway` (`pickup`) vs `Delivery` (`delivery`) vs `Dine-In` (`dine_in` + live table/session picker) modes isolated from online `pickup_discount_percent`, safe cash vs. pending digital payment handling, active cashier shift linkage, Exact cash helper, and isolated 80mm/58mm `ThermalReceiptModal` printing.
- **Remaining Commercial POS Gaps (Phases 4–5):** Counter/takeaway draft hold/park & resume, manual item/order discounts with reason/approval, configurable % dine-in service charge, VAT/tax calculation, and physical ESC/POS hardware daemon.

### C. Restaurant Table Management
- **Implemented (Phase 3):** Full multi-floor zone management (`restaurant_floors`, `/tables`), `dining_tables` with capacities/shapes/coordinates/dimensions/rotation, interactive drag-and-resize `/tables/floor-plan` saved to PostgreSQL, strict `AVAILABLE -> RESERVED -> OCCUPIED -> BILL_REQUESTED -> WAITING_FOR_CLEANING -> AVAILABLE` lifecycle with cleaning gate + `table_status_histories`, persistent `dining_sessions` open tabs (`/tables/sessions`), multi-round waiter ordering (`/waiter`), atomic `table_transfers` and `table_merges`, four-mode `/split-bills` (`EQUAL`, `BY_ITEMS`, `CUSTOM_AMOUNT`, `BY_GUEST`), and overlap/capacity-checked `/reservations` calendar.
- **Remaining Optional Enhancements (Phase 5):** Customer self-service QR `/table/{token}` ordering flow (`qr_token` and `OrderChannel::QrTable` scaffolding already stored in DB).

### D. Menu & Product Management
- **Implemented & Updated (Phases 0–1):** `Admin/FoodController`, `Admin/CategoryController`, `admin-frontend/app/foods/page.tsx`, `categories/page.tsx` provide full CRUD, SKU, pricing + discount price, prep minutes, image upload, availability & popular toggles, option groups/choices (`price_delta`, `required`), and add-ons. Public `GET /api/v1/foods` filters `available=true` by default, and unavailable dishes are rejected during order creation.
- **Remaining Gaps (Phases 4–5):** No combo meals/set menus, seasonal/happy-hour time-based pricing, or ingredient-stock auto-86ing.

### E. Kitchen Display System (KDS)
- **Implemented (Phase 2):** Multi-station KDS (`Food Kitchen`, `Beverage & Coffee`, `Dessert & Bakery`, configurable in `/kds`), idempotent `kitchen_tickets` & `kitchen_ticket_items` routing by food/category `kitchen_station_id`, strict forward item/ticket lifecycle (`NEW -> ACCEPTED -> PREPARING -> READY -> SERVED` + `CANCELLED`) with manager overrides, SLA delay detection + `kitchen_notifications` acknowledgment, priority bump, Web Audio chime, fullscreen mode, KOT browser printing, privacy-filtered payloads (omitting customer phone/email/street address), and honest 5s controlled polling (`broadcastDriver` reported truthfully as `log`/`null` until Reverb/Pusher package is installed).

### F. Inventory & Ingredient Management
- **Implemented:** **0%** — no tables, models, or UI exist for raw ingredients, units (`kg`, `g`, `L`, `ml`, `pcs`), unit conversions, stock receiving, adjustments, transfers, stock counts, minimum thresholds, expiry/batch tracking, or stock valuation.

### G. Recipe & Food Cost Management
- **Implemented:** **0%** — no recipe / Bill of Materials (BOM) linking `foods` (and option choices like Large vs Regular) to `ingredients`, no food cost %, no expected margin, no wastage tracking, and no automatic stock deduction on order completion or restoration on cancel/refund.

### H. Purchasing & Supplier Management
- **Implemented:** **0%** — no suppliers, purchase orders, approvals, goods receiving (full/partial), purchase invoices, supplier balances/payments, or purchase returns.

### I. Order Management (All Channels)
- **Implemented & Fixed (Phases 0–3):** `OrderService` + `OrderQueryService` + `OrderPolicy` + `DiningSessionService` support end-to-end `storefront`, `pos` (counter, delivery & dine-in), and `/waiter` table-round workflows (`POST /api/v1/admin/table-sessions/{session}/orders`), `FulfilmentType::DineIn`, `OrderChannel::Phone`/`QrTable` enums, `POST /customer/orders/preview`, saved `address_id` ownership checks, idempotency protection, active polling, admin cancel-order & cancel-item modals synced to KDS, `OrderStatusHistory`, and `financial_audit_logs`.
- **Remaining Missing (Phase 5):** Customer QR table self-ordering UI (`/table/{token}`) and dedicated inbound phone-order entry screen.

### J. Customer & Loyalty Management
- **Implemented & Fixed (Phase 1):** Real Sanctum customer registration (`role=customer` enforced), email or Cambodian phone login, logout revocation, `/auth/me` session reload verification, profile updates (`name`, `email`, `phone`), `PUT /auth/password` password updates, `/customer/addresses` CRUD, role isolation blocking `restaurant_staff` / `admin` from `/customer/*`, and Admin `/users` spend stats. *(Profile photo upload omitted since `users` has no avatar column.)*
- **Remaining Missing (Phase 5):** Loyalty points, reward tiers, birthday promos, and customer feedback do not exist.

### K. Payment & Financial Management
- **Implemented & Hardened (Phases 0 & 2):**
  - Append-only `order_payments` + `payment_verification_events` transaction ledger supporting split/partial payments, integer-cent calculations, USD & KHR cash tender/change (100 KHR rounding) with `exchange_rate_snapshot`, and 7 normalized order payment states (`UNPAID`, `PROCESSING`, `PARTIALLY_PAID`, `PAID`, `PARTIALLY_REFUNDED`, `REFUNDED`, `FAILED`).
  - Provider adapter layer (`BakongKhqrGateway`, `AbaPayWayGateway`, `AcledaGateway`, `WingGateway`) with safe unconfigured status, HMAC callback signature + replay/amount/currency validation, external polling outside DB locks, manager-only manual verify/reject (`/payments`), and `cash_shifts` + `cash_movements` (`/cashier/shifts`) with closed-shift locks and USD/KHR variance reconciliation.
  - Refund & Void system (`refund_requests`, `refund_transactions`, `/refunds`) enforcing separation of duties (requester cannot self-approve), cash-out shift movements, manual bank refund completion, coupon restoration on full refund only, and append-only `financial_audit_logs`.
- **Remaining Operational Note:** Live merchant settlement against production Bakong/ABA/ACLEDA/Wing APIs remains `UNVERIFIED` until production credentials are configured in `.env`.

### L. Staff & Employee Management
- **Implemented & Fixed (Phases 0 & 3):** 4 base roles (`admin`, `restaurant_owner`, `restaurant_staff`, `customer`), `users.restaurant_id` store binding, `staff_role` (`waiter`, `cashier`, `manager`, `kitchen`) + 19 `StaffPermission`s enforced in `StaffPermissionService` and `DiningTablePolicy`, `/users` staff-role selector, `OrderPolicy` isolation, and append-only `financial_audit_logs` (`/activity?source=audit`).
- **Remaining Gaps (Phases 4–5):** Inventory Clerk and Accountant roles (Phase 4), shift roster scheduling / attendance, and auth login-history log table.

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
- **Implemented & Remaining (Phase 2):** `kitchen_notifications` table + `/kds` alert banner + Web Audio chime + `TelegramNotificationService` (safe no-op when unconfigured; ready for bot token & chat ID) handle `ORDER_PLACED`, `ORDER_READY`, and `DELAYED_ORDER` alerts with acknowledgment tracking. Low-stock and scheduled daily summary notifications remain for Phase 4.

### R. Localization & Cambodia Readiness
- **Implemented & Fixed (Phases 0–1):** `backend/config/app.php` and `.env.example` default to `APP_TIMEZONE=Asia/Phnom_Penh`; backend, `admin-frontend`, and `user-frontend` (`formatDateTimeInCambodia`, `preferencesStore` default `km`, `<html lang="km">`) use clean single-language `km`/`en` dictionaries (`Noto_Sans_Khmer` + `362` synchronized `km.json`/`en.json` keys in `user-frontend`), live `/storefront/bootstrap` `exchangeRate.rate` in USD/KHR formatting, and `CambodianPhoneRule`.
- **Remaining Missing (Phase 2+):** No Cambodia VAT / Public Lighting Tax configuration.

### S. UI/UX & Operational Usability
- **Admin Console & Customer Storefront:** Clean, responsive, Loading/Error/Retry/Empty states, passes `eslint`, `tsc --noEmit`, and `next build` (`26` storefront routes). Missing dark mode and POS keyboard shortcuts (Phase 5).

---

## 4. Database, Backend & Security Audit

### Database & Transaction Integrity
- **Strengths:** PostgreSQL `CHECK` constraints (19 constraints verified in PG 16) on money (`>= 0`), percentages, enums, ratings, table capacity/dimensions, split-bill sums, and reservation durations; PostgreSQL partial unique indexes enforcing one active open shift per cashier/register and one active dining session per table; integer-cent financial math in `PaymentLedgerService` and `SplitBillService`; `DB::transaction` + ascending-ID `lockForUpdate()` preventing deadlocks during table transfers/merges and payment settlements; `idempotency_key` deduplication; append-only `financial_audit_logs` and `table_status_histories`.
- **Remaining Weaknesses:**
  - Money columns in legacy tables use `decimal(10, 2)` without `tax_amount`, `cogs_amount`, or order-level `khr_total` snapshot (`order_payments` snapshots `exchange_rate_snapshot` & `amount_khr`).
  - **Zero soft deletes** (`SoftDeletes` missing on `foods`, `menu_categories`, `coupons`, `restaurants`, `users`, `orders`); `Admin/FoodController::destroy()` hard-deletes foods, nullifying `order_items.food_id`.
  - **No `inventory`, `recipes`, `suppliers`, `purchase_orders`, or `expenses` tables yet** (scheduled for Phase 4).

### Security & Production Readiness
1. **Rate Limiting (Fixed in Phase 0):** Named rate limiters `auth-login` (`10/min` email+IP, `30/min` IP), `auth-register` (`5/min`), `coupon-validate` (`20/min`), `order-write` (`30/min`), and `admin-upload` (`30/min`) enforced in `routes/api.php`.
2. **SVG Upload XSS Risk (Fixed in Phase 0):** `Admin/UploadController` & `image-upload.tsx` reject `svg`, validate `jpeg/png/webp/gif` MIME + extensions (`max:4096`), and verify binary dimensions via `getimagesize()`.
3. **Store Staff Isolation (Fixed in Phase 0):** `users.restaurant_id` + `OrderPolicy` + `OrderService`/`OrderQueryService` restrict `RestaurantStaff` strictly to their assigned store (`fail closed` if unassigned).
4. **Delivery Address Validation (Fixed in Phase 0):** `PlaceOrderRequest` validates nested `address.*` string fields with `required_if:fulfilment,delivery`.
5. **Remaining Runtime & Ops Gaps:** Queue driver (`QUEUE_CONNECTION=database`) has no worker configured in `docker-compose.yml`; no automated database backup script; `UploadController` stores locally instead of Cloudinary (`CloudinaryService` is CLI-only).

---

## 5. Remaining Priorities & Next Phases

### 1. Remaining Commercial Blockers Before Full Inventory & Margin Control (Phases 4–5)
1. **Ingredient Inventory, Recipes (BOM) & Expenses (`Phase 4`):** Ingredient stock with unit conversions, dish recipes/COGS, automatic deduction/reversal, suppliers/POs, VAT configuration, and operating expenses / P&L.
2. **Live Payment Credentials, Reverb WebSockets & Physical Printers (`Ops`):** Configure live Bakong/ABA/ACLEDA/Wing API secrets & Telegram bot token in `.env`, install `laravel/reverb` when pushing KDS/table events over WebSockets, configure queue worker + PostgreSQL backups + Cloudinary uploads, and pair physical 80mm/58mm ESC/POS hardware.
3. **Automated Browser E2E Suite & Delivery Dispatch (`Phase 5`):** Add Playwright browser E2E suite, customer QR table ordering UI, counter takeaway order hold, delivery zones/drivers, and loyalty tiers.

### 2. Features That Improve Daily Operations (P1)
4. **Tax (VAT) Configuration & Expense Ledger:** Configurable inclusive/exclusive VAT plus daily expense recording (rent, utilities, salaries, market purchases).
5. **Counter Hold/Park & ESC/POS Direct Bridge:** Park incomplete takeaway orders at counter and optionally send raw ESC/POS bytes without browser print dialog.

### 3. Features That Increase Business Profitability (P1–P2)
9. **Ingredient Inventory & Recipe (BOM) Costing:** Ingredient stock with unit conversions (`kg↔g`, `L↔ml`), dish/size recipes, automatic COGS & food cost %, and automatic stock deduction/reversal on order completion/cancellation.
10. **Supplier & Purchase Order Receiving:** Track suppliers, POs, goods receiving (updating weighted average ingredient cost), and low-stock Telegram/dashboard alerts.
11. **Combo Meals, Happy-Hour Scheduling & Customer Loyalty:** Meal bundles, time-windowed happy-hour pricing, and phone-number points/rewards for repeat customers.

### 4. Advanced Restaurant Management Features (P2–P3)
12. **QR Code Self-Ordering at Tables:** Scan table QR → load live menu → submit dine-in order directly to KDS/POS.
13. **Delivery Zones & Driver Dispatch:** Distance/zone fee rules, in-house rider accounts, and live status handoff.
14. **Multi-Branch & Full Back-Office RBAC Matrix:** Extend Phase 3's Waiter/Cashier/Manager/Kitchen `StaffPermission` system with Inventory Clerk, Accountant, and multi-branch scoping.

### 5. Future AI-Powered Features (P3 — Post-Launch Only)
15. **Daily Demand & Prep Forecasting:** Predict ingredient prep quantities (rice, meat, coffee) by day-of-week and weather to cut spoilage.
16. **Menu Engineering & Margin Assistant:** Flag high-popularity / low-margin dishes and suggest price or portion adjustments based on live recipe cost.
17. **Bilingual Khmer/English Receipt & Menu Auto-Translation Helper:** Assist shop owners in keeping `km`/`en` catalog names synchronized.
