<?php

namespace App\Services\Inventory;

use App\Enums\Auth\StaffPermission;
use App\Enums\Inventory\ApprovalStatus;
use App\Enums\Inventory\InventoryTransactionType;
use App\Enums\Inventory\WasteCategory;
use App\Models\Auth\User;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\InventoryAdjustment;
use App\Models\Inventory\InventoryBalance;
use App\Models\Inventory\InventoryLocation;
use App\Models\Inventory\InventoryWaste;
use App\Models\Kds\KitchenNotification;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WasteAndAdjustmentService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly UnitConversionService $units,
        private readonly InventoryLedgerService $ledger,
        private readonly FinancialAuditService $audit,
    ) {}

    // -------------------------------------------------------------------------
    // INGREDIENT WASTE WORKFLOW (DRAFT -> SUBMITTED -> APPROVED / REJECTED)
    // -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function paginateWaste(User $actor, array $filters = []): LengthAwarePaginator
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryView, StaffPermission::InventoryWasteCreate, StaffPermission::ReportsInventory);

        $query = InventoryWaste::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['ingredient.baseUnit', 'unit', 'location', 'reportedBy:id,name', 'approvedBy:id,name', 'rejectedBy:id,name'])
            ->latest('waste_date')
            ->latest('id');

        if (! empty($filters['status'])) {
            $query->where('status', strtoupper((string) $filters['status']));
        }
        if (! empty($filters['waste_category'])) {
            $query->where('waste_category', strtoupper((string) $filters['waste_category']));
        }
        if (! empty($filters['ingredient_id'])) {
            $query->where('ingredient_id', (int) $filters['ingredient_id']);
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('waste_date', '>=', (string) $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('waste_date', '<=', (string) $filters['date_to']);
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        return $query->paginate(perPage: $perPage, page: $page);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createWaste(User $actor, array $payload): InventoryWaste
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryWasteCreate);
        $defaultLocation = $this->ledger->ensureDefaultLocation($restaurant);

        $ingredient = Ingredient::query()
            ->where('restaurant_id', $restaurant->id)
            ->with('baseUnit')
            ->find((int) $payload['ingredient_id']);

        if ($ingredient === null) {
            throw ValidationException::withMessages([
                'ingredient_id' => ['Selected ingredient does not belong to this restaurant.'],
            ]);
        }

        $locationId = ! empty($payload['inventory_location_id'])
            ? (int) $payload['inventory_location_id']
            : ($ingredient->default_location_id ?: $defaultLocation->id);

        if (! InventoryLocation::query()->where('restaurant_id', $restaurant->id)->where('id', $locationId)->exists()) {
            throw ValidationException::withMessages([
                'inventory_location_id' => ['Selected inventory location is invalid.'],
            ]);
        }

        $unitId = ! empty($payload['unit_id']) ? (int) $payload['unit_id'] : (int) $ingredient->base_unit_id;
        $qty = round((float) $payload['quantity'], 6);
        if ($qty <= 0) {
            throw ValidationException::withMessages([
                'quantity' => ['Waste quantity must be greater than zero.'],
            ]);
        }

        $baseQty = (float) $this->units->convertQuantity($qty, $unitId, (int) $ingredient->base_unit_id, $ingredient, 6);
        $unitCost = $ingredient->average_unit_cost !== null ? (float) $ingredient->average_unit_cost : 0.0;
        $totalCost = round($baseQty * $unitCost, 2);

        $category = WasteCategory::from(strtoupper((string) $payload['waste_category']));
        $submitImmediately = filter_var($payload['submit'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $approveImmediately = filter_var($payload['approve_immediately'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($approveImmediately) {
            $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryWasteApprove);
        }

        return DB::transaction(function () use (
            $actor,
            $restaurant,
            $ingredient,
            $locationId,
            $unitId,
            $qty,
            $baseQty,
            $totalCost,
            $category,
            $payload,
            $submitImmediately,
            $approveImmediately
        ): InventoryWaste {
            $waste = InventoryWaste::query()->create([
                'waste_number' => 'WST-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                'restaurant_id' => $restaurant->id,
                'inventory_location_id' => $locationId,
                'ingredient_id' => $ingredient->id,
                'unit_id' => $unitId,
                'quantity' => $qty,
                'base_quantity' => $baseQty,
                'unit_cost_snapshot' => $ingredient->average_unit_cost,
                'total_cost' => $totalCost,
                'waste_category' => $category->value,
                'reason' => trim((string) $payload['reason']),
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                'attachment_url' => filled($payload['attachment_url'] ?? null) ? trim((string) $payload['attachment_url']) : null,
                'batch_number' => filled($payload['batch_number'] ?? null) ? trim((string) $payload['batch_number']) : null,
                'waste_date' => $payload['waste_date'] ?? now('Asia/Phnom_Penh')->toDateString(),
                'status' => $submitImmediately ? ApprovalStatus::Submitted->value : ApprovalStatus::Draft->value,
                'reported_by_user_id' => $actor->id,
                'submitted_at' => $submitImmediately ? now() : null,
            ]);

            if ($approveImmediately) {
                return $this->approveWaste($actor, $waste);
            }

            return $waste->load(['ingredient.baseUnit', 'unit', 'location', 'reportedBy:id,name']);
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function submitWaste(User $actor, InventoryWaste $waste): InventoryWaste
    {
        $waste->loadMissing('restaurant');
        $this->permissions->authorize($actor, $waste->restaurant, StaffPermission::InventoryWasteCreate);

        return DB::transaction(function () use ($waste): InventoryWaste {
            $locked = InventoryWaste::query()->whereKey($waste->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ApprovalStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => ["Only DRAFT waste records can be submitted (current: {$locked->status->value})."],
                ]);
            }
            $locked->update([
                'status' => ApprovalStatus::Submitted->value,
                'submitted_at' => now(),
            ]);

            return $locked->refresh()->load(['ingredient.baseUnit', 'unit', 'location', 'reportedBy:id,name']);
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function approveWaste(User $actor, InventoryWaste $waste, ?string $notes = null): InventoryWaste
    {
        $waste->loadMissing('restaurant', 'ingredient');
        $this->permissions->authorize($actor, $waste->restaurant, StaffPermission::InventoryWasteApprove);

        return DB::transaction(function () use ($actor, $waste, $notes): InventoryWaste {
            /** @var InventoryWaste $locked */
            $locked = InventoryWaste::query()->whereKey($waste->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [ApprovalStatus::Draft, ApprovalStatus::Submitted], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Waste record has already been {$locked->status->value}."],
                ]);
            }

            $txType = $locked->waste_category === WasteCategory::Expired
                ? InventoryTransactionType::ExpiredStock
                : InventoryTransactionType::Waste;

            $tx = $this->ledger->recordMovement($actor, [
                'restaurant_id' => $locked->restaurant_id,
                'ingredient_id' => $locked->ingredient_id,
                'inventory_location_id' => $locked->inventory_location_id,
                'transaction_type' => $txType,
                'input_quantity' => (float) $locked->quantity,
                'input_unit_id' => $locked->unit_id,
                'reference_type' => 'inventory_waste',
                'reference_id' => $locked->id,
                'reference_number' => $locked->waste_number,
                'idempotency_key' => "waste:{$locked->id}",
                'batch_number' => $locked->batch_number,
                'notes' => "Waste ({$locked->waste_category->value}): {$locked->reason}",
            ]);

            $locked->update([
                'status' => ApprovalStatus::Approved->value,
                'submitted_at' => $locked->submitted_at ?? now(),
                'approved_by_user_id' => $actor->id,
                'approved_at' => now(),
                'unit_cost_snapshot' => $tx->unit_cost,
                'total_cost' => round((float) ($tx->total_cost ?? $locked->total_cost), 2),
                'notes' => filled($notes) ? trim($notes) : $locked->notes,
            ]);

            if ((float) $locked->total_cost >= 25.0) {
                KitchenNotification::query()->firstOrCreate(
                    ['dedupe_key' => "high_waste:{$locked->id}"],
                    [
                        'restaurant_id' => $locked->restaurant_id,
                        'type' => 'HIGH_WASTE',
                        'title' => "High Ingredient Waste: {$locked->waste_number}",
                        'message' => "{$locked->ingredient?->name} waste cost $".number_format((float) $locked->total_cost, 2)." ({$locked->reason}).",
                        'payload' => ['wasteId' => $locked->id, 'totalCost' => (float) $locked->total_cost],
                    ]
                );
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'inventory.waste_approved',
                entityType: 'inventory_waste',
                entityId: $locked->id,
                previousState: ['status' => $waste->status->value],
                newState: ['status' => ApprovalStatus::Approved->value, 'totalCost' => $locked->total_cost],
                reason: $locked->reason,
                requestReference: $locked->waste_number,
            );

            return $locked->refresh()->load(['ingredient.baseUnit', 'unit', 'location', 'reportedBy:id,name', 'approvedBy:id,name']);
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function rejectWaste(User $actor, InventoryWaste $waste, string $reason): InventoryWaste
    {
        $waste->loadMissing('restaurant');
        $this->permissions->authorize($actor, $waste->restaurant, StaffPermission::InventoryWasteApprove);

        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => ['Rejection reason is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $waste, $reason): InventoryWaste {
            $locked = InventoryWaste::query()->whereKey($waste->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [ApprovalStatus::Draft, ApprovalStatus::Submitted], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot reject a waste record with status {$locked->status->value}."],
                ]);
            }

            $locked->update([
                'status' => ApprovalStatus::Rejected->value,
                'rejected_by_user_id' => $actor->id,
                'rejected_at' => now(),
                'rejection_reason' => trim($reason),
            ]);

            return $locked->refresh()->load(['ingredient.baseUnit', 'unit', 'location', 'reportedBy:id,name', 'rejectedBy:id,name']);
        });
    }

    // -------------------------------------------------------------------------
    // STOCK ADJUSTMENTS (IN / OUT) WITH LEDGER AUDIT
    // -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function paginateAdjustments(User $actor, array $filters = []): LengthAwarePaginator
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryView, StaffPermission::InventoryAdjust);

        $query = InventoryAdjustment::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['ingredient.baseUnit', 'unit', 'location', 'createdBy:id,name', 'approvedBy:id,name'])
            ->latest('created_at')
            ->latest('id');

        if (! empty($filters['adjustment_type'])) {
            $query->where('adjustment_type', strtoupper((string) $filters['adjustment_type']));
        }
        if (! empty($filters['status'])) {
            $query->where('status', strtoupper((string) $filters['status']));
        }
        if (! empty($filters['ingredient_id'])) {
            $query->where('ingredient_id', (int) $filters['ingredient_id']);
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        return $query->paginate(perPage: $perPage, page: $page);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createAdjustment(User $actor, array $payload): InventoryAdjustment
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryAdjust);
        $defaultLocation = $this->ledger->ensureDefaultLocation($restaurant);

        $ingredient = Ingredient::query()
            ->where('restaurant_id', $restaurant->id)
            ->with('baseUnit')
            ->find((int) $payload['ingredient_id']);

        if ($ingredient === null) {
            throw ValidationException::withMessages([
                'ingredient_id' => ['Selected ingredient does not belong to this restaurant.'],
            ]);
        }

        $locationId = ! empty($payload['inventory_location_id'])
            ? (int) $payload['inventory_location_id']
            : ($ingredient->default_location_id ?: $defaultLocation->id);

        $adjType = strtoupper((string) $payload['adjustment_type']);
        if (! in_array($adjType, ['IN', 'OUT'], true)) {
            throw ValidationException::withMessages([
                'adjustment_type' => ['Adjustment type must be IN or OUT.'],
            ]);
        }

        $unitId = ! empty($payload['unit_id']) ? (int) $payload['unit_id'] : (int) $ingredient->base_unit_id;
        $qty = round((float) $payload['adjusted_qty'], 6);
        if ($qty <= 0) {
            throw ValidationException::withMessages([
                'adjusted_qty' => ['Adjusted quantity must be greater than zero.'],
            ]);
        }

        $baseQty = (float) $this->units->convertQuantity($qty, $unitId, (int) $ingredient->base_unit_id, $ingredient, 6);

        return DB::transaction(function () use ($actor, $restaurant, $ingredient, $locationId, $adjType, $unitId, $qty, $baseQty, $payload): InventoryAdjustment {
            $balance = InventoryBalance::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('inventory_location_id', $locationId)
                ->where('ingredient_id', $ingredient->id)
                ->lockForUpdate()
                ->first();

            $beforeQty = $balance !== null ? (float) $balance->on_hand_qty : (float) $ingredient->current_stock;
            $afterQty = $adjType === 'IN'
                ? round($beforeQty + $baseQty, 6)
                : round($beforeQty - $baseQty, 6);

            $txType = $adjType === 'IN'
                ? InventoryTransactionType::StockAdjustmentIn
                : InventoryTransactionType::StockAdjustmentOut;

            $unitCostInput = isset($payload['unit_cost']) && $payload['unit_cost'] !== '' && $payload['unit_cost'] !== null
                ? round((float) $payload['unit_cost'], 4)
                : $ingredient->average_unit_cost;

            $adjustment = InventoryAdjustment::query()->create([
                'adjustment_number' => 'ADJ-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                'restaurant_id' => $restaurant->id,
                'inventory_location_id' => $locationId,
                'ingredient_id' => $ingredient->id,
                'unit_id' => $unitId,
                'adjustment_type' => $adjType,
                'reason' => trim((string) $payload['reason']),
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                'attachment_url' => filled($payload['attachment_url'] ?? null) ? trim((string) $payload['attachment_url']) : null,
                'before_qty' => $beforeQty,
                'adjusted_qty' => $qty,
                'base_adjusted_qty' => $baseQty,
                'after_qty' => $afterQty,
                'unit_cost' => $unitCostInput,
                'total_cost' => $unitCostInput !== null ? round($baseQty * (float) $unitCostInput, 2) : 0.0,
                'status' => ApprovalStatus::Approved->value,
                'created_by_user_id' => $actor->id,
                'approved_by_user_id' => $actor->id,
                'approved_at' => now(),
            ]);

            $tx = $this->ledger->recordMovement($actor, [
                'restaurant_id' => $restaurant->id,
                'ingredient_id' => $ingredient->id,
                'inventory_location_id' => $locationId,
                'transaction_type' => $txType,
                'input_quantity' => $qty,
                'input_unit_id' => $unitId,
                'unit_cost_per_base' => $unitCostInput,
                'reference_type' => 'inventory_adjustment',
                'reference_id' => $adjustment->id,
                'reference_number' => $adjustment->adjustment_number,
                'idempotency_key' => "adj:{$adjustment->id}",
                'notes' => "Stock adjustment {$adjType}: {$adjustment->reason}",
            ]);

            $adjustment->update([
                'after_qty' => (float) $tx->on_hand_after,
                'unit_cost' => $tx->unit_cost,
                'total_cost' => round((float) ($tx->total_cost ?? 0), 2),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'inventory.adjusted',
                entityType: 'inventory_adjustment',
                entityId: $adjustment->id,
                previousState: ['onHand' => $beforeQty],
                newState: ['onHand' => (float) $tx->on_hand_after, 'type' => $adjType, 'baseAdjustedQty' => $baseQty],
                reason: $adjustment->reason,
                requestReference: $adjustment->adjustment_number,
            );

            return $adjustment->refresh()->load(['ingredient.baseUnit', 'unit', 'location', 'createdBy:id,name', 'approvedBy:id,name']);
        });
    }
}
