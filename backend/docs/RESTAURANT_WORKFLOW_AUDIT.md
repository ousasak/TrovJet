# TrovJet — Real-World Business Workflow Audit

**Audit Date:** 2026-12-01 *(Updated Post-Phases 0, 1, 2 & 3)*  
**Methodology:** Code-path trace from UI components (`admin-frontend/`, `user-frontend/`) through HTTP requests/middleware/controllers/services (`backend/`) down to PostgreSQL 16 database migrations (`backend/database/migrations/`).

---

## Workflow 1: Dine-In Service
**Expected Flow:** Customer arrives → Select table → Create order (multi-round) → Customize food → Send to kitchen → Prepare food → Serve customer → Transfer/Merge/Split bill → Pay (USD/KHR Cash/Digital) → Print 80mm receipt → Close session → Clean table → Make available.

| Step | Expected Behavior | Current Reality in Codebase | Status |
|---|---|---|---|
| 1. Select table | Choose available table (floor, capacity, status) or check in reservation, mark `OCCUPIED` | **COMPLETE (Phase 3):** `/tables`, interactive `/tables/floor-plan`, `/waiter`, `/reservations`, and `/pos` (`dine_in`) start atomic `DiningSession`s backed by PG partial unique indexes | **COMPLETE** |
| 2. Create order & customize | Add items across multiple rounds, sizes, spice/ice/sugar, inline notes, coupons | **COMPLETE (Phase 3):** Both `/waiter` (`POST /admin/table-sessions/{session}/orders`) and `/pos` (`fulfilment=dine_in`) share `OrderService` with server pricing, modifiers, inline cart notes, and `order_round` tracking | **COMPLETE** |
| 3. Send to kitchen | Hold/keep open tab while kitchen receives multi-station KDS tickets | **COMPLETE (Phases 2 & 3):** Open tab stays `OPEN` across rounds while `KdsService::syncTicketForOrder` routes every round to Food/Beverage/Dessert stations cleanly without duplicate tickets | **COMPLETE** |
| 4. Prepare, serve, transfer/merge | Kitchen marks `PREPARING` -> `READY` -> `SERVED`; optional table transfer or group merge | **COMPLETE (Phases 2 & 3):** `/kds`, `/waiter` item readiness status badges, atomic `table_transfers` (`POST .../transfer`), and `table_merges` (`POST .../merge`) preserving orders, payments & KDS history | **COMPLETE** |
| 5. Pay, split bill & print | Request bill, optional `EQUAL`/`BY_ITEMS`/`CUSTOM_AMOUNT`/`BY_GUEST` split, settle Cash (USD/KHR) or Digital, print 80mm/58mm receipt | **COMPLETE (Phase 3 — hardware ESC/POS driver deferred):** `/tables/sessions` & `/split-bills` compute Hamilton-rounded splits, settle via `PaymentLedgerService` + active `CashShift`, and isolate 80mm/58mm print via `ThermalReceiptModal` (`UNVERIFIED` on physical thermal hardware; live digital gateway keys `UNVERIFIED`) | **COMPLETE (App/DB)** |
| 6. Close session & clean table | Block unpaid close; release tables to `WAITING_FOR_CLEANING` -> explicit cleaning sign-off -> `AVAILABLE` | **COMPLETE (Phase 3 — stock deduction awaits Phase 4):** `DiningSessionService::closeSession` enforces `$0.00` balance & no pending payments, moves tables to `WAITING_FOR_CLEANING`, and `POST /tables/{table}/clean` restores `AVAILABLE` with `table_status_histories` (BOM ingredient deduction scheduled in Phase 4) | **COMPLETE (Tables)** |

**Verdict:** **Dine-in restaurant service operates end-to-end against Laravel 13, KDS, Payment Ledger, Cashier Shifts & PostgreSQL 16** *(BOM ingredient deduction waits for Phase 4, live Reverb WebSocket push & physical ESC/POS hardware bridge remain optional deployment integrations)*.

---

## Workflow 2: Takeaway (Counter Walk-In & Online Self-Pickup)
**Expected Flow:** Customer orders → Cashier creates order (or online pickup arrives) → Kitchen receives ticket → Prepare food → Mark ready → Customer collects → Payment completed.

