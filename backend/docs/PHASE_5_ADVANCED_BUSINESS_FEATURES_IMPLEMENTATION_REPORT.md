# Phase 5 Implementation Report — Advanced Business Features

## 1. Executive Summary
Phase 5 implements **Advanced Business Features** across **TrovJet** (`backend/`, `admin-frontend/`, and `user-frontend/`), covering end-to-end delivery zones and dispatch operations, a dedicated driver portal, customer loyalty points and membership tiers, promotions (coupons, Happy Hour schedules, BOGO / Buy-X-Get-Y, auto-applied promotions, and combo meals), live storefront order delivery tracking, and a timezone-aware business analytics & reporting suite.

All pricing, zone eligibility checks, point accruals, redemptions, refund clawbacks, COD reconciliation, and KPI aggregations run server-side inside Laravel 13 database transactions (`DB::transaction()` with `lockForUpdate()` where concurrent mutation applies) on both **PostgreSQL 16** and **SQLite**. Both `admin-frontend/` (port 3002) and `user-frontend/` (port 3001) connect exclusively to real `/api/v1/*` endpoints with full Khmer (`km`, default) and English (`en`) localization and dual USD / KHR currency display.

---

## 2. Architecture & Reuse Principles
- **Single System Continuity**: Extends existing `orders`, `customers` (`users` + `customer_addresses`), `order_payments` (`PaymentLedgerService`), `coupons` (`CouponValidationService`), `food_combo_items` (Phase 4), `inventory_transactions`, and `kitchen_notifications` / `TelegramNotificationService` rather than duplicating tables or ledgers.
- **Role & Permission Enforcement**:
  - `App\Enums\Auth\UserRole::Driver` (`driver`) locks drivers strictly to `/api/v1/driver/*` and `/driver` in Admin UI while blocking access to `/api/v1/admin/*` (`403 Forbidden`).
  - `App\Enums\Auth\StaffPermission` adds 14 Phase 5 capabilities across `delivery.*`, `drivers.*`, `loyalty.*`, `promotions.*`, and `analytics.*` with role defaults via `defaultsForStaffRole()`.
- **Safe API Error Handling**: Internal database errors (`SQLSTATE` / stack traces) are sanitized server-side and guarded client-side via `formatSafeApiError` in `user-frontend/lib/api.ts` and the Admin API client.

---

## 3. Database Schema (`backend/database/migrations/2026_12_02_100000_phase5_delivery_loyalty_promotions_analytics.php`)
### Extended Existing Tables
- `restaurants`: Phase 5 delivery, loyalty, and promotion configuration flags.
- `foods`: Combo schedule fields layered onto existing `is_combo` and `food_combo_items`.
- `orders`: Delivery zone snapshot, ETA, discount breakdowns (`promotion_discount`, `loyalty_discount`, `tier_discount`, `applied_discounts_breakdown`), and promo/redemption links.

### 16 New Phase 5 Tables
1. `delivery_zones`
2. `driver_profiles`
3. `deliveries`
4. `delivery_assignments`
5. `delivery_status_histories`
6. `delivery_driver_locations`
7. `delivery_proofs`
8. `delivery_cod_collections`
9. `loyalty_programs`
10. `loyalty_tiers`
11. `customer_loyalty_accounts`
12. `loyalty_rewards`
13. `loyalty_redemptions`
14. `loyalty_transactions`
15. `promotions`
16. `promotion_usages`

---

## 4. Enums, Models & Services Implemented
### Enums (`backend/app/Enums/`)
- `Auth/UserRole.php` (`Driver = 'driver'`) and `Auth/StaffPermission.php` (+14 permissions).
- `Delivery/`: `DeliveryStatus`, `DriverVehicleType` (`MOTORBIKE`, `BICYCLE`, `CAR`, `VAN`, `OTHER`), `DriverAvailabilityStatus`, `DeliveryAssignmentStatus`, `DeliveryProofType`, `DeliveryCodStatus`, `DeliveryFeeType`.
- `Loyalty/`: `LoyaltyTransactionType`, `LoyaltyRewardType` (`FIXED_DISCOUNT`, `PERCENTAGE_DISCOUNT`, `FREE_ITEM`, `FREE_DELIVERY`), `LoyaltyRedemptionStatus`, `LoyaltyRoundingMode`, `LoyaltyCalculationBasis`.
- `Promotion/`: `PromotionType`, `PromotionTargetScope`, `PromotionDiscountUnit`.

