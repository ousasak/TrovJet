# TrovJet — Real-World Business Workflow Audit

**Audit Date:** 2026-11-30 *(Updated Post-Phases 0 & 1)*  
**Methodology:** Code-path trace from UI components (`admin-frontend/`, `user-frontend/`) through HTTP requests/middleware/controllers/services (`backend/`) down to PostgreSQL 16 database migrations (`backend/database/migrations/`).

---

## Workflow 1: Dine-In Service
**Expected Flow:** Customer arrives → Select table → Create order → Customize food → Send to kitchen → Prepare food → Serve customer → Pay → Print receipt → Close order.

| Step | Expected Behavior | Current Reality in Codebase | Status |
|---|---|---|---|
| 1. Select table | Choose available table (capacity, zone), mark `Occupied` | No `tables` table, model, API, or UI exists | **MISSING** |
| 2. Create order & customize | Add items, sizes, spice/ice/sugar, item notes | Works in `admin-frontend/app/pos/page.tsx`, but `fulfilment` is hardcoded to `"pickup"` (`line 83`) | **PARTIAL / BROKEN** |
| 3. Send to kitchen | Hold/keep tab open while kitchen receives KOT/KDS ticket | POS defaults `completeNow = true` (marks `DELIVERED` immediately!). Unchecking `completeNow` sets `PENDING` without KDS or table assignment | **BROKEN** |
| 4. Prepare & serve | Kitchen marks `PREPARING` → `READY`; waiter notified | No KDS view, no waiter notification, no item-level readiness | **MISSING** |
| 5. Pay & split/print | Pay at end of meal (cash/KHQR/split), print 80mm receipt | POS requires payment at creation (`mark_paid: true` hardcoded); no open-tab "pay later at table" or split bill | **BROKEN** |
| 6. Close order & free table | Close order, free table (`Cleaning`/`Available`), deduct stock | No table release, no ingredient deduction | **MISSING** |

**Verdict:** **Dine-in cannot operate.**

---

## Workflow 2: Takeaway (Counter Walk-In & Online Self-Pickup)
**Expected Flow:** Customer orders → Cashier creates order (or online pickup arrives) → Kitchen receives ticket → Prepare food → Mark ready → Customer collects → Payment completed.

| Step | Path | Current Reality in Codebase | Status |
|---|---|---|---|
| 1a. Counter POS order | `admin-frontend/app/pos/page.tsx` → `POST /api/v1/pos/orders` | Works end-to-end (Phase 0): server coupon preview, `changeDue` sync, isolated from online `pickup_discount_percent`, digital payments stay `UNPAID`/`PENDING` | **COMPLETE (Admin)** |
| 1b. Online pickup order | `user-frontend/components/checkout/checkout-view.tsx` → `POST /api/v1/customer/orders` | **COMPLETE (Phase 1):** Calls `/customer/orders/preview` & `/customer/orders` with `idempotency_key`, real coupons, and server totals | **COMPLETE** |
| 2. Kitchen receives ticket | Kitchen monitors incoming orders | Only `/orders` admin table polling every 15s; no KDS, no audio/Telegram alert, no KOT print | **MISSING** |
| 3. Prepare & mark ready | `PATCH /api/v1/pos/orders/{order}/status` (`CONFIRMED` → `PREPARING` → `READY`) | Backend + `/orders` dropdown work and record `OrderStatusHistory` | **COMPLETE (Admin)** |
| 4. Customer collects & pays | Collects order; payment verified (`PAID`) → `DELIVERED` | Phase 0 removed forced `PAID` on `DELIVERED` & added Admin `Verify Payment` modal; Phase 1 added 10s live polling status UI on `/orders/[id]` | **COMPLETE** |

**Verdict:** **Counter takeaway and Online self-pickup now work end-to-end against Laravel & PostgreSQL** (lacking only dedicated KDS screen / KOT print in Phase 2–3).

---

## Workflow 3: Delivery (Online Storefront & In-House Delivery)
**Expected Flow:** Customer places order → Confirm order → Kitchen prepares → Assign driver → Deliver → Confirm payment → Complete order.

