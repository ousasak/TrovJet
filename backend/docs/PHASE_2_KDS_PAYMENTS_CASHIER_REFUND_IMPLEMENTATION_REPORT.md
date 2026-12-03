# TrovJet — Phase 2 Implementation Report
# Kitchen Display System (KDS), Payment Ledger, Cashier Shifts & Refunds

**Date:** 2026-12-01  
**Scope:** Full-stack Phase 2 implementation across `backend/` (Laravel 13 + PostgreSQL 16), `admin-frontend/` (Next.js 16), and `user-frontend/` (Next.js 16).

---

## 1. Executive Summary

Phase 2 transforms TrovJet from a counter/online order prototype into an operationally verifiable restaurant & food shop platform with:
1. **Multi-Station Kitchen Display System (KDS)** (`/kds`) with station routing, strict item/ticket lifecycles, manager overrides, SLA delay detection, notifications, KOT printing, and privacy-filtered responses.
2. **Append-Only Payment Ledger & Gateway Adapters** (`/payments` & `/payments/providers/{provider}/callback`) supporting integer-cent math, split/partial payments, USD & KHR cash tender/change (100 KHR rounding), manager-only manual verification, and HMAC-verified webhooks + polling for Bakong KHQR, ABA PayWay, ACLEDA, and Wing.
3. **Cashier Shift Management & Cash Reconciliation** (`/cashier/shifts`) enforcing one active open shift per cashier and per register via PostgreSQL partial unique indexes, dual-currency USD/KHR expected cash & variance calculation, closed-shift locks, and manager review/reopen.
4. **Refunds, Voids & Financial Audit Trail** (`/refunds`, `/orders`, `/activity`) enforcing requester-cannot-self-approve separation of duties, full/partial refunds, cash-out shift movements, manual bank refund completion, coupon restoration on full refunds only, item-level cancellation synced to KDS, and immutable `financial_audit_logs`.

Overall readiness across the 78 audited capabilities rose from **42.6%** (post-Phase 1) to **51.8%** (`34 COMPLETE`, `16 PARTIAL`, `0 BROKEN`, `26 MISSING`, `2 UNVERIFIED`).

---

## 2. Database Schema & Migrations

Added migration `backend/database/migrations/2026_11_30_200000_phase2_kds_payments_cashier_refunds.php` (11 total migrations, verified on PostgreSQL 16 `127.0.0.1:5433` and SQLite `:memory:`):

- **Orders & Items Extensions:**
  - Updated `orders_payment_status_check` on PostgreSQL to include `UNPAID`, `PROCESSING`, `PARTIALLY_PAID`, `PAID`, `PARTIALLY_REFUNDED`, `REFUNDED`, `FAILED`.
  - Added `orders.cashier_id`, `orders.cash_shift_id`, `orders.cancellation_reason`, `orders.coupon_restored`.
  - Added `order_items.is_cancelled`, `order_items.cancelled_at`, `order_items.cancellation_reason`.
- **KDS Schema:**
  - `kitchen_stations` (`restaurant_id`, `code`, `name`, `name_km`, `color`, `sort_order`, `is_default`, `is_active`) + optional `menu_categories.kitchen_station_id` and `foods.kitchen_station_id`.
  - `kitchen_tickets` (unique `order_id`), `kitchen_ticket_items` (unique `order_item_id`), `kitchen_status_histories`, `kitchen_notifications` (`dedupe_key`, `acknowledged_at`).
- **Cashier Shift Schema:**
  - `cash_registers`, `cash_shifts` (PostgreSQL partial unique indexes `cash_shifts_open_cashier_unique` and `cash_shifts_open_register_unique`), and `cash_movements` (`OPENING_FLOAT`, `CASH_SALE`, `CASH_IN`, `CASH_OUT`, `CASH_REFUND`).
- **Payment & Refund Ledger Schema:**
  - `order_payments` (`payment_number`, `idempotency_key`, integer-cent derived `amount`, `tendered_amount`, `change_amount`, `currency`, `exchange_rate_snapshot`, `amount_khr`, unique partial `order_payments_provider_tx_unique`), `payment_verification_events`.
  - `refund_requests`, `refund_transactions` (`PENDING`/`PROCESSING`/`SUCCESS`/`FAILED`), and `financial_audit_logs` (PostgreSQL CHECK constraints on status/amount fields verified).

Also updated `Order::items()` with `->orderBy('id')` (and secondary `->orderBy('id')` on `payments`, `refundRequests`, `refundTransactions`) so PostgreSQL MVCC row updates preserve deterministic line ordering.

---

## 3. Backend Implementation Summary (`backend/`)

### A. Kitchen Display System (`App\Services\Kds\KdsService`, `Admin\KdsController`)
- `syncTicketForOrder()` idempotently creates or updates `kitchen_tickets` & `kitchen_ticket_items` for every storefront and POS order, routing each dish by `food.kitchen_station_id` → `category.kitchen_station_id` → default station (`kitchen`, `beverage`, `dessert`).
- Enforces forward item/ticket state machine (`NEW -> ACCEPTED -> PREPARING -> READY -> SERVED` + `CANCELLED`) while allowing `admin`/`restaurant_owner` overrides with mandatory reason, syncing `Order.status` forward without mutating `payment_status`.
- Detects delayed tickets (`expected_prep_minutes` elapsed before `READY`) and raises deduplicated `kitchen_notifications` (`DELAYED_ORDER`, `ORDER_READY`, `ORDER_PLACED`), plus safe-no-op `TelegramNotificationService` alerts and `KitchenTicketUpdated` event dispatch.
- Privacy: `KitchenTicketResource` omits customer email, phone, and street address.
- Sync honesty: `KdsController::board` explicitly returns `sync.mode = "polling"` (`pollIntervalMs: 5000`, `broadcastDriver`) when Reverb/Pusher is not installed.

