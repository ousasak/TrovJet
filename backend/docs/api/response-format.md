# API Response Format & V1 Endpoints

## Standard Envelope

All `/api/v1/*` endpoints return JSON via `App\Support\ApiResponse`:

### Success

```json
{
  "success": true,
  "message": "Foods loaded",
  "data": [...],
  "meta": {
    "current_page": 1,
    "per_page": 24,
    "total": 1000,
    "total_pages": 42
  }
}
```

### Error

```json
{
  "success": false,
  "message": "Validation failed",
  "errors": {
    "email": ["The email field is required."]
  }
}
```

## Endpoints

- `GET /up` — Framework uptime check
- `GET /` & `GET /api/v1/health` — API health payload
- `GET /api/v1/foods` — Paginated approved foods (`page`, `per_page`, `popular`, `restaurant_slug`, `q`)
- `GET /api/v1/foods/{slug}` — Full food details with `optionGroups` and `addons`
- `GET /api/v1/restaurants` — Paginated approved restaurants (`page`, `per_page`, `kind=restaurant|shop`)
- `GET /api/v1/restaurants/{slug}` — Full restaurant details with `foods` and `menuCategories`
- `GET /api/v1/storefront/bootstrap` — Cities, cuisines, shop types, active deals, and USD/KHR exchange rate
- `POST /api/v1/auth/register`, `POST /api/v1/auth/login`, `GET|PATCH /api/v1/auth/me`, `POST /api/v1/auth/logout` — Sanctum token authentication
- `GET|POST /api/v1/customer/orders`, `GET /api/v1/customer/orders/{order}` — Customer orders and checkout placement (Sanctum)
- `GET|POST /api/v1/pos/orders`, `PATCH /api/v1/pos/orders/{order}/status` — Store POS & owner order management (Sanctum + Owner/Staff/Admin)
- `GET /api/v1/admin/overview`, `GET /api/v1/admin/restaurants`, `PATCH /api/v1/admin/restaurants/{restaurant}/status` — Admin operations (Sanctum + Admin role)

---

## Phase 4 — Inventory, Purchasing, Recipes, Expenses & Profit Endpoints

All Phase 4 routes reside under `/api/v1/admin/*` with `auth:sanctum` and `role:admin,restaurant_owner,restaurant_staff`, enforced per capability via `StaffPermissionService`:

- **Units & Conversions**: `GET/POST /admin/units`, `PUT /admin/units/{unit}`, `GET/POST /admin/units/conversions`, `POST/DELETE /admin/ingredients/{ingredient}/conversions`
- **Ingredients & Ledger**: `GET/POST /admin/ingredients/categories`, `PUT /admin/ingredients/categories/{category}`, `GET /admin/ingredients/locations`, `GET /admin/ingredients/transactions`, `GET/POST /admin/ingredients`, `GET/PUT/DELETE /admin/ingredients/{ingredient}`, `POST /admin/ingredients/{ingredient}/archive`, `GET /admin/ingredients/{ingredient}/cost-history`
- **Suppliers**: `GET/POST /admin/suppliers`, `GET/PUT /admin/suppliers/{supplier}`, `POST /admin/suppliers/{supplier}/archive`, `POST/DELETE /admin/suppliers/{supplier}/ingredients`
- **Purchase Orders & Receiving**: `GET/POST /admin/purchase-orders`, `GET/PUT /admin/purchase-orders/{po}`, `POST /admin/purchase-orders/{po}/{submit|approve|reject|cancel|close|receive}`
- **Recipes, Modifiers & Combos**: `GET/POST /admin/recipes`, `GET/PUT /admin/recipes/{recipe}`, `POST /admin/recipes/{recipe}/{duplicate|archive|recalculate}`, `GET /admin/foods/{food}/recipe-setup`, `PUT /admin/foods/{food}/{recipe-modifiers|combo-items}`
- **Waste, Adjustments, Stock Counts, Transfers & Recovery**: `/admin/inventory/waste/*`, `/admin/inventory/adjustments`, `/admin/inventory/stock-counts/*`, `/admin/inventory/transfers/*`, `POST /admin/orders/{order}/recover-stock`
- **Expenses & Financial Reports**: `GET/POST /admin/expenses/categories`, `GET/POST /admin/expenses`, `POST /admin/expenses/{expense}/{approve|reject}`, `GET /admin/reports/{inventory-dashboard|menu-profitability|ingredient-usage|profit}`