| Step | Current Reality in Codebase | Status |
|---|---|---|
| 1. Customer browses & places delivery order | **COMPLETE (Phase 1):** Customer registers/logs in (`/auth/*`), manages saved addresses (`/customer/addresses`), previews quote & coupon (`/customer/orders/preview`), and creates delivery order via `POST /api/v1/customer/orders` (`address_id` ownership verified; non-cash payments start `UNPAID`/`PENDING`) | **COMPLETE** |
| 2. Store confirms order | Backend `Customer/OrderController@store` + `OrderService::placeOrder()` works end-to-end and orders appear immediately in Admin `/orders` | **COMPLETE** |
| 3. Kitchen prepares | Same gap as Workflow 2: no KDS, no Telegram/audio alert | **MISSING** |
| 4. Assign driver | No `drivers`/`riders` table, no rider role, no assignment endpoint or UI | **MISSING** |
| 5. Deliver & confirm payment | Staff transition `OUT_FOR_DELIVERY` → `DELIVERED` without forcing `PAID`; Admin `/orders` has `Verify Payment` modal (`paid_amount` + `payment_reference`), automated Bakong/ABA webhook awaits Phase 2 | **PARTIAL** |
| 6. Customer live tracking | **COMPLETE (Phase 1):** `/orders` & `/orders/[id]` read live Laravel DB records with status filtering, timeline, 10s active polling (stopping when terminal), and `PATCH /cancel` for `PENDING` | **COMPLETE** |

**Verdict:** **Online Delivery placement & customer tracking are live end-to-end**; driver dispatch and automated digital payment webhooks remain deferred to Phases 2 & 5.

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
| 1. Open/close cashier shift & float | No `shifts` or `cash_drawer_movements` tables; `orders` does not record `cashier_id` | **MISSING** |
| 2. Record sales | Recorded in `orders` with `bookedRevenue` vs `collectedRevenue` separation, POS coupon sync, and digital pending holds | **PARTIAL (Phase 0)** |
| 3. Record daily expenses | No `expenses` table or UI | **MISSING** |
| 4. Reconcile cash & digital payments | No expected vs. counted cash variance check; no KHQR settlement matching | **MISSING** |
| 5. Generate daily report | `ReportController` uses `Asia/Phnom_Penh` (`00:00–24:00 ICT`) bounds, separates `bookedRevenue`/`collectedRevenue`/`outstandingBalance`/`refundedAmount`, still lacks COGS/expenses/profit | **PARTIAL (Phase 0)** |

**Verdict:** **Daily Cambodia sales timezone & payment integrity are fixed; shift cash reconciliation & expenses/P&L await Phases 2 & 4.**

---

## Workflow 7: Refund and Cancellation
**Expected Flow:** Create order → Process payment → Cancel or refund → Restore eligible inventory → Record financial refund transaction → Preserve audit history.

| Step | Current Reality in Codebase | Status |
|---|---|---|
| 1. Customer cancellation | **COMPLETE (Phase 1):** `user-frontend/components/orders/order-detail.tsx` calls `PATCH /api/v1/customer/orders/{order}/cancel` for `PENDING` orders, persists in PostgreSQL, and updates timeline | **COMPLETE** |
| 2. Staff/Admin cancellation | `/orders` status dropdown can set `CANCELLED` if not yet `DELIVERED`, with **no cancellation reason input** in Admin UI | **PARTIAL** |
| 3. Coupon restoration | **COMPLETE (Phase 0):** Cancelling an order decrements `coupons.used_count` cleanly in `OrderService` | **COMPLETE** |
| 4. Refund processing | Phase 0 hardened `OrderService::updatePaymentStatus()` state guards & `orders.refunded_amount` bounds, while Admin `/orders` refund-action UI remains deferred to Phase 2 | **PARTIAL** |
| 5. Inventory restoration | No inventory module exists to restore or log wastage | **MISSING** |
| 6. Audit history | `OrderStatusHistory` records status & payment status strings, without structured refund ledger entries or user-facing cancellation reasons from Admin UI | **PARTIAL** |

**Verdict:** **Refunds and post-payment cancellations are incomplete and unsafe for accounting.**
