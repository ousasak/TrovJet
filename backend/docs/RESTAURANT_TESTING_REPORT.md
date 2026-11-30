# TrovJet — Testing & Verification Report

**Audit Date:** 2026-11-30 *(Updated Post-Phase 1 Implementation)*  
**Scope:** Executed automated test suites (SQLite `:memory:` AND live PostgreSQL 16), Laravel Pint, ESLint, TypeScript compiler, Next.js 16 production build, and live SSR + HTTP E2E integration checks across `backend/`, `admin-frontend/`, and `user-frontend/`.

---

## 1. Executed Checks & Exact Results

| Layer | Command / Check Executed | Environment | Result | Details |
|---|---|---|---|---|
| **Backend Tests (PG 16)** | `DB_CONNECTION=pgsql ... php artisan test --testdox` | PHP `8.3.33`, PHPUnit `12.5.45`, **PostgreSQL 16** (`127.0.0.1:5433`, ephemeral `trovjet_test_pg`) | **PASSED** | **34 tests, 466 assertions**, `0` skipped, `0` failed (`4756 ms`) |
| **Backend Style** | `cd backend && ./vendor/bin/pint --test` | Laravel Pint `1.27` | **PASSED** | `0` style issues |
| **Dev DB Migrations** | `cd backend && php artisan migrate:status` | PostgreSQL 16 (`127.0.0.1:5433`, `food24kh_development`) | **PASSED** | All **10** migrations `Ran` |
| **Storefront Lint** | `cd user-frontend && npm run lint` | ESLint 9 (`eslint-config-next` 16.3.7) | **PASSED** | `0` errors, `0` warnings |
| **Storefront Typecheck** | `cd user-frontend && npx tsc --noEmit` | TypeScript 5 | **PASSED** | `0` errors |
| **Storefront Build** | `cd user-frontend && npm run build` | Next.js `16.3.7` (Turbopack) | **PASSED** | **26** static/dynamic routes compiled cleanly |
| **Admin Lint & Typecheck** | `cd admin-frontend && npm run lint && npx tsc --noEmit` | ESLint 9 + TypeScript 5 | **PASSED** | `0` errors, `0` warnings |
| **Live SSR + HTTP E2E** | Ephemeral PG 16 (`8099`) + Next.js (`3099`) | Real TCP/HTTP across `user-frontend` ↔ `backend` ↔ PG 16 | **PASSED** | SSR HTML (`/` `<html lang="km"`, `/restaurants/sovann-khmer-kitchen`, `/foods/...`, `/categories/khmer`) + register/login/address/coupon/preview/order `F24-DPZTYBYC` persisted & verified (`403` cross-customer guard) |

---

## 2. Automated Test Inventory (`backend/tests/`)

**Total Test Suites:** 13 suites (`Customer\Phase1CustomerStorefrontTest` added in Phase 1).

| Test Suite | Tests | Verified Behaviors |
|---|---:|---|
| `Admin\AdminRestaurantTest` | 3 | Non-admin 401/403 guard; overview/restaurant search/approval; coupon toggle & user search |
| `Admin\SingleShopAdminApiTest` | 1 | Overview, reports, activity logs, fake image upload, category/food/coupon CRUD, shop settings & exchange rate, user CRUD |
| `Auth\AuthTest` | 3 | Customer register + Sanctum token; login/me/update/logout; 401 invalid login envelope |
| `Catalog\CatalogSeederTest` | 1 | `DatabaseSeeder` idempotency & primary shop seeding |
| `Catalog\FoodApiTest` | 2 | Approved-only foods pagination & filters; food detail with option groups & addons |
| `Catalog\RestaurantApiTest` | 2 | Approved restaurants filter by kind & cover resolution; restaurant detail + menu categories |
| `Customer\CustomerStorefrontContractTest` | 3 | `/coupons/validate` calculations & expiry/min-spend errors; address CRUD + ownership 403; `/foods` filters & `PATCH /cancel` |
| `Customer\Phase1CustomerStorefrontTest` | 3 | Register (`role=customer` enforced), email & Cambodian-phone login, password change, role isolation (`403` staff/admin on `/customer/*`), `/foods` `available=true` default, pending store hiding, `accepts_vouchers`, preview quote, `address_id` ownership, forged price/total/`mark_paid` rejection, idempotency collision guard, status filtering & cross-customer `403` |
| `HealthTest` | 2 | `/api/v1/health`, `/`, and `/up` |
| `Order\Phase0IntegrityTest` | 6 | Cash/QR/ABA & partial payment guards; POS coupon preview/limits & cancel restore; `required` food options & DB pricing; `RestaurantStaff` store isolation; `Asia/Phnom_Penh` midnight bounds & booked/collected/refunded revenue; rate limiting & upload security |
| `Order\SingleShopSellingTest` | 5 | `SingleShopSeeder` idempotency; customer checkout with `TROV15` + cancel; closed shop rejection + POS cash change & digital pending verification; expired coupon rejection; owner POS management vs. customer 403 |
| `Storefront\BootstrapTest` | 1 | `/api/v1/storefront/bootstrap` cities, categories, deals, exchange rate |
| `Unit\Catalog\EnumAndRuleTest` | 2 | `CouponObserver` uppercase normalization; `CambodianPhoneRule` validation |
| **Total** | **34** | **466 assertions (verified on both SQLite `:memory:` and PostgreSQL 16)** |

---

## 3. Verification Status & Remaining Gaps

### A. Phase 0 & Phase 1 Bugs Resolved & Covered by Automated Tests
- All Phase 0 integrity, timezone, POS coupon/fulfilment, digital payment, option group, staff isolation, security, and revenue metrics checks (`Phase0IntegrityTest`).
- All Phase 1 storefront auth (email/phone, password update, customer role isolation), catalog availability/voucher checks, `address_id` ownership, `POST /customer/orders/preview` & `/customer/orders` server pricing, forged total/`mark_paid` rejection, idempotency collision guard, status filtering, and cross-customer order `403` checks (`Phase1CustomerStorefrontTest`).
- Live SSR & HTTP end-to-end execution against seeded PostgreSQL 16 + production-built Next.js 16 server.

### B. Remaining Unverified Runtime & Hardware Scenarios (`UNVERIFIED`)
1. **Headless Browser DOM E2E (`Playwright`):** Playwright is not installed in either frontend workspace (`0` automated browser click/interaction spec files), though SSR rendering and real TCP/HTTP integration were verified.
2. **Real Image Upload & Cloudinary:** Feature tests use `Storage::fake('public')`; production `/storage/uploads/...` serving and `CloudinaryService` CLI uploads remain unverified in production.
3. **Physical Thermal Receipt Printing:** Browser `window.print()` modal was inspected in code, not tested against 58mm/80mm thermal printers.

### C. Absent Commercial Module Test Coverage (Phases 2–5)
- Automated ABA KHQR / Bakong payment webhooks & `order_payments` split-tender ledger
- Cashier shift open/close, cash drawer movements, daily Z-report reconciliation
- Kitchen Display System (KDS) real-time dispatch & KOT printing
- Dine-in tables, reservations, table transfer/merge, split bills
- Ingredient inventory, unit conversions, recipes (BOM), purchase orders, expenses & P&L
- Telegram & in-app order/low-stock notifications