### Models (`backend/app/Models/`)
- `Delivery/`: `DeliveryZone`, `DriverProfile`, `Delivery`, `DeliveryAssignment`, `DeliveryStatusHistory`, `DeliveryDriverLocation`, `DeliveryProof`, `DeliveryCodCollection`.
- `Loyalty/`: `LoyaltyProgram`, `LoyaltyTier`, `CustomerLoyaltyAccount`, `LoyaltyReward`, `LoyaltyRedemption`, `LoyaltyTransaction`.
- `Promotion/`: `Promotion`, `PromotionUsage`.
- Updated core models: `User`, `Restaurant`, `Food`, `Order`.

### Services (`backend/app/Services/`)
- `Delivery/DeliveryZoneService`: Evaluates geographic matching (province/city/district/commune) and coordinate radius, fee rules, free-delivery thresholds, and minimum order requirements.
- `Delivery/DriverService`: Driver profile CRUD, performance metrics, active-only location ping recording, and availability updates.
- `Delivery/DeliveryDispatchService`: State-machine delivery progression, manual & auto driver assignment, rejection history, Proof of Delivery (POD), idempotent Cash-on-Delivery collection linked through `PaymentLedgerService`, cash shift settlement, and notifications (`KitchenNotification` + `TelegramNotificationService`) + audit logs (`FinancialAuditService`).
- `Loyalty/LoyaltyService`: Store program config, automatic tier evaluation based on paid non-cancelled/non-fully-refunded net spend, idempotent point accrual on `PAID`, proportional/full refund clawback with tier re-evaluation, overdue expiry, `lockForUpdate()` reward redemption, redemption cancellation, and audited manual point adjustments.
- `Promotion/PromotionPricingService` & `Promotion/ComboService`: Cambodia-timezone (`Asia/Phnom_Penh`) Happy Hour scheduling, BOGO / Buy-X-Get-Y cart evaluation without double BOM deduction, deterministic priority and stacking alongside `CouponValidationService`, tier discounts, and loyalty redemptions; combos backed by `Food` (`is_combo`) and `food_combo_items`.
- `Analytics/BusinessAnalyticsService`: Real queries over `Asia/Phnom_Penh` date presets (`today`, `yesterday`, `7d`, `30d`, `this_month`, `last_month`, `this_year`, custom ranges) covering `overview`, `sales`, `products` (joined with Phase 4 COGS), `customers` (retention & RFM), `delivery` (SLA & COD), `loyalty`, `promotions` ROI, `profit` (using `ApprovalStatus::Approved` expenses and `InventoryTransaction.transaction_date`), plus formula-injection-safe UTF-8 CSV export (`/admin/analytics/export`).

---

## 5. API Controllers & Routes (`backend/routes/api.php`)
- **Public / Storefront (`Storefront/PromotionOverviewController`)**:
  - `GET /api/v1/promotions/active` & `GET /api/v1/storefront/promotions/active`
  - `GET /api/v1/combos` & `GET /api/v1/storefront/combos`
  - `GET /api/v1/delivery-zones` & `GET /api/v1/storefront/delivery-zones`
- **Customer (`Customer/Phase5CustomerController` + `Customer/OrderController`)**:
  - `POST /api/v1/customer/delivery-zones/check`
  - `POST /api/v1/customer/orders/preview` & `POST /api/v1/customer/orders` (accepts `address_id`, `coupon_code`, `loyalty_redemption_id`)
  - `GET /api/v1/customer/orders/{order}/delivery`
  - `GET /api/v1/customer/loyalty`, `POST /api/v1/customer/loyalty/rewards/{loyaltyReward}/redeem`, `POST /api/v1/customer/loyalty/redemptions/{loyaltyRedemption}/cancel`
- **Driver Portal (`Driver/DriverPortalController`)**:
  - `GET /api/v1/driver/profile`, `PATCH /api/v1/driver/availability`
  - `GET /api/v1/driver/deliveries`, `GET /api/v1/driver/deliveries/{delivery}`
  - `POST /api/v1/driver/deliveries/{delivery}/{respond|location|proof|cod-collect}`, `PATCH /api/v1/driver/deliveries/{delivery}/status`
- **Admin (`Admin/*`)**:
  - `DeliveryZoneController` (`/admin/delivery-zones`)
  - `DriverController` (`/admin/drivers`)
  - `DeliveryController` (`/admin/deliveries`, `/assign`, `/auto-assign`, `/status`, `/proof`, `/cod-collect`, `/cod-settle`)
  - `LoyaltyController` (`/admin/loyalty/{program|tiers|rewards|customers|customers/{account}/adjust|transactions}`)
  - `PromotionController` (`/admin/promotions`)
  - `ComboController` (`/admin/combos`) + `RecipeController` (`/admin/foods/{food}/combo-items`)
  - `AnalyticsController` (`/admin/analytics/{overview|sales|products|customers|delivery|loyalty|promotions|profit|export}`)

---

