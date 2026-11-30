# Backend Folder Structure (Clean Hybrid Laravel)

TrovJet follows a clean, domain-organized Laravel structure balancing enterprise modularity with Laravel's Eloquent ergonomics:

```text
backend/
├── app/
│   ├── Console/Commands/      # Artisan CLI commands (e.g. trovjet:upload-foods)
│   ├── Enums/                 # PHP backed enums grouped by domain (Auth, Catalog, Order)
│   ├── Events/                # Domain events
│   ├── Exceptions/            # Centralized API JSON exception rendering
│   ├── Http/
│   │   ├── Controllers/Api/V1/{Auth,Catalog,Storefront,Admin,Customer,POS}
│   │   ├── Middleware/        # API middleware (ForceJsonResponse, EnsureRole)
│   │   ├── Requests/          # FormRequest validation per domain
│   │   └── Resources/         # API JSON resources matching frontend contracts
│   ├── Integrations/          # External service clients (e.g. Storage/CloudinaryService)
│   ├── Models/                # Domain-grouped Eloquent models (Auth, Catalog, Customer, Order)
│   ├── Observers/             # Eloquent lifecycle hooks
│   ├── Policies/              # Authorization policies
│   ├── Providers/             # Service providers & policy bindings
│   ├── Rules/                 # Custom validation rules
│   ├── Services/              # Query & business orchestration services (Auth, Catalog, Order)
│   └── Support/               # Shared helpers (ApiResponse)
├── database/
│   ├── factories/             # Domain-grouped model factories
│   ├── migrations/            # PostgreSQL/SQLite compatible schema migrations
│   └── seeders/               # Core & Catalog seeders + catalog.json data
├── docs/                      # Architecture, API, database, and setup docs
├── routes/
│   └── api.php                # Consolidated /api/v1 routes
└── tests/
    ├── Feature/Api/V1/        # Endpoint integration tests per domain
    └── Unit/                  # Unit tests for enums, rules, and observers
```

> Note: Future directories (`Jobs/`, `Listeners/`, `Notifications/`, `Integrations/Payments/`, `Integrations/Telegram/`, `Api/V1/Mobile/`, `resources/views/{emails,pdf}/`, `EMS/`, `Inventory/`) are intentionally omitted until their Phase 2–5 implementation begins rather than kept as empty `.gitkeep` placeholders.
