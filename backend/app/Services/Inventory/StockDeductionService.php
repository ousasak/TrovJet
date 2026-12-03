<?php

namespace App\Services\Inventory;

use App\Enums\Auth\StaffPermission;
use App\Enums\Inventory\InventoryTransactionType;
use App\Enums\Inventory\ReservationState;
use App\Enums\Inventory\StockDeductionEvent;
use App\Enums\Order\OrderStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\InventoryReservation;
use App\Models\Inventory\OrderItemCostSnapshot;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Services\Audit\FinancialAuditService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockDeductionService
{
    public function __construct(
        private readonly RecipeCostService $costing,
        private readonly InventoryLedgerService $ledger,
        private readonly RestaurantScopeService $scope,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * Validate stock availability for an order, capture cost snapshots, and either
     * reserve ingredients (for pending/accepted orders) or consume immediately (e.g. POS complete_immediately).
     * MUST run inside OrderService's DB::transaction().
     *
     * @throws AuthorizationException|ValidationException
     */
    public function handleOrderPlaced(
        Order $order,
        ?User $actor = null,
        bool $stockOverride = false,
        ?string $overrideReason = null,
    ): void {
        $order->loadMissing(['restaurant', 'items.food']);
        /** @var Restaurant $restaurant */
        $restaurant = $order->restaurant;

        $totalRequiredByIngredient = [];
        $itemResolutions = [];

        $orderSubtotal = max((float) $order->subtotal, 0.0);
        $orderDiscount = max((float) $order->discount, 0.0);

        foreach ($order->items as $item) {
            if ($item->is_cancelled || $item->food === null) {
                continue;
            }

            $resolution = $this->costing->resolveEffectiveRecipeForOrderItem(
                food: $item->food,
                orderItemQuantity: (int) $item->quantity,
                selections: is_array($item->selections) ? $item->selections : [],
                addons: is_array($item->addons) ? $item->addons : [],
            );
            $itemResolutions[$item->id] = $resolution;

            $lineGross = (float) $item->line_total;
            $proportionalDiscount = $orderSubtotal > 0 ? round(($lineGross / $orderSubtotal) * $orderDiscount, 2) : 0.0;
            $lineNetSales = round(max($lineGross - $proportionalDiscount, 0.0), 2);

            OrderItemCostSnapshot::query()->updateOrCreate(
                ['order_item_id' => $item->id],
                [
                    'restaurant_id' => $order->restaurant_id,
                    'order_id' => $order->id,
                    'food_id' => $item->food_id,
                    'recipe_id' => $resolution['recipeId'],
                    'recipe_version' => $resolution['recipeVersion'],
                    'quantity' => (int) $item->quantity,
                    'unit_selling_price' => (float) $item->unit_price,
                    'line_net_sales' => $lineNetSales,
                    'theoretical_unit_cost' => $resolution['theoreticalUnitCost'],
                    'theoretical_total_cost' => $resolution['theoreticalTotalCost'],
                    'cost_complete' => $resolution['costComplete'],
                    'missing_cost_ingredients' => $resolution['missingCostIngredients'],
                    'ingredient_breakdown' => $resolution['requirements'],
                    'consumption_status' => $resolution['hasRecipe'] && $resolution['requirements'] !== [] ? 'PENDING' : 'NO_RECIPE',
                ]
            );

            foreach ($resolution['requirements'] as $req) {
                $ingId = (int) $req['ingredientId'];
                $qtyStr = number_format((float) $req['totalQuantity'], 6, '.', '');
                $totalRequiredByIngredient[$ingId] = bcadd($totalRequiredByIngredient[$ingId] ?? '0.000000', $qtyStr, 6);
            }
        }

        if (! ($restaurant->auto_deduct_on_order ?? true) || $totalRequiredByIngredient === []) {
            return;
        }

        // Pre-validate aggregate stock requirements atomically with row locks (all-or-nothing!)
        $lockedIngredients = Ingredient::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('id', array_keys($totalRequiredByIngredient))
            ->with('baseUnit')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $allowNegative = (bool) ($restaurant->allow_negative_stock ?? false);
        $blockInsufficient = (bool) ($restaurant->block_order_on_insufficient_stock ?? true);

        if ($blockInsufficient && ! $allowNegative) {
            $shortages = [];
            foreach ($totalRequiredByIngredient as $ingId => $reqQtyStr) {
                /** @var ?Ingredient $ing */
                $ing = $lockedIngredients->get($ingId);
                if ($ing === null) {
                    continue;
                }
                $available = $ing->availableStock();
                if ((float) $reqQtyStr > ($available + 0.000001)) {
                    $unitCode = $ing->baseUnit?->code ?? '';
                    $shortages[] = "{$ing->name} ({$ing->sku}): required {$reqQtyStr} {$unitCode}, available {$available} {$unitCode}";
                }
            }

            if ($shortages !== []) {
                if ($stockOverride) {
                    $canOverride = $actor !== null && (
                        $this->scope->isManagerOrAbove($actor)
                        || $actor->hasPermission(StaffPermission::InventoryOverride)
                    );
                    if (! $canOverride) {
                        throw new AuthorizationException('Only authorized managers or owners can override insufficient stock.');
                    }
                    if (! filled($overrideReason)) {
                        throw ValidationException::withMessages([
                            'stock_override_reason' => ['An override reason is required when overriding stock restrictions.'],
                        ]);
                    }
                } else {
                    throw ValidationException::withMessages([
                        'stock' => ['Insufficient ingredient stock: '.implode('; ', $shortages).'.'],
                    ]);
                }
            }
        }

        $orderStatus = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);
        $shouldConsumeNow = $this->shouldConsumeAtOrderStatus($restaurant, $orderStatus);

        $location = $this->ledger->ensureDefaultLocation($restaurant);

        foreach ($order->items as $item) {
            if ($item->is_cancelled) {
                continue;
            }
            $resolution = $itemResolutions[$item->id] ?? null;
            if ($resolution === null || $resolution['requirements'] === []) {
                continue;
            }

            if ($shouldConsumeNow) {
                $this->consumeOrderItemRequirements(
                    order: $order,
                    orderItem: $item,
                    requirements: $resolution['requirements'],
                    locationId: $location->id,
                    actor: $actor,
                    allowOverride: $stockOverride || ! $blockInsufficient,
                    overrideReason: $overrideReason ?: 'Policy non-blocking order placement',
                );
            } else {
                $this->reserveOrderItemRequirements(
                    order: $order,
                    orderItem: $item,
                    requirements: $resolution['requirements'],
                    locationId: $location->id,
                    actor: $actor,
                    allowOverride: $stockOverride || ! $blockInsufficient,
                    overrideReason: $overrideReason ?: 'Policy non-blocking order placement',
                );
            }
        }

        if ($stockOverride) {
            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'order.stock_override',
                entityType: 'order',
                entityId: $order->id,
                previousState: null,
                newState: ['orderNumber' => $order->order_number, 'required' => $totalRequiredByIngredient],
                reason: $overrideReason,
                requestReference: $order->order_number,
            );
        }
    }

    /**
     * Handle order-level lifecycle transitions (CONFIRMED, PREPARING, READY, DELIVERED, CANCELLED).
     * Idempotent across repeated calls.
     */
    public function handleOrderStatusTransition(Order $order, OrderStatus $newStatus, ?User $actor = null): void
    {
        $order->loadMissing(['restaurant', 'items.food']);
        $restaurant = $order->restaurant;

        if (! ($restaurant->auto_deduct_on_order ?? true)) {
            return;
        }

        if ($newStatus === OrderStatus::Cancelled) {
            foreach ($order->items as $item) {
                $this->releaseOrderItemReservations($order, $item, $actor, $order->cancellation_reason ?: 'Order cancelled before preparation');
            }

            return;
        }

        if (! $this->shouldConsumeAtOrderStatus($restaurant, $newStatus)) {
            return;
        }

        $location = $this->ledger->ensureDefaultLocation($restaurant);

        foreach ($order->items as $item) {
            if ($item->is_cancelled) {
                continue;
            }
            $this->consumeOrderItemIdempotently($order, $item, $location->id, $actor);
        }
    }

    /**
     * Handle KDS item moving into PREPARING / READY / SERVED.
     */
    public function handleOrderItemPreparationStarted(OrderItem $orderItem, ?User $actor = null): void
    {
        $orderItem->loadMissing(['order.restaurant', 'food']);
        $order = $orderItem->order;
        $restaurant = $order?->restaurant;

        if ($order === null || $restaurant === null || $orderItem->is_cancelled) {
            return;
        }
        if (! ($restaurant->auto_deduct_on_order ?? true)) {
            return;
        }

        $trigger = StockDeductionEvent::tryFrom((string) ($restaurant->stock_deduction_event ?? 'PREPARING')) ?? StockDeductionEvent::Preparing;
        if ($trigger === StockDeductionEvent::Delivered) {
            return;
        }

        $location = $this->ledger->ensureDefaultLocation($restaurant);
        $this->consumeOrderItemIdempotently($order, $orderItem, $location->id, $actor);
    }

    /**
     * Handle single item cancellation: release unconsumed reservations; NEVER auto-return consumed stock.
     */
    public function handleOrderItemCancelled(OrderItem $orderItem, ?User $actor = null, ?string $reason = null): void
    {
        $orderItem->loadMissing('order');
        if ($orderItem->order === null) {
            return;
        }

        $this->releaseOrderItemReservations($orderItem->order, $orderItem, $actor, $reason ?: 'Order item cancelled');
    }

    /**
     * Authorized manager recovery for consumed stock on a cancelled order when physically recoverable.
     *
     * @param  array<int, array{ingredient_id: int, quantity: float, unit_id?: int}>  $items
     * @return list<mixed>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function recoverConsumedStock(User $actor, Order $order, array $items, string $reason): array
    {
        $order->loadMissing('restaurant');
        if (! $this->scope->isManagerOrAbove($actor) && ! $actor->hasPermission(StaffPermission::InventoryAdjust)) {
            throw new AuthorizationException('Only authorized managers can recover consumed stock from cancelled orders.');
        }

        if ($order->status !== OrderStatus::Cancelled) {
            throw ValidationException::withMessages([
                'order' => ['Stock recovery is only allowed for cancelled orders.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $order, $items, $reason): array {
            $location = $this->ledger->ensureDefaultLocation($order->restaurant);
            $txs = [];

            foreach ($items as $idx => $line) {
                $ingredient = Ingredient::query()
                    ->where('restaurant_id', $order->restaurant_id)
                    ->findOrFail((int) $line['ingredient_id']);

                $txs[] = $this->ledger->recordMovement($actor, [
                    'restaurant_id' => $order->restaurant_id,
                    'ingredient_id' => $ingredient->id,
                    'inventory_location_id' => $location->id,
                    'transaction_type' => InventoryTransactionType::ConsumptionReversal,
                    'input_quantity' => (float) $line['quantity'],
                    'input_unit_id' => ! empty($line['unit_id']) ? (int) $line['unit_id'] : $ingredient->base_unit_id,
                    'reference_type' => 'order_recovery',
                    'reference_id' => $order->id,
                    'reference_number' => $order->order_number,
                    'idempotency_key' => "recover:order:{$order->id}:ing:{$ingredient->id}:idx:{$idx}",
                    'notes' => "Manager-approved recovery for cancelled order {$order->order_number}: {$reason}",
                ]);
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $order->restaurant_id,
                action: 'inventory.consumption_recovered',
                entityType: 'order',
                entityId: $order->id,
                previousState: null,
                newState: ['recoveredCount' => count($txs)],
                reason: $reason,
                requestReference: $order->order_number,
            );

            return $txs;
        });
    }

    private function consumeOrderItemIdempotently(Order $order, OrderItem $item, int $locationId, ?User $actor): void
    {
        $snapshot = OrderItemCostSnapshot::query()
            ->where('order_item_id', $item->id)
            ->lockForUpdate()
            ->first();

        if ($snapshot !== null && $snapshot->consumption_status === 'CONSUMED') {
            return;
        }

        // First check active reservations for this item
        $activeReservations = InventoryReservation::query()
            ->where('order_item_id', $item->id)
            ->where('status', ReservationState::Active->value)
            ->lockForUpdate()
            ->get();

        if ($activeReservations->isNotEmpty()) {
            $actualTotalCost = 0.0;
            foreach ($activeReservations as $res) {
                // Release the reservation balance first
                $this->ledger->recordMovement($actor, [
                    'restaurant_id' => $order->restaurant_id,
                    'ingredient_id' => $res->ingredient_id,
                    'inventory_location_id' => $res->inventory_location_id,
                    'transaction_type' => InventoryTransactionType::ReservationRelease,
                    'input_quantity' => (float) $res->quantity,
                    'input_unit_id' => null,
                    'reference_type' => 'order_item',
                    'reference_id' => $item->id,
                    'reference_number' => $order->order_number,
                    'idempotency_key' => "res_to_consume_release:item:{$item->id}:ing:{$res->ingredient_id}",
                    'notes' => "Converting reservation to consumption for {$order->order_number}",
                ]);

                $consumeTx = $this->ledger->recordMovement($actor, [
                    'restaurant_id' => $order->restaurant_id,
                    'ingredient_id' => $res->ingredient_id,
                    'inventory_location_id' => $res->inventory_location_id,
                    'transaction_type' => InventoryTransactionType::RecipeConsumption,
                    'input_quantity' => (float) $res->quantity,
                    'input_unit_id' => null,
                    'reference_type' => 'order_item',
                    'reference_id' => $item->id,
                    'reference_number' => $order->order_number,
                    'idempotency_key' => "consume:order_item:{$item->id}:ing:{$res->ingredient_id}",
                    'notes' => "Recipe consumption for {$order->order_number} ({$item->food_name})",
                    'allow_override' => (bool) ($order->restaurant?->allow_negative_stock ?? false),
                ]);

                $res->update([
                    'consumed_quantity' => (float) $res->quantity,
                    'status' => ReservationState::Consumed->value,
                    'consumed_at' => now(),
                ]);

                $actualTotalCost = round($actualTotalCost + (float) ($consumeTx->total_cost ?? 0), 4);
            }

            if ($snapshot !== null) {
                $snapshot->update([
                    'actual_total_cost' => $actualTotalCost,
                    'consumption_status' => 'CONSUMED',
                    'consumed_at' => now(),
                ]);
            }

            return;
        }

        // No active reservations (e.g., direct consumption without reservation or recipe created after order)
        if ($item->food === null) {
            return;
        }

        $requirements = $snapshot !== null && is_array($snapshot->ingredient_breakdown) && $snapshot->ingredient_breakdown !== []
            ? $snapshot->ingredient_breakdown
            : $this->costing->resolveEffectiveRecipeForOrderItem(
                food: $item->food,
                orderItemQuantity: (int) $item->quantity,
                selections: is_array($item->selections) ? $item->selections : [],
                addons: is_array($item->addons) ? $item->addons : [],
            )['requirements'];

        if ($requirements === []) {
            return;
        }

        $this->consumeOrderItemRequirements(
            order: $order,
            orderItem: $item,
            requirements: $requirements,
            locationId: $locationId,
            actor: $actor,
            allowOverride: ! ($order->restaurant?->block_order_on_insufficient_stock ?? true),
            overrideReason: 'Non-blocking consumption policy',
        );
    }

    /**
     * @param  list<array<string, mixed>>  $requirements
     */
    private function reserveOrderItemRequirements(
        Order $order,
        OrderItem $orderItem,
        array $requirements,
        int $locationId,
        ?User $actor,
        bool $allowOverride,
        ?string $overrideReason,
    ): void {
        foreach ($requirements as $req) {
            $ingId = (int) $req['ingredientId'];
            $qty = (float) $req['totalQuantity'];
            if ($qty <= 0) {
                continue;
            }

            $existingRes = InventoryReservation::query()
                ->where('order_item_id', $orderItem->id)
                ->where('ingredient_id', $ingId)
                ->first();

            if ($existingRes !== null) {
                continue;
            }

            $idempotencyKey = "reserve:order_item:{$orderItem->id}:ing:{$ingId}";
            $this->ledger->recordMovement($actor, [
                'restaurant_id' => $order->restaurant_id,
                'ingredient_id' => $ingId,
                'inventory_location_id' => $locationId,
                'transaction_type' => InventoryTransactionType::Reservation,
                'input_quantity' => $qty,
                'input_unit_id' => (int) $req['baseUnitId'],
                'reference_type' => 'order_item',
                'reference_id' => $orderItem->id,
                'reference_number' => $order->order_number,
                'idempotency_key' => $idempotencyKey,
                'notes' => "Reserved for {$order->order_number} ({$orderItem->food_name})",
                'allow_override' => $allowOverride,
                'override_reason' => $overrideReason,
            ]);

            InventoryReservation::query()->create([
                'restaurant_id' => $order->restaurant_id,
                'inventory_location_id' => $locationId,
                'ingredient_id' => $ingId,
                'order_id' => $order->id,
                'order_item_id' => $orderItem->id,
                'quantity' => $qty,
                'consumed_quantity' => 0,
                'status' => ReservationState::Active->value,
                'idempotency_key' => $idempotencyKey,
                'reserved_at' => now(),
            ]);
        }

        OrderItemCostSnapshot::query()
            ->where('order_item_id', $orderItem->id)
            ->update(['consumption_status' => 'RESERVED']);
    }

    /**
     * @param  list<array<string, mixed>>  $requirements
     */
    private function consumeOrderItemRequirements(
        Order $order,
        OrderItem $orderItem,
        array $requirements,
        int $locationId,
        ?User $actor,
        bool $allowOverride,
        ?string $overrideReason,
    ): void {
        $actualTotalCost = 0.0;

        foreach ($requirements as $req) {
            $ingId = (int) $req['ingredientId'];
            $qty = (float) $req['totalQuantity'];
            if ($qty <= 0) {
                continue;
            }

            $tx = $this->ledger->recordMovement($actor, [
                'restaurant_id' => $order->restaurant_id,
                'ingredient_id' => $ingId,
                'inventory_location_id' => $locationId,
                'transaction_type' => InventoryTransactionType::RecipeConsumption,
                'input_quantity' => $qty,
                'input_unit_id' => (int) $req['baseUnitId'],
                'reference_type' => 'order_item',
                'reference_id' => $orderItem->id,
                'reference_number' => $order->order_number,
                'idempotency_key' => "consume:order_item:{$orderItem->id}:ing:{$ingId}",
                'notes' => "Recipe consumption for {$order->order_number} ({$orderItem->food_name})",
                'allow_override' => $allowOverride,
                'override_reason' => $overrideReason,
            ]);

            $actualTotalCost = round($actualTotalCost + (float) ($tx->total_cost ?? 0), 4);
        }

        OrderItemCostSnapshot::query()
            ->where('order_item_id', $orderItem->id)
            ->update([
                'actual_total_cost' => $actualTotalCost,
                'consumption_status' => 'CONSUMED',
                'consumed_at' => now(),
            ]);
    }

    private function releaseOrderItemReservations(Order $order, OrderItem $orderItem, ?User $actor, string $reason): void
    {
        $activeReservations = InventoryReservation::query()
            ->where('order_item_id', $orderItem->id)
            ->where('status', ReservationState::Active->value)
            ->lockForUpdate()
            ->get();

        if ($activeReservations->isEmpty()) {
            return;
        }

        foreach ($activeReservations as $res) {
            $this->ledger->recordMovement($actor, [
                'restaurant_id' => $order->restaurant_id,
                'ingredient_id' => $res->ingredient_id,
                'inventory_location_id' => $res->inventory_location_id,
                'transaction_type' => InventoryTransactionType::ReservationRelease,
                'input_quantity' => (float) $res->quantity,
                'input_unit_id' => null,
                'reference_type' => 'order_item',
                'reference_id' => $orderItem->id,
                'reference_number' => $order->order_number,
                'idempotency_key' => "release:order_item:{$orderItem->id}:ing:{$res->ingredient_id}",
                'notes' => "Reservation released: {$reason}",
            ]);

            $res->update([
                'status' => ReservationState::Released->value,
                'released_at' => now(),
            ]);
        }

        OrderItemCostSnapshot::query()
            ->where('order_item_id', $orderItem->id)
            ->where('consumption_status', 'RESERVED')
            ->update(['consumption_status' => 'RELEASED']);
    }

    private function shouldConsumeAtOrderStatus(Restaurant $restaurant, OrderStatus $status): bool
    {
        $trigger = StockDeductionEvent::tryFrom((string) ($restaurant->stock_deduction_event ?? 'PREPARING'))
            ?? StockDeductionEvent::Preparing;

        return match ($trigger) {
            StockDeductionEvent::Confirmed => in_array($status, [
                OrderStatus::Confirmed,
                OrderStatus::Preparing,
                OrderStatus::Ready,
                OrderStatus::OutForDelivery,
                OrderStatus::Delivered,
            ], true),
            StockDeductionEvent::Preparing => in_array($status, [
                OrderStatus::Preparing,
                OrderStatus::Ready,
                OrderStatus::OutForDelivery,
                OrderStatus::Delivered,
            ], true),
            StockDeductionEvent::Delivered => $status === OrderStatus::Delivered,
        };
    }
}
