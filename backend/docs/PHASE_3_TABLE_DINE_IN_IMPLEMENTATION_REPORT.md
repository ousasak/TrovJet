# TrovJet — Phase 3 Implementation Report
# Table Management & Dine-In Restaurant Operations

**Date:** 2026-12-01  
**Scope:** Full-stack Phase 3 implementation across `backend/` (Laravel 13 + PostgreSQL 16), `admin-frontend/` (Next.js 16), and `user-frontend/` (Next.js 16).

---

## 1. Executive Summary

Phase 3 unlocks complete commercial dine-in restaurant operations for TrovJet across PostgreSQL, Laravel APIs, KDS/POS/Cashier/Refunds, and the Next.js consoles:

1. **Restaurant Floors & Dining Tables (`/tables`)**: Multi-floor zone management (`restaurant_floors`), dining table master (`dining_tables`) with capacities, shapes (`square`, `round`, `rectangle`, `group`), coordinates/dimensions/rotation, duplicate-number guards, safe deletion vs. deactivation rules, and strict per-restaurant tenant isolation.
2. **Interactive Floor Plan (`/tables/floor-plan`)**: Drag/reposition, resize, shape toggle, capacity & label editing, floor switching, live color + icon + text status indicators (`AVAILABLE`, `RESERVED`, `OCCUPIED`, `BILL_REQUESTED`, `WAITING_FOR_CLEANING`, `INACTIVE`), persistent PostgreSQL layout batch save (`PATCH /api/v1/admin/tables/floor-plan/layout`), and quick table inspection/seating drawer.
3. **Controlled Table Lifecycle & Cleaning Gate**: Validated status transitions, audit logging via `table_status_histories` and `financial_audit_logs`, hard guards preventing double occupancy, blocking orders on inactive/cleaning tables, blocking `AVAILABLE` reset while open sessions or unpaid balances remain, and requiring explicit cleaning sign-off (`POST /api/v1/admin/tables/{table}/clean`) after session closure before next seating.
4. **Dine-In Open Tabs & Multi-Round Ordering (`/tables/sessions` & `/pos`)**: Persistent `dining_sessions` (`OPEN -> BILL_REQUESTED -> PAYMENT_PENDING -> CLOSED/CANCELLED/MERGED`) backed by PostgreSQL partial unique indexes (`dining_sessions_active_primary_table_unique`, `dining_session_tables_active_table_unique`). Multiple POS and waiter rounds attach to the same session with sequential `order_round` numbering, idempotent multi-station KDS ticket sync, preserved original order/payment/kitchen history, and optional reopen-tab flow (`POST .../reopen-tab`).
5. **Waiter Workspace (`/waiter`)**: Assigned & available table views, instant table seating, active session inspector with per-item KDS status badges, one-click round ordering directly into the existing menu/modifier/coupon `OrderService`, bill request, and remaining balance view without permission to forge verified payment records.
6. **Table Transfers & Table Merging**: Row-locked deadlock-safe (`ORDER BY id` locking) session transfers (`table_transfers`) preserving orders, items, payments, KDS tickets, and `origin_table_id` while moving the previous occupied table to `WAITING_FOR_CLEANING`; group table merging (`table_merges`) consolidating orders, guest counts, payments, allocations, and reservation links onto the primary session with `absorbed_session_ids` audit history.
7. **Deterministic Split Bills (`/split-bills`)**: Server-authoritative bill splitting in four modes (`EQUAL`, `BY_ITEMS`, `CUSTOM_AMOUNT`, `BY_GUEST`) with Hamilton largest-remainder cent allocation, whole-unit item guards (rejecting fractional splitting of single-unit items), void/reset rules before payment, and full settlement via `PaymentLedgerService` + `bill_payment_allocations` supporting USD cash, 100-KHR rounded cash (`<= 2` USD cents rounding tolerance), open cashier shifts, digital gateways (`khqr`/`aba`/`acleda`/`wing`), and Phase 2 refunds.
8. **Table Reservations & Calendar (`/reservations`)**: Reservation lifecycle (`PENDING -> CONFIRMED -> CHECKED_IN -> SEATED -> COMPLETED`, plus `CANCELLED` & `NO_SHOW`), capacity validation, time-window overlap checks across single or multi-table reservations, calendar day summary, and atomic seating into a `DiningSession`.
9. **Granular Staff Roles & Permissions (`/users`)**: Added `StaffRole` (`waiter`, `cashier`, `manager`, `kitchen`) and 19 fine-grained `StaffPermission` capabilities enforced by `StaffPermissionService` and `DiningTablePolicy`.
10. **Isolated Thermal Print & Storefront Dine-In Sync**: Dedicated 80mm / 58mm `@media print` CSS (`admin-frontend/app/globals.css`) and `ThermalReceiptModal` (`admin-frontend/components/print/thermal-receipt-modal.tsx`) for preliminary bills, split bills, and final receipts, plus `dine_in` / `tableNumber` display and Khmer/English translations in `user-frontend/`.

