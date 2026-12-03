# TrovJet — Testing & Verification Report

**Audit Date:** 2026-12-01 *(Updated Post-Phase 3 Implementation)*  
**Scope:** Executed automated test suites (SQLite `:memory:` AND PostgreSQL 16), PostgreSQL schema constraint/index checks, Laravel Pint formatting, ESLint, TypeScript compiler (`tsc --noEmit`), and Next.js 16 production builds (`next build`) across `backend/`, `admin-frontend/`, and `user-frontend/`.

---

## 1. Executed Checks & Exact Results

| Layer | Command / Check Executed | Environment | Result | Details |
|---|---|---|---|---|
| **Backend Tests (SQLite)** | `cd backend && php artisan test --testdox` | PHP `8.3.33`, PHPUnit `12.5.45`, SQLite `:memory:` | **PASSED** | **50 tests, 953 assertions**, `0` skipped, `0` failed (`4.158s`) |
| **Backend Tests (PG 16)** | `DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 DB_DATABASE=trovjet_test_pg ... php artisan test --testdox` | PHP `8.3.33`, PHPUnit `12.5.45`, **PostgreSQL 16.15** (`127.0.0.1:5433`, ephemeral `trovjet_test_pg`, dropped cleanly afterward) | **PASSED** | **50 tests, 954 assertions**, `0` skipped, `0` failed (`15.121s`) |
| **Backend Style** | `cd backend && ./vendor/bin/pint --test` | Laravel Pint `1.27` | **PASSED** | `0` style issues |
| **PG 16 Schema & Seeding** | `php artisan migrate:fresh --seed` + second `php artisan db:seed` + `psql` `pg_indexes`/`pg_constraint` check | PostgreSQL 16.15 (`127.0.0.1:5433`, ephemeral `trovjet_test_pg`) | **PASSED** | All **12** migrations ran (`2026_12_01_100000_phase3_tables_sessions_reservations_split_bills` verified), idempotent double-seeding passed (`35ms` + `44ms`), **19** CHECK constraints & partial unique indexes (`dining_sessions_active_primary_table_unique`, `dining_session_tables_active_table_unique`, `cash_shifts_open_cashier_unique`, `cash_shifts_open_register_unique`, `order_payments_provider_tx_unique`) verified |
| **Admin Lint & Typecheck** | `cd admin-frontend && npx tsc --noEmit && npm run lint` | TypeScript 5 + ESLint 9 | **PASSED** | `0` errors, `0` warnings |
| **Admin Build** | `cd admin-frontend && npm run build` | Next.js `16.3.7` (Turbopack) | **PASSED** | **27** routes compiled cleanly (incl. `/tables`, `/tables/floor-plan`, `/tables/sessions`, `/waiter`, `/reservations`, `/split-bills`, `/kds`, `/payments`, `/cashier/shifts`, `/refunds`) |
| **Storefront Lint & Typecheck** | `cd user-frontend && npx tsc --noEmit && npm run lint` | TypeScript 5 + ESLint 9 | **PASSED** | `0` errors, `0` warnings |
| **Storefront Build** | `cd user-frontend && npm run build` | Next.js `16.3.7` (Turbopack) | **PASSED** | **26** static/dynamic routes compiled cleanly |

---

## 2. Automated Test Inventory (`backend/tests/`)

