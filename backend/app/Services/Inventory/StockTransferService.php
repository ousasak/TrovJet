<?php

namespace App\Services\Inventory;

use App\Enums\Auth\StaffPermission;
use App\Enums\Auth\UserRole;
use App\Enums\Inventory\InventoryTransactionType;
use App\Enums\Inventory\StockTransferStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\IngredientCategory;
use App\Models\Inventory\InventoryLocation;
use App\Models\Inventory\StockTransfer;
use App\Models\Inventory\StockTransferItem;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockTransferService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly UnitConversionService $units,
        private readonly InventoryLedgerService $ledger,
        private readonly IngredientService $ingredients,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function paginateTransfers(User $actor, array $filters = []): LengthAwarePaginator
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryView, StaffPermission::InventoryTransfer);

        $query = StockTransfer::query()
            ->where(function ($q) use ($restaurant): void {
                $q->where('from_restaurant_id', $restaurant->id)
                    ->orWhere('to_restaurant_id', $restaurant->id);
            })
            ->with([
                'fromRestaurant:id,slug,name',
                'toRestaurant:id,slug,name',
                'fromLocation:id,code,name',
                'toLocation:id,code,name',
                'items.fromIngredient:id,sku,name',
                'items.unit:id,code,name',
                'createdBy:id,name',
            ])
            ->latest('created_at')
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
    public function getDetail(User $actor, StockTransfer $transfer): StockTransfer
    {
        $transfer->loadMissing(['fromRestaurant', 'toRestaurant']);
        $this->authorizeTransferAccess($actor, $transfer->fromRestaurant, $transfer->toRestaurant, StaffPermission::InventoryView);

        return $transfer->load([
            'fromRestaurant:id,slug,name',
            'toRestaurant:id,slug,name',
            'fromLocation',
            'toLocation',
            'items.fromIngredient.baseUnit',
            'items.toIngredient.baseUnit',
            'items.unit',
            'createdBy:id,name',
            'approvedBy:id,name',
            'dispatchedBy:id,name',
            'receivedBy:id,name',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createTransfer(User $actor, array $payload): StockTransfer
    {
        $fromRestaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $toRestaurant = ! empty($payload['to_restaurant_id'])
            ? Restaurant::query()->findOrFail((int) $payload['to_restaurant_id'])
            : $fromRestaurant;

        $this->authorizeTransferAccess($actor, $fromRestaurant, $toRestaurant, StaffPermission::InventoryTransfer);

        $fromLocationId = ! empty($payload['from_location_id'])
            ? (int) $payload['from_location_id']
            : $this->ledger->ensureDefaultLocation($fromRestaurant)->id;

        $toLocationId = ! empty($payload['to_location_id'])
            ? (int) $payload['to_location_id']
            : $this->ledger->ensureDefaultLocation($toRestaurant)->id;

        if ($fromLocationId === $toLocationId) {
            throw ValidationException::withMessages([
                'to_location_id' => ['Source and destination inventory locations must be different.'],
            ]);
        }

        if (! InventoryLocation::query()->where('restaurant_id', $fromRestaurant->id)->where('id', $fromLocationId)->exists()) {
            throw ValidationException::withMessages([
                'from_location_id' => ['Source location does not belong to the source branch.'],
            ]);
        }
        if (! InventoryLocation::query()->where('restaurant_id', $toRestaurant->id)->where('id', $toLocationId)->exists()) {
            throw ValidationException::withMessages([
                'to_location_id' => ['Destination location does not belong to the destination branch.'],
            ]);
        }

        $itemsInput = $payload['items'] ?? [];
        if (! is_array($itemsInput) || $itemsInput === []) {
            throw ValidationException::withMessages([
                'items' => ['At least one transfer item is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $fromRestaurant, $toRestaurant, $fromLocationId, $toLocationId, $itemsInput, $payload): StockTransfer {
            $transfer = StockTransfer::query()->create([
                'transfer_number' => 'TRF-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                'from_restaurant_id' => $fromRestaurant->id,
                'to_restaurant_id' => $toRestaurant->id,
                'from_location_id' => $fromLocationId,
                'to_location_id' => $toLocationId,
                'status' => StockTransferStatus::Draft->value,
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                'created_by_user_id' => $actor->id,
            ]);

            foreach ($itemsInput as $index => $line) {
                $fromIng = Ingredient::query()
                    ->where('restaurant_id', $fromRestaurant->id)
                    ->find((int) ($line['from_ingredient_id'] ?? $line['ingredient_id'] ?? 0));

                if ($fromIng === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.from_ingredient_id" => ['Source ingredient does not belong to the source branch.'],
                    ]);
                }

                $toIngId = null;
                if ($fromRestaurant->id === $toRestaurant->id) {
                    $toIngId = $fromIng->id;
                } elseif (! empty($line['to_ingredient_id'])) {
                    $toIng = Ingredient::query()->where('restaurant_id', $toRestaurant->id)->find((int) $line['to_ingredient_id']);
                    if ($toIng === null) {
                        throw ValidationException::withMessages([
                            "items.{$index}.to_ingredient_id" => ['Destination ingredient does not belong to the destination branch.'],
                        ]);
                    }
                    $toIngId = $toIng->id;
                } else {
                    $toIngId = Ingredient::query()
                        ->where('restaurant_id', $toRestaurant->id)
                        ->whereRaw('LOWER(sku) = ?', [strtolower($fromIng->sku)])
                        ->value('id');
                }

                $unitId = ! empty($line['unit_id']) ? (int) $line['unit_id'] : (int) $fromIng->base_unit_id;
                $this->units->resolveConversionFactor($unitId, (int) $fromIng->base_unit_id, $fromIng);

                $qty = round((float) ($line['requested_qty'] ?? $line['quantity'] ?? 0), 6);
                if ($qty <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.requested_qty" => ['Transfer quantity must be greater than zero.'],
                    ]);
                }

                StockTransferItem::query()->create([
                    'stock_transfer_id' => $transfer->id,
                    'from_ingredient_id' => $fromIng->id,
                    'to_ingredient_id' => $toIngId,
                    'unit_id' => $unitId,
                    'requested_qty' => $qty,
                    'unit_cost_snapshot' => $fromIng->average_unit_cost,
                ]);
            }

            if (filter_var($payload['submit_immediately'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $transfer->update([
                    'status' => StockTransferStatus::Submitted->value,
                    'submitted_by_user_id' => $actor->id,
                    'submitted_at' => now(),
                ]);
            }

            return $this->getDetail($actor, $transfer->refresh());
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function transition(User $actor, StockTransfer $transfer, string $action, array $payload = []): StockTransfer
    {
        $transfer->loadMissing(['fromRestaurant', 'toRestaurant']);
        $this->authorizeTransferAccess($actor, $transfer->fromRestaurant, $transfer->toRestaurant, StaffPermission::InventoryTransfer);

        return DB::transaction(function () use ($actor, $transfer, $action, $payload): StockTransfer {
            /** @var StockTransfer $locked */
            $locked = StockTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if ($action === 'submit') {
                if ($locked->status !== StockTransferStatus::Draft) {
                    throw ValidationException::withMessages(['status' => ['Only DRAFT transfers can be submitted.']]);
                }
                $locked->update([
                    'status' => StockTransferStatus::Submitted->value,
                    'submitted_by_user_id' => $actor->id,
                    'submitted_at' => now(),
                ]);
            } elseif ($action === 'approve') {
                if (! $this->scope->isManagerOrAbove($actor) && ! $actor->hasPermission(StaffPermission::InventoryAdjust)) {
                    throw new AuthorizationException('Manager or inventory approval permission required to approve stock transfers.');
                }
                if ($locked->status !== StockTransferStatus::Submitted) {
                    throw ValidationException::withMessages(['status' => ['Only SUBMITTED transfers can be approved.']]);
                }
                $locked->update([
                    'status' => StockTransferStatus::Approved->value,
                    'approved_by_user_id' => $actor->id,
                    'approved_at' => now(),
                ]);
            } elseif ($action === 'dispatch') {
                if ($locked->status !== StockTransferStatus::Approved) {
                    throw ValidationException::withMessages(['status' => ['Only APPROVED transfers can be dispatched.']]);
                }

                $items = StockTransferItem::query()->where('stock_transfer_id', $locked->id)->with('fromIngredient')->lockForUpdate()->get();
                $dispatchedInputMap = [];
                foreach (($payload['items'] ?? []) as $row) {
                    if (isset($row['id'], $row['dispatched_qty'])) {
                        $dispatchedInputMap[(int) $row['id']] = round((float) $row['dispatched_qty'], 6);
                    }
                }

                foreach ($items as $item) {
                    $qty = $dispatchedInputMap[$item->id] ?? (float) $item->requested_qty;
                    if ($qty <= 0) {
                        continue;
                    }
                    $tx = $this->ledger->recordMovement($actor, [
                        'restaurant_id' => $locked->from_restaurant_id,
                        'ingredient_id' => $item->from_ingredient_id,
                        'inventory_location_id' => $locked->from_location_id,
                        'transaction_type' => InventoryTransactionType::StockTransferOut,
                        'input_quantity' => $qty,
                        'input_unit_id' => $item->unit_id,
                        'reference_type' => 'stock_transfer',
                        'reference_id' => $locked->id,
                        'reference_number' => $locked->transfer_number,
                        'idempotency_key' => "transfer_out:{$locked->id}:item:{$item->id}",
                        'notes' => "Dispatched stock transfer {$locked->transfer_number}",
                    ]);

                    $item->update([
                        'dispatched_qty' => $qty,
                        'unit_cost_snapshot' => $tx->unit_cost ?? $item->unit_cost_snapshot,
                    ]);
                }

                $locked->update([
                    'status' => StockTransferStatus::Dispatched->value,
                    'dispatched_by_user_id' => $actor->id,
                    'dispatched_at' => now(),
                ]);
            } elseif ($action === 'receive') {
                if ($locked->status !== StockTransferStatus::Dispatched) {
                    throw ValidationException::withMessages(['status' => ['Only DISPATCHED transfers can be received.']]);
                }

                $items = StockTransferItem::query()->where('stock_transfer_id', $locked->id)->with(['fromIngredient.category'])->lockForUpdate()->get();
                $receivedInputMap = [];
                foreach (($payload['items'] ?? []) as $row) {
                    if (isset($row['id'])) {
                        $receivedInputMap[(int) $row['id']] = [
                            'received_qty' => isset($row['received_qty']) ? round((float) $row['received_qty'], 6) : null,
                            'discrepancy_note' => $row['discrepancy_note'] ?? null,
                        ];
                    }
                }

                foreach ($items as $item) {
                    $spec = $receivedInputMap[$item->id] ?? null;
                    $qty = ($spec !== null && $spec['received_qty'] !== null) ? $spec['received_qty'] : (float) $item->dispatched_qty;
                    if ($qty < 0) {
                        throw ValidationException::withMessages(['items' => ['Received quantity cannot be negative.']]);
                    }

                    $toIngredientId = $item->to_ingredient_id ?: $this->resolveOrCreateDestinationIngredient($locked->to_restaurant_id, $item->fromIngredient);
                    $item->update([
                        'to_ingredient_id' => $toIngredientId,
                        'received_qty' => $qty,
                        'discrepancy_note' => $spec['discrepancy_note'] ?? ($qty !== (float) $item->dispatched_qty ? 'Received quantity differed from dispatched quantity' : null),
                    ]);

                    if ($qty > 0) {
                        $this->ledger->recordMovement($actor, [
                            'restaurant_id' => $locked->to_restaurant_id,
                            'ingredient_id' => $toIngredientId,
                            'inventory_location_id' => $locked->to_location_id,
                            'transaction_type' => InventoryTransactionType::StockTransferIn,
                            'input_quantity' => $qty,
                            'input_unit_id' => $item->unit_id,
                            'unit_cost_per_base' => $item->unit_cost_snapshot,
                            'reference_type' => 'stock_transfer',
                            'reference_id' => $locked->id,
                            'reference_number' => $locked->transfer_number,
                            'idempotency_key' => "transfer_in:{$locked->id}:item:{$item->id}",
                            'notes' => "Received stock transfer {$locked->transfer_number}",
                        ]);
                    }
                }

                $locked->update([
                    'status' => StockTransferStatus::Received->value,
                    'received_by_user_id' => $actor->id,
                    'received_at' => now(),
                    'discrepancy_notes' => filled($payload['discrepancy_notes'] ?? null) ? trim((string) $payload['discrepancy_notes']) : $locked->discrepancy_notes,
                ]);
            } elseif ($action === 'cancel') {
                if (! in_array($locked->status, [StockTransferStatus::Draft, StockTransferStatus::Submitted, StockTransferStatus::Approved], true)) {
                    throw ValidationException::withMessages(['status' => ['Cannot cancel a transfer after it has been dispatched.']]);
                }
                $locked->update([
                    'status' => StockTransferStatus::Cancelled->value,
                    'cancelled_by_user_id' => $actor->id,
                    'cancelled_at' => now(),
                ]);
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->from_restaurant_id,
                action: "inventory.transfer_{$action}",
                entityType: 'stock_transfer',
                entityId: $locked->id,
                previousState: null,
                newState: ['status' => $locked->status instanceof StockTransferStatus ? $locked->status->value : (string) $locked->status],
                requestReference: $locked->transfer_number,
            );

            return $this->getDetail($actor, $locked->refresh());
        });
    }

    private function resolveOrCreateDestinationIngredient(int $toRestaurantId, Ingredient $source): int
    {
        $existing = Ingredient::query()
            ->where('restaurant_id', $toRestaurantId)
            ->whereRaw('LOWER(sku) = ?', [strtolower($source->sku)])
            ->first();

        if ($existing !== null) {
            return $existing->id;
        }

        $destRest = Restaurant::query()->findOrFail($toRestaurantId);
        $this->ingredients->ensureDefaultCategories($destRest);
        $destLoc = $this->ledger->ensureDefaultLocation($destRest);

        $cat = IngredientCategory::query()
            ->where('restaurant_id', $toRestaurantId)
            ->where('code', $source->category?->code ?? 'other')
            ->first()
            ?? IngredientCategory::query()->where('restaurant_id', $toRestaurantId)->firstOrFail();

        $created = Ingredient::query()->create([
            'restaurant_id' => $toRestaurantId,
            'ingredient_category_id' => $cat->id,
            'sku' => $source->sku,
            'name' => $source->name,
            'name_en' => $source->name_en,
            'name_km' => $source->name_km,
            'base_unit_id' => $source->base_unit_id,
            'purchase_unit_id' => $source->purchase_unit_id,
            'default_location_id' => $destLoc->id,
            'minimum_stock' => $source->minimum_stock,
            'reorder_level' => $source->reorder_level,
            'average_unit_cost' => $source->average_unit_cost,
            'status' => 'ACTIVE',
        ]);

        return $created->id;
    }

    /**
     * @throws AuthorizationException
     */
    private function authorizeTransferAccess(User $actor, Restaurant $from, Restaurant $to, StaffPermission $permission): void
    {
        $this->permissions->authorize($actor, $from, $permission);
        if ($from->id !== $to->id) {
            if ($actor->role === UserRole::RestaurantStaff) {
                throw new AuthorizationException('Branch staff cannot authorize cross-branch transfers.');
            }
            $this->permissions->authorize($actor, $to, $permission);
        }
    }
}
