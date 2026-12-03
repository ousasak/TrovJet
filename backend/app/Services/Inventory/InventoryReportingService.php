<?php

namespace App\Services\Inventory;

use App\Enums\Auth\StaffPermission;
use App\Enums\Inventory\ApprovalStatus;
use App\Enums\Inventory\IngredientStatus;
use App\Enums\Inventory\InventoryTransactionType;
use App\Enums\Inventory\PurchaseOrderStatus;
use App\Enums\Inventory\RecipeStatus;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use App\Models\Inventory\Expense;
use App\Models\Inventory\GoodsReceipt;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\IngredientCostHistory;
use App\Models\Inventory\InventoryBatch;
use App\Models\Inventory\InventoryTransaction;
use App\Models\Inventory\InventoryWaste;
use App\Models\Inventory\OrderItemCostSnapshot;
use App\Models\Inventory\PurchaseOrder;
use App\Models\Kds\KitchenNotification;
use App\Models\Order\Order;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Order\RevenueMetricsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;

class InventoryReportingService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly RevenueMetricsService $revenueMetrics,
        private readonly RecipeCostService $recipeCosting,
    ) {}

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function resolveDateRange(array $filters): array
    {
        $tz = $this->revenueMetrics->timezone();
        $now = now($tz);

        $from = ! empty($filters['date_from'])
            ? Carbon::parse((string) $filters['date_from'], $tz)->timezone($tz)->startOfDay()
            : $now->copy()->subDays(29)->startOfDay();

        $to = ! empty($filters['date_to'])
            ? Carbon::parse((string) $filters['date_to'], $tz)->timezone($tz)->endOfDay()
            : $now->copy()->endOfDay();

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to, $tz];
    }

    /**
     * Module 13: Inventory Dashboard Cards, Charts, and Live Alerts.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function getDashboard(User $actor, array $filters = []): array
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::InventoryView, StaffPermission::ReportsInventory);
        [$from, $to, $tz] = $this->resolveDateRange($filters);

        $ingredients = Ingredient::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', IngredientStatus::Active->value)
            ->with(['category:id,name,name_km', 'baseUnit:id,code,name'])
            ->get();

        $totalIngredients = $ingredients->count();
        $totalStockItems = 0;
        $lowStockList = [];
        $outOfStockList = [];
        $valuationUsd = 0.0;

        foreach ($ingredients as $ing) {
            $onHand = (float) $ing->current_stock;
            $available = $ing->availableStock();
            if ($onHand > 0) {
                $totalStockItems++;
            }
            if ($onHand > 0 && $ing->average_unit_cost !== null) {
                $valuationUsd += $onHand * (float) $ing->average_unit_cost;
            }
            if ($ing->isOutOfStock()) {
                $outOfStockList[] = [
                    'id' => $ing->id,
                    'sku' => $ing->sku,
                    'name' => $ing->name,
                    'nameKm' => $ing->name_km,
                    'currentStock' => $onHand,
                    'availableStock' => $available,
                    'unitCode' => $ing->baseUnit?->code,
                ];
            } elseif ($ing->isLowStock()) {
                $lowStockList[] = [
                    'id' => $ing->id,
                    'sku' => $ing->sku,
                    'name' => $ing->name,
                    'nameKm' => $ing->name_km,
                    'currentStock' => $onHand,
                    'availableStock' => $available,
                    'threshold' => max((float) $ing->minimum_stock, (float) $ing->reorder_level),
                    'unitCode' => $ing->baseUnit?->code,
                ];
            }
        }

        $pendingPos = PurchaseOrder::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('status', [PurchaseOrderStatus::Draft->value, PurchaseOrderStatus::Submitted->value])
            ->count();

        $pendingReceiving = PurchaseOrder::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('status', [PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::PartiallyReceived->value])
            ->count();

        $wasteTotal = (float) InventoryWaste::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', ApprovalStatus::Approved->value)
            ->whereDate('waste_date', '>=', $from->toDateString())
            ->whereDate('waste_date', '<=', $to->toDateString())
            ->sum('total_cost');

        $snapshots = OrderItemCostSnapshot::query()
            ->where('order_item_cost_snapshots.restaurant_id', $restaurant->id)
            ->join('orders', 'orders.id', '=', 'order_item_cost_snapshots.order_id')
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->where('orders.payment_status', '!=', PaymentStatus::Refunded->value)
            ->whereBetween('orders.placed_at', [$from, $to])
            ->select([
                'order_item_cost_snapshots.*',
                'orders.placed_at as order_placed_at',
            ])
            ->get();

        $actualCogs = 0.0;
        $theoreticalRecipeCost = 0.0;
        $netFoodSales = 0.0;

        foreach ($snapshots as $snap) {
            $netFoodSales += (float) $snap->line_net_sales;
            $theoreticalRecipeCost += (float) ($snap->theoretical_total_cost ?? 0);
            if ($snap->consumption_status === 'CONSUMED') {
                $actualCogs += (float) ($snap->actual_total_cost ?? $snap->theoretical_total_cost ?? 0);
            }
        }

        $foodCostPercent = $netFoodSales > 0 ? round(($actualCogs / $netFoodSales) * 100, 2) : 0.0;

        // Time-series charts (Usage, Waste, Purchases, Food Cost)
        $seriesMap = [];
        $cursor = $from->copy()->startOfDay();
        $endDay = $to->copy()->startOfDay();
        while ($cursor->lte($endDay)) {
            $key = $cursor->toDateString();
            $seriesMap[$key] = [
                'date' => $key,
                'usageCost' => 0.0,
                'wasteCost' => 0.0,
                'purchaseCost' => 0.0,
                'salesUsd' => 0.0,
                'cogsUsd' => 0.0,
                'foodCostPercent' => 0.0,
            ];
            $cursor->addDay();
        }

        $txs = InventoryTransaction::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('transaction_type', [
                InventoryTransactionType::RecipeConsumption->value,
                InventoryTransactionType::Waste->value,
                InventoryTransactionType::ExpiredStock->value,
                InventoryTransactionType::PurchaseReceived->value,
            ])
            ->whereBetween('transaction_date', [$from, $to])
            ->with(['ingredient:id,sku,name,name_km,base_unit_id', 'ingredient.baseUnit:id,code'])
            ->get();

        $consumedByIng = [];
        foreach ($txs as $tx) {
            $dayKey = $tx->transaction_date?->copy()->timezone($tz)->toDateString();
            $cost = (float) ($tx->total_cost ?? 0);
            $type = $tx->transaction_type instanceof InventoryTransactionType ? $tx->transaction_type : InventoryTransactionType::from((string) $tx->transaction_type);

            if ($type === InventoryTransactionType::RecipeConsumption) {
                if ($dayKey && isset($seriesMap[$dayKey])) {
                    $seriesMap[$dayKey]['usageCost'] = round($seriesMap[$dayKey]['usageCost'] + $cost, 2);
                }
                $ingId = $tx->ingredient_id;
                if (! isset($consumedByIng[$ingId])) {
                    $consumedByIng[$ingId] = [
                        'ingredientId' => $ingId,
                        'sku' => $tx->ingredient?->sku,
                        'name' => $tx->ingredient?->name ?? 'Unknown',
                        'nameKm' => $tx->ingredient?->name_km,
                        'unitCode' => $tx->ingredient?->baseUnit?->code ?? '',
                        'quantityConsumed' => 0.0,
                        'totalCost' => 0.0,
                    ];
                }
                $consumedByIng[$ingId]['quantityConsumed'] = round($consumedByIng[$ingId]['quantityConsumed'] + (float) $tx->quantity, 4);
                $consumedByIng[$ingId]['totalCost'] = round($consumedByIng[$ingId]['totalCost'] + $cost, 2);
            } elseif (in_array($type, [InventoryTransactionType::Waste, InventoryTransactionType::ExpiredStock], true)) {
                if ($dayKey && isset($seriesMap[$dayKey])) {
                    $seriesMap[$dayKey]['wasteCost'] = round($seriesMap[$dayKey]['wasteCost'] + $cost, 2);
                }
            } elseif ($type === InventoryTransactionType::PurchaseReceived) {
                if ($dayKey && isset($seriesMap[$dayKey])) {
                    $seriesMap[$dayKey]['purchaseCost'] = round($seriesMap[$dayKey]['purchaseCost'] + $cost, 2);
                }
            }
        }

        foreach ($snapshots as $snap) {
            if (! $snap->order_placed_at) {
                continue;
            }
            $dayKey = Carbon::parse($snap->order_placed_at)->timezone($tz)->toDateString();
            if (isset($seriesMap[$dayKey])) {
                $seriesMap[$dayKey]['salesUsd'] = round($seriesMap[$dayKey]['salesUsd'] + (float) $snap->line_net_sales, 2);
                if ($snap->consumption_status === 'CONSUMED') {
                    $seriesMap[$dayKey]['cogsUsd'] = round($seriesMap[$dayKey]['cogsUsd'] + (float) ($snap->actual_total_cost ?? $snap->theoretical_total_cost ?? 0), 2);
                }
            }
        }

        foreach ($seriesMap as $key => $point) {
            $seriesMap[$key]['foodCostPercent'] = $point['salesUsd'] > 0
                ? round(($point['cogsUsd'] / $point['salesUsd']) * 100, 2)
                : 0.0;
        }

        $topConsumed = collect(array_values($consumedByIng))
            ->sortByDesc('quantityConsumed')
            ->take(8)
            ->values()
            ->all();

        $topExpensive = collect(array_values($consumedByIng))
            ->sortByDesc('totalCost')
            ->take(8)
            ->values()
            ->all();

        // Expiring & expired batches
        $todayStr = now($tz)->toDateString();
        $soonStr = now($tz)->addDays(7)->toDateString();

        $expiringBatches = InventoryBatch::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('remaining_qty', '>', 0)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', $soonStr)
            ->with(['ingredient:id,sku,name,name_km,base_unit_id', 'ingredient.baseUnit:id,code'])
            ->orderBy('expiry_date')
            ->limit(25)
            ->get()
            ->map(static fn (InventoryBatch $b): array => [
                'id' => $b->id,
                'ingredientId' => $b->ingredient_id,
                'ingredientName' => $b->ingredient?->name,
                'sku' => $b->ingredient?->sku,
                'batchNumber' => $b->batch_number,
                'remainingQty' => (float) $b->remaining_qty,
                'unitCode' => $b->ingredient?->baseUnit?->code,
                'expiryDate' => $b->expiry_date?->toDateString(),
                'isExpired' => $b->expiry_date !== null && $b->expiry_date->toDateString() < $todayStr,
            ])
            ->values()
            ->all();

        // Recent significant cost increases (>= 5%)
        $costIncreases = IngredientCostHistory::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereNotNull('previous_average_cost')
            ->where('previous_average_cost', '>', 0)
            ->whereRaw('new_average_cost > previous_average_cost * 1.05')
            ->whereBetween('recorded_at', [$from, $to])
            ->with(['ingredient:id,sku,name,base_unit_id', 'ingredient.baseUnit:id,code'])
            ->latest('recorded_at')
            ->limit(10)
            ->get()
            ->map(static fn (IngredientCostHistory $h): array => [
                'ingredientId' => $h->ingredient_id,
                'sku' => $h->ingredient?->sku,
                'name' => $h->ingredient?->name,
                'previousCost' => (float) $h->previous_average_cost,
                'newCost' => (float) $h->new_average_cost,
                'changePercent' => round((((float) $h->new_average_cost - (float) $h->previous_average_cost) / (float) $h->previous_average_cost) * 100, 2),
                'recordedAt' => $h->recorded_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        // Branch comparison for authorized multi-branch actors
        $accessibleIds = $this->scope->accessibleRestaurantIds($actor);
        $branchComparison = [];
        if (count($accessibleIds) > 1) {
            $branches = Restaurant::query()->whereIn('id', $accessibleIds)->orderBy('id')->get();
            foreach ($branches as $br) {
                $brValuation = (float) Ingredient::query()
                    ->where('restaurant_id', $br->id)
                    ->where('status', IngredientStatus::Active->value)
                    ->whereNotNull('average_unit_cost')
                    ->where('current_stock', '>', 0)
                    ->selectRaw('COALESCE(SUM(current_stock * average_unit_cost), 0) as val')
                    ->value('val');
                $brLow = Ingredient::query()
                    ->where('restaurant_id', $br->id)
                    ->where('status', IngredientStatus::Active->value)
                    ->whereRaw('((current_stock - reserved_stock) <= 0 OR ((current_stock - reserved_stock) <= (CASE WHEN reorder_level > minimum_stock THEN reorder_level ELSE minimum_stock END) AND (CASE WHEN reorder_level > minimum_stock THEN reorder_level ELSE minimum_stock END) > 0))')
                    ->count();

                $branchComparison[] = [
                    'restaurantId' => $br->id,
                    'slug' => $br->slug,
                    'name' => $br->name,
                    'inventoryValuationUsd' => round($brValuation, 2),
                    'lowOrOutCount' => $brLow,
                ];
            }
        }

        // Menu profitability snapshot for chart
        $menuAnalysis = $this->getMenuProfitability($actor, array_merge($filters, ['limit' => 10]));

        $notifications = KitchenNotification::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('type', ['LOW_STOCK', 'OUT_OF_STOCK', 'HIGH_WASTE'])
            ->whereNull('acknowledged_at')
            ->latest('created_at')
            ->limit(20)
            ->get()
            ->map(static fn (KitchenNotification $n): array => [
                'id' => $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'message' => $n->message,
                'payload' => $n->payload,
                'createdAt' => $n->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return [
            'timezone' => $tz,
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'cards' => [
                'totalIngredients' => $totalIngredients,
                'totalStockItems' => $totalStockItems,
                'lowStockIngredients' => count($lowStockList),
                'outOfStockIngredients' => count($outOfStockList),
                'inventoryValuationUsd' => round($valuationUsd, 2),
                'pendingPurchaseOrders' => $pendingPos,
                'pendingGoodsReceipts' => $pendingReceiving,
                'totalWasteCostUsd' => round($wasteTotal, 2),
                'actualIngredientCogsUsd' => round($actualCogs, 2),
                'estimatedRecipeCostUsd' => round($theoreticalRecipeCost, 2),
                'foodCostPercent' => $foodCostPercent,
            ],
            'charts' => [
                'trends' => array_values($seriesMap),
                'topConsumedIngredients' => $topConsumed,
                'topExpensiveIngredients' => $topExpensive,
                'menuGrossProfitComparison' => array_slice($menuAnalysis['items'], 0, 8),
                'branchComparison' => $branchComparison,
            ],
            'alerts' => [
                'lowStock' => $lowStockList,
                'outOfStock' => $outOfStockList,
                'expiringBatches' => $expiringBatches,
                'costIncreases' => $costIncreases,
                'notifications' => $notifications,
            ],
        ];
    }

    /**
     * Module 11: Menu Cost Analysis & Profitability Report.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function getMenuProfitability(User $actor, array $filters = []): array
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::RecipeCostView, StaffPermission::ReportsInventory, StaffPermission::ReportsProfit);
        [$from, $to, $tz] = $this->resolveDateRange($filters);

        $foods = Food::query()
            ->where('restaurant_id', $restaurant->id)
            ->when(! empty($filters['menu_category_id']), fn ($q) => $q->where('menu_category_id', (int) $filters['menu_category_id']))
            ->when(! empty($filters['food_id']), fn ($q) => $q->where('id', (int) $filters['food_id']))
            ->when(array_key_exists('available', $filters) && $filters['available'] !== '' && $filters['available'] !== null, function ($q) use ($filters): void {
                $q->where('available', filter_var($filters['available'], FILTER_VALIDATE_BOOLEAN));
            })
            ->with([
                'menuCategory:id,name',
                'recipes' => fn ($q) => $q->where('status', RecipeStatus::Active->value)->with(['optionChoice', 'items.ingredient.baseUnit', 'items.unit', 'versions']),
            ])
            ->orderBy('menu_category_id')
            ->orderBy('position')
            ->get();

        // Sales & actual COGS per food in the selected date window
        $salesByFood = OrderItemCostSnapshot::query()
            ->where('order_item_cost_snapshots.restaurant_id', $restaurant->id)
            ->join('orders', 'orders.id', '=', 'order_item_cost_snapshots.order_id')
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->where('orders.payment_status', '!=', PaymentStatus::Refunded->value)
            ->whereBetween('orders.placed_at', [$from, $to])
            ->selectRaw('
                order_item_cost_snapshots.food_id,
                SUM(order_item_cost_snapshots.quantity) as qty_sold,
                SUM(order_item_cost_snapshots.line_net_sales) as net_sales,
                SUM(COALESCE(order_item_cost_snapshots.actual_total_cost, order_item_cost_snapshots.theoretical_total_cost, 0)) as actual_cogs
            ')
            ->groupBy('order_item_cost_snapshots.food_id')
            ->get()
            ->keyBy('food_id');

        $items = [];
        $missingRecipes = [];

        foreach ($foods as $food) {
            $activeRecipes = $food->recipes;
            $baseRecipe = $activeRecipes->firstWhere('food_option_choice_id', null);
            $salesRow = $salesByFood->get($food->id);

            $sellingPrice = round((float) ($food->discount_price ?? $food->price), 2);
            $taxRate = (float) ($restaurant->tax_rate_percent ?? 0);
            $netSellingPrice = $taxRate > 0 ? $sellingPrice : $sellingPrice; // TrovJet prices are tax-exclusive

            if ($baseRecipe === null && $activeRecipes->isEmpty()) {
                // Check combo resolution if combo meal
                if (($food->is_combo ?? false) && $food->comboItems()->exists()) {
                    $comboRes = $this->recipeCosting->resolveEffectiveRecipeForOrderItem($food, 1);
                    $unitCost = $comboRes['theoreticalUnitCost'];
                    $costComplete = $comboRes['costComplete'];
                    $estProfit = $costComplete && $unitCost !== null ? round($netSellingPrice - $unitCost, 2) : null;
                    $foodCostPct = ($costComplete && $unitCost !== null && $netSellingPrice > 0) ? round(($unitCost / $netSellingPrice) * 100, 2) : null;
                    $marginPct = ($estProfit !== null && $netSellingPrice > 0) ? round(($estProfit / $netSellingPrice) * 100, 2) : null;

                    $items[] = [
                        'foodId' => $food->id,
                        'slug' => $food->slug,
                        'sku' => $food->sku,
                        'name' => $food->name,
                        'category' => $food->menuCategory?->name,
                        'variationName' => 'Combo Meal',
                        'available' => (bool) $food->available,
                        'hasRecipe' => true,
                        'recipeId' => null,
                        'sellingPrice' => $sellingPrice,
                        'netSalesPrice' => $netSellingPrice,
                        'recipeCost' => $unitCost,
                        'costPerServing' => $unitCost,
                        'costComplete' => $costComplete,
                        'missingCostIngredients' => $comboRes['missingCostIngredients'],
                        'foodCostPercent' => $foodCostPct,
                        'estimatedGrossProfit' => $estProfit,
                        'grossMarginPercent' => $marginPct,
                        'costChangeUsd' => null,
                        'lastCostUpdate' => now()->toIso8601String(),
                        'qtySold' => (int) ($salesRow?->qty_sold ?? 0),
                        'periodNetSales' => round((float) ($salesRow?->net_sales ?? 0), 2),
                        'periodActualCogs' => round((float) ($salesRow?->actual_cogs ?? 0), 2),
                    ];

                    continue;
                }

                $missingRecipes[] = [
                    'foodId' => $food->id,
                    'slug' => $food->slug,
                    'name' => $food->name,
                    'category' => $food->menuCategory?->name,
                    'sellingPrice' => $sellingPrice,
                ];

                $items[] = [
                    'foodId' => $food->id,
                    'slug' => $food->slug,
                    'sku' => $food->sku,
                    'name' => $food->name,
                    'category' => $food->menuCategory?->name,
                    'variationName' => null,
                    'available' => (bool) $food->available,
                    'hasRecipe' => false,
                    'recipeId' => null,
                    'sellingPrice' => $sellingPrice,
                    'netSalesPrice' => $netSellingPrice,
                    'recipeCost' => null,
                    'costPerServing' => null,
                    'costComplete' => false,
                    'missingCostIngredients' => [],
                    'foodCostPercent' => null,
                    'estimatedGrossProfit' => null,
                    'grossMarginPercent' => null,
                    'costChangeUsd' => null,
                    'lastCostUpdate' => null,
                    'qtySold' => (int) ($salesRow?->qty_sold ?? 0),
                    'periodNetSales' => round((float) ($salesRow?->net_sales ?? 0), 2),
                    'periodActualCogs' => round((float) ($salesRow?->actual_cogs ?? 0), 2),
                ];

                continue;
            }

            foreach ($activeRecipes as $recipe) {
                $calc = $this->recipeCosting->calculateRecipeCost($recipe, persistCache: false);
                $prevVersion = $recipe->versions->where('version', '<', $recipe->version)->first();
                $costChange = ($prevVersion !== null && $prevVersion->cost_per_serving_snapshot !== null)
                    ? round($calc['costPerServing'] - (float) $prevVersion->cost_per_serving_snapshot, 4)
                    : null;

                $items[] = [
                    'foodId' => $food->id,
                    'slug' => $food->slug,
                    'sku' => $food->sku,
                    'name' => $food->name,
                    'category' => $food->menuCategory?->name,
                    'variationName' => $recipe->optionChoice?->name,
                    'available' => (bool) $food->available,
                    'hasRecipe' => true,
                    'recipeId' => $recipe->id,
                    'sellingPrice' => $calc['sellingPrice'],
                    'netSalesPrice' => $calc['sellingPrice'],
                    'recipeCost' => $calc['totalCost'],
                    'costPerServing' => $calc['costPerServing'],
                    'costComplete' => $calc['costComplete'],
                    'missingCostIngredients' => $calc['missingCostIngredients'],
                    'foodCostPercent' => $calc['foodCostPercent'],
                    'estimatedGrossProfit' => $calc['estimatedGrossProfit'],
                    'grossMarginPercent' => $calc['grossMarginPercent'],
                    'costChangeUsd' => $costChange,
                    'lastCostUpdate' => $recipe->cost_calculated_at?->toIso8601String() ?? $recipe->updated_at?->toIso8601String(),
                    'qtySold' => $recipe->food_option_choice_id === null ? (int) ($salesRow?->qty_sold ?? 0) : 0,
                    'periodNetSales' => $recipe->food_option_choice_id === null ? round((float) ($salesRow?->net_sales ?? 0), 2) : 0.0,
                    'periodActualCogs' => $recipe->food_option_choice_id === null ? round((float) ($salesRow?->actual_cogs ?? 0), 2) : 0.0,
                ];
            }
        }

        $withCost = collect($items)->filter(static fn (array $r): bool => $r['hasRecipe'] && $r['costComplete'] && $r['costPerServing'] !== null);

        return [
            'timezone' => $tz,
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'taxBasis' => 'Menu prices are tax-exclusive net selling prices before VAT.',
            'items' => $items,
            'highlights' => [
                'highestIngredientCost' => $withCost->sortByDesc('costPerServing')->take(5)->values()->all(),
                'lowestFoodCostPercent' => $withCost->filter(fn ($r) => $r['foodCostPercent'] !== null)->sortBy('foodCostPercent')->take(5)->values()->all(),
                'highestGrossProfit' => $withCost->sortByDesc('estimatedGrossProfit')->take(5)->values()->all(),
                'lowMarginProducts' => $withCost->filter(fn ($r) => $r['grossMarginPercent'] !== null && $r['grossMarginPercent'] < 60)->sortBy('grossMarginPercent')->take(10)->values()->all(),
                'costIncreasedProducts' => $withCost->filter(fn ($r) => $r['costChangeUsd'] !== null && $r['costChangeUsd'] > 0)->sortByDesc('costChangeUsd')->take(10)->values()->all(),
                'missingRecipes' => $missingRecipes,
            ],
        ];
    }

    /**
     * Ingredient usage, purchases, and waste aggregation report.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function getIngredientUsageReport(User $actor, array $filters = []): array
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::ReportsInventory, StaffPermission::InventoryView);
        [$from, $to, $tz] = $this->resolveDateRange($filters);

        $txs = InventoryTransaction::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereBetween('transaction_date', [$from, $to])
            ->when(! empty($filters['ingredient_id']), fn ($q) => $q->where('ingredient_id', (int) $filters['ingredient_id']))
            ->with(['ingredient.baseUnit', 'ingredient.category'])
            ->get();

        $byIngredient = [];
        foreach ($txs as $tx) {
            $ing = $tx->ingredient;
            if ($ing === null) {
                continue;
            }
            if (! isset($byIngredient[$ing->id])) {
                $byIngredient[$ing->id] = [
                    'ingredientId' => $ing->id,
                    'sku' => $ing->sku,
                    'name' => $ing->name,
                    'nameKm' => $ing->name_km,
                    'category' => $ing->category?->name,
                    'unitCode' => $ing->baseUnit?->code ?? '',
                    'purchasedQty' => 0.0,
                    'purchasedCost' => 0.0,
                    'consumedQty' => 0.0,
                    'consumedCost' => 0.0,
                    'wasteQty' => 0.0,
                    'wasteCost' => 0.0,
                    'adjustedNetQty' => 0.0,
                    'currentStock' => (float) $ing->current_stock,
                    'averageUnitCost' => $ing->average_unit_cost !== null ? (float) $ing->average_unit_cost : null,
                ];
            }

            $qty = (float) $tx->quantity;
            $cost = (float) ($tx->total_cost ?? 0);
            $type = $tx->transaction_type instanceof InventoryTransactionType ? $tx->transaction_type : InventoryTransactionType::from((string) $tx->transaction_type);

            if ($type === InventoryTransactionType::PurchaseReceived) {
                $byIngredient[$ing->id]['purchasedQty'] = round($byIngredient[$ing->id]['purchasedQty'] + $qty, 6);
                $byIngredient[$ing->id]['purchasedCost'] = round($byIngredient[$ing->id]['purchasedCost'] + $cost, 2);
            } elseif ($type === InventoryTransactionType::RecipeConsumption) {
                $byIngredient[$ing->id]['consumedQty'] = round($byIngredient[$ing->id]['consumedQty'] + $qty, 6);
                $byIngredient[$ing->id]['consumedCost'] = round($byIngredient[$ing->id]['consumedCost'] + $cost, 2);
            } elseif (in_array($type, [InventoryTransactionType::Waste, InventoryTransactionType::ExpiredStock], true)) {
                $byIngredient[$ing->id]['wasteQty'] = round($byIngredient[$ing->id]['wasteQty'] + $qty, 6);
                $byIngredient[$ing->id]['wasteCost'] = round($byIngredient[$ing->id]['wasteCost'] + $cost, 2);
            } elseif (in_array($type, [InventoryTransactionType::StockAdjustmentIn, InventoryTransactionType::StockAdjustmentOut], true)) {
                $byIngredient[$ing->id]['adjustedNetQty'] = round($byIngredient[$ing->id]['adjustedNetQty'] + (float) $tx->on_hand_delta, 6);
            }
        }

        $rows = collect(array_values($byIngredient))->sortByDesc('consumedCost')->values()->all();

        $totalPurchasedCost = round(array_sum(array_column($rows, 'purchasedCost')), 2);
        $totalConsumedCost = round(array_sum(array_column($rows, 'consumedCost')), 2);
        $totalWasteCost = round(array_sum(array_column($rows, 'wasteCost')), 2);

        $receiptsCount = GoodsReceipt::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereBetween('received_at', [$from, $to])
            ->count();

        return [
            'timezone' => $tz,
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'summary' => [
                'totalPurchasedCostUsd' => $totalPurchasedCost,
                'totalConsumedCostUsd' => $totalConsumedCost,
                'totalWasteCostUsd' => $totalWasteCost,
                'goodsReceiptsCount' => $receiptsCount,
            ],
            'items' => $rows,
        ];
    }

    /**
     * Module 12: Operating Expenses & Profit Summary (True Gross & Operating Profit).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function getProfitReport(User $actor, array $filters = []): array
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::ReportsProfit);
        [$from, $to, $tz] = $this->resolveDateRange($filters);

        $ordersQuery = Order::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereBetween('placed_at', [$from, $to]);

        $revSummary = $this->revenueMetrics->summarizeQuery(clone $ordersQuery);

        $grossSales = (float) $revSummary['grossSales'];
        $discounts = (float) $revSummary['discounts'];
        $refunds = (float) $revSummary['refundedAmount'];
        $netSales = round(max($grossSales - $discounts - $refunds, 0.0), 2);
        $deliveryAndServiceFees = round((float) $revSummary['deliveryFees'] + (float) $revSummary['serviceFees'], 2);

        $snapshots = OrderItemCostSnapshot::query()
            ->where('order_item_cost_snapshots.restaurant_id', $restaurant->id)
            ->join('orders', 'orders.id', '=', 'order_item_cost_snapshots.order_id')
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->where('orders.payment_status', '!=', PaymentStatus::Refunded->value)
            ->whereBetween('orders.placed_at', [$from, $to])
            ->get();

        $actualCogs = 0.0;
        $theoreticalCogs = 0.0;
        $incompleteCostItems = 0;
        $noRecipeItems = 0;

        foreach ($snapshots as $snap) {
            $theoreticalCogs += (float) ($snap->theoretical_total_cost ?? 0);
            if ($snap->consumption_status === 'CONSUMED') {
                $actualCogs += (float) ($snap->actual_total_cost ?? $snap->theoretical_total_cost ?? 0);
            }
            if ($snap->consumption_status === 'NO_RECIPE') {
                $noRecipeItems++;
            }
            if (! $snap->cost_complete) {
                $incompleteCostItems++;
            }
        }

        $actualCogs = round($actualCogs, 2);
        $theoreticalCogs = round($theoreticalCogs, 2);
        $grossProfit = round($netSales - $actualCogs, 2);
        $grossMarginPercent = $netSales > 0 ? round(($grossProfit / $netSales) * 100, 2) : 0.0;
        $foodCostPercent = $netSales > 0 ? round(($actualCogs / $netSales) * 100, 2) : 0.0;

        $wasteCost = round((float) InventoryWaste::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', ApprovalStatus::Approved->value)
            ->whereDate('waste_date', '>=', $from->toDateString())
            ->whereDate('waste_date', '<=', $to->toDateString())
            ->sum('total_cost'), 2);

        $approvedExpenses = Expense::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', ApprovalStatus::Approved->value)
            ->whereDate('expense_date', '>=', $from->toDateString())
            ->whereDate('expense_date', '<=', $to->toDateString())
            ->with('category:id,code,name,name_km')
            ->get();

        $totalOpEx = round((float) $approvedExpenses->sum('amount_usd'), 2);
        $opExByCategory = [];
        foreach ($approvedExpenses->groupBy('expense_category_id') as $catId => $group) {
            $first = $group->first();
            $opExByCategory[] = [
                'categoryId' => (int) $catId,
                'code' => $first?->category?->code,
                'name' => $first?->category?->name ?? 'Other',
                'nameKm' => $first?->category?->name_km,
                'count' => $group->count(),
                'amountUsd' => round((float) $group->sum('amount_usd'), 2),
            ];
        }

        $operatingProfit = round($grossProfit - $totalOpEx, 2);
        $operatingMarginPercent = $netSales > 0 ? round(($operatingProfit / $netSales) * 100, 2) : 0.0;

        return [
            'timezone' => $tz,
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'restaurant' => ['id' => $restaurant->id, 'slug' => $restaurant->slug, 'name' => $restaurant->name],
            'summary' => [
                'grossSales' => $grossSales,
                'discounts' => $discounts,
                'refunds' => $refunds,
                'netSales' => $netSales,
                'deliveryAndServiceFees' => $deliveryAndServiceFees,
                'collectedRevenue' => (float) $revSummary['collectedRevenue'],
                'actualIngredientCogs' => $actualCogs,
                'theoreticalRecipeCogs' => $theoreticalCogs,
                'cogsVariance' => round($actualCogs - $theoreticalCogs, 2),
                'foodCostPercent' => $foodCostPercent,
                'grossProfit' => $grossProfit,
                'grossMarginPercent' => $grossMarginPercent,
                'approvedWasteCost' => $wasteCost,
                'operatingExpenses' => $totalOpEx,
                'operatingProfit' => $operatingProfit,
                'operatingMarginPercent' => $operatingMarginPercent,
            ],
            'expensesByCategory' => $opExByCategory,
            'calculationScope' => [
                'taxBasis' => 'Net Sales excludes delivery/service pass-through fees and treats menu selling prices as tax-exclusive (collected tax = $0.00 unless VAT rules are added).',
                'cogsBasis' => 'Actual Ingredient COGS reflects consumed ingredient ledger snapshots on qualifying non-cancelled, non-fully-refunded orders.',
                'operatingProfitBasis' => 'Operating Profit = Gross Profit - Approved Operating Expenses. Payroll, depreciation, and income tax are excluded unless explicitly recorded as operating expenses.',
                'dataQuality' => [
                    'totalOrderItemsEvaluated' => $snapshots->count(),
                    'itemsWithoutRecipe' => $noRecipeItems,
                    'itemsWithIncompleteIngredientCost' => $incompleteCostItems,
                    'approvedWasteCostTrackedSeparately' => $wasteCost,
                ],
            ],
        ];
    }
}
