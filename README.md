# TrovJet

Modern Cambodian food ordering and store management platform.

TrovJet connects customers, store staff, delivery operations, and administrators with original branding, UI, and single-store management.

## Overview

- **TrovJet** — Fast · Fresh · For You
- **Multi-channel** — Customer Web, POS Counter, and Admin Console
- **Localized** — Dual-language (KM / EN) & Dual-currency (USD / KHR)

## Features (roadmap)

- Customer marketplace (EN / KM, USD / KHR)
- Restaurant menus, options, and add-ons
- Cart, checkout, promotions, and order tracking
- Restaurant owner/staff tools
- Admin approvals, moderation, and reporting

## Architecture

```text
Customer Frontend (Next.js)  →  Laravel API (V1)  →  PostgreSQL
Admin Frontend (Next.js)     ↗
```

## Tech Stack

| Layer | Stack |
| --- | --- |
| Customer frontend | Next.js, TypeScript, Tailwind CSS, shadcn/ui, Lucide, React Hook Form, Zod, TanStack Query |
| Admin frontend | Same as customer frontend (separate app) |
| Backend | PHP 8.3+, Laravel 13 API, Eloquent ORM, Laravel Sanctum, PostgreSQL |
| Auth | Sanctum bearer token auth between Next.js and Laravel |

## Folder Structure

```text
TrovJet/
├── user-frontend/     # Customer storefront (port 3001)
├── admin-frontend/    # Admin console (port 3002)
├── backend/           # Laravel API (port 8007)
├── README.md
└── .gitignore
```

## Requirements

- Node.js 20+
- npm 10+
- PHP 8.3+ (with `pdo_pgsql`, `pdo_sqlite`, `mbstring`, `gd`, `bcmath`)
- Composer 2+
- PostgreSQL 14+
- Git

## Installation

```bash
# Clone / open the repo
cd TrovJet

# Customer frontend
cd user-frontend
cp .env.example .env.local
npm install

# Admin frontend
cd ../admin-frontend
cp .env.example .env.local
npm install

# Backend
cd ../backend
cp .env.example .env
composer install
php artisan key:generate
```

## Environment Variables

### Customer / Admin frontends

```env
NEXT_PUBLIC_API_URL=http://localhost:8007/api/v1
```

### Backend

See `backend/.env.example` for:

- `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- `APP_KEY`
- `CORS_ORIGINS`
- `FRONTEND_URL` / `ADMIN_FRONTEND_URL`
- `KHR_PER_USD`

Never commit real `.env` files.

## Database Setup

PostgreSQL can be started with Docker Compose or local Homebrew PostgreSQL (`postgresql@16` on port `5433`):

```bash
docker compose up -d
```

Then migrate and seed:

```bash
cd backend
php artisan migrate
php artisan db:seed
```

## Running Frontend

```bash
cd user-frontend
npm run dev
```

Open [http://localhost:3001](http://localhost:3001).

## Running Admin

```bash
cd admin-frontend
npm run dev
```

Open [http://localhost:3002](http://localhost:3002).

## Running Backend

```bash
cd backend
php artisan serve --host=127.0.0.1 --port=8007
```

Health check:

- [http://localhost:8007/up](http://localhost:8007/up)
- [http://localhost:8007/api/v1/health](http://localhost:8007/api/v1/health)

## Local Ports

| App | URL |
| --- | --- |
| Laravel API | http://localhost:8007 |
| Customer frontend | http://localhost:3001 |
| Admin frontend | http://localhost:3002 |

## Testing & Linting

```bash
# Frontends
cd user-frontend && npm run lint
cd ../admin-frontend && npm run lint

# Backend
cd ../backend
php artisan test
./vendor/bin/pint --test
```