| Step | Path | Current Reality in Codebase | Status |
|---|---|---|---|
| 1a. Counter POS order | `admin-frontend/app/pos/page.tsx` → `POST /api/v1/pos/orders` | **COMPLETE (Phase 0 + 2):** Server coupon preview, `changeDue` sync, open cashier shift attachment (`cash_shift_id`), USD/KHR cash movement capture, digital payments held pending verification | **COMPLETE (Admin)** |
| 1b. Online pickup order | `user-frontend/components/checkout/checkout-view.tsx` → `POST /api/v1/customer/orders` | **COMPLETE (Phase 1 + 2):** Calls `/customer/orders/preview` & `/customer/orders`, plus `/customer/orders/{order}/payments/initiate` & `/check-status` | **COMPLETE** |
| 2. Kitchen receives ticket | `/kds` (`KdsService::syncTicketForOrder` + `KdsController::board`) | **COMPLETE (Phase 2):** Idempotent `kitchen_tickets` + multi-station item routing (`kitchen`/`beverage`/`dessert`), 5s controlled polling, audio chime, delay alerts, KOT browser print | **COMPLETE** |
| 3. Prepare & mark ready | `PATCH /api/v1/admin/kds/tickets/{ticket}/status` & `/items/{item}/status` | **COMPLETE (Phase 2):** Item/ticket `NEW -> ACCEPTED -> PREPARING -> READY -> SERVED` with server timestamps, manager override reasons, and forward-only order sync without mutating `payment_status` | **COMPLETE** |
| 4. Customer collects & pays | Collects order; payment verified (`PAID`) → `DELIVERED` | **COMPLETE (Phase 0 + 2):** Payment ledger verification (`/payments` or gateway callback) and independent handover `DELIVERED` transition | **COMPLETE** |

**Verdict:** **Counter takeaway, Kitchen Display (KDS), and Online self-pickup operate end-to-end against Laravel 13 & PostgreSQL 16.** *(80mm/58mm CSS thermal receipt modal is live in `ThermalReceiptModal`; physical ESC/POS driver waits for deployment integration.)*

---

## Workflow 3: Delivery (Online Storefront & In-House Delivery)
**Expected Flow:** Customer places order → Confirm order → Kitchen prepares → Assign driver → Deliver → Confirm payment → Complete order.

| Step | Current Reality in Codebase | Status |
|---|---|---|
| 1. Customer browses & places delivery order | **COMPLETE (Phase 1):** Customer registers/logs in (`/auth/*`), manages saved addresses (`/customer/addresses`), previews quote & coupon (`/customer/orders/preview`), and creates delivery order via `POST /api/v1/customer/orders` (`address_id` ownership verified; non-cash payments start `UNPAID`/`PENDING`) | **COMPLETE** |
| 2. Store confirms order | Backend `Customer/OrderController@store` + `OrderService::placeOrder()` works end-to-end and orders appear immediately in Admin `/orders` | **COMPLETE** |
| 3. Kitchen prepares | **COMPLETE (Phase 2):** Multi-station `/kds` tickets, SLA timers, delay notifications, audio chime, Telegram service adapter | **COMPLETE** |
| 4. Assign driver | No `drivers`/`riders` table, no rider role, no assignment endpoint or UI | **MISSING** |
| 5. Deliver & confirm payment | **COMPLETE (Phase 2 — manual/webhook architecture):** Split USD/KHR `order_payments` ledger, manager verification (`/payments`), HMAC gateway webhooks & polling; live merchant gateway credentials `UNVERIFIED` | **PARTIAL** |
| 6. Customer live tracking | **COMPLETE (Phase 1 + 2):** `/orders/[id]` tracks status every 10s, displays `PROCESSING`/`PARTIALLY_PAID`/`PARTIALLY_REFUNDED`, digital payment initiate/status check, and `PATCH /cancel` | **COMPLETE** |

**Verdict:** **Online Delivery placement, KDS prep, payment verification, and customer tracking are live end-to-end**; driver dispatch awaits Phase 5 and live merchant payment keys await production credentials.

---

## Workflow 4: Ingredient Purchasing
**Expected Flow:** Create purchase order → Approve PO → Receive ingredients → Update inventory → Update ingredient cost → Update recipe cost.

