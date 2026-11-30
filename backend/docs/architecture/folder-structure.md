# Backend Folder Structure (Clean Hybrid Laravel)

TrovJet follows a clean, domain-organized Laravel structure balancing enterprise modularity with Laravel's Eloquent ergonomics:

```text
backend/
├── app/
│   ├── Actions/               # Single-purpose state-mutating actions (e.g. Admin/)
│   ├── Console/Commands/      # Artisan CLI commands (e.g. trovjet:upload-foods)
│   ├── Enums/                 # PHP backed enums grouped by domain (Auth, Catalog, Order)
│   ├── Events/                # Domain events
│   ├── Exceptions/            # Centralized API JSON exception rendering
│   ├── Http/
│   │   ├── Controllers/Api/V1/{Auth,Catalog,Storefront,Admin,Customer,POS,Mobile}
│   │   ├── Middleware/        # API middleware (ForceJsonResponse)
│   │   ├── Requests/          # FormRequest validation per domain
│   │   └── Resources/         # API JSON resources matching frontend contracts
│   ├── Integrations/          # External service clients (Storage/Cloudinary, Payments, Telegram)
│   ├── Jobs/                  # Queued background jobs
│   ├── Listeners/             # Event listeners
│   ├── Models/                # Domain-grouped Eloquent models (Auth, Catalog)
│   ├── Notifications/         # Outbound notifications
│   ├── Observers/             # Eloquent lifecycle hooks
│   ├── Policies/              # Authorization policies
│   ├── Providers/             # Service providers & policy bindings
│   ├── Rules/                 # Custom validation rules
│   ├── Services/              # Query & business orchestration services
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
