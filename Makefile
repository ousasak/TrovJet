SHELL := /bin/bash

.PHONY: help dev dev-all dev-api dev-admin dev-storefront api admin storefront setup install clean-ports db-create db-prepare db-migrate db-seed test lint docker-up docker-down docker-logs

help:
	@echo "TrovJet — Available shortcut commands:"
	@echo "  make dev             - Run Laravel API (8007) & Customer Storefront (3001)"
	@echo "  make dev-all         - Run Laravel API (8007), Storefront (3001), & Admin (3002)"
	@echo "  make dev-api         - Run Laravel API (port 8007)"
	@echo "  make dev-storefront  - Run Customer Storefront Web (port 3001)"
	@echo "  make dev-admin       - Run Admin Console Web (port 3002)"
	@echo "  make api             - Shortcut for make dev-api"
	@echo "  make storefront      - Shortcut for make dev-storefront"
	@echo "  make admin           - Shortcut for make dev-admin"
	@echo "  make setup           - Fresh-clone setup (env files, key, deps, DB)"
	@echo "  make install         - Install all dependencies (frontends & backend)"
	@echo "  make clean-ports     - Kill lingering processes on ports 8007, 3001, 3002"
	@echo "  make db-prepare      - Run database migrations"
	@echo "  make db-migrate      - Run database migrations"
	@echo "  make db-seed         - Seed database catalog & exchange rates"
	@echo "  make test            - Run Laravel backend test suite"
	@echo "  make lint            - Run Laravel Pint & frontend lint checks"
	@echo "  make docker-up       - Start PostgreSQL Docker container (port 5433)"
	@echo "  make docker-down     - Stop Docker containers"
	@echo "  make docker-logs     - View Docker container logs"

dev:
	@echo "Starting Laravel API (http://localhost:8007) & Storefront (http://localhost:3001)..."
	@trap 'kill 0' EXIT INT TERM; \
	(cd backend && php artisan serve --host=127.0.0.1 --port=8007) & \
	(cd user-frontend && npm run dev) & \
	wait

dev-all:
	@echo "Starting Laravel API (8007), Storefront (3001), & Admin (3002)..."
	@trap 'kill 0' EXIT INT TERM; \
	(cd backend && php artisan serve --host=127.0.0.1 --port=8007) & \
	(cd user-frontend && npm run dev) & \
	(cd admin-frontend && npm run dev) & \
	wait

dev-api:
	cd backend && php artisan serve --host=127.0.0.1 --port=8007

api: dev-api

dev-storefront:
	cd user-frontend && npm run dev

storefront: dev-storefront

dev-admin:
	cd admin-frontend && npm run dev

admin: dev-admin

install:
	cd user-frontend && npm install
	cd admin-frontend && npm install
	cd backend && composer install

setup:
	@[ -f backend/.env ] || cp backend/.env.example backend/.env
	@[ -f user-frontend/.env.local ] || cp user-frontend/.env.example user-frontend/.env.local
	@[ -f admin-frontend/.env.local ] || cp admin-frontend/.env.example admin-frontend/.env.local
	$(MAKE) install
	cd backend && php artisan key:generate --ansi && php artisan migrate --force && php artisan db:seed

clean-ports:
	@echo "Freeing ports 8007, 3001, and 3002..."
	@lsof -ti:8007,3001,3002 | xargs kill -9 2>/dev/null || true
	@echo "Ports 8007, 3001, and 3002 are now free."

db-prepare: db-migrate

db-migrate:
	cd backend && php artisan migrate

db-seed:
	cd backend && php artisan db:seed

test:
	cd backend && php artisan test

lint:
	cd backend && ./vendor/bin/pint --test
	cd user-frontend && npm run lint
	cd admin-frontend && npm run lint

docker-up:
	docker compose up -d

docker-down:
	docker compose down

docker-logs:
	docker compose logs -f
