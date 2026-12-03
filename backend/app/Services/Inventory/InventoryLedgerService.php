<?php

namespace App\Services\Inventory;

use App\Enums\Auth\StaffPermission;
use App\Enums\Inventory\InventoryLocationType;
use App\Enums\Inventory\InventoryTransactionType;
use App\Integrations\Telegram\TelegramNotificationService;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\IngredientCostHistory;
use App\Models\Inventory\InventoryBalance;
use App\Models\Inventory\InventoryBatch;
use App\Models\Inventory\InventoryLocation;
use App\Models\Inventory\InventoryTransaction;
use App\Models\Kds\KitchenNotification;
use App\Services\Audit\FinancialAuditService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryLedgerService
{
    public function __construct(
        private readonly UnitConversionService $units,
        private readonly RestaurantScopeService $scope,
        private readonly FinancialAuditService $audit,
        private readonly TelegramNotificationService $telegram,
    ) {}

    /**
     * Ensure a restaurant has at least a default Main Storage location.
     */
    public function ensureDefaultLocation(Restaurant $restaurant): InventoryLocation
    {
        $default = InventoryLocation::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_default', true)
            ->first();

        if ($default !== null) {
            return $default;
        }

        $first = InventoryLocation::query()
            ->where('restaurant_id', $restaurant->id)
            ->orderBy('id')
            ->first();

        if ($first !== null) {
            $first->update(['is_default' => true]);

            return $first->refresh();
        }

        return InventoryLocation::query()->firstOrCreate(
            ['restaurant_id' => $restaurant->id, 'code' => 'MAIN'],
            [
                'name' => 'Main Storage',
                'name_km' => 'ឃ្លាំងស្តុកធំ',
                'type' => InventoryLocationType::Storage->value,
                'is_default' => true,
                'is_active' => true,
            ]
        );
    }

    /**
     * Single atomic source of truth for ALL inventory movements, reservations, releases, and cost updates.
     * MUST be called inside or wrap a DB::transaction().
     *
     * @param  array{
     *     restaurant_id: int,
     *     ingredient_id: int,
     *     inventory_location_id?: ?int,
     *     transaction_type: InventoryTransactionType,
     *     input_quantity: float|string,
     *     input_unit_id?: ?int,
     *     unit_cost_per_base?: ?float,
     *     reference_type?: ?string,
     *     reference_id?: ?int,
     *     reference_number?: ?string,
     *     idempotency_key?: ?string,
     *     batch_number?: ?string,
     *     expiry_date?: ?string,
     *     notes?: ?string,
     *     transaction_date?: mixed,
     *     allow_override?: bool,
     *     override_reason?: ?string,
     * }  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function recordMovement(?User $actor, array $payload): InventoryTransaction
    {
        $idempotencyKey = filled($payload['idempotency_key'] ?? null)
            ? trim((string) $payload['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = InventoryTransaction::query()
                ->where('idempotency_key', $idempotencyKey)
                ->with(['ingredient', 'unit', 'inputUnit', 'location'])
                ->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        $run = function () use ($actor, $payload, $idempotencyKey): InventoryTransaction {
            if ($idempotencyKey !== null) {
                $existingInTx = InventoryTransaction::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existingInTx !== null) {
                    return $existingInTx->load(['ingredient', 'unit', 'inputUnit', 'location']);
                }
            }

            /** @var Restaurant $restaurant */
            $restaurant = Restaurant::query()->findOrFail((int) $payload['restaurant_id']);
            /** @var Ingredient $ingredient */
            $ingredient = Ingredient::query()
                ->where('restaurant_id', $restaurant->id)
                ->lockForUpdate()
                ->findOrFail((int) $payload['ingredient_id']);

            $locationId = ! empty($payload['inventory_location_id'])
                ? (int) $payload['inventory_location_id']
                : ($ingredient->default_location_id ?: $this->ensureDefaultLocation($restaurant)->id);

            /** @var InventoryLocation $location */
            $location = InventoryLocation::query()
                ->where('restaurant_id', $restaurant->id)
                ->findOrFail($locationId);

            $type = $payload['transaction_type'];
            $inputUnitId = ! empty($payload['input_unit_id'])
                ? (int) $payload['input_unit_id']
                : (int) $ingredient->base_unit_id;

            $rawInputQty = (float) $payload['input_quantity'];
            if ($rawInputQty <= 0) {
                throw ValidationException::withMessages([
                    'quantity' => ['Inventory movement quantity must be greater than zero.'],
                ]);
            }

            $baseQtyStr = $this->units->convertQuantity(
                quantity: $rawInputQty,
                fromUnitId: $inputUnitId,
                toUnitId: (int) $ingredient->base_unit_id,
                ingredient: $ingredient,
                scale: 6,
            );
            $baseQty = (float) $baseQtyStr;

            /** @var ?InventoryBalance $balance */
            $balance = InventoryBalance::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('inventory_location_id', $location->id)
                ->where('ingredient_id', $ingredient->id)
                ->lockForUpdate()
                ->first();

            if ($balance === null) {
                $balance = InventoryBalance::query()->create([
                    'restaurant_id' => $restaurant->id,
                    'inventory_location_id' => $location->id,
                    'ingredient_id' => $ingredient->id,
                    'on_hand_qty' => 0,
                    'reserved_qty' => 0,
                ]);
                $balance = InventoryBalance::query()->whereKey($balance->id)->lockForUpdate()->firstOrFail();
            }

            $onHandDelta = '0.000000';
            $reservedDelta = '0.000000';

            if (in_array($type, [
                InventoryTransactionType::OpeningStock,
                InventoryTransactionType::PurchaseReceived,
                InventoryTransactionType::StockAdjustmentIn,
                InventoryTransactionType::StockTransferIn,
                InventoryTransactionType::ConsumptionReversal,
            ], true)) {
                $onHandDelta = $baseQtyStr;
            } elseif (in_array($type, [
                InventoryTransactionType::RecipeConsumption,
                InventoryTransactionType::StockAdjustmentOut,
                InventoryTransactionType::Waste,
                InventoryTransactionType::ExpiredStock,
                InventoryTransactionType::ReturnToSupplier,
                InventoryTransactionType::StockTransferOut,
            ], true)) {
                $onHandDelta = '-'.$baseQtyStr;
            } elseif ($type === InventoryTransactionType::Reservation) {
                $reservedDelta = $baseQtyStr;
            } elseif ($type === InventoryTransactionType::ReservationRelease) {
                $reservedDelta = '-'.$baseQtyStr;
            }

            $prevLocOnHand = number_format((float) $balance->on_hand_qty, 6, '.', '');
            $prevLocReserved = number_format((float) $balance->reserved_qty, 6, '.', '');
            $newLocOnHand = bcadd($prevLocOnHand, $onHandDelta, 6);
            $newLocReserved = bcadd($prevLocReserved, $reservedDelta, 6);

            $prevIngOnHand = number_format((float) $ingredient->current_stock, 6, '.', '');
            $prevIngReserved = number_format((float) $ingredient->reserved_stock, 6, '.', '');
            $newIngOnHand = bcadd($prevIngOnHand, $onHandDelta, 6);
            $newIngReserved = bcadd($prevIngReserved, $reservedDelta, 6);

            if (bccomp($newLocReserved, '0', 6) < 0) {
                $newLocReserved = '0.000000';
            }
            if (bccomp($newIngReserved, '0', 6) < 0) {
                $newIngReserved = '0.000000';
            }

            $allowOverride = (bool) ($payload['allow_override'] ?? false);
            $usedOverride = false;

            if ($allowOverride) {
                $canOverride = $actor !== null && (
                    $this->scope->isManagerOrAbove($actor)
                    || $actor->hasPermission(StaffPermission::InventoryOverride)
                );
                if (! $canOverride) {
                    throw new AuthorizationException('Only authorized managers or owners can override stock restrictions.');
                }
                if (! filled($payload['override_reason'] ?? null)) {
                    throw ValidationException::withMessages([
                        'override_reason' => ['An override reason is required when overriding insufficient stock.'],
                    ]);
                }
            }

            // Enforce negative stock policy strictly for physical deductions
            if (bccomp($onHandDelta, '0', 6) < 0) {
                $insufficient = bccomp($newLocOnHand, '0', 6) < 0 || bccomp($newIngOnHand, '0', 6) < 0;
                if ($insufficient) {
                    if ($allowOverride) {
                        $usedOverride = true;
                    } elseif (! ($restaurant->allow_negative_stock ?? false)) {
                        $unitCode = $ingredient->baseUnit?->code ?? '';
                        throw ValidationException::withMessages([
                            'stock' => ["Insufficient stock for {$ingredient->name} ({$ingredient->sku}): required {$baseQty} {$unitCode}, available {$balance->availableQty()} {$unitCode}."],
                        ]);
                    }
                }
            }

            // Enforce stock availability for reservations
            if ($type === InventoryTransactionType::Reservation) {
                $availableBefore = bcsub($prevIngOnHand, $prevIngReserved, 6);
                if (bccomp($availableBefore, $baseQtyStr, 6) < 0) {
                    if ($allowOverride) {
                        $usedOverride = true;
                    } elseif (! ($restaurant->allow_negative_stock ?? false)) {
                        $unitCode = $ingredient->baseUnit?->code ?? '';
                        throw ValidationException::withMessages([
                            'stock' => ["Insufficient available stock to reserve {$ingredient->name} ({$ingredient->sku}): required {$baseQty} {$unitCode}, available {$availableBefore} {$unitCode}."],
                        ]);
                    }
                }
            }

            // Weighted Average Costing & Cost Snapshot
            $prevAvgCost = $ingredient->average_unit_cost;
            $newAvgCost = $prevAvgCost;
            $unitCost = null;
            $totalCost = null;

            if (in_array($type, [
                InventoryTransactionType::OpeningStock,
                InventoryTransactionType::PurchaseReceived,
                InventoryTransactionType::StockTransferIn,
            ], true)) {
                if (isset($payload['unit_cost_per_base']) && $payload['unit_cost_per_base'] !== null) {
                    $unitCost = round((float) $payload['unit_cost_per_base'], 4);
                    $totalCost = round((float) bcmul($baseQtyStr, number_format($unitCost, 4, '.', ''), 6), 4);

                    $existingStockForWac = (float) $prevIngOnHand;
                    if ($existingStockForWac <= 0 || $prevAvgCost === null) {
                        $newAvgCost = $unitCost;
                    } else {
                        $existingVal = bcmul(number_format($existingStockForWac, 6, '.', ''), number_format((float) $prevAvgCost, 4, '.', ''), 8);
                        $incomingVal = bcmul($baseQtyStr, number_format($unitCost, 4, '.', ''), 8);
                        $totalQtyStr = bcadd(number_format($existingStockForWac, 6, '.', ''), $baseQtyStr, 6);
                        $newAvgCost = bccomp($totalQtyStr, '0', 6) > 0
                            ? round((float) bcdiv(bcadd($existingVal, $incomingVal, 8), $totalQtyStr, 6), 4)
                            : $unitCost;
                    }
                } elseif ($prevAvgCost !== null) {
                    $unitCost = round((float) $prevAvgCost, 4);
                    $totalCost = round((float) bcmul($baseQtyStr, number_format($unitCost, 4, '.', ''), 6), 4);
                }
            } else {
                if ($prevAvgCost !== null) {
                    $unitCost = round((float) $prevAvgCost, 4);
                    $totalCost = round((float) bcmul($baseQtyStr, number_format($unitCost, 4, '.', ''), 6), 4);
                }
            }

            // Handle Batch tracking
            $batchId = null;
            $batchNumber = filled($payload['batch_number'] ?? null) ? trim((string) $payload['batch_number']) : null;
            $expiryDate = filled($payload['expiry_date'] ?? null) ? (string) $payload['expiry_date'] : null;

            if (bccomp($onHandDelta, '0', 6) > 0 && ($batchNumber !== null || $expiryDate !== null || $ingredient->track_batch || $ingredient->track_expiry)) {
                $resolvedBatchNo = $batchNumber ?: 'LOT-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(4));
                $batch = InventoryBatch::query()
                    ->where('restaurant_id', $restaurant->id)
                    ->where('inventory_location_id', $location->id)
                    ->where('ingredient_id', $ingredient->id)
                    ->where('batch_number', $resolvedBatchNo)
                    ->lockForUpdate()
                    ->first();

                if ($batch === null) {
                    $batch = InventoryBatch::query()->create([
                        'restaurant_id' => $restaurant->id,
                        'inventory_location_id' => $location->id,
                        'ingredient_id' => $ingredient->id,
                        'batch_number' => $resolvedBatchNo,
                        'expiry_date' => $expiryDate,
                        'initial_qty' => $baseQty,
                        'remaining_qty' => $baseQty,
                        'unit_cost' => $unitCost,
                        'received_at' => $payload['transaction_date'] ?? now(),
                        'source_type' => $payload['reference_type'] ?? null,
                        'source_id' => $payload['reference_id'] ?? null,
                        'status' => 'ACTIVE',
                    ]);
                } else {
                    $batch->update([
                        'initial_qty' => round((float) $batch->initial_qty + $baseQty, 6),
                        'remaining_qty' => round((float) $batch->remaining_qty + $baseQty, 6),
                        'expiry_date' => $expiryDate ?? $batch->expiry_date,
                        'status' => 'ACTIVE',
                    ]);
                }
                $batchId = $batch->id;
                $batchNumber = $batch->batch_number;
            } elseif (bccomp($onHandDelta, '0', 6) < 0) {
                $batchId = $this->consumeBatchesFifo($restaurant->id, $location->id, $ingredient->id, $baseQty, $batchNumber);
            }

            $now = $payload['transaction_date'] ?? now();
            $balance->update([
                'on_hand_qty' => (float) $newLocOnHand,
                'reserved_qty' => (float) $newLocReserved,
                'last_transaction_at' => $now,
            ]);

            $ingUpdates = [
                'current_stock' => (float) $newIngOnHand,
                'reserved_stock' => (float) $newIngReserved,
            ];

            if ($newAvgCost !== null && ($prevAvgCost === null || abs($newAvgCost - (float) $prevAvgCost) >= 0.0001)) {
                $ingUpdates['average_unit_cost'] = $newAvgCost;
            }
            if ($type === InventoryTransactionType::PurchaseReceived && $unitCost !== null) {
                $ingUpdates['last_purchase_cost'] = $unitCost;
            }
            $ingredient->update($ingUpdates);

            $tx = InventoryTransaction::query()->create([
                'transaction_number' => 'INV-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                'restaurant_id' => $restaurant->id,
                'inventory_location_id' => $location->id,
                'ingredient_id' => $ingredient->id,
                'inventory_batch_id' => $batchId,
                'transaction_type' => $type->value,
                'quantity' => $baseQty,
                'unit_id' => $ingredient->base_unit_id,
                'input_quantity' => $rawInputQty,
                'input_unit_id' => $inputUnitId,
                'on_hand_delta' => (float) $onHandDelta,
                'reserved_delta' => (float) $reservedDelta,
                'on_hand_after' => (float) $newIngOnHand,
                'reserved_after' => (float) $newIngReserved,
                'unit_cost' => $unitCost,
                'total_cost' => $totalCost,
                'reference_type' => $payload['reference_type'] ?? null,
                'reference_id' => $payload['reference_id'] ?? null,
                'reference_number' => $payload['reference_number'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'batch_number' => $batchNumber,
                'expiry_date' => $expiryDate,
                'notes' => $payload['notes'] ?? null,
                'is_override' => $usedOverride,
                'created_by_user_id' => $actor?->id,
                'transaction_date' => $now,
            ]);

            if ($newAvgCost !== null && $unitCost !== null && in_array($type, [
                InventoryTransactionType::OpeningStock,
                InventoryTransactionType::PurchaseReceived,
                InventoryTransactionType::StockTransferIn,
            ], true)) {
                if ($prevAvgCost === null || abs($newAvgCost - (float) $prevAvgCost) >= 0.0001) {
                    IngredientCostHistory::query()->create([
                        'restaurant_id' => $restaurant->id,
                        'ingredient_id' => $ingredient->id,
                        'previous_average_cost' => $prevAvgCost,
                        'new_average_cost' => $newAvgCost,
                        'unit_cost_source' => $unitCost,
                        'quantity_delta' => $baseQty,
                        'stock_after' => (float) $newIngOnHand,
                        'source_type' => $type->value,
                        'source_id' => $payload['reference_id'] ?? $tx->id,
                        'notes' => $payload['notes'] ?? "Updated via {$type->value}",
                        'created_by_user_id' => $actor?->id,
                        'recorded_at' => $now,
                    ]);

                    $this->units->refreshRecipesForIngredient($ingredient->id);
                }
            }

            if ($usedOverride) {
                $this->audit->log(
                    actor: $actor,
                    restaurantId: $restaurant->id,
                    action: 'inventory.negative_stock_override',
                    entityType: 'ingredient',
                    entityId: $ingredient->id,
                    previousState: [
                        'currentStock' => (float) $prevIngOnHand,
                        'reservedStock' => (float) $prevIngReserved,
                    ],
                    newState: [
                        'currentStock' => (float) $newIngOnHand,
                        'reservedStock' => (float) $newIngReserved,
                        'transactionNumber' => $tx->transaction_number,
                    ],
                    reason: (string) ($payload['override_reason'] ?? ''),
                    requestReference: $payload['reference_number'] ?? $tx->transaction_number,
                );
            }

            $this->evaluateStockAlerts($restaurant, $ingredient->refresh());

            return $tx->load(['ingredient.baseUnit', 'unit', 'inputUnit', 'location']);
        };

        return DB::transactionLevel() > 0 ? $run() : DB::transaction($run);
    }

    private function consumeBatchesFifo(
        int $restaurantId,
        int $locationId,
        int $ingredientId,
        float $qtyNeeded,
        ?string $preferredBatchNo = null,
    ): ?int {
        $batches = InventoryBatch::query()
            ->where('restaurant_id', $restaurantId)
            ->where('inventory_location_id', $locationId)
            ->where('ingredient_id', $ingredientId)
            ->where('remaining_qty', '>', 0)
            ->where('status', 'ACTIVE')
            ->when($preferredBatchNo !== null, fn ($q) => $q->orderByRaw('CASE WHEN batch_number = ? THEN 0 ELSE 1 END', [$preferredBatchNo]))
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expiry_date')
            ->orderBy('received_at')
            ->lockForUpdate()
            ->get();

        $remainingToDeduct = $qtyNeeded;
        $firstBatchId = null;

        foreach ($batches as $batch) {
            if ($remainingToDeduct <= 0.000001) {
                break;
            }
            if ($firstBatchId === null) {
                $firstBatchId = $batch->id;
            }
            $avail = (float) $batch->remaining_qty;
            $take = min($avail, $remainingToDeduct);
            $nextRem = round($avail - $take, 6);
            $batch->update([
                'remaining_qty' => max($nextRem, 0.0),
                'status' => $nextRem <= 0.000001 ? 'DEPLETED' : 'ACTIVE',
            ]);
            $remainingToDeduct = round($remainingToDeduct - $take, 6);
        }

        return $firstBatchId;
    }

    private function evaluateStockAlerts(Restaurant $restaurant, Ingredient $ingredient): void
    {
        $available = $ingredient->availableStock();
        $threshold = max((float) $ingredient->minimum_stock, (float) $ingredient->reorder_level);

        if ($available <= 0) {
            $dedupe = "inv_out:{$ingredient->id}:".now('Asia/Phnom_Penh')->format('Y-m-d');
            $created = KitchenNotification::query()->firstOrCreate(
                ['dedupe_key' => $dedupe],
                [
                    'restaurant_id' => $restaurant->id,
                    'type' => 'OUT_OF_STOCK',
                    'title' => "Out of Stock: {$ingredient->name}",
                    'message' => "{$ingredient->name} ({$ingredient->sku}) has 0 available stock.",
                    'payload' => ['ingredientId' => $ingredient->id, 'sku' => $ingredient->sku, 'available' => $available],
                ]
            );
            if ($created->wasRecentlyCreated) {
                DB::afterCommit(fn () => $this->telegram->sendOrderAlert(
                    "<b>Out of Stock Alert</b>\n{$ingredient->name} ({$ingredient->sku})\nAvailable: {$available}"
                ));
            }
        } elseif ($threshold > 0 && $available <= $threshold) {
            $dedupe = "inv_low:{$ingredient->id}:".now('Asia/Phnom_Penh')->format('Y-m-d');
            $created = KitchenNotification::query()->firstOrCreate(
                ['dedupe_key' => $dedupe],
                [
                    'restaurant_id' => $restaurant->id,
                    'type' => 'LOW_STOCK',
                    'title' => "Low Stock: {$ingredient->name}",
                    'message' => "{$ingredient->name} ({$ingredient->sku}) is down to {$available} (threshold: {$threshold}).",
                    'payload' => ['ingredientId' => $ingredient->id, 'sku' => $ingredient->sku, 'available' => $available, 'threshold' => $threshold],
                ]
            );
            if ($created->wasRecentlyCreated) {
                DB::afterCommit(fn () => $this->telegram->sendOrderAlert(
                    "<b>Low Stock Alert</b>\n{$ingredient->name} ({$ingredient->sku})\nAvailable: {$available} (Threshold: {$threshold})"
                ));
            }
        }
    }
}
