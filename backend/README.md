# TrovJet Laravel API

Laravel 13 REST API backend for **TrovJet** (Cambodian food marketplace & delivery platform).

## Architecture

This backend uses a **Clean Hybrid Laravel Structure** tailored for TrovJet:

- `app/Http/Controllers/Api/V1/{Auth,Catalog,Storefront,Admin,Customer,POS,Mobile}` — Thin versioned API controllers
- `app/Http/Requests/` — FormRequest input validation and authorization
- `app/Http/Resources/` — Typed API JSON transformers matching frontend contracts
- `app/Models/{Auth,Catalog}/` — Domain-grouped Eloquent models
- `app/Services/{Auth,Catalog}/` — Query & domain services
- `app/Actions/Admin/` — Single-purpose write actions
- `app/Enums/{Auth,Catalog,Order}/` — PHP 8.3 backed enums
- `app/Integrations/Storage/` — External provider integrations (Cloudinary, future Payments/Telegram)
- `routes/api.php` — Consolidated API routes mounted under `/api/v1`

## Local Setup

```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve --port=8007
```

## Verification

```bash
php artisan test
./vendor/bin/pint --test
```

See `docs/` for architecture, API response formats, schema details, and local setup instructions.