## 6. Frontend Deliverables
### Admin Console & Driver Portal (`admin-frontend/`)
- Updated `admin-frontend/types/index.ts`, `admin-frontend/lib/labels.ts`, `admin-frontend/lib/i18n.tsx`, `admin-frontend/app/login/page.tsx` (`driver` redirects to `/driver`), and `admin-frontend/components/layout/admin-shell.tsx` (`driver` locked strictly to `/driver`, permission-gated Phase 5 navigation).
- Added pages:
  - `/deliveries` & `/deliveries/[id]`
  - `/delivery-zones`
  - `/drivers` & `/drivers/[id]`
  - `/driver` (Driver Mobile/Desktop Portal)
  - `/loyalty`
  - `/promotions`
  - `/combos`
  - `/analytics` (including bearer-authenticated CSV export)

### Customer Storefront (`user-frontend/`)
- Updated `user-frontend/types/index.ts`, `user-frontend/lib/locales/{km,en}.json` (`464` keys each, verified exact parity), and `user-frontend/lib/i18n.ts` (`translateDeliveryStatus`, `translateVehicleType`, `translateLoyaltyTxType`, `translateRedemptionStatus`).
- Updated `user-frontend/lib/pricing.ts`, `user-frontend/lib/orders.ts`, and created `user-frontend/lib/phase5-api.ts`.
- Added `/profile/loyalty` (`user-frontend/app/profile/loyalty/page.tsx`) and linked via `user-frontend/components/account/account-nav.tsx`.
- Updated `user-frontend/components/cart/cart-panel.tsx` (`SummaryRows` itemized discount breakdown), `user-frontend/components/checkout/checkout-view.tsx` (zone match/out-of-zone enforcement, ETA display, reserved loyalty reward selector, auto-applied promotions list), `user-frontend/components/orders/order-detail.tsx` (polling live delivery tracker, driver card, POD proofs, delivery timeline), and `user-frontend/components/marketplace/marketplace.tsx` (active Promotions & Happy Hour strip + Combo Meals section).

---

## 7. Seeded Demo Data (`Database\Seeders\SingleShopSeeder`)
Verified on PostgreSQL 16 (`food24kh_development`) after idempotent `php artisan migrate --force && php artisan db:seed --class=SingleShopSeeder --force`:
- `3` Delivery Zones (`ZONE-CENTRAL`, `ZONE-OUTER`, `ZONE-PP-METRO`)
- `2` Drivers (`driver@trovjet.com` / `Driver@1234`, `driver2@trovjet.com` / `Driver@1234`)
- `1` Loyalty Program, `4` Loyalty Tiers, `3` Loyalty Rewards, `1` seeded Customer Loyalty Account (`customer@gmail.com` with `82` pts)
- `2` Promotions (`HAPPY15`, `WELCOME10`), `1` Combo Meal (`sovann-khmer-kitchen--khmer-signature-combo`), `13` total `foods`, `2` seeded `deliveries`

---

## 8. Verification Results
- **Backend Formatting**: `cd backend && ./vendor/bin/pint --test` — **passed**.
- **Backend Automated Tests (SQLite)**: `cd backend && php artisan test` — **62 passed (1227 assertions)** (`Phase5DeliveryLoyaltyPromotionAnalyticsTest` + existing Phase 0–4 suites).
- **Backend Automated Tests (PostgreSQL 16 `food24kh_test`)**: `DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 DB_DATABASE=food24kh_test DB_USERNAME=postgres DB_PASSWORD=postgres php artisan test` — **62 passed (1228 assertions)**.
- **Admin Frontend**: `cd admin-frontend && npm run lint && npx tsc --noEmit && npm run build` — **passed (50/50 routes compiled)**.
- **User Frontend**: `cd user-frontend && npm run lint && npx tsc --noEmit && npm run build` — **passed (27/27 routes compiled)**; locale key parity check confirmed `464` keys in both `km.json` and `en.json` with `0` mismatches.
- **Live HTTP E2E Smoke Verification (`food24kh_development`, `php artisan serve --port=8189`)**:
  - Public `/promotions/active`, `/combos`, `/delivery-zones` returned HTTP `200` with live DB records.
  - Owner `/admin/analytics/overview?preset=30d` (`200`) & `/admin/analytics/export?type=overview&preset=30d` (`200`, `text/csv; charset=UTF-8`).
  - Driver `/driver/profile` (`200`, `Sokha Rider`, `MOTORBIKE`) & strict `403 Forbidden` on `/admin/analytics/overview`.
  - Customer `/customer/loyalty` (`200`, `82` points, `4` tiers, `3` rewards), `/customer/delivery-zones/check` (`200`, `eligible: true`), and `/customer/orders/preview` (`200`, matched `Phnom Penh Central (Chamkar Mon / Daun Penh / Toul Kork)` zone).