### B. Payment Ledger & Provider Gateways (`PaymentLedgerService`, `App\Integrations\Payments\`)
- Gateway adapters: `BakongKhqrGateway`, `AbaPayWayGateway`, `AcledaGateway`, `WingGateway` managed via `PaymentGatewayManager`.
- Customer self-initiation (`POST /api/v1/customer/orders/{order}/payments/initiate`) idempotently creates or refreshes the active pending digital payment intent (including reusing an existing `Pending`/`Processing` ledger row for an unpaid digital order).
- `PaymentWebhookController::callback` enforces HMAC signature validation (`BakongKhqrGateway` & `AbaPayWayGateway` / `AcledaGateway` / `WingGateway`), currency/amount validation, transaction-ID replay protection, and row-locked settlement.
- External status checks (`checkProviderStatus`) call external gateways **outside** database transactions before acquiring row locks to settle.
- `restaurant_staff` is blocked (`403`) from `POST /admin/payments/{payment}/verify` & `/reject`; only `admin` and `restaurant_owner` may manually verify or reject digital payments.

### C. Cashier Shifts (`CashierShiftService`, `Admin\CashierShiftController`)
- `open`, `current`, `index`, `show`, `close`, `review`, `reopen`, `recordMovement`, `movements`.
- Tracks USD and KHR cash flows separately (`expectedCashUsd`, `expectedCashKhr`, `varianceUsd`, `varianceKhr`) and locks closed shifts against new sales or un-reopened mutations.
- Manager review and auditable reopen (`managerOnly`) log diffs in `financial_audit_logs`.

### D. Refunds, Item Cancellations & Audit Logs (`RefundService`, `OrderService`, `ActivityLogController`, `ReportController`)
- `RefundService`: cashiers/staff may request refunds, but requesters cannot self-approve (`approved_by_user_id` must be a different `admin`/`restaurant_owner`).
- Cash refunds record `CASH_REFUND` shift movements (out-flow); digital refunds stay `PROCESSING`/`PENDING` when provider APIs lack automated reversal until manager confirms `complete-manual` with `provider_refund_id`.
- Failed `RefundTransaction` rows (`FAILED`) do NOT increment `Order::refundedAmountValue()` or reduce `Order::collectedAmount()`.
- Coupon usage (`coupons.used_count`) is restored once (`coupon_restored = true`) only on full order cancellation or full refund — never on partial refunds.
- `ActivityLogController` supports `?source=orders` (`OrderStatusHistory`) and `?source=audit` (`FinancialAuditLog` with secret redaction).
- `ReportController` / `RevenueMetricsService` includes `paymentsLedger` (`settledTotalUsd`, `pendingTotalUsd`, `confirmedRefundsUsd`, and `byCashier` breakdown).

---

## 4. Frontend Implementation Summary (`admin-frontend/` & `user-frontend/`)

### A. Admin & POS Console (`admin-frontend/`)
- New pages & nav links: `/kds`, `/payments`, `/cashier/shifts`, `/refunds`.
- Updated `/pos` with active cashier shift banner & `cash_shift_id` linkage.
- Updated `/orders` with KDS status indicator, cancel-order-with-reason modal, cancel-item-with-reason modal, split/partial payment recording modal, request-refund modal, and manager verification via `/admin/payments/{id}/verify`.
- Updated `/categories` & `/foods` with `kitchen_station_id` selector & column.
- Updated `/activity` with dual-source switcher (`orders` vs `audit`) and `/reports` with Payment Ledger Reconciliation + By Cashier table.
- All labels localized in pure Khmer (`km`, default) and English (`en`).

### B. Customer Storefront (`user-frontend/`)
- Extended `PaymentStatus` types and `km.json` / `en.json` dictionaries with pure single-language translations for `PROCESSING`, `PARTIALLY_PAID`, `PARTIALLY_REFUNDED`, and digital payment initiation/check UI.
- Updated `components/orders/order-detail.tsx` to surface `outstandingBalance`, `refundedAmount`, and real digital payment initiation + provider status check actions (honestly reporting unconfigured gateways without faking `PAID`).

---

## 5. Verification Summary & Known Environment Limitations

All automated suites compiled and passed cleanly after the final edit:
- **Laravel Pint:** `0` style issues (`./vendor/bin/pint --test`).
- **PHPUnit (SQLite `:memory:`):** `43 tests, 661 assertions`, `0` failures.
- **PHPUnit (PostgreSQL 16 `127.0.0.1:5433`):** `43 tests, 661 assertions`, `0` failures + verified `migrate:fresh --seed`, idempotent double-seeding, 17 CHECK constraints, and 33 PG indexes.
- **`admin-frontend`:** `npm run lint` (0 errors), `npx tsc --noEmit` (0 errors), `npm run build` (`21/21` routes).
- **`user-frontend`:** `npm run lint` (0 errors), `npx tsc --noEmit` (0 errors), `npm run build` (`26/26` routes).

**Unverified in Production Without External Services:**
- Live settlement against production Bakong/ABA/ACLEDA/Wing APIs (credentials unset; HTTP status polling tested via `Http::fake()`, webhook HMAC checks tested programmatically).
- Live Laravel Reverb WebSocket server push (`laravel/reverb` not installed; KDS polls cleanly every 5s).
- Headless Playwright browser click-through suite & physical thermal ESC/POS hardware printers.