- **Current Reality:** Zero database tables, zero API endpoints, zero UI screens exist for suppliers, purchase orders, goods receiving, unit conversions, ingredient costs, or recipes.
- **Verdict:** **100% MISSING.**

---

## Workflow 5: Inventory Consumption
**Expected Flow:** Create food order → Complete order → Deduct ingredients according to recipe → Update stock → Record inventory movement (and alert on low stock).

- **Current Reality:** `OrderService::placeOrder()` and `OrderService::updateStatus()` only write to `orders`, `order_items`, `order_status_histories`, and `coupons.used_count`. No ingredient stock is checked, reserved, or deducted; `foods.available` is never updated automatically when ingredients run out.
- **Verdict:** **100% MISSING.**

---

## Workflow 6: Daily Business Closing
**Expected Flow:** Open shift → Record sales → Record expenses → Calculate expected cash → Reconcile cash & KHQR/bank payments → Close shift → Generate daily report.

| Step | Current Reality in Codebase | Status |
|---|---|---|
| 1. Open/close cashier shift & float | **COMPLETE (Phase 2):** `cash_registers`, `cash_shifts` (USD/KHR float, one active open shift per cashier/register via PG partial unique indexes), `cash_movements` (cash in/out/sale/refund), `/cashier/shifts` | **COMPLETE** |
| 2. Record sales | **COMPLETE (Phase 0 + 2):** Recorded in `orders` + `order_payments` with integer-cent accuracy, `bookedRevenue` vs `collectedRevenue` separation, POS coupon sync, and digital verification holds | **COMPLETE** |
| 3. Record daily expenses | No operating `expenses` table or UI (petty-cash cash-in/cash-out movements exist in shifts) | **MISSING** |
| 4. Reconcile cash & digital payments | **COMPLETE (Phase 2):** Expected vs. counted USD & KHR cash variance, digital collection totals, manager review/reopen in `/cashier/shifts`, plus `/payments` verification ledger | **COMPLETE** |
| 5. Generate daily report | **PARTIAL (Phase 0 + 2):** `ReportController` uses `Asia/Phnom_Penh` (`00:00–24:00 ICT`) bounds, separates `bookedRevenue`/`collectedRevenue`/`outstandingBalance`/`refundedAmount` + `paymentsLedger` & `byCashier` reconciliation; COGS/expenses/profit await Phase 4 | **PARTIAL** |

**Verdict:** **Cashier shift closing, USD/KHR variance reconciliation, and daily Cambodia ledger reporting are operational; full operating expenses & COGS P&L await Phase 4.**

---

## Workflow 7: Refund and Cancellation
**Expected Flow:** Create order → Process payment → Cancel or refund → Restore eligible inventory → Record financial refund transaction → Preserve audit history.

| Step | Current Reality in Codebase | Status |
|---|---|---|
| 1. Customer cancellation | **COMPLETE (Phase 1):** `user-frontend/components/orders/order-detail.tsx` calls `PATCH /api/v1/customer/orders/{order}/cancel` for `PENDING` orders, persists in PostgreSQL, and updates timeline | **COMPLETE** |
| 2. Staff/Admin cancellation | **COMPLETE (Phase 2):** `/orders` has Cancel Order modal requiring cancellation reason + individual Cancel Item modal synced directly to `KitchenTicketItem` | **COMPLETE** |
| 3. Coupon restoration | **COMPLETE (Phase 0 + 2):** Cancelling an order or executing a full refund restores `coupons.used_count` once (`coupon_restored` flag); partial refunds do not prematurely restore | **COMPLETE** |
| 4. Refund processing | **COMPLETE (Phase 2):** `refund_requests` + `refund_transactions` + `/refunds` enforce separation of duties (requester cannot self-approve), cash-out shift entries, and digital manual bank completion (`complete-manual`) | **COMPLETE** |
| 5. Inventory restoration | No inventory module exists to restore or log wastage | **MISSING** |
| 6. Audit history | **COMPLETE (Phase 2):** Immutable `financial_audit_logs` records payments, verifications, rejections, shifts, KDS overrides, cancellations, and refunds (visible in `/activity?source=audit`) | **COMPLETE** |

**Verdict:** **Cancellations, refunds, separation of duties, and financial audit trails are safe and production-grade** *(inventory reversal will hook in cleanly in Phase 4)*.
