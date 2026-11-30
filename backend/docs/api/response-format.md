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
