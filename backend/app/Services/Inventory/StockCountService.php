<?php

namespace App\Services\Inventory;

use App\Enums\Auth\StaffPermission;
use App\Enums\Inventory\IngredientStatus;
use App\Enums\Inventory\InventoryTransactionType;
use App\Enums\Inventory\StockCountStatus;
use App\Models\Auth\User;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\InventoryBalance;
use App\Models\Inventory\InventoryLocation;
use App\Models\Inventory\StockCount;
use App\Models\Inventory\StockCountItem;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockCountService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly InventoryLedgerService $ledger,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function paginateCounts(User $actor, array $filters = []): LengthAwarePaginator
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryView, StaffPermission::InventoryCount);

        $query = StockCount::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['location', 'createdBy:id,name', 'approvedBy:id,name', 'appliedBy:id,name'])
            ->withCount('items')
            ->latest('count_date')
            ->latest('id');

        if (! empty($filters['status'])) {
            $query->where('status', strtoupper((string) $filters['status']));
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        return $query->paginate(perPage: $perPage, page: $page);
    }

    /**
     * @throws AuthorizationException
     */
    public function getDetail(User $actor, StockCount $stockCount): StockCount
    {
        $stockCount->loadMissing('restaurant');
        $this->permissions->authorize($actor, $stockCount->restaurant, StaffPermission::InventoryView, StaffPermission::InventoryCount);

        return $stockCount->load([
            'location',
            'items.ingredient.baseUnit',
            'items.unit',
            'createdBy:id,name',
            'submittedBy:id,name',
            'approvedBy:id,name',
            'appliedBy:id,name',
            'rejectedBy:id,name',
        ]);
    }

    /**
     * Create a physical stock count session for all active ingredients or selected IDs.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createCount(User $actor, array $payload): StockCount
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryCount);
        $defaultLocation = $this->ledger->ensureDefaultLocation($restaurant);

        $locationId = ! empty($payload['inventory_location_id'])
            ? (int) $payload['inventory_location_id']
            : $defaultLocation->id;

        if (! InventoryLocation::query()->where('restaurant_id', $restaurant->id)->where('id', $locationId)->exists()) {
            throw ValidationException::withMessages([
                'inventory_location_id' => ['Selected inventory location does not belong to this restaurant.'],
            ]);
        }

        $ingredientIds = ! empty($payload['ingredient_ids']) && is_array($payload['ingredient_ids'])
            ? array_map('intval', $payload['ingredient_ids'])
            : [];

        $ingredients = Ingredient::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', IngredientStatus::Active->value)
            ->when($ingredientIds !== [], fn ($q) => $q->whereIn('id', $ingredientIds))
            ->orderBy('name')
            ->get();

        if ($ingredients->isEmpty()) {
            throw ValidationException::withMessages([
                'ingredient_ids' => ['No active ingredients found to include in this stock count.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $restaurant, $locationId, $ingredients, $payload): StockCount {
            $count = StockCount::query()->create([
                'count_number' => 'CNT-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                'restaurant_id' => $restaurant->id,
                'inventory_location_id' => $locationId,
                'title' => filled($payload['title'] ?? null) ? trim((string) $payload['title']) : 'Physical Stock Count',
                'count_date' => $payload['count_date'] ?? now('Asia/Phnom_Penh')->toDateString(),
                'status' => StockCountStatus::Draft->value,
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                'created_by_user_id' => $actor->id,
            ]);

            $balances = InventoryBalance::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('inventory_location_id', $locationId)
                ->whereIn('ingredient_id', $ingredients->pluck('id')->all())
                ->get()
                ->keyBy('ingredient_id');

            $countedMap = [];
            if (! empty($payload['items']) && is_array($payload['items'])) {
                foreach ($payload['items'] as $itemInput) {
                    if (isset($itemInput['ingredient_id']) && array_key_exists('counted_qty', $itemInput)) {
                        $countedMap[(int) $itemInput['ingredient_id']] = [
                            'counted_qty' => $itemInput['counted_qty'] !== null ? round((float) $itemInput['counted_qty'], 6) : null,
                            'notes' => $itemInput['notes'] ?? null,
                        ];
                    }
                }
            }

            foreach ($ingredients as $ing) {
                $bal = $balances->get($ing->id);
                $systemQty = $bal !== null ? round((float) $bal->on_hand_qty, 6) : round((float) $ing->current_stock, 6);
                $provided = $countedMap[$ing->id] ?? null;
                $countedQty = $provided !== null ? $provided['counted_qty'] : null;
                $varianceQty = $countedQty !== null ? round($countedQty - $systemQty, 6) : null;
                $unitCost = $ing->average_unit_cost !== null ? (float) $ing->average_unit_cost : null;
                $varianceCost = ($varianceQty !== null && $unitCost !== null) ? round($varianceQty * $unitCost, 2) : null;

                StockCountItem::query()->create([
                    'stock_count_id' => $count->id,
                    'ingredient_id' => $ing->id,
                    'unit_id' => $ing->base_unit_id,
                    'system_qty' => $systemQty,
                    'counted_qty' => $countedQty,
                    'variance_qty' => $varianceQty,
                    'unit_cost_snapshot' => $unitCost,
                    'variance_cost' => $varianceCost,
                    'notes' => $provided['notes'] ?? null,
                ]);
            }

            return $this->getDetail($actor, $count->refresh());
        });
    }

    /**
     * Update physical counted quantities on a DRAFT stock count.
     *
     * @param  array<int, array<string, mixed>>  $itemsInput
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateCountItems(User $actor, StockCount $stockCount, array $itemsInput): StockCount
    {
        $stockCount->loadMissing('restaurant');
        $this->permissions->authorize($actor, $stockCount->restaurant, StaffPermission::InventoryCount);

        return DB::transaction(function () use ($actor, $stockCount, $itemsInput): StockCount {
            /** @var StockCount $locked */
            $locked = StockCount::query()->whereKey($stockCount->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== StockCountStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => ['Counted quantities can only be edited on DRAFT stock counts.'],
                ]);
            }

            $existingItems = StockCountItem::query()
                ->where('stock_count_id', $locked->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $byIngredient = $existingItems->keyBy('ingredient_id');

            foreach ($itemsInput as $index => $line) {
                /** @var ?StockCountItem $row */
                $row = ! empty($line['id'])
                    ? $existingItems->get((int) $line['id'])
                    : (! empty($line['ingredient_id']) ? $byIngredient->get((int) $line['ingredient_id']) : null);

                if ($row === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}" => ['Stock count line item not found.'],
                    ]);
                }

                $counted = array_key_exists('counted_qty', $line) && $line['counted_qty'] !== null && $line['counted_qty'] !== ''
                    ? round((float) $line['counted_qty'], 6)
                    : null;

                if ($counted !== null && $counted < 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.counted_qty" => ['Counted quantity cannot be negative.'],
                    ]);
                }

                $variance = $counted !== null ? round($counted - (float) $row->system_qty, 6) : null;
                $varianceCost = ($variance !== null && $row->unit_cost_snapshot !== null)
                    ? round($variance * (float) $row->unit_cost_snapshot, 2)
                    : null;

                $row->update([
                    'counted_qty' => $counted,
                    'variance_qty' => $variance,
                    'variance_cost' => $varianceCost,
                    'notes' => array_key_exists('notes', $line) ? (filled($line['notes']) ? trim((string) $line['notes']) : null) : $row->notes,
                ]);
            }

            return $this->getDetail($actor, $locked->refresh());
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function submitCount(User $actor, StockCount $stockCount): StockCount
    {
        $stockCount->loadMissing('restaurant');
        $this->permissions->authorize($actor, $stockCount->restaurant, StaffPermission::InventoryCount);

        return DB::transaction(function () use ($actor, $stockCount): StockCount {
            $locked = StockCount::query()->whereKey($stockCount->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== StockCountStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => ["Only DRAFT stock counts can be submitted (current: {$locked->status->value})."],
                ]);
            }

            $uncounted = $locked->items()->whereNull('counted_qty')->exists();
            if ($uncounted) {
                throw ValidationException::withMessages([
                    'items' => ['All items in the stock count must have a physical counted quantity before submitting.'],
                ]);
            }

            $locked->update([
                'status' => StockCountStatus::Submitted->value,
                'submitted_by_user_id' => $actor->id,
                'submitted_at' => now(),
            ]);

            return $this->getDetail($actor, $locked->refresh());
        });
    }

    /**
     * Approve and optionally apply stock count variances atomically (prevents double application).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function approveAndApplyCount(User $actor, StockCount $stockCount, bool $applyImmediately = true): StockCount
    {
        $stockCount->loadMissing('restaurant');
        $this->permissions->authorize($actor, $stockCount->restaurant, StaffPermission::InventoryCountApprove);

        return DB::transaction(function () use ($actor, $stockCount, $applyImmediately): StockCount {
            /** @var StockCount $locked */
            $locked = StockCount::query()->whereKey($stockCount->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === StockCountStatus::Applied) {
                throw ValidationException::withMessages([
                    'status' => ['This stock count has already been applied to the inventory ledger.'],
                ]);
            }

            if (! in_array($locked->status, [StockCountStatus::Submitted, StockCountStatus::Approved], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Stock count must be SUBMITTED or APPROVED before applying (current: {$locked->status->value})."],
                ]);
            }

            if ($locked->status === StockCountStatus::Submitted) {
                $locked->update([
                    'status' => StockCountStatus::Approved->value,
                    'approved_by_user_id' => $actor->id,
                    'approved_at' => now(),
                ]);
            }

            if (! $applyImmediately) {
                return $this->getDetail($actor, $locked->refresh());
            }

            $items = StockCountItem::query()
                ->where('stock_count_id', $locked->id)
                ->with('ingredient')
                ->lockForUpdate()
                ->get();

            foreach ($items as $item) {
                if ($item->counted_qty === null) {
                    continue;
                }
                $variance = round((float) $item->variance_qty, 6);
                if (abs($variance) < 0.000001) {
                    continue;
                }

                $txType = $variance > 0
                    ? InventoryTransactionType::StockAdjustmentIn
                    : InventoryTransactionType::StockAdjustmentOut;

                $this->ledger->recordMovement($actor, [
                    'restaurant_id' => $locked->restaurant_id,
                    'ingredient_id' => $item->ingredient_id,
                    'inventory_location_id' => $locked->inventory_location_id,
                    'transaction_type' => $txType,
                    'input_quantity' => abs($variance),
                    'input_unit_id' => $item->unit_id,
                    'reference_type' => 'stock_count',
                    'reference_id' => $locked->id,
                    'reference_number' => $locked->count_number,
                    'idempotency_key' => "stock_count:{$locked->id}:item:{$item->id}",
                    'notes' => "Physical stock count variance applied ({$locked->count_number})",
                    'allow_override' => true,
                    'override_reason' => "Physical stock count reconciliation ({$locked->count_number})",
                ]);
            }

            $locked->update([
                'status' => StockCountStatus::Applied->value,
                'applied_by_user_id' => $actor->id,
                'applied_at' => now(),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'inventory.stock_count_applied',
                entityType: 'stock_count',
                entityId: $locked->id,
                previousState: ['status' => StockCountStatus::Approved->value],
                newState: ['status' => StockCountStatus::Applied->value],
                requestReference: $locked->count_number,
            );

            return $this->getDetail($actor, $locked->refresh());
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function rejectCount(User $actor, StockCount $stockCount, string $reason): StockCount
    {
        $stockCount->loadMissing('restaurant');
        $this->permissions->authorize($actor, $stockCount->restaurant, StaffPermission::InventoryCountApprove);

        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => ['Rejection reason is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $stockCount, $reason): StockCount {
            $locked = StockCount::query()->whereKey($stockCount->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [StockCountStatus::Draft, StockCountStatus::Submitted], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot reject a stock count with status {$locked->status->value}."],
                ]);
            }

            $locked->update([
                'status' => StockCountStatus::Rejected->value,
                'rejected_by_user_id' => $actor->id,
                'rejected_at' => now(),
                'rejection_reason' => trim($reason),
            ]);

            return $this->getDetail($actor, $locked->refresh());
        });
    }
}
