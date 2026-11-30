# Local Development Setup

## Requirements
- PHP 8.3+ (`pdo_pgsql`, `pdo_sqlite`, `mbstring`, `gd`, `bcmath`)
- Composer 2.x
- PostgreSQL 16 (Homebrew `postgresql@16` or Docker Compose on port `5433`)

## Steps
1. `cd backend && cp .env.example .env`
2. `composer install`
3. `php artisan key:generate`
4. `php artisan migrate --seed`
5. `php artisan serve --host=127.0.0.1 --port=8007`