Overall readiness across the 78 audited capabilities rose from **51.8%** (post-Phase 2) to **60.3%** (`43 COMPLETE`, `10 PARTIAL`, `0 BROKEN`, `23 MISSING`, `2 UNVERIFIED`).

---

## 2. Database Schema & Migrations

Added migration `backend/database/migrations/2026_12_01_100000_phase3_tables_sessions_reservations_split_bills.php` (12 total migrations, verified on PostgreSQL 16 `127.0.0.1:5433` and SQLite `:memory:`):

- **Users & Restaurants Extensions:**
  - `users.staff_role` (`waiter` | `cashier` | `manager` | `kitchen`), `users.permissions` (JSON custom overrides).
  - `restaurants.dine_in_enabled` (boolean, default `true`).
  - Updated PostgreSQL CHECK constraints `orders_channel_check` (adding `phone`, `qr_table`) and `orders_fulfilment_check` (adding `dine_in`).
- **Tables & Floors:**
  - `restaurant_floors` (unique `[restaurant_id, name]`).
  - `dining_tables` (unique `[restaurant_id, table_number]`, `qr_token` unique, `current_session_id` FK -> `dining_sessions`, PG CHECK constraints on `shape`, `status`, `capacity >= 1`, `width/height/position_x/position_y`).
  - `table_status_histories` (previous/new status, `changed_by_user_id`, reason, timestamp).
- **Sessions, Transfers & Merges:**
  - `dining_sessions` (`session_number` unique, FK `primary_table_id`, `waiter_user_id`, `reservation_id`, `guest_count`, `close_override_reason`, `merged_into_session_id`, PG CHECK constraints on `status` and `guest_count >= 1`, PG partial unique index `dining_sessions_active_primary_table_unique`).
  - `dining_session_tables` (`ACTIVE`, `TRANSFERRED_OUT`, `MERGED`, `RELEASED`, PG partial unique index `dining_session_tables_active_table_unique` enforcing one active session per table).
  - `table_transfers` & `table_merges` (with JSON snapshots for absorbed sessions and secondary tables).
- **Reservations & Split Bills:**
  - `table_reservations` (`reservation_number` unique, window timestamps `starts_at`/`ends_at`, PG CHECK constraints on `status`, `guest_count`, `duration_minutes` `15..720`).
  - `split_bills` (`bill_number` unique, `split_type`, `total_amount`, `paid_amount`, `status`, PG CHECK constraints), `split_bill_items` (per-unit allocated gross/discount/net amounts), and `bill_payment_allocations`.
- **Orders & Payment Ledger Extensions:**
  - `orders`: `dining_session_id`, `origin_dining_session_id`, `dining_table_id`, `origin_table_id`, `order_round`.
  - `order_payments`: `dining_session_id`, `split_bill_id`.

---

## 3. Backend Implementation Summary (`backend/`)

- **Enums (`app/Enums/Table/` & `app/Enums/Auth/`):**
  - `TableStatus`, `TableShape`, `DiningSessionStatus`, `ReservationStatus`, `ReservationSource`, `SplitBillType`, `SplitBillStatus`, `StaffRole`, `StaffPermission` (19 permissions + defaults per role).
- **Services (`app/Services/Table/`, `app/Services/Order/`, `app/Services/Auth/`):**
  - `TableFloorService`, `DiningTableService`, `DiningSessionService`, `SplitBillService`, `TableReservationService`, `StaffPermissionService`.
  - Enhanced `OrderService` (`placeOrder()` supports `fulfilment = dine_in` either starting a new open session or appending subsequent `order_round`s onto an occupied table session, while isolating `pickup_discount_percent` away from dine-in & POS).
  - Enhanced `PaymentLedgerService` (`recordPayment()` & `recordDiningPayment()` supporting multi-order proportional allocation, split bill status rollups, and 100-KHR rounded settlement within `<= 2` USD cents rounding tolerance).
