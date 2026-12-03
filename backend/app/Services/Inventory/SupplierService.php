<?php

namespace App\Services\Inventory;

use App\Enums\Auth\StaffPermission;
use App\Enums\Inventory\SupplierStatus;
use App\Models\Auth\User;
use App\Models\Inventory\GoodsReceiptItem;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\MeasurementUnit;
use App\Models\Inventory\PurchaseOrder;
use App\Models\Inventory\Supplier;
use App\Models\Inventory\SupplierIngredient;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupplierService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function paginateSuppliers(User $actor, array $filters = []): LengthAwarePaginator
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::SupplierView, StaffPermission::PurchaseView);

        $query = Supplier::query()
            ->where('restaurant_id', $restaurant->id)
            ->withCount(['purchaseOrders', 'supplierIngredients'])
            ->orderBy('name')
            ->orderBy('id');

        $status = strtoupper((string) ($filters['status'] ?? SupplierStatus::Active->value));
        if ($status !== 'ALL' && in_array($status, [SupplierStatus::Active->value, SupplierStatus::Archived->value], true)) {
            $query->where('status', $status);
        }

        if (! empty($filters['q'])) {
            $escaped = addcslashes(trim((string) $filters['q']), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function ($b) use ($operator, $pattern): void {
                $b->where('name', $operator, $pattern)
                    ->orWhere('code', $operator, $pattern)
                    ->orWhere('contact_person', $operator, $pattern)
                    ->orWhere('phone', $operator, $pattern);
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
    public function createSupplier(User $actor, array $payload): Supplier
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::SupplierManage);

        $code = filled($payload['code'] ?? null)
            ? strtoupper(trim((string) $payload['code']))
            : 'SUP-'.strtoupper(Str::random(5));

        if (Supplier::query()->where('restaurant_id', $restaurant->id)->whereRaw('LOWER(code) = ?', [strtolower($code)])->exists()) {
            throw ValidationException::withMessages([
                'code' => ["Supplier code '{$code}' already exists."],
            ]);
        }

        $supplier = Supplier::query()->create([
            'restaurant_id' => $restaurant->id,
            'code' => $code,
            'name' => trim((string) $payload['name']),
            'contact_person' => filled($payload['contact_person'] ?? null) ? trim((string) $payload['contact_person']) : null,
            'phone' => filled($payload['phone'] ?? null) ? trim((string) $payload['phone']) : null,
            'email' => filled($payload['email'] ?? null) ? trim((string) $payload['email']) : null,
            'address' => filled($payload['address'] ?? null) ? trim((string) $payload['address']) : null,
            'tax_id' => filled($payload['tax_id'] ?? null) ? trim((string) $payload['tax_id']) : null,
            'payment_terms' => filled($payload['payment_terms'] ?? null) ? trim((string) $payload['payment_terms']) : null,
            'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
            'status' => SupplierStatus::Active->value,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $this->audit->log(
            actor: $actor,
            restaurantId: $restaurant->id,
            action: 'supplier.created',
            entityType: 'supplier',
            entityId: $supplier->id,
            previousState: null,
            newState: ['code' => $supplier->code, 'name' => $supplier->name],
            requestReference: $supplier->code,
        );

        return $supplier->loadCount(['purchaseOrders', 'supplierIngredients']);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateSupplier(User $actor, Supplier $supplier, array $payload): Supplier
    {
        $supplier->loadMissing('restaurant');
        $this->permissions->authorize($actor, $supplier->restaurant, StaffPermission::SupplierManage);

        $updates = ['updated_by_user_id' => $actor->id];
        if (! empty($payload['code'])) {
            $code = strtoupper(trim((string) $payload['code']));
            $dup = Supplier::query()
                ->where('restaurant_id', $supplier->restaurant_id)
                ->where('id', '!=', $supplier->id)
                ->whereRaw('LOWER(code) = ?', [strtolower($code)])
                ->exists();
            if ($dup) {
                throw ValidationException::withMessages([
                    'code' => ["Supplier code '{$code}' is already in use."],
                ]);
            }
            $updates['code'] = $code;
        }

        foreach (['name', 'contact_person', 'phone', 'email', 'address', 'tax_id', 'payment_terms', 'notes'] as $col) {
            if (array_key_exists($col, $payload)) {
                $updates[$col] = filled($payload[$col]) ? trim((string) $payload[$col]) : null;
            }
        }

        $supplier->update($updates);

        return $supplier->refresh()->loadCount(['purchaseOrders', 'supplierIngredients']);
    }

    /**
     * @throws AuthorizationException
     */
    public function archiveSupplier(User $actor, Supplier $supplier): Supplier
    {
        $supplier->loadMissing('restaurant');
        $this->permissions->authorize($actor, $supplier->restaurant, StaffPermission::SupplierManage);

        $isArchived = $supplier->status === SupplierStatus::Archived;
        $supplier->update([
            'status' => $isArchived ? SupplierStatus::Active->value : SupplierStatus::Archived->value,
            'archived_at' => $isArchived ? null : now(),
            'updated_by_user_id' => $actor->id,
        ]);

        return $supplier->refresh()->loadCount(['purchaseOrders', 'supplierIngredients']);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function getDetail(User $actor, Supplier $supplier): array
    {
        $supplier->loadMissing('restaurant');
        $this->permissions->authorize($actor, $supplier->restaurant, StaffPermission::SupplierView, StaffPermission::PurchaseView);

        $supplier->load([
            'supplierIngredients.ingredient.baseUnit',
            'supplierIngredients.purchaseUnit',
            'purchaseOrders' => fn ($q) => $q->with('location')->limit(30),
        ]);

        $outstandingPos = PurchaseOrder::query()
            ->where('supplier_id', $supplier->id)
            ->whereIn('status', ['SUBMITTED', 'APPROVED', 'PARTIALLY_RECEIVED'])
            ->count();

        $priceHistory = GoodsReceiptItem::query()
            ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
            ->where('goods_receipts.supplier_id', $supplier->id)
            ->with(['ingredient:id,name,sku', 'purchaseUnit:id,code,name'])
            ->select('goods_receipt_items.*', 'goods_receipts.receipt_number', 'goods_receipts.received_at')
            ->orderByDesc('goods_receipts.received_at')
            ->limit(30)
            ->get();

        return [
            'supplier' => $supplier,
            'outstandingPurchaseOrdersCount' => $outstandingPos,
            'priceHistory' => $priceHistory,
        ];
    }

    /**
     * Link or update an ingredient supplied by this supplier.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function linkIngredient(User $actor, Supplier $supplier, array $payload): SupplierIngredient
    {
        $supplier->loadMissing('restaurant');
        $this->permissions->authorize($actor, $supplier->restaurant, StaffPermission::SupplierManage);

        $ingredient = Ingredient::query()
            ->where('restaurant_id', $supplier->restaurant_id)
            ->find((int) $payload['ingredient_id']);

        if ($ingredient === null) {
            throw ValidationException::withMessages([
                'ingredient_id' => ['Selected ingredient does not belong to this restaurant.'],
            ]);
        }

        $unitId = ! empty($payload['purchase_unit_id'])
            ? (int) $payload['purchase_unit_id']
            : ($ingredient->purchase_unit_id ?: $ingredient->base_unit_id);

        $unitExists = MeasurementUnit::query()
            ->where(function ($q) use ($supplier): void {
                $q->whereNull('restaurant_id')->orWhere('restaurant_id', $supplier->restaurant_id);
            })
            ->where('id', $unitId)
            ->exists();

        if (! $unitExists) {
            throw ValidationException::withMessages([
                'purchase_unit_id' => ['Selected purchase unit is invalid for this restaurant.'],
            ]);
        }

        return DB::transaction(function () use ($supplier, $ingredient, $unitId, $payload): SupplierIngredient {
            $isPreferred = (bool) ($payload['is_preferred'] ?? false);
            if ($isPreferred) {
                SupplierIngredient::query()
                    ->where('ingredient_id', $ingredient->id)
                    ->where('supplier_id', '!=', $supplier->id)
                    ->update(['is_preferred' => false]);
                $ingredient->update(['preferred_supplier_id' => $supplier->id]);
            }

            return SupplierIngredient::query()->updateOrCreate(
                [
                    'supplier_id' => $supplier->id,
                    'ingredient_id' => $ingredient->id,
                ],
                [
                    'restaurant_id' => $supplier->restaurant_id,
                    'supplier_sku' => filled($payload['supplier_sku'] ?? null) ? trim((string) $payload['supplier_sku']) : null,
                    'purchase_unit_id' => $unitId,
                    'last_unit_price' => isset($payload['last_unit_price']) && $payload['last_unit_price'] !== '' ? round((float) $payload['last_unit_price'], 4) : null,
                    'lead_time_days' => isset($payload['lead_time_days']) && $payload['lead_time_days'] !== '' ? (int) $payload['lead_time_days'] : null,
                    'is_preferred' => $isPreferred,
                    'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                ]
            )->load(['ingredient.baseUnit', 'purchaseUnit', 'supplier']);
        });
    }

    /**
     * @throws AuthorizationException
     */
    public function unlinkIngredient(User $actor, Supplier $supplier, Ingredient $ingredient): void
    {
        $supplier->loadMissing('restaurant');
        $this->permissions->authorize($actor, $supplier->restaurant, StaffPermission::SupplierManage);

        SupplierIngredient::query()
            ->where('supplier_id', $supplier->id)
            ->where('ingredient_id', $ingredient->id)
            ->delete();
    }
}