### Example Phase 4 Payloads (Postman / Curl Reference)
```json
// POST /api/v1/admin/purchase-orders/{po}/receive
{
  "idempotency_key": "grn-po12-001",
  "supplier_invoice_number": "INV-2026-884",
  "items": [
    {
      "purchase_order_item_id": 15,
      "received_qty": 2,
      "damaged_qty": 0,
      "actual_unit_cost": 36.50,
      "batch_number": "LOT-2612",
      "expiry_date": "2027-06-30"
    }
  ]
}
```
```json
// POST /api/v1/admin/recipes
{
  "food_id": 1,
  "name": "Amok Trey Standard Recipe",
  "serving_size": 1,
  "yield_quantity": 1,
  "yield_unit": "serving",
  "items": [
    { "ingredient_id": 2, "unit_id": 2, "quantity": 220, "wastage_percent": 5 },
    { "ingredient_id": 9, "unit_id": 5, "quantity": 120, "wastage_percent": 0 }
  ]
}
```

---

## Phase 5 — Delivery, Loyalty, Promotions & Analytics Endpoints

- **Public Storefront (`PromotionOverviewController`)**:
  - `GET /api/v1/promotions/active` (`GET /api/v1/storefront/promotions/active`) — Active Happy Hour & campaign banners + loyalty summary preview.
  - `GET /api/v1/combos` (`GET /api/v1/storefront/combos`) — Active combo meals and included component breakdown.
  - `GET /api/v1/delivery-zones` (`GET /api/v1/storefront/delivery-zones`) — Active delivery zones, fees, and ETAs.
- **Customer (`Phase5CustomerController` + `OrderController`)**:
  - `POST /api/v1/customer/delivery-zones/check` — Check address coverage, zone fee, minimum order, and ETA.
  - `POST /api/v1/customer/orders/preview` & `POST /api/v1/customer/orders` — Extended with `address_id`, `coupon_code`, and `loyalty_redemption_id`, returning `deliveryZone`, `deliveryEligible`, `appliedPromotions`, and `summary` (`promotionDiscount`, `tierDiscount`, `loyaltyDiscount`).
  - `GET /api/v1/customer/orders/{order}/delivery` — Live delivery tracking status, ETA, driver details, POD proofs, and status timeline.
  - `GET /api/v1/customer/loyalty`, `POST /api/v1/customer/loyalty/rewards/{loyaltyReward}/redeem`, `POST /api/v1/customer/loyalty/redemptions/{loyaltyRedemption}/cancel`.
- **Driver Portal (`DriverPortalController`, `auth:sanctum` + `role:driver`)**:
  - `GET /api/v1/driver/profile`, `PATCH /api/v1/driver/availability`
  - `GET /api/v1/driver/deliveries`, `GET /api/v1/driver/deliveries/{delivery}`
  - `POST /api/v1/driver/deliveries/{delivery}/{respond|location|proof|cod-collect}`, `PATCH /api/v1/driver/deliveries/{delivery}/status`
- **Admin Operations (`auth:sanctum` + `role:admin,restaurant_owner,restaurant_staff`)**:
  - `GET/POST /api/v1/admin/delivery-zones`, `PATCH/PUT/DELETE /api/v1/admin/delivery-zones/{deliveryZone}`
  - `GET/POST /api/v1/admin/drivers`, `GET/PATCH/PUT /api/v1/admin/drivers/{driverProfile}`, `PATCH /api/v1/admin/drivers/{driverProfile}/availability`
  - `GET /api/v1/admin/deliveries`, `GET /api/v1/admin/deliveries/{delivery}`, `POST /api/v1/admin/deliveries/{delivery}/{assign|auto-assign|proof|cod-collect|cod-settle}`, `PATCH /api/v1/admin/deliveries/{delivery}/status`
  - `GET/PUT/PATCH /api/v1/admin/loyalty/program`, `GET/POST /api/v1/admin/loyalty/tiers`, `PATCH /api/v1/admin/loyalty/tiers/{loyaltyTier}`, `GET/POST /api/v1/admin/loyalty/rewards`, `PATCH /api/v1/admin/loyalty/rewards/{loyaltyReward}`, `GET /api/v1/admin/loyalty/customers`, `GET /api/v1/admin/loyalty/customers/{account}`, `POST /api/v1/admin/loyalty/customers/{account}/adjust`, `GET /api/v1/admin/loyalty/transactions`
  - `GET/POST /api/v1/admin/promotions`, `PATCH/PUT/DELETE /api/v1/admin/promotions/{promotion}`
  - `GET/POST /api/v1/admin/combos`, `PATCH/PUT /api/v1/admin/combos/{food}`
  - `GET /api/v1/admin/analytics/{overview|sales|products|customers|delivery|loyalty|promotions|profit|export}`