- **Controllers, Policy & Broadcasting (`app/Http/Controllers/Api/V1/Admin/`):**
  - `FloorController`, `DiningTableController`, `DiningSessionController`, `SplitBillController`, `TableReservationController`, `WaiterController`.
  - `DiningTablePolicy` + `TableStateUpdated`, `DiningSessionUpdated`, `ReservationUpdated` events (and `sync.mode = "polling"` truthfulness when Reverb/Pusher is absent).
- **Seeders:** Updated `SingleShopSeeder` idempotently with waiter account (`waiter@gmail.com`), `Ground Floor` (`A01`–`A05`), and `VIP Room` (`B01`–`B02`).

---

## 4. Frontend Implementation Summary (`admin-frontend/` & `user-frontend/`)

- **New Admin Routes (`admin-frontend/app/`):**
  - `/tables` — Floor & table management, filtering, live status transitions, clean action, quick seat, and status history.
  - `/tables/floor-plan` — Interactive drag/resize canvas with floor tabs, shape/rotation/dimension inspector, persistent PostgreSQL layout save/restore, and live table drawer.
  - `/tables/sessions` — Active & historical open tabs ledger, multi-round order timeline, KDS item state pills, request bill, reopen tab, transfer/merge actions, session-level USD/KHR payment, and thermal receipt print.
  - `/waiter` — Waiter workspace showing assigned/all tables, open tab creation, multi-round menu cart + modifier/note/coupon builder, KDS readiness tracking, and bill request.
  - `/reservations` — Reservation calendar strip, table capacity/overlap-checked booking modal, confirm/check-in/seat/cancel/no-show controls.
  - `/split-bills` — Equal, By-Items (whole units), Custom-Amount, and By-Guest split generator, individual bill payment (Cash USD/KHR or digital gateway), reset unpaid splits, and split-bill thermal receipts.
- **Updated Admin Routes & Components:**
  - `pos/page.tsx` (`dine_in` selector + table picker), `users/page.tsx` (`staff_role` selector), `settings/page.tsx` (`dine_in_enabled`), `orders/page.tsx` (table & session badges), `components/print/thermal-receipt-modal.tsx`, `app/globals.css` (`@media print` 80mm/58mm isolation), and pure `km`/`en` i18n dictionaries.
- **Customer Storefront (`user-frontend/`):**
  - Extended `Fulfilment` type with `"dine_in"`, updated `orders-list.tsx`, `order-detail.tsx`, `lib/orders.ts` (`flowFor` excludes `OUT_FOR_DELIVERY` for `dine_in` and shows table number), and synchronized `km.json` / `en.json` keys.

---

## 5. Verification Summary & Known Environment Limitations

All automated tests, static checks, and production builds passed cleanly after the final code edit:

- **Laravel Pint:** `0` style issues (`./vendor/bin/pint --test`).
- **PHPUnit (SQLite `:memory:`):** `50 tests, 953 assertions`, `0` skipped, `0` failed (`4.158s`, incl. 7 end-to-end tests in `Phase3TableOperationsTest`).
- **PHPUnit (PostgreSQL 16 `127.0.0.1:5433`):** `50 tests, 954 assertions`, `0` skipped, `0` failed (`15.121s`), plus `migrate:fresh --seed` across all `12` migrations, idempotent second `db:seed`, `19` PG CHECK constraints, and PG partial unique indexes (`dining_sessions_active_primary_table_unique`, `dining_session_tables_active_table_unique`).
- **`admin-frontend`:** `npx tsc --noEmit`, `npm run lint`, and `npm run build` passed with `0` errors across `27/27` routes.
- **`user-frontend`:** `npx tsc --noEmit`, `npm run lint`, and `npm run build` passed with `0` errors across `26/26` routes.

**Honest Unverified / Deferred Items:**
- Live Laravel Reverb WebSocket push (`laravel/reverb` not installed; boards poll cleanly every `5s` with `sync.mode = "polling"`).
- Physical 80mm/58mm ESC/POS hardware printer driver & browser click-through Playwright E2E suite (CSS print layout is implemented & compiled; hardware/browser automation remains `UNVERIFIED`).
- Live merchant Bakong/ABA/ACLEDA/Wing settlement (credentials unset in environment; gateway webhooks & polling tested via mocks/HMAC tests).
- Customer QR table self-ordering UI (`/table/[token]`): tables generate unique `qr_token`s and `OrderChannel::QrTable` exists in backend schema, while public QR self-ordering flow remains outside Phase 3 scope.
