# TrovJet — Phase 1 Customer Storefront Implementation Report

**Date:** 2026-11-30  
**Scope:** Phase 1 — Real Customer Storefront API Integration (`backend/` + `user-frontend/`)

---

## 1. Implementation Summary

Phase 1 eliminates all production-critical `localStorage` stubs and static `lib/data.ts` dependencies across `user-frontend/`, connecting customer authentication, profile management, saved addresses, dynamic catalog discovery, server-quoted coupon/checkout calculation, order submission, and order tracking directly to the Laravel 13 API and PostgreSQL 16.

All `5` remaining `BROKEN` capabilities from the baseline audit were resolved (`0` `BROKEN` modules remain; overall full-ERP readiness rose from `34.0%` to `42.6%`).

---

## 2. Backend API Endpoints & Contract Updates

| Method & Route | Auth / Middleware | Controller / Service | Purpose & Phase 1 Behavior |
|---|---|---|---|
| `POST /api/v1/auth/register` | Public + `throttle:auth-register` | `RegisterController` -> `AuthService` | Enforces `CambodianPhoneRule`, strips phone spacing, enforces `role = customer` |
| `POST /api/v1/auth/login` | Public + `throttle:auth-login` | `LoginController` -> `AuthService` | Accepts `identifier` OR `email` (email or `0...`/`+855...` Cambodian phone) |
| `POST /api/v1/auth/logout` | `auth:sanctum` | `LoginController::destroy` | Revokes active Sanctum personal access token |
| `GET /api/v1/auth/me` | `auth:sanctum` | `ProfileController::show` | Returns authenticated `UserResource` (including `createdAt`) for session restoration |
| `PATCH /api/v1/auth/me` | `auth:sanctum` | `ProfileController::update` | Updates `name`, `email`, and `phone` with unique & Cambodian phone validation |
| `PUT/PATCH /api/v1/auth/password` | `auth:sanctum` + `throttle:auth-login` | `ProfileController::updatePassword` | Validates `current_password`, `password` (`min:8`), and `password_confirmation` |
| `GET /api/v1/storefront/bootstrap` | Public | `CatalogOverviewController` | Returns live primary `shop`, `cities`, `cuisines`, `shopTypes`, `deals`, `shopDeals`, `exchangeRate` |
| `GET /api/v1/restaurants` | Public | `Catalog\RestaurantController` | Approved restaurants/shops with `?kind=`, `?q=`, `?tag=` filtering |
| `GET /api/v1/restaurants/{slug}` | Public | `Catalog\RestaurantController` | Full store details, open status, `paymentMethods`, `pickupDiscountPercent`, `menuCategories`, `foods`, `coupons` |
| `GET /api/v1/foods`, `GET /api/v1/foods/{id}` | Public | `Catalog\FoodController` | Defaults to `available=true` on public listings; returns full options (`required`) and add-ons on detail |
| `GET /api/v1/coupons/validate` | Public + `throttle:coupon-validate` | `Catalog\CouponController` | Checks voucher validity, `accepts_vouchers`, per-user limit & discount estimate without incrementing `used_count` |
| `GET/POST/PATCH/DELETE /api/v1/customer/addresses` | `auth:sanctum`, `role:customer` | `Customer\AddressController` | Strict per-customer ownership & atomic single-default enforcement |
| `POST /api/v1/customer/orders/preview` | `auth:sanctum`, `role:customer`, `throttle:order-write` | `Customer\OrderController::preview` | Server-authoritative dry-run quote (`subtotal`, `discount`, `deliveryFee`, `serviceFee`, `total`, `minimumOrder`, `belowMinimumOrder`) |
| `POST /api/v1/customer/orders` | `auth:sanctum`, `role:customer`, `throttle:order-write` | `Customer\OrderController::store` | Transactional checkout validating store hours, availability, required options, owned `address_id` or delivery address, coupons, idempotency, and safe `UNPAID` initial state |
| `GET /api/v1/customer/orders` | `auth:sanctum`, `role:customer` | `Customer\OrderController::index` | Paginated own-order history with `?status=` filter |
| `GET /api/v1/customer/orders/{order}` | `auth:sanctum`, `role:customer` | `Customer\OrderController::show` | Order detail (`403` for other customers) with timeline & item snapshots |
| `PATCH/POST /api/v1/customer/orders/{order}/cancel` | `auth:sanctum`, `role:customer`, `throttle:order-write` | `Customer\OrderController::cancel` | Cancels customer's `PENDING` order & restores `coupon.used_count` |

---

## 3. Frontend Integration (`user-frontend/`)

- **API Client & Config (`lib/api.ts`, `lib/env.ts`, `.env.example`):** Removed `localhost:3000` default; standardized on `NEXT_PUBLIC_API_URL` (`http://localhost:8007/api/v1`); added typed `api.get/post/put/patch/delete`, `ApiClientError` handling (`401`, `403`, `404`, `422`, `429`, `500`), Bearer auth header injection, auto session clearing on `401`, and `resolveBackendMediaUrl()`.
- **Bootstrap & Providers (`components/providers.tsx`):** Wrapped app in `QueryClientProvider`, live `StorefrontBootstrap` provider (providing dynamic `exchangeRate`, `cities`, `cuisines`, `shopTypes`, `deals`, `shopDeals`), and `AuthHydrator` (re-verifying persisted tokens against `GET /api/v1/auth/me` on mount).
- **Dynamic Catalog & Routes:** Migrated `marketplace.tsx`, `shops-view.tsx`, `products-catalog.tsx`, `restaurant-view.tsx`, `food-detail-loader.tsx`, `food-detail.tsx`, `search-results.tsx`, `category-view.tsx`, `partner-form.tsx`, `favorites-view.tsx`, `cart-panel.tsx`, `restaurants/[slug]/page.tsx`, `foods/[id]/page.tsx`, `categories/[slug]/page.tsx`, and `sitemap.ts` (`force-dynamic` + `lib/catalog-server.ts`) to real Laravel endpoints with zero `lib/data.ts` production imports.
- **Account, Addresses, Checkout & Orders:** Connected `auth-form.tsx`, `profile-form.tsx`, `addresses-view.tsx`, `checkout-view.tsx`, `orders-list.tsx`, and `order-detail.tsx` to live APIs and removed `addressesStore`, `ordersStore`, `profileStore`, and `demoCoupons`.

