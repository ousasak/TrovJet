<?php

namespace App\Services\Inventory;

use App\Enums\Auth\StaffPermission;
use App\Enums\Inventory\DiscrepancyType;
use App\Enums\Inventory\InventoryTransactionType;
use App\Enums\Inventory\PurchaseOrderStatus;
use App\Enums\Inventory\SupplierStatus;
use App\Models\Auth\User;
use App\Models\Inventory\GoodsReceipt;
use App\Models\Inventory\GoodsReceiptItem;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\InventoryLocation;
use App\Models\Inventory\MeasurementUnit;
use App\Models\Inventory\PurchaseOrder;
use App\Models\Inventory\PurchaseOrderItem;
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

class PurchasingService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly UnitConversionService $units,
        private readonly InventoryLedgerService $ledger,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException
     */
    public function paginatePurchaseOrders(User $actor, array $filters = []): LengthAwarePaginator
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::PurchaseView);

        $query = PurchaseOrder::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['supplier:id,code,name', 'location:id,code,name', 'createdBy:id,name', 'approvedBy:id,name'])
            ->withCount(['items', 'receipts'])
            ->latest('order_date')
            ->latest('id');

        if (! empty($filters['status'])) {
            $query->where('status', strtoupper((string) $filters['status']));
        }
        if (! empty($filters['supplier_id'])) {
            $query->where('supplier_id', (int) $filters['supplier_id']);
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('order_date', '>=', (string) $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('order_date', '<=', (string) $filters['date_to']);
        }
        if (! empty($filters['q'])) {
            $escaped = addcslashes(trim((string) $filters['q']), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function ($b) use ($operator, $pattern): void {
                $b->where('po_number', $operator, $pattern)
                    ->orWhereHas('supplier', fn ($sq) => $sq->where('name', $operator, $pattern));
            });
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        return $query->paginate(perPage: $perPage, page: $page);
    }

    /**
     * @throws AuthorizationException
     */
    public function getDetail(User $actor, PurchaseOrder $po): PurchaseOrder
    {
        $po->loadMissing('restaurant');
        $this->permissions->authorize($actor, $po->restaurant, StaffPermission::PurchaseView);

        return $po->load([
            'supplier',
            'location',
            'items.ingredient.baseUnit',
            'items.purchaseUnit',
            'receipts.items.ingredient.baseUnit',
            'receipts.items.purchaseUnit',
            'receipts.receivedBy:id,name',
            'createdBy:id,name',
            'submittedBy:id,name',
            'approvedBy:id,name',
            'rejectedBy:id,name',
            'cancelledBy:id,name',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createPurchaseOrder(User $actor, array $payload): PurchaseOrder
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::PurchaseCreate);
        $defaultLocation = $this->ledger->ensureDefaultLocation($restaurant);

        $supplier = Supplier::query()
            ->where('restaurant_id', $restaurant->id)
            ->find((int) $payload['supplier_id']);

        if ($supplier === null || $supplier->status === SupplierStatus::Archived) {
            throw ValidationException::withMessages([
                'supplier_id' => ['Selected supplier is invalid or archived.'],
            ]);
        }

        $locationId = ! empty($payload['inventory_location_id'])
            ? (int) $payload['inventory_location_id']
            : $defaultLocation->id;

        if (! InventoryLocation::query()->where('restaurant_id', $restaurant->id)->where('id', $locationId)->exists()) {
            throw ValidationException::withMessages([
                'inventory_location_id' => ['Selected inventory location does not belong to this restaurant.'],
            ]);
        }

        $itemsInput = $payload['items'] ?? [];
        if (! is_array($itemsInput) || $itemsInput === []) {
            throw ValidationException::withMessages([
                'items' => ['At least one purchase order item is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $restaurant, $supplier, $locationId, $payload, $itemsInput): PurchaseOrder {
            $po = PurchaseOrder::query()->create([
                'po_number' => 'PO-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                'restaurant_id' => $restaurant->id,
                'supplier_id' => $supplier->id,
                'inventory_location_id' => $locationId,
                'status' => PurchaseOrderStatus::Draft->value,
                'order_date' => $payload['order_date'] ?? now('Asia/Phnom_Penh')->toDateString(),
                'expected_date' => $payload['expected_date'] ?? null,
                'discount_amount' => round((float) ($payload['discount_amount'] ?? 0), 2),
                'additional_charges' => round((float) ($payload['additional_charges'] ?? 0), 2),
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                'created_by_user_id' => $actor->id,
            ]);

            $subtotal = $this->syncItemsAndTotals($po, $itemsInput);

            $discount = min((float) $po->discount_amount, $subtotal);
            $charges = (float) $po->additional_charges;
            $total = round(max($subtotal - $discount, 0) + $charges, 2);

            $po->update([
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'total_amount' => $total,
            ]);

            if (filter_var($payload['submit_immediately'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $po->update([
                    'status' => PurchaseOrderStatus::Submitted->value,
                    'submitted_by_user_id' => $actor->id,
                    'submitted_at' => now(),
                ]);
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'purchase_order.created',
                entityType: 'purchase_order',
                entityId: $po->id,
                previousState: null,
                newState: ['poNumber' => $po->po_number, 'status' => $po->status instanceof PurchaseOrderStatus ? $po->status->value : (string) $po->status, 'totalAmount' => $po->total_amount],
                requestReference: $po->po_number,
            );

            return $this->getDetail($actor, $po->refresh());
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updatePurchaseOrder(User $actor, PurchaseOrder $po, array $payload): PurchaseOrder
    {
        $po->loadMissing('restaurant');
        $this->permissions->authorize($actor, $po->restaurant, StaffPermission::PurchaseCreate);

        return DB::transaction(function () use ($actor, $po, $payload): PurchaseOrder {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PurchaseOrderStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => ['Only DRAFT purchase orders can be edited.'],
                ]);
            }

            if (! empty($payload['supplier_id'])) {
                $supplier = Supplier::query()->where('restaurant_id', $locked->restaurant_id)->find((int) $payload['supplier_id']);
                if ($supplier === null) {
                    throw ValidationException::withMessages([
                        'supplier_id' => ['Selected supplier does not belong to this restaurant.'],
                    ]);
                }
                $locked->supplier_id = $supplier->id;
            }

            if (! empty($payload['inventory_location_id'])) {
                $locExists = InventoryLocation::query()->where('restaurant_id', $locked->restaurant_id)->where('id', (int) $payload['inventory_location_id'])->exists();
                if (! $locExists) {
                    throw ValidationException::withMessages([
                        'inventory_location_id' => ['Invalid location.'],
                    ]);
                }
                $locked->inventory_location_id = (int) $payload['inventory_location_id'];
            }

            if (isset($payload['order_date'])) {
                $locked->order_date = $payload['order_date'];
            }
            if (array_key_exists('expected_date', $payload)) {
                $locked->expected_date = $payload['expected_date'];
            }
            if (array_key_exists('notes', $payload)) {
                $locked->notes = filled($payload['notes']) ? trim((string) $payload['notes']) : null;
            }

            $discount = isset($payload['discount_amount']) ? round((float) $payload['discount_amount'], 2) : (float) $locked->discount_amount;
            $charges = isset($payload['additional_charges']) ? round((float) $payload['additional_charges'], 2) : (float) $locked->additional_charges;

            if (isset($payload['items']) && is_array($payload['items'])) {
                if ($payload['items'] === []) {
                    throw ValidationException::withMessages([
                        'items' => ['At least one item is required on a purchase order.'],
                    ]);
                }
                $locked->items()->delete();
                $subtotal = $this->syncItemsAndTotals($locked, $payload['items']);
            } else {
                $subtotal = round((float) $locked->items()->sum('line_total'), 2);
            }

            $discount = min($discount, $subtotal);
            $locked->subtotal = $subtotal;
            $locked->discount_amount = $discount;
            $locked->additional_charges = $charges;
            $locked->total_amount = round(max($subtotal - $discount, 0) + $charges, 2);
            $locked->save();

            return $this->getDetail($actor, $locked->refresh());
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function submitPurchaseOrder(User $actor, PurchaseOrder $po): PurchaseOrder
    {
        $po->loadMissing('restaurant');
        $this->permissions->authorize($actor, $po->restaurant, StaffPermission::PurchaseCreate);

        return DB::transaction(function () use ($actor, $po): PurchaseOrder {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PurchaseOrderStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => ["Only DRAFT purchase orders can be submitted (current: {$locked->status->value})."],
                ]);
            }

            if (! $locked->items()->exists()) {
                throw ValidationException::withMessages([
                    'items' => ['Cannot submit an empty purchase order.'],
                ]);
            }

            $locked->update([
                'status' => PurchaseOrderStatus::Submitted->value,
                'submitted_by_user_id' => $actor->id,
                'submitted_at' => now(),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'purchase_order.submitted',
                entityType: 'purchase_order',
                entityId: $locked->id,
                previousState: ['status' => PurchaseOrderStatus::Draft->value],
                newState: ['status' => PurchaseOrderStatus::Submitted->value],
                requestReference: $locked->po_number,
            );

            return $this->getDetail($actor, $locked->refresh());
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function approvePurchaseOrder(User $actor, PurchaseOrder $po, ?string $notes = null): PurchaseOrder
    {
        $po->loadMissing('restaurant');
        $this->permissions->authorize($actor, $po->restaurant, StaffPermission::PurchaseApprove);

        return DB::transaction(function () use ($actor, $po, $notes): PurchaseOrder {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PurchaseOrderStatus::Submitted) {
                throw ValidationException::withMessages([
                    'status' => ["Only SUBMITTED purchase orders can be approved (current: {$locked->status->value})."],
                ]);
            }

            $locked->update([
                'status' => PurchaseOrderStatus::Approved->value,
                'approved_by_user_id' => $actor->id,
                'approved_at' => now(),
                'notes' => filled($notes) ? trim($notes) : $locked->notes,
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'purchase_order.approved',
                entityType: 'purchase_order',
                entityId: $locked->id,
                previousState: ['status' => PurchaseOrderStatus::Submitted->value],
                newState: ['status' => PurchaseOrderStatus::Approved->value],
                reason: $notes,
                requestReference: $locked->po_number,
            );

            return $this->getDetail($actor, $locked->refresh());
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function rejectPurchaseOrder(User $actor, PurchaseOrder $po, string $reason): PurchaseOrder
    {
        $po->loadMissing('restaurant');
        $this->permissions->authorize($actor, $po->restaurant, StaffPermission::PurchaseApprove);

        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => ['Rejection reason is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $po, $reason): PurchaseOrder {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PurchaseOrderStatus::Submitted) {
                throw ValidationException::withMessages([
                    'status' => ["Only SUBMITTED purchase orders can be rejected (current: {$locked->status->value})."],
                ]);
            }

            $locked->update([
                'status' => PurchaseOrderStatus::Rejected->value,
                'rejected_by_user_id' => $actor->id,
                'rejected_at' => now(),
                'rejection_reason' => trim($reason),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'purchase_order.rejected',
                entityType: 'purchase_order',
                entityId: $locked->id,
                previousState: ['status' => PurchaseOrderStatus::Submitted->value],
                newState: ['status' => PurchaseOrderStatus::Rejected->value],
                reason: trim($reason),
                requestReference: $locked->po_number,
            );

            return $this->getDetail($actor, $locked->refresh());
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function cancelPurchaseOrder(User $actor, PurchaseOrder $po, string $reason): PurchaseOrder
    {
        $po->loadMissing('restaurant');
        $this->permissions->authorize($actor, $po->restaurant, StaffPermission::PurchaseCreate, StaffPermission::PurchaseApprove);

        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => ['Cancellation reason is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $po, $reason): PurchaseOrder {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Submitted, PurchaseOrderStatus::Approved], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot cancel a purchase order with status {$locked->status->value}."],
                ]);
            }

            if ($locked->receipts()->exists()) {
                throw ValidationException::withMessages([
                    'status' => ['Cannot cancel a purchase order that already has goods receipts. Close it instead.'],
                ]);
            }

            $prev = $locked->status->value;
            $locked->update([
                'status' => PurchaseOrderStatus::Cancelled->value,
                'cancelled_by_user_id' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => trim($reason),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'purchase_order.cancelled',
                entityType: 'purchase_order',
                entityId: $locked->id,
                previousState: ['status' => $prev],
                newState: ['status' => PurchaseOrderStatus::Cancelled->value],
                reason: trim($reason),
                requestReference: $locked->po_number,
            );

            return $this->getDetail($actor, $locked->refresh());
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function closePurchaseOrder(User $actor, PurchaseOrder $po, ?string $notes = null): PurchaseOrder
    {
        $po->loadMissing('restaurant');
        $this->permissions->authorize($actor, $po->restaurant, StaffPermission::PurchaseApprove);

        return DB::transaction(function () use ($actor, $po, $notes): PurchaseOrder {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [PurchaseOrderStatus::PartiallyReceived, PurchaseOrderStatus::Received], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Only partially or fully received purchase orders can be closed (current: {$locked->status->value})."],
                ]);
            }

            $prev = $locked->status->value;
            $locked->update([
                'status' => PurchaseOrderStatus::Closed->value,
                'closed_at' => now(),
                'notes' => filled($notes) ? trim($notes) : $locked->notes,
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'purchase_order.closed',
                entityType: 'purchase_order',
                entityId: $locked->id,
                previousState: ['status' => $prev],
                newState: ['status' => PurchaseOrderStatus::Closed->value],
                reason: $notes,
                requestReference: $locked->po_number,
            );

            return $this->getDetail($actor, $locked->refresh());
        });
    }

    /**
     * Receive goods against an approved/partially-received Purchase Order.
     * Supports partial receiving, discrepancy handling, unit conversion, and moving weighted-average cost.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function receiveGoods(User $actor, PurchaseOrder $po, array $payload): GoodsReceipt
    {
        $po->loadMissing('restaurant');
        $this->permissions->authorize($actor, $po->restaurant, StaffPermission::PurchaseReceive);

        $idempotencyKey = filled($payload['idempotency_key'] ?? null)
            ? trim((string) $payload['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = GoodsReceipt::query()
                ->where('idempotency_key', $idempotencyKey)
                ->with(['items.ingredient.baseUnit', 'items.purchaseUnit', 'purchaseOrder', 'supplier', 'location', 'receivedBy:id,name'])
                ->first();

            if ($existing !== null) {
                if ((int) $existing->purchase_order_id !== (int) $po->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Idempotency key belongs to another purchase order receipt.'],
                    ]);
                }

                return $existing;
            }
        }

        $itemsInput = $payload['items'] ?? [];
        if (! is_array($itemsInput) || $itemsInput === []) {
            throw ValidationException::withMessages([
                'items' => ['At least one received item line is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $po, $payload, $itemsInput, $idempotencyKey): GoodsReceipt {
            if ($idempotencyKey !== null) {
                $existingInTx = GoodsReceipt::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();
                if ($existingInTx !== null) {
                    return $existingInTx->load(['items.ingredient.baseUnit', 'items.purchaseUnit', 'purchaseOrder', 'supplier', 'location', 'receivedBy:id,name']);
                }
            }

            /** @var PurchaseOrder $lockedPo */
            $lockedPo = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if (! $lockedPo->status->canReceive()) {
                throw ValidationException::withMessages([
                    'status' => ["Goods can only be received on APPROVED or PARTIALLY_RECEIVED purchase orders (current: {$lockedPo->status->value})."],
                ]);
            }

            $locationId = ! empty($payload['inventory_location_id'])
                ? (int) $payload['inventory_location_id']
                : $lockedPo->inventory_location_id;

            if (! InventoryLocation::query()->where('restaurant_id', $lockedPo->restaurant_id)->where('id', $locationId)->exists()) {
                throw ValidationException::withMessages([
                    'inventory_location_id' => ['Selected receiving location does not belong to this restaurant.'],
                ]);
            }

            $allowOverReceipt = filter_var($payload['allow_over_receipt'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($allowOverReceipt) {
                $this->permissions->authorize($actor, $lockedPo->restaurant, StaffPermission::PurchaseApprove, StaffPermission::InventoryOverride);
            }

            $poItems = PurchaseOrderItem::query()
                ->where('purchase_order_id', $lockedPo->id)
                ->with(['ingredient.baseUnit', 'purchaseUnit'])
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $receipt = GoodsReceipt::query()->create([
                'receipt_number' => 'GRN-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                'restaurant_id' => $lockedPo->restaurant_id,
                'purchase_order_id' => $lockedPo->id,
                'supplier_id' => $lockedPo->supplier_id,
                'inventory_location_id' => $locationId,
                'idempotency_key' => $idempotencyKey,
                'received_at' => $payload['received_at'] ?? now(),
                'supplier_invoice_number' => filled($payload['supplier_invoice_number'] ?? null) ? trim((string) $payload['supplier_invoice_number']) : null,
                'total_received_cost' => 0,
                'has_discrepancy' => false,
                'discrepancy_notes' => filled($payload['discrepancy_notes'] ?? null) ? trim((string) $payload['discrepancy_notes']) : null,
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
                'received_by_user_id' => $actor->id,
            ]);

            $totalReceivedCost = 0.0;
            $hasAnyDiscrepancy = false;
            $processedPositiveCount = 0;

            foreach ($itemsInput as $index => $line) {
                $poItemId = (int) ($line['purchase_order_item_id'] ?? 0);
                /** @var ?PurchaseOrderItem $poItem */
                $poItem = $poItems->get($poItemId);
                if ($poItem === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.purchase_order_item_id" => ['Purchase order line does not belong to this purchase order.'],
                    ]);
                }

                $receivedQty = round((float) ($line['received_qty'] ?? 0), 6);
                $rejectedQty = round((float) ($line['rejected_qty'] ?? 0), 6);
                $damagedQty = round((float) ($line['damaged_qty'] ?? 0), 6);

                if ($receivedQty < 0 || $rejectedQty < 0 || $damagedQty < 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.received_qty" => ['Received, rejected, and damaged quantities cannot be negative.'],
                    ]);
                }

                if ($receivedQty <= 0 && $rejectedQty <= 0 && $damagedQty <= 0) {
                    continue;
                }

                $remainingQty = $poItem->remainingQty();
                if ($receivedQty > ($remainingQty + 0.000001) && ! $allowOverReceipt) {
                    throw ValidationException::withMessages([
                        "items.{$index}.received_qty" => ["Received quantity ({$receivedQty}) exceeds remaining ordered quantity ({$remainingQty}) for {$poItem->ingredient->name}. Authorized manager over-receipt permission is required."],
                    ]);
                }

                $actualUnitCost = isset($line['actual_unit_cost']) && $line['actual_unit_cost'] !== '' && $line['actual_unit_cost'] !== null
                    ? round((float) $line['actual_unit_cost'], 4)
                    : round((float) $poItem->unit_cost, 4);

                $priceDiffers = abs($actualUnitCost - (float) $poItem->unit_cost) >= 0.0001;
                if ($priceDiffers) {
                    $this->permissions->authorize($actor, $lockedPo->restaurant, StaffPermission::PurchaseApprove, StaffPermission::PurchaseReceive);
                }

                $ingredient = $poItem->ingredient;
                $factorStr = $this->units->resolveConversionFactor(
                    (int) $poItem->purchase_unit_id,
                    (int) $ingredient->base_unit_id,
                    $ingredient
                );
                $factor = (float) $factorStr;

                $baseReceivedQty = $receivedQty > 0
                    ? (float) $this->units->convertQuantity($receivedQty, (int) $poItem->purchase_unit_id, (int) $ingredient->base_unit_id, $ingredient, 6)
                    : 0.0;
                $baseUnitCost = (float) $this->units->convertUnitCost($actualUnitCost, (int) $poItem->purchase_unit_id, (int) $ingredient->base_unit_id, $ingredient, 4);
                $lineCost = round($receivedQty * $actualUnitCost, 2);

                $discrepancyType = DiscrepancyType::None;
                if ($damagedQty > 0) {
                    $discrepancyType = DiscrepancyType::Damaged;
                } elseif ($rejectedQty > 0) {
                    $discrepancyType = DiscrepancyType::Rejected;
                } elseif ($receivedQty > ($remainingQty + 0.000001)) {
                    $discrepancyType = DiscrepancyType::Over;
                } elseif ($receivedQty > 0 && $receivedQty < ($remainingQty - 0.000001)) {
                    $discrepancyType = DiscrepancyType::Short;
                } elseif ($priceDiffers) {
                    $discrepancyType = DiscrepancyType::PriceDiff;
                }

                if ($discrepancyType !== DiscrepancyType::None) {
                    $hasAnyDiscrepancy = true;
                }

                GoodsReceiptItem::query()->create([
                    'goods_receipt_id' => $receipt->id,
                    'purchase_order_item_id' => $poItem->id,
                    'ingredient_id' => $ingredient->id,
                    'purchase_unit_id' => $poItem->purchase_unit_id,
                    'received_qty' => $receivedQty,
                    'rejected_qty' => $rejectedQty,
                    'damaged_qty' => $damagedQty,
                    'conversion_factor' => $factor,
                    'base_received_qty' => $baseReceivedQty,
                    'actual_unit_cost' => $actualUnitCost,
                    'base_unit_cost' => $baseUnitCost,
                    'total_cost' => $lineCost,
                    'batch_number' => filled($line['batch_number'] ?? null) ? trim((string) $line['batch_number']) : null,
                    'expiry_date' => filled($line['expiry_date'] ?? null) ? (string) $line['expiry_date'] : null,
                    'discrepancy_type' => $discrepancyType->value,
                    'discrepancy_note' => filled($line['discrepancy_note'] ?? null) ? trim((string) $line['discrepancy_note']) : null,
                ]);

                $poItem->update([
                    'received_qty' => round((float) $poItem->received_qty + $receivedQty, 6),
                    'rejected_qty' => round((float) $poItem->rejected_qty + $rejectedQty + $damagedQty, 6),
                ]);

                if ($receivedQty > 0) {
                    $processedPositiveCount++;
                    $totalReceivedCost = round($totalReceivedCost + $lineCost, 2);

                    $this->ledger->recordMovement($actor, [
                        'restaurant_id' => $lockedPo->restaurant_id,
                        'ingredient_id' => $ingredient->id,
                        'inventory_location_id' => $locationId,
                        'transaction_type' => InventoryTransactionType::PurchaseReceived,
                        'input_quantity' => $receivedQty,
                        'input_unit_id' => $poItem->purchase_unit_id,
                        'unit_cost_per_base' => $baseUnitCost,
                        'reference_type' => 'goods_receipt',
                        'reference_id' => $receipt->id,
                        'reference_number' => $receipt->receipt_number,
                        'idempotency_key' => "grn:{$receipt->id}:item:{$poItem->id}",
                        'batch_number' => $line['batch_number'] ?? null,
                        'expiry_date' => $line['expiry_date'] ?? null,
                        'notes' => "Received against PO {$lockedPo->po_number}",
                    ]);

                    SupplierIngredient::query()->updateOrCreate(
                        [
                            'supplier_id' => $lockedPo->supplier_id,
                            'ingredient_id' => $ingredient->id,
                        ],
                        [
                            'restaurant_id' => $lockedPo->restaurant_id,
                            'purchase_unit_id' => $poItem->purchase_unit_id,
                            'last_unit_price' => $actualUnitCost,
                        ]
                    );
                }
            }

            if ($processedPositiveCount === 0 && ! $hasAnyDiscrepancy) {
                throw ValidationException::withMessages([
                    'items' => ['Provide at least one positive received, rejected, or damaged quantity.'],
                ]);
            }

            $receipt->update([
                'total_received_cost' => $totalReceivedCost,
                'has_discrepancy' => $hasAnyDiscrepancy,
            ]);

            $refreshedItems = PurchaseOrderItem::query()->where('purchase_order_id', $lockedPo->id)->get();
            $allFulfilled = $refreshedItems->every(
                static fn (PurchaseOrderItem $item): bool => (float) $item->received_qty >= ((float) $item->ordered_qty - 0.000001)
            );

            $prevStatus = $lockedPo->status->value;
            $nextStatus = $allFulfilled ? PurchaseOrderStatus::Received : PurchaseOrderStatus::PartiallyReceived;
            $lockedPo->update(['status' => $nextStatus->value]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedPo->restaurant_id,
                action: 'purchase_order.received',
                entityType: 'goods_receipt',
                entityId: $receipt->id,
                previousState: ['poStatus' => $prevStatus],
                newState: [
                    'poStatus' => $nextStatus->value,
                    'receiptNumber' => $receipt->receipt_number,
                    'totalReceivedCost' => $totalReceivedCost,
                    'hasDiscrepancy' => $hasAnyDiscrepancy,
                ],
                reason: $receipt->discrepancy_notes,
                requestReference: $receipt->receipt_number,
            );

            return $receipt->refresh()->load(['items.ingredient.baseUnit', 'items.purchaseUnit', 'purchaseOrder', 'supplier', 'location', 'receivedBy:id,name']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $itemsInput
     *
     * @throws ValidationException
     */
    private function syncItemsAndTotals(PurchaseOrder $po, array $itemsInput): float
    {
        $subtotal = 0.0;

        foreach ($itemsInput as $index => $line) {
            $ingredient = Ingredient::query()
                ->where('restaurant_id', $po->restaurant_id)
                ->find((int) ($line['ingredient_id'] ?? 0));

            if ($ingredient === null) {
                throw ValidationException::withMessages([
                    "items.{$index}.ingredient_id" => ['Ingredient does not belong to this restaurant.'],
                ]);
            }

            $unitId = ! empty($line['purchase_unit_id'])
                ? (int) $line['purchase_unit_id']
                : ($ingredient->purchase_unit_id ?: $ingredient->base_unit_id);

            $unit = MeasurementUnit::query()
                ->where(function ($q) use ($po): void {
                    $q->whereNull('restaurant_id')->orWhere('restaurant_id', $po->restaurant_id);
                })
                ->find($unitId);

            if ($unit === null) {
                throw ValidationException::withMessages([
                    "items.{$index}.purchase_unit_id" => ['Selected purchase unit is invalid.'],
                ]);
            }

            // Ensure unit conversion path exists BEFORE saving PO so receiving cannot fail unexpectedly
            $factor = (float) $this->units->resolveConversionFactor($unit->id, (int) $ingredient->base_unit_id, $ingredient);

            $qty = round((float) ($line['ordered_qty'] ?? 0), 6);
            $unitCost = round((float) ($line['unit_cost'] ?? 0), 4);
            if ($qty <= 0) {
                throw ValidationException::withMessages([
                    "items.{$index}.ordered_qty" => ['Ordered quantity must be greater than zero.'],
                ]);
            }
            if ($unitCost < 0) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_cost" => ['Unit cost cannot be negative.'],
                ]);
            }

            $lineTotal = round($qty * $unitCost, 2);
            $subtotal = round($subtotal + $lineTotal, 2);

            PurchaseOrderItem::query()->create([
                'purchase_order_id' => $po->id,
                'ingredient_id' => $ingredient->id,
                'purchase_unit_id' => $unit->id,
                'ordered_qty' => $qty,
                'received_qty' => 0,
                'rejected_qty' => 0,
                'unit_cost' => $unitCost,
                'line_total' => $lineTotal,
                'conversion_factor_snapshot' => $factor,
                'notes' => filled($line['notes'] ?? null) ? trim((string) $line['notes']) : null,
            ]);
        }

        return $subtotal;
    }
}
