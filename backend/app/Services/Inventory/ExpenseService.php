<?php

namespace App\Services\Inventory;

use App\Enums\Auth\StaffPermission;
use App\Enums\Inventory\ApprovalStatus;
use App\Models\Auth\User;
use App\Models\Catalog\ExchangeRate;
use App\Models\Catalog\Restaurant;
use App\Models\Inventory\Expense;
use App\Models\Inventory\ExpenseCategory;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @return Collection<int, ExpenseCategory>
     */
    public function ensureDefaultCategories(Restaurant $restaurant): Collection
    {
        $existing = ExpenseCategory::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($existing->isNotEmpty()) {
            return $existing;
        }

        $defaults = [
            ['code' => 'rent', 'name' => 'Rent', 'name_km' => 'ថ្លៃជួលទីតាំង', 'sort_order' => 0],
            ['code' => 'electricity', 'name' => 'Electricity', 'name_km' => 'ថ្លៃអគ្គិសនី', 'sort_order' => 1],
            ['code' => 'water', 'name' => 'Water', 'name_km' => 'ថ្លៃទឹកស្អាត', 'sort_order' => 2],
            ['code' => 'internet', 'name' => 'Internet & Telecom', 'name_km' => 'អ៊ីនធឺណិត និងទូរស័ព្ទ', 'sort_order' => 3],
            ['code' => 'gas', 'name' => 'Cooking Gas & Fuel', 'name_km' => 'ហ្គាស និងឥន្ធនៈ', 'sort_order' => 4],
            ['code' => 'delivery', 'name' => 'Delivery Expenses', 'name_km' => 'ចំណាយដឹកជញ្ជូន', 'sort_order' => 5],
            ['code' => 'cleaning', 'name' => 'Cleaning Supplies', 'name_km' => 'សម្ភារៈសម្អាត', 'sort_order' => 6],
            ['code' => 'repairs', 'name' => 'Repairs & Maintenance', 'name_km' => 'ជួសជុល និងថែទាំ', 'sort_order' => 7],
            ['code' => 'marketing', 'name' => 'Marketing & Promotions', 'name_km' => 'ទីផ្សារ និងផ្សព្វផ្សាយ', 'sort_order' => 8],
            ['code' => 'other', 'name' => 'Other Operating Expenses', 'name_km' => 'ចំណាយប្រតិបត្តិការផ្សេងៗ', 'sort_order' => 9],
        ];

        foreach ($defaults as $spec) {
            ExpenseCategory::query()->firstOrCreate(
                ['restaurant_id' => $restaurant->id, 'code' => $spec['code']],
                array_merge($spec, ['is_active' => true])
            );
        }

        return ExpenseCategory::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @throws AuthorizationException
     */
    public function listCategories(User $actor, ?string $restaurantSlug = null): Collection
    {
        $restaurant = $this->scope->resolveForActor($actor, $restaurantSlug);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::ExpenseView, StaffPermission::ReportsProfit);
        $this->ensureDefaultCategories($restaurant);

        return ExpenseCategory::query()
            ->where('restaurant_id', $restaurant->id)
            ->withCount('expenses')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createCategory(User $actor, array $payload): ExpenseCategory
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::ExpenseCreate);

        $name = trim((string) $payload['name']);
        $code = filled($payload['code'] ?? null)
            ? Str::slug((string) $payload['code'])
            : (Str::slug($name) ?: 'exp-'.Str::lower(Str::random(4)));

        if (ExpenseCategory::query()->where('restaurant_id', $restaurant->id)->where('code', $code)->exists()) {
            throw ValidationException::withMessages([
                'name' => ['An expense category with this code/name already exists.'],
            ]);
        }

        return ExpenseCategory::query()->create([
            'restaurant_id' => $restaurant->id,
            'code' => $code,
            'name' => $name,
            'name_km' => filled($payload['name_km'] ?? null) ? trim((string) $payload['name_km']) : null,
            'description' => filled($payload['description'] ?? null) ? trim((string) $payload['description']) : null,
            'is_active' => (bool) ($payload['is_active'] ?? true),
            'sort_order' => (int) ($payload['sort_order'] ?? 20),
        ])->loadCount('expenses');
    }

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function paginateExpenses(User $actor, array $filters = []): LengthAwarePaginator
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::ExpenseView, StaffPermission::ReportsProfit);
        $this->ensureDefaultCategories($restaurant);

        $query = Expense::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['category', 'createdBy:id,name', 'approvedBy:id,name'])
            ->latest('expense_date')
            ->latest('id');

        if (! empty($filters['expense_category_id'])) {
            $query->where('expense_category_id', (int) $filters['expense_category_id']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', strtoupper((string) $filters['status']));
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('expense_date', '>=', (string) $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('expense_date', '<=', (string) $filters['date_to']);
        }
        if (! empty($filters['q'])) {
            $escaped = addcslashes(trim((string) $filters['q']), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function ($b) use ($operator, $pattern): void {
                $b->where('expense_number', $operator, $pattern)
                    ->orWhere('description', $operator, $pattern)
                    ->orWhere('reference_number', $operator, $pattern);
            });
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 24), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        return $query->paginate(perPage: $perPage, page: $page);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createExpense(User $actor, array $payload): Expense
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::ExpenseCreate);
        $this->ensureDefaultCategories($restaurant);

        $category = ExpenseCategory::query()
            ->where('restaurant_id', $restaurant->id)
            ->find((int) $payload['expense_category_id']);

        if ($category === null) {
            throw ValidationException::withMessages([
                'expense_category_id' => ['Selected expense category does not belong to this restaurant.'],
            ]);
        }

        $amount = round((float) $payload['amount'], 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['Expense amount must be greater than zero.'],
            ]);
        }

        $currency = strtoupper((string) ($payload['currency'] ?? 'USD'));
        if (! in_array($currency, ['USD', 'KHR'], true)) {
            throw ValidationException::withMessages([
                'currency' => ['Supported currencies are USD and KHR.'],
            ]);
        }

        $rate = (float) (ExchangeRate::current()?->rate ?? config('trovjet.khr_per_usd', 4100));
        $amountUsd = $currency === 'KHR' ? round($amount / max($rate, 1), 2) : $amount;

        $canApprove = $this->scope->isManagerOrAbove($actor) || $actor->hasPermission(StaffPermission::ExpenseApprove);
        $requestedStatus = strtoupper((string) ($payload['status'] ?? ($canApprove ? ApprovalStatus::Approved->value : ApprovalStatus::Submitted->value)));
        if ($requestedStatus === ApprovalStatus::Approved->value && ! $canApprove) {
            $requestedStatus = ApprovalStatus::Submitted->value;
        }

        $expense = Expense::query()->create([
            'expense_number' => 'EXP-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
            'restaurant_id' => $restaurant->id,
            'expense_category_id' => $category->id,
            'description' => filled($payload['description'] ?? null) ? trim((string) $payload['description']) : $category->name,
            'amount' => $amount,
            'currency' => $currency,
            'exchange_rate_snapshot' => $rate,
            'amount_usd' => $amountUsd,
            'expense_date' => $payload['expense_date'] ?? now('Asia/Phnom_Penh')->toDateString(),
            'payment_method' => filled($payload['payment_method'] ?? null) ? strtolower(trim((string) $payload['payment_method'])) : 'cash',
            'reference_number' => filled($payload['reference_number'] ?? null) ? trim((string) $payload['reference_number']) : null,
            'attachment_url' => filled($payload['attachment_url'] ?? null) ? trim((string) $payload['attachment_url']) : null,
            'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
            'status' => $requestedStatus,
            'created_by_user_id' => $actor->id,
            'approved_by_user_id' => $requestedStatus === ApprovalStatus::Approved->value ? $actor->id : null,
            'approved_at' => $requestedStatus === ApprovalStatus::Approved->value ? now() : null,
        ]);

        $this->audit->log(
            actor: $actor,
            restaurantId: $restaurant->id,
            action: 'expense.created',
            entityType: 'expense',
            entityId: $expense->id,
            previousState: null,
            newState: ['expenseNumber' => $expense->expense_number, 'amountUsd' => $amountUsd, 'status' => $requestedStatus],
            requestReference: $expense->expense_number,
        );

        return $expense->load(['category', 'createdBy:id,name', 'approvedBy:id,name']);
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function approveExpense(User $actor, Expense $expense): Expense
    {
        $expense->loadMissing('restaurant');
        $this->permissions->authorize($actor, $expense->restaurant, StaffPermission::ExpenseApprove);

        if (! in_array($expense->status, [ApprovalStatus::Draft, ApprovalStatus::Submitted], true)) {
            throw ValidationException::withMessages([
                'status' => ["Only DRAFT or SUBMITTED expenses can be approved (current: {$expense->status->value})."],
            ]);
        }

        $expense->update([
            'status' => ApprovalStatus::Approved->value,
            'approved_by_user_id' => $actor->id,
            'approved_at' => now(),
        ]);

        return $expense->refresh()->load(['category', 'createdBy:id,name', 'approvedBy:id,name']);
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function rejectExpense(User $actor, Expense $expense, string $reason): Expense
    {
        $expense->loadMissing('restaurant');
        $this->permissions->authorize($actor, $expense->restaurant, StaffPermission::ExpenseApprove);

        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => ['Rejection reason is required.'],
            ]);
        }

        if (! in_array($expense->status, [ApprovalStatus::Draft, ApprovalStatus::Submitted], true)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot reject an expense with status {$expense->status->value}."],
            ]);
        }

        $expense->update([
            'status' => ApprovalStatus::Rejected->value,
            'rejected_by_user_id' => $actor->id,
            'rejected_at' => now(),
            'rejection_reason' => trim($reason),
        ]);

        return $expense->refresh()->load(['category', 'createdBy:id,name', 'rejectedBy:id,name']);
    }
}