---

## 4. Authentication Strategy & Role Isolation

- Uses **Sanctum Personal Access Bearer Tokens** (matching `admin-frontend/` and `config/cors.php` with `supports_credentials => false`).
- Isolated storage key `trovjet_customer_session` (`admin-frontend` uses `trovjet_admin_session`) prevents cross-app token reuse.
- `AuthHydrator` verifies the customer session via `GET /api/v1/auth/me` on every reload, rejecting non-customer roles on `user-frontend`, while backend routes `/api/v1/customer/*` enforce `['auth:sanctum', 'role:customer']` so `restaurant_staff` and `admin` accounts receive `403 Forbidden`.

---

## 5. Database & Migration Status

- No destructive schema resets were run; all `10` existing migrations remain intact and verified on PostgreSQL 16 (`127.0.0.1:5433`).
- Backend financial rules keep using server-recalculated decimals (`decimal(10, 2)`), integer-cent calculations in frontend display preview (`pricing.ts`), immutable `order_items` / `delivery_address` snapshots, and `DB::transaction` + `lockForUpdate()`.

---

## 6. Checkout Workflow & Financial Safeguards

1. Unauthenticated shoppers are prompted to sign in/register (`?redirect=/checkout`) while preserving their client cart (`trovjet:cart`).
2. `CheckoutView` loads store availability, fulfilment options (`delivery`/`pickup`), enabled payment methods, and saved customer addresses.
3. Coupons are verified against `GET /api/v1/coupons/validate`, and totals stay synchronized via `POST /api/v1/customer/orders/preview`; invalid coupons after cart/fulfilment changes are cleared inside `queryFn`.
4. Client sends `idempotency_key` (`crypto.randomUUID()`), `address_id` (or pickup), item slugs, option selections, add-ons, notes, payment method, and coupon code — **never price, discount, total, or `mark_paid`**.
5. Backend verifies store open status, item availability, required options, owned `address_id`, minimum order, coupon limits/per-user usage, and persists orders as `PENDING` / `UNPAID` (including digital methods awaiting store verification).
6. Cart clears only after `201 Created` returns, redirecting to `/orders/{number}?placed=1` with 10-second polling while active.

---

## 7. Security & Localization Improvements

- **Security:** `role:customer` guard on `/api/v1/customer/*`, per-user `idempotency_key` collision rejection in `OrderService`, strict `address_id` ownership check, `identifier` support in `auth-login` rate limiter, `current_password` validation on password updates, and SVG/unsafe file protections preserved.
- **Localization (`km` first):** `<html lang="km">` in `app/layout.tsx` and `{ locale: "km", currency: "USD" }` in `lib/stores.ts`; `362` synchronized single-language keys in `user-frontend/lib/locales/km.json` & `en.json` with zero mixed-language labels; live `/storefront/bootstrap` exchange rate in `lib/money.ts`; Cambodia `Asia/Phnom_Penh` date/time formatting in `lib/utils.ts`.

---

## 8. Tests Executed & Verification Results

- **PostgreSQL 16 PHPUnit Suite:** `DB_CONNECTION=pgsql DB_DATABASE=trovjet_test_pg php artisan test --testdox` -> **PASSED (`34 tests, 466 assertions`, `0` failed, `0` skipped, `4756 ms`)**, including new `Phase1CustomerStorefrontTest` (3 comprehensive end-to-end feature tests).
- **Laravel Pint:** `./vendor/bin/pint --test` -> **PASSED**.
- **Customer Storefront (`user-frontend/`):** `npm run lint` -> **0 errors, 0 warnings**; `npx tsc --noEmit` -> **0 errors**; `npm run build` -> **PASSED (26 routes)**.
- **Admin Console (`admin-frontend/`):** `npm run lint && npx tsc --noEmit` -> **PASSED (`0` errors)**.
- **Live SSR + HTTP + PostgreSQL 16 E2E:** Verified live Next.js (`3099`) SSR against Laravel (`8099`) + seeded PostgreSQL 16 (`trovjet_e2e_pg`) and full HTTP register -> phone login -> address creation -> `TROV15` coupon -> `/customer/orders/preview` -> `/customer/orders` (`F24-DPZTYBYC` created & queried back) -> `403` cross-customer check.
- **Failed Tests:** `0`.

---

## 9. Unverified Scope & Remaining Limitations

- **Headless Browser UI Tests (`UNVERIFIED`):** Playwright is not installed (`playwright not found`), so real-browser DOM click automation across checkout/cart/login forms was not executed.
- **Profile Photo Uploads:** Not implemented because `users` table does not have an avatar/photo column (`ProfileForm` informs customers cleanly).
- **Automated Payment Verification / Phases 2–5:** Digital payments (`khqr`, `aba`, `acleda`, `wing`) intentionally remain `PENDING` / `UNPAID` until Bakong/ABA webhooks and Admin refund/KDS/table/inventory modules are built in Phases 2–5.