**Total Test Suites:** 15 suites (`Phase3TableOperationsTest` added in Phase 3).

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
| `Phase2OperationsTest` | 9 | KDS multi-station routing, lifecycle timestamps, privacy & deduplication; item-level cancellation updating kitchen & unpaid order totals; split/KHR payment ledger, HMAC Bakong callbacks, replay/amount/currency guards, HTTP-faked polling & manager-only verification; cashier shift USD/KHR variance reconciliation & closed-shift locks; refund separation of duties, cash/digital completion & full-only coupon restoration; audit logs & daily report reconciliation; ABA PayWay HMAC callback & failed provider refund non-counting isolation; KDS delayed ticket detection & notification acknowledgment; full POS Workflow A and Customer Storefront Workflow B end-to-end |
| `Phase3TableOperationsTest` | 7 | Floors & tables CRUD, duplicate guards, safe deactivation vs deletion, interactive floor plan batch save & tenant isolation; controlled table status lifecycle transitions, `table_status_histories` audit, unpaid balance guard & cleaning gate; dine-in open tab with multi-round POS/waiter orders (`order_round`), KDS sync & table cleaning lifecycle; deadlock-safe table transfers preserving orders, payments & KDS history; group table merging consolidating orders, guest counts & absorbed sessions; deterministic split bills (`EQUAL`, `BY_ITEMS`, `CUSTOM_AMOUNT`), coupon discount Hamilton allocation, 100-KHR cash settlement into active cashier shift, digital split settlement & KHR cash refund; capacity-checked, overlap-guarded reservations & calendar workflow |
| `Storefront\BootstrapTest` | 1 | `/api/v1/storefront/bootstrap` cities, categories, deals, exchange rate |
| `Unit\Catalog\EnumAndRuleTest` | 2 | `CouponObserver` uppercase normalization; `CambodianPhoneRule` validation |
| **Total** | **50** | **953 assertions (SQLite `:memory:`) / 954 assertions (PostgreSQL 16)** |

---

## 3. Verification Status & Honest Unverified Items

### A. Verified Working in Automated Checks
- All Phase 0 integrity, timezone, POS, and security checks (`Phase0IntegrityTest`).
- All Phase 1 storefront auth, catalog, checkout preview/placement, ownership, and localization checks (`Phase1CustomerStorefrontTest`).
- All Phase 2 KDS multi-station, payment ledger, gateway webhook signature/polling (via `Http::fake()`), cashier shift, refund separation-of-duties, and financial audit log checks (`Phase2OperationsTest`).
- All Phase 3 floor plan, dining table lifecycle + cleaning gate, open tabs, multi-round POS & waiter ordering, table transfers/merges, split bills (USD/KHR/digital + refunds), and reservations checks (`Phase3TableOperationsTest`) on BOTH SQLite `:memory:` and real PostgreSQL 16 (`127.0.0.1:5433`).
- Zero lint, TypeScript, or Next.js build errors across `admin-frontend/` (27 routes) and `user-frontend/` (26 routes).

### B. Items Remaining `UNVERIFIED` in Production Runtime
1. **Live Production Payment Gateway Calls:** No live Bakong KHQR, ABA PayWay, ACLEDA, or Wing merchant API secrets/sandbox credentials exist in this environment; external HTTP polling was verified via `Http::fake()`, and live merchant settlement remains `UNVERIFIED`.
2. **WebSocket Real-Time Push (`Laravel Reverb` / `Pusher`):** `laravel/reverb` and `pusher/pusher-php-server` are not installed in `composer.json`. KDS and Phase 3 table/session/reservation broadcasting events fire against the configured driver, while `/kds`, `/tables`, `/tables/floor-plan`, `/waiter`, and `/pos` use honest 5-second controlled polling (`sync.mode = "polling"`).
3. **Headless Browser DOM E2E (`Playwright`):** Playwright is not installed in either frontend workspace (`0` automated browser click-through tests).
4. **Cloudinary Storage & Physical Thermal Printers:** Image uploads use Laravel `public` disk in HTTP tests; live Cloudinary HTTP uploads and physical 58mm/80mm ESC/POS hardware printers remain `UNVERIFIED` (browser `@media print` 80mm/58mm CSS isolation compiles cleanly).

### C. Absent Commercial Modules (Phases 4–5)
- Ingredient inventory, unit conversions, recipes (BOM), purchase orders, operating expenses & P&L
- Counter takeaway held/parked draft orders, manual ad-hoc discounts, Tax/VAT configuration
- Customer QR `/table/{token}` self-ordering UI, delivery zones, rider/driver dispatch & GPS tracking, loyalty tiers
