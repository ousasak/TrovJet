<?php

namespace App\Services\Analytics;

use App\Enums\Auth\StaffPermission;
use App\Enums\Delivery\DeliveryCodStatus;
use App\Enums\Delivery\DeliveryStatus;
use App\Enums\Inventory\ApprovalStatus;
use App\Enums\Inventory\InventoryTransactionType;
use App\Enums\Loyalty\LoyaltyTransactionType;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use App\Models\Delivery\Delivery;
use App\Models\Delivery\DeliveryCodCollection;
use App\Models\Inventory\Expense;
use App\Models\Inventory\InventoryTransaction;
use App\Models\Inventory\OrderItemCostSnapshot;
use App\Models\Loyalty\CustomerLoyaltyAccount;
use App\Models\Loyalty\LoyaltyRedemption;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Promotion\Promotion;
use App\Models\Promotion\PromotionUsage;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class BusinessAnalyticsService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
    ) {}

    /**
     * Invalidate cached analytics snapshots for a branch after operational mutations.
     */
    public static function bumpCacheVersion(int $restaurantId): void
    {
        $key = "analytics:version:{$restaurantId}";
        $current = (int) Cache::get($key, 1);
        Cache::forever($key, $current + 1);
    }

    /**
     * Resolve authoritative date range anchored in Cambodia timezone (Asia/Phnom_Penh).
     *
     * @param  array<string, mixed>  $filters
     * @return array{timezone: string, preset: string, from: Carbon, to: Carbon, prevFrom: Carbon, prevTo: Carbon, fromStr: string, toStr: string}
     *
     * @throws ValidationException
     */
    public function resolveDateRange(array $filters): array
    {
        $tz = (string) config('app.timezone', 'Asia/Phnom_Penh');
        $now = now($tz);
        $preset = strtolower(trim((string) ($filters['preset'] ?? '')));

        try {
            if (filled($filters['date_from'] ?? null) || filled($filters['date_to'] ?? null)) {
                $from = filled($filters['date_from'] ?? null)
                    ? Carbon::parse((string) $filters['date_from'], $tz)->timezone($tz)->startOfDay()
                    : $now->copy()->subDays(29)->startOfDay();
                $to = filled($filters['date_to'] ?? null)
                    ? Carbon::parse((string) $filters['date_to'], $tz)->timezone($tz)->endOfDay()
                    : $now->copy()->endOfDay();
                $preset = $preset !== '' ? $preset : 'custom';
            } else {
                [$from, $to, $preset] = match ($preset) {
                    'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay(), 'today'],
                    'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay(), 'yesterday'],
                    '7d', 'last_7_days' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay(), '7d'],
                    'this_month' => [$now->copy()->startOfMonth()->startOfDay(), $now->copy()->endOfDay(), 'this_month'],
                    'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth()->startOfDay(), $now->copy()->subMonthNoOverflow()->endOfMonth()->endOfDay(), 'last_month'],
                    'this_year' => [$now->copy()->startOfYear()->startOfDay(), $now->copy()->endOfDay(), 'this_year'],
                    default => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay(), '30d'],
                };
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'date_from' => ['Provide valid YYYY-MM-DD dates.'],
            ]);
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $daysSpan = max((int) $from->diffInDays($to) + 1, 1);
        $prevTo = $from->copy()->subSecond();
        $prevFrom = $from->copy()->subDays($daysSpan)->startOfDay();

        return [
            'timezone' => $tz,
            'preset' => $preset,
            'from' => $from,
            'to' => $to,
            'prevFrom' => $prevFrom,
            'prevTo' => $prevTo,
            'fromStr' => $from->toDateString(),
            'toStr' => $to->toDateString(),
        ];
    }

    /**
     * Resolve authorized branch IDs cleanly.
     *
     * @param  array<string, mixed>  $filters
     * @return array{restaurantIds: list<int>, primaryRestaurant: ?Restaurant}
     *
     * @throws AuthorizationException
     */
    private function resolveScope(User $actor, array $filters, StaffPermission $perm = StaffPermission::AnalyticsView): array
    {
        if (filled($filters['restaurant_slug'] ?? null)) {
            $restaurant = $this->scope->resolveForActor($actor, (string) $filters['restaurant_slug']);
            $this->permissions->authorize($actor, $restaurant, $perm, StaffPermission::ReportsProfit);

            return ['restaurantIds' => [$restaurant->id], 'primaryRestaurant' => $restaurant];
        }

        $this->permissions->authorizeAction($actor, $perm, StaffPermission::ReportsProfit);
        $ids = $this->scope->accessibleRestaurantIds($actor);

        if ($ids === null) {
            $ids = Restaurant::query()->orderBy('id')->pluck('id')->map('intval')->values()->all();
        }

        $primary = $ids !== [] ? Restaurant::query()->find($ids[0]) : null;

        return ['restaurantIds' => $ids, 'primaryRestaurant' => $primary];
    }

    /**
     * Executive business overview + KPI comparison against previous equal-length window.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function overview(User $actor, array $filters = []): array
    {
        ['restaurantIds' => $restaurantIds, 'primaryRestaurant' => $primary] = $this->resolveScope($actor, $filters);
        $range = $this->resolveDateRange($filters);

        $ver = $primary !== null ? (int) Cache::get("analytics:version:{$primary->id}", 1) : 1;
        $cacheKey = 'analytics:overview:'.md5(json_encode([$restaurantIds, $range['fromStr'], $range['toStr'], $range['preset'], $ver]));

        if (app()->environment('testing')) {
            return $this->buildOverviewPayload($restaurantIds, $range);
        }

        return Cache::remember($cacheKey, 60, fn (): array => $this->buildOverviewPayload($restaurantIds, $range));
    }

    /**
     * @param  list<int>  $restaurantIds
     * @param  array<string, mixed>  $range
     * @return array<string, mixed>
     */
    private function buildOverviewPayload(array $restaurantIds, array $range): array
    {
        $current = $this->computeCoreWindowMetrics($restaurantIds, $range['from'], $range['to'], $range['timezone']);
        $previous = $this->computeCoreWindowMetrics($restaurantIds, $range['prevFrom'], $range['prevTo'], $range['timezone']);

        $growth = static function (float $cur, float $prev): ?float {
            if ($prev <= 0.0) {
                return $cur > 0 ? 100.0 : 0.0;
            }

            return round((($cur - $prev) / $prev) * 100, 1);
        };

        return [
            'timezone' => $range['timezone'],
            'preset' => $range['preset'],
            'range' => ['from' => $range['fromStr'], 'to' => $range['toStr']],
            'previousRange' => ['from' => $range['prevFrom']->toDateString(), 'to' => $range['prevTo']->toDateString()],
            'restaurantCount' => count($restaurantIds),
            'kpis' => array_merge($current['kpis'], [
                'netSalesGrowthPercent' => $growth($current['kpis']['netSales'], $previous['kpis']['netSales']),
                'ordersGrowthPercent' => $growth((float) $current['kpis']['ordersCount'], (float) $previous['kpis']['ordersCount']),
                'grossProfitGrowthPercent' => $growth($current['kpis']['grossProfit'], $previous['kpis']['grossProfit']),
                'operatingProfitGrowthPercent' => $growth($current['kpis']['operatingProfit'], $previous['kpis']['operatingProfit']),
            ]),
            'dailyTrend' => $current['dailyTrend'],
            'channelBreakdown' => $current['channelBreakdown'],
            'fulfilmentBreakdown' => $current['fulfilmentBreakdown'],
            'paymentBreakdown' => $current['paymentBreakdown'],
        ];
    }

    /**
     * Detailed Sales Breakdown (daily, hourly heatmap in Asia/Phnom_Penh, channels, branches).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function salesReport(User $actor, array $filters = []): array
    {
        ['restaurantIds' => $restaurantIds] = $this->resolveScope($actor, $filters);
        $range = $this->resolveDateRange($filters);

        $orders = Order::query()
            ->whereIn('restaurant_id', $restaurantIds ?: [0])
            ->whereBetween('placed_at', [$range['from'], $range['to']])
            ->with('restaurant:id,slug,name')
            ->get([
                'id', 'restaurant_id', 'channel', 'fulfilment', 'payment_method', 'payment_status',
                'status', 'subtotal', 'discount', 'delivery_fee', 'service_fee', 'total',
                'paid_amount', 'refunded_amount', 'placed_at',
            ]);

        $core = $this->computeCoreWindowMetrics($restaurantIds, $range['from'], $range['to'], $range['timezone']);

        $hourly = [];
        for ($h = 0; $h < 24; $h++) {
            $hourly[$h] = [
                'hour' => $h,
                'label' => sprintf('%02d:00', $h),
                'ordersCount' => 0,
                'netSales' => 0.0,
            ];
        }

        $branchMap = [];
        foreach ($orders as $order) {
            if ($order->status === OrderStatus::Cancelled || $order->payment_status === PaymentStatus::Refunded) {
                continue;
            }
            $net = $this->orderNetSales($order);
            $hour = (int) $order->placed_at->copy()->timezone($range['timezone'])->format('G');
            $hourly[$hour]['ordersCount']++;
            $hourly[$hour]['netSales'] = round($hourly[$hour]['netSales'] + $net, 2);

            $rid = (int) $order->restaurant_id;
            if (! isset($branchMap[$rid])) {
                $branchMap[$rid] = [
                    'restaurantId' => $rid,
                    'restaurantName' => $order->restaurant?->name ?? "Branch #{$rid}",
                    'restaurantSlug' => $order->restaurant?->slug,
                    'ordersCount' => 0,
                    'grossSales' => 0.0,
                    'discounts' => 0.0,
                    'refunds' => 0.0,
                    'netSales' => 0.0,
                    'collectedRevenue' => 0.0,
                ];
            }
            $branchMap[$rid]['ordersCount']++;
            $branchMap[$rid]['grossSales'] = round($branchMap[$rid]['grossSales'] + (float) $order->subtotal, 2);
            $branchMap[$rid]['discounts'] = round($branchMap[$rid]['discounts'] + (float) $order->discount, 2);
            $branchMap[$rid]['refunds'] = round($branchMap[$rid]['refunds'] + $order->refundedAmountValue(), 2);
            $branchMap[$rid]['netSales'] = round($branchMap[$rid]['netSales'] + $net, 2);
            $branchMap[$rid]['collectedRevenue'] = round($branchMap[$rid]['collectedRevenue'] + max($order->collectedAmount() - $order->refundedAmountValue(), 0.0), 2);
        }

        return [
            'timezone' => $range['timezone'],
            'preset' => $range['preset'],
            'range' => ['from' => $range['fromStr'], 'to' => $range['toStr']],
            'summary' => $core['kpis'],
            'dailyTrend' => $core['dailyTrend'],
            'hourlyDistribution' => array_values($hourly),
            'channelBreakdown' => $core['channelBreakdown'],
            'fulfilmentBreakdown' => $core['fulfilmentBreakdown'],
            'paymentBreakdown' => $core['paymentBreakdown'],
            'byBranch' => array_values($branchMap),
        ];
    }

    /**
     * Product, Category, Combo, and Ingredient COGS Margin Analytics.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function productAnalytics(User $actor, array $filters = []): array
    {
        ['restaurantIds' => $restaurantIds] = $this->resolveScope($actor, $filters);
        $range = $this->resolveDateRange($filters);

        $items = OrderItem::query()
            ->where('is_cancelled', false)
            ->whereHas('order', static function ($q) use ($restaurantIds, $range): void {
                $q->whereIn('restaurant_id', $restaurantIds ?: [0])
                    ->whereBetween('placed_at', [$range['from'], $range['to']])
                    ->where('status', '!=', OrderStatus::Cancelled->value)
                    ->where('payment_status', '!=', PaymentStatus::Refunded->value);
            })
            ->with(['food.menuCategory', 'order:id,subtotal,discount', 'costSnapshot'])
            ->get();

        $byFood = [];
        $byCategory = [];

        foreach ($items as $item) {
            $fid = (int) ($item->food_id ?? 0);
            $food = $item->food;
            $snap = $item->costSnapshot;

            $gross = (float) $item->line_total;
            $orderSub = max((float) ($item->order?->subtotal ?? 0), 0.0);
            $orderDisc = max((float) ($item->order?->discount ?? 0), 0.0);
            $propDisc = $orderSub > 0 ? round(($gross / $orderSub) * $orderDisc, 2) : 0.0;
            $netSales = $snap !== null ? (float) $snap->line_net_sales : round(max($gross - $propDisc, 0.0), 2);
            $cogs = (float) ($snap?->actual_total_cost ?? $snap?->theoretical_total_cost ?? 0.0);

            if (! isset($byFood[$fid])) {
                $byFood[$fid] = [
                    'foodId' => $fid,
                    'foodSlug' => $item->food_slug,
                    'name' => $item->food_name,
                    'category' => $food?->menuCategory?->name ?? 'Uncategorized',
                    'isCombo' => (bool) ($food?->is_combo ?? false),
                    'qtySold' => 0,
                    'grossRevenue' => 0.0,
                    'netRevenue' => 0.0,
                    'ingredientCogs' => 0.0,
                    'grossProfit' => 0.0,
                    'marginPercent' => 0.0,
                ];
            }

            $byFood[$fid]['qtySold'] += (int) $item->quantity;
            $byFood[$fid]['grossRevenue'] = round($byFood[$fid]['grossRevenue'] + $gross, 2);
            $byFood[$fid]['netRevenue'] = round($byFood[$fid]['netRevenue'] + $netSales, 2);
            $byFood[$fid]['ingredientCogs'] = round($byFood[$fid]['ingredientCogs'] + $cogs, 2);

            $catName = $byFood[$fid]['category'];
            if (! isset($byCategory[$catName])) {
                $byCategory[$catName] = [
                    'category' => $catName,
                    'qtySold' => 0,
                    'netRevenue' => 0.0,
                    'ingredientCogs' => 0.0,
                    'grossProfit' => 0.0,
                ];
            }
            $byCategory[$catName]['qtySold'] += (int) $item->quantity;
            $byCategory[$catName]['netRevenue'] = round($byCategory[$catName]['netRevenue'] + $netSales, 2);
            $byCategory[$catName]['ingredientCogs'] = round($byCategory[$catName]['ingredientCogs'] + $cogs, 2);
        }

        foreach ($byFood as &$row) {
            $row['grossProfit'] = round($row['netRevenue'] - $row['ingredientCogs'], 2);
            $row['marginPercent'] = $row['netRevenue'] > 0
                ? round(($row['grossProfit'] / $row['netRevenue']) * 100, 1)
                : 0.0;
        }
        unset($row);

        foreach ($byCategory as &$cat) {
            $cat['grossProfit'] = round($cat['netRevenue'] - $cat['ingredientCogs'], 2);
        }
        unset($cat);

        $rows = collect(array_values($byFood));
        $soldFoodIds = $rows->pluck('foodId')->filter()->all();
        $zeroSalesFoods = Food::query()
            ->whereIn('restaurant_id', $restaurantIds ?: [0])
            ->where('available', true)
            ->when($soldFoodIds !== [], fn ($q) => $q->whereNotIn('id', $soldFoodIds))
            ->with('menuCategory:id,name')
            ->limit(25)
            ->get()
            ->map(static fn (Food $f): array => [
                'foodId' => $f->id,
                'slug' => $f->slug,
                'name' => $f->name,
                'category' => $f->menuCategory?->name,
                'price' => (float) ($f->discount_price ?? $f->price),
                'isCombo' => (bool) $f->is_combo,
            ])
            ->values()
            ->all();

        return [
            'timezone' => $range['timezone'],
            'range' => ['from' => $range['fromStr'], 'to' => $range['toStr']],
            'topSellingByQuantity' => $rows->sortByDesc('qtySold')->take(15)->values()->all(),
            'topSellingByRevenue' => $rows->sortByDesc('netRevenue')->take(15)->values()->all(),
            'highestMarginProducts' => $rows->sortByDesc('grossProfit')->take(15)->values()->all(),
            'lowestMarginProducts' => $rows->filter(static fn (array $r): bool => $r['netRevenue'] > 0)->sortBy('marginPercent')->take(15)->values()->all(),
            'comboPerformance' => $rows->where('isCombo', true)->sortByDesc('netRevenue')->values()->all(),
            'categoryBreakdown' => collect(array_values($byCategory))->sortByDesc('netRevenue')->values()->all(),
            'zeroSalesItems' => $zeroSalesFoods,
        ];
    }

    /**
     * Customer Acquisition, Retention, Dormant Detection & RFM Segmentation.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function customerAnalytics(User $actor, array $filters = []): array
    {
        ['restaurantIds' => $restaurantIds] = $this->resolveScope($actor, $filters);
        $range = $this->resolveDateRange($filters);
        $inactiveDays = max((int) ($filters['inactive_days'] ?? 30), 7);

        $allQualifying = Order::query()
            ->whereIn('restaurant_id', $restaurantIds ?: [0])
            ->whereNotNull('user_id')
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereIn('payment_status', [PaymentStatus::Paid->value, PaymentStatus::PartiallyRefunded->value])
            ->with('user:id,name,email,phone')
            ->orderBy('placed_at')
            ->get(['id', 'user_id', 'total', 'refunded_amount', 'placed_at']);

        $perCustomer = [];
        foreach ($allQualifying as $ord) {
            $uid = (int) $ord->user_id;
            $netPaid = max((float) $ord->total - (float) ($ord->refunded_amount ?? 0), 0.0);
            if ($netPaid <= 0) {
                continue;
            }
            if (! isset($perCustomer[$uid])) {
                $perCustomer[$uid] = [
                    'userId' => $uid,
                    'name' => $ord->user?->name ?? "Customer #{$uid}",
                    'firstOrderAt' => $ord->placed_at,
                    'lastOrderAt' => $ord->placed_at,
                    'lifetimeOrders' => 0,
                    'lifetimeSpent' => 0.0,
                    'periodOrders' => 0,
                    'periodSpent' => 0.0,
                    'hasPriorOrderBeforePeriod' => false,
                ];
            }

            $perCustomer[$uid]['lifetimeOrders']++;
            $perCustomer[$uid]['lifetimeSpent'] = round($perCustomer[$uid]['lifetimeSpent'] + $netPaid, 2);
            $perCustomer[$uid]['lastOrderAt'] = $ord->placed_at;

            if ($ord->placed_at->lt($range['from'])) {
                $perCustomer[$uid]['hasPriorOrderBeforePeriod'] = true;
            }
            if ($ord->placed_at->between($range['from'], $range['to'])) {
                $perCustomer[$uid]['periodOrders']++;
                $perCustomer[$uid]['periodSpent'] = round($perCustomer[$uid]['periodSpent'] + $netPaid, 2);
            }
        }

        $nowTz = now($range['timezone']);
        $newCustomers = 0;
        $returningCustomers = 0;
        $activeInPeriod = 0;
        $repeatLifetimeCount = 0;
        $dormant = [];
        $segments = [
            'Champions' => 0,
            'Loyal' => 0,
            'Promising' => 0,
            'At Risk' => 0,
            'Hibernating' => 0,
        ];

        $tierByUser = CustomerLoyaltyAccount::query()
            ->whereIn('restaurant_id', $restaurantIds ?: [0])
            ->with('tier:id,code,name,name_km')
            ->get()
            ->keyBy('user_id');

        $customerRows = [];
        foreach ($perCustomer as $uid => $stats) {
            if ($stats['lifetimeOrders'] >= 2) {
                $repeatLifetimeCount++;
            }

            if ($stats['periodOrders'] > 0) {
                $activeInPeriod++;
                if ($stats['hasPriorOrderBeforePeriod']) {
                    $returningCustomers++;
                } else {
                    $newCustomers++;
                }
            }

            $recencyDays = (int) $stats['lastOrderAt']->diffInDays($nowTz);
            if ($recencyDays >= $inactiveDays && $recencyDays <= 180) {
                $dormant[] = [
                    'userId' => $uid,
                    'name' => $stats['name'],
                    'daysSinceLastOrder' => $recencyDays,
                    'lifetimeOrders' => $stats['lifetimeOrders'],
                    'lifetimeSpent' => $stats['lifetimeSpent'],
                    'lastOrderAt' => $stats['lastOrderAt']->toIso8601String(),
                ];
            }

            if ($recencyDays <= 21 && $stats['lifetimeOrders'] >= 4 && $stats['lifetimeSpent'] >= 80) {
                $segment = 'Champions';
            } elseif ($recencyDays <= 45 && $stats['lifetimeOrders'] >= 2) {
                $segment = 'Loyal';
            } elseif ($recencyDays <= 30 && $stats['lifetimeOrders'] === 1) {
                $segment = 'Promising';
            } elseif ($recencyDays <= 90 && $stats['lifetimeOrders'] >= 2) {
                $segment = 'At Risk';
            } else {
                $segment = 'Hibernating';
            }
            $segments[$segment]++;

            $acct = $tierByUser->get($uid);
            $customerRows[] = [
                'userId' => $uid,
                'name' => $stats['name'],
                'tierName' => $acct?->tier?->name,
                'pointsBalance' => (int) ($acct?->points_balance ?? 0),
                'lifetimeOrders' => $stats['lifetimeOrders'],
                'lifetimeSpent' => $stats['lifetimeSpent'],
                'averageOrderValue' => round($stats['lifetimeSpent'] / max($stats['lifetimeOrders'], 1), 2),
                'periodOrders' => $stats['periodOrders'],
                'periodSpent' => $stats['periodSpent'],
                'recencyDays' => $recencyDays,
                'segment' => $segment,
                'lastOrderAt' => $stats['lastOrderAt']->toIso8601String(),
            ];
        }

        $totalKnown = count($perCustomer);

        return [
            'timezone' => $range['timezone'],
            'range' => ['from' => $range['fromStr'], 'to' => $range['toStr']],
            'definitions' => [
                'newCustomers' => 'Customers whose first paid non-cancelled order fell within the selected range.',
                'returningCustomers' => 'Customers who ordered in the selected range and also had >= 1 qualifying order before it.',
                'retentionRatePercent' => 'returningCustomers / activeCustomersInPeriod * 100.',
                'dormantRule' => "Customers whose last qualifying order was {$inactiveDays}-180 days ago.",
            ],
            'summary' => [
                'totalKnownCustomers' => $totalKnown,
                'activeCustomersInPeriod' => $activeInPeriod,
                'newCustomers' => $newCustomers,
                'returningCustomers' => $returningCustomers,
                'retentionRatePercent' => $activeInPeriod > 0 ? round(($returningCustomers / $activeInPeriod) * 100, 1) : 0.0,
                'repeatPurchaseRatePercent' => $totalKnown > 0 ? round(($repeatLifetimeCount / $totalKnown) * 100, 1) : 0.0,
                'averageCustomerLifetimeValue' => $totalKnown > 0 ? round(collect($perCustomer)->avg('lifetimeSpent'), 2) : 0.0,
                'dormantCustomersCount' => count($dormant),
            ],
            'rfmSegments' => collect($segments)->map(static fn (int $cnt, string $name): array => ['segment' => $name, 'count' => $cnt])->values()->all(),
            'topCustomers' => collect($customerRows)->sortByDesc('lifetimeSpent')->take(20)->values()->all(),
            'dormantCustomers' => collect($dormant)->sortByDesc('lifetimeSpent')->take(20)->values()->all(),
        ];
    }

    /**
     * Delivery, Driver Performance, Zone Breakdown & COD Reconciliation Analytics.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function deliveryAnalytics(User $actor, array $filters = []): array
    {
        ['restaurantIds' => $restaurantIds] = $this->resolveScope($actor, $filters);
        $range = $this->resolveDateRange($filters);

        $deliveries = Delivery::query()
            ->whereIn('restaurant_id', $restaurantIds ?: [0])
            ->whereBetween('created_at', [$range['from'], $range['to']])
            ->with(['zone:id,name,name_km', 'driver:id,name', 'codCollection'])
            ->get();

        $completed = $deliveries->where('status', DeliveryStatus::Delivered);
        $failed = $deliveries->filter(static fn (Delivery $d): bool => in_array($d->status, [
            DeliveryStatus::DeliveryFailed,
            DeliveryStatus::CustomerUnavailable,
            DeliveryStatus::ReturnedToRestaurant,
        ], true));
        $cancelled = $deliveries->where('status', DeliveryStatus::DeliveryCancelled);
        $active = $deliveries->filter(static fn (Delivery $d): bool => in_array($d->status, DeliveryStatus::activeDriverStatuses(), true));

        $pickupDurations = $completed->filter(static fn (Delivery $d): bool => $d->assigned_at !== null && $d->picked_up_at !== null)
            ->map(static fn (Delivery $d): float => max(0, $d->assigned_at->diffInSeconds($d->picked_up_at) / 60.0));
        $transitDurations = $completed->filter(static fn (Delivery $d): bool => $d->picked_up_at !== null && $d->delivered_at !== null)
            ->map(static fn (Delivery $d): float => max(0, $d->picked_up_at->diffInSeconds($d->delivered_at) / 60.0));
        $totalDurations = $completed->filter(static fn (Delivery $d): bool => $d->created_at !== null && $d->delivered_at !== null)
            ->map(static fn (Delivery $d): float => max(0, $d->created_at->diffInSeconds($d->delivered_at) / 60.0));

        $slaEvaluated = $completed->filter(static fn (Delivery $d): bool => $d->estimated_delivery_at !== null && $d->delivered_at !== null);
        $slaOnTime = $slaEvaluated->filter(static fn (Delivery $d): bool => $d->delivered_at->lte($d->estimated_delivery_at))->count();

        $codRows = $deliveries->pluck('codCollection')->filter()->filter(static fn (DeliveryCodCollection $c): bool => $c->status !== DeliveryCodStatus::NotApplicable);

        $byZone = [];
        foreach ($deliveries as $del) {
            $zKey = (string) ($del->delivery_zone_id ?? 'unassigned');
            if (! isset($byZone[$zKey])) {
                $byZone[$zKey] = [
                    'zoneId' => $del->delivery_zone_id,
                    'zoneName' => $del->zone?->name ?? 'Default / Unzoned',
                    'totalDeliveries' => 0,
                    'deliveredCount' => 0,
                    'failedCount' => 0,
                    'deliveryFeesTotal' => 0.0,
                ];
            }
            $byZone[$zKey]['totalDeliveries']++;
            if ($del->status === DeliveryStatus::Delivered) {
                $byZone[$zKey]['deliveredCount']++;
                $byZone[$zKey]['deliveryFeesTotal'] = round($byZone[$zKey]['deliveryFeesTotal'] + (float) $del->delivery_fee, 2);
            } elseif (in_array($del->status, [DeliveryStatus::DeliveryFailed, DeliveryStatus::CustomerUnavailable, DeliveryStatus::ReturnedToRestaurant], true)) {
                $byZone[$zKey]['failedCount']++;
            }
        }

        $byDriver = [];
        foreach ($deliveries as $del) {
            if ($del->driver_user_id === null) {
                continue;
            }
            $did = (int) $del->driver_user_id;
            if (! isset($byDriver[$did])) {
                $byDriver[$did] = [
                    'driverUserId' => $did,
                    'driverName' => $del->driver?->name ?? "Driver #{$did}",
                    'totalDeliveries' => 0,
                    'deliveredCount' => 0,
                    'failedCount' => 0,
                    'codCollected' => 0.0,
                    'codDiscrepancy' => 0.0,
                    '_totalMins' => [],
                ];
            }
            $byDriver[$did]['totalDeliveries']++;
            if ($del->status === DeliveryStatus::Delivered) {
                $byDriver[$did]['deliveredCount']++;
                if ($del->assigned_at !== null && $del->delivered_at !== null) {
                    $byDriver[$did]['_totalMins'][] = max(0, $del->assigned_at->diffInSeconds($del->delivered_at) / 60.0);
                }
            } elseif (in_array($del->status, [DeliveryStatus::DeliveryFailed, DeliveryStatus::CustomerUnavailable, DeliveryStatus::ReturnedToRestaurant], true)) {
                $byDriver[$did]['failedCount']++;
            }
            if ($del->codCollection !== null && $del->codCollection->status !== DeliveryCodStatus::NotApplicable) {
                $byDriver[$did]['codCollected'] = round($byDriver[$did]['codCollected'] + (float) $del->codCollection->collected_amount, 2);
                $byDriver[$did]['codDiscrepancy'] = round($byDriver[$did]['codDiscrepancy'] + (float) $del->codCollection->discrepancy_amount, 2);
            }
        }

        foreach ($byDriver as &$drv) {
            $mins = collect($drv['_totalMins']);
            $drv['averageMinutes'] = $mins->isNotEmpty() ? round((float) $mins->avg(), 1) : null;
            unset($drv['_totalMins']);
        }
        unset($drv);

        $attempted = $completed->count() + $failed->count();

        return [
            'timezone' => $range['timezone'],
            'range' => ['from' => $range['fromStr'], 'to' => $range['toStr']],
            'summary' => [
                'totalDeliveries' => $deliveries->count(),
                'activeDeliveries' => $active->count(),
                'deliveredCount' => $completed->count(),
                'failedCount' => $failed->count(),
                'cancelledCount' => $cancelled->count(),
                'completionRatePercent' => $attempted > 0 ? round(($completed->count() / $attempted) * 100, 1) : 100.0,
                'onTimeSlaPercent' => $slaEvaluated->isNotEmpty() ? round(($slaOnTime / $slaEvaluated->count()) * 100, 1) : 100.0,
                'averageAssignToPickupMinutes' => $pickupDurations->isNotEmpty() ? round((float) $pickupDurations->avg(), 1) : null,
                'averagePickupToDeliveredMinutes' => $transitDurations->isNotEmpty() ? round((float) $transitDurations->avg(), 1) : null,
                'averageTotalDeliveryMinutes' => $totalDurations->isNotEmpty() ? round((float) $totalDurations->avg(), 1) : null,
                'deliveryFeeRevenue' => round((float) $completed->sum('delivery_fee'), 2),
                'codExpectedTotal' => round((float) $codRows->sum('expected_amount'), 2),
                'codCollectedTotal' => round((float) $codRows->sum('collected_amount'), 2),
                'codDiscrepancyTotal' => round((float) $codRows->sum('discrepancy_amount'), 2),
            ],
            'byZone' => array_values($byZone),
            'byDriver' => collect(array_values($byDriver))->sortByDesc('deliveredCount')->values()->all(),
        ];
    }

    /**
     * Loyalty Program Engagement, Liability, Tiers & Reward Analytics.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function loyaltyAnalytics(User $actor, array $filters = []): array
    {
        ['restaurantIds' => $restaurantIds] = $this->resolveScope($actor, $filters);
        $range = $this->resolveDateRange($filters);

        $accounts = CustomerLoyaltyAccount::query()
            ->whereIn('restaurant_id', $restaurantIds ?: [0])
            ->with('tier:id,code,name,name_km')
            ->get();

        $txs = LoyaltyTransaction::query()
            ->whereIn('restaurant_id', $restaurantIds ?: [0])
            ->whereBetween('occurred_at', [$range['from'], $range['to']])
            ->get();

        $earnedPts = (int) $txs->where('type', LoyaltyTransactionType::Earned)->sum('points');
        $redeemedPts = abs((int) $txs->where('type', LoyaltyTransactionType::Redeemed)->sum('points'));
        $expiredPts = abs((int) $txs->where('type', LoyaltyTransactionType::Expired)->sum('points'));
        $reversedPts = abs((int) $txs->where('type', LoyaltyTransactionType::RefundReversal)->sum('points'));

        $tierDist = [];
        foreach ($accounts as $acct) {
            $tName = $acct->tier?->name ?? 'Unassigned';
            $tierDist[$tName] = ($tierDist[$tName] ?? 0) + 1;
        }

        $redemptions = LoyaltyRedemption::query()
            ->whereIn('restaurant_id', $restaurantIds ?: [0])
            ->whereBetween('reserved_at', [$range['from'], $range['to']])
            ->with('reward:id,code,title,reward_type')
            ->get();

        $topRewards = [];
        foreach ($redemptions as $rd) {
            $rid = (int) $rd->loyalty_reward_id;
            if (! isset($topRewards[$rid])) {
                $topRewards[$rid] = [
                    'rewardId' => $rid,
                    'code' => $rd->reward?->code,
                    'title' => $rd->reward?->title ?? "Reward #{$rid}",
                    'count' => 0,
                    'pointsSpent' => 0,
                    'discountValueUsd' => 0.0,
                ];
            }
            $topRewards[$rid]['count']++;
            $topRewards[$rid]['pointsSpent'] += (int) $rd->points_spent;
            $topRewards[$rid]['discountValueUsd'] = round($topRewards[$rid]['discountValueUsd'] + (float) $rd->discount_amount_usd, 2);
        }

        return [
            'timezone' => $range['timezone'],
            'range' => ['from' => $range['fromStr'], 'to' => $range['toStr']],
            'summary' => [
                'totalEnrolledAccounts' => $accounts->count(),
                'outstandingPointsBalance' => (int) $accounts->sum('points_balance'),
                'pointsEarnedInPeriod' => $earnedPts,
                'pointsRedeemedInPeriod' => $redeemedPts,
                'pointsExpiredInPeriod' => $expiredPts,
                'pointsReversedInPeriod' => $reversedPts,
                'redemptionRatePercent' => $earnedPts > 0 ? round(($redeemedPts / $earnedPts) * 100, 1) : 0.0,
                'rewardsRedeemedCount' => $redemptions->count(),
                'loyaltyDiscountValueUsd' => round((float) $redemptions->where('status', 'APPLIED')->sum('discount_amount_usd'), 2),
            ],
            'tierDistribution' => collect($tierDist)->map(static fn (int $count, string $tier): array => ['tier' => $tier, 'count' => $count])->values()->all(),
            'topRewards' => collect(array_values($topRewards))->sortByDesc('count')->values()->all(),
        ];
    }

    /**
     * Promotion & Happy Hour Effectiveness & ROI Analytics.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function promotionAnalytics(User $actor, array $filters = []): array
    {
        ['restaurantIds' => $restaurantIds] = $this->resolveScope($actor, $filters);
        $range = $this->resolveDateRange($filters);

        $usages = PromotionUsage::query()
            ->whereIn('restaurant_id', $restaurantIds ?: [0])
            ->where('status', 'APPLIED')
            ->whereBetween('used_at', [$range['from'], $range['to']])
            ->with(['promotion', 'order:id,order_number,subtotal,discount,total,status,payment_status'])
            ->get();

        $byPromo = [];
        $totalDiscount = 0.0;
        $totalAttrRevenue = 0.0;

        foreach ($usages as $u) {
            if ($u->order === null || $u->order->status === OrderStatus::Cancelled || $u->order->payment_status === PaymentStatus::Refunded) {
                continue;
            }
            $pid = (int) $u->promotion_id;
            if (! isset($byPromo[$pid])) {
                $byPromo[$pid] = [
                    'promotionId' => $pid,
                    'name' => $u->promotion?->name ?? "Promotion #{$pid}",
                    'type' => $u->promotion?->type?->value ?? (string) $u->promotion?->type,
                    'isHappyHour' => (bool) ($u->promotion?->is_happy_hour ?? false),
                    'usageCount' => 0,
                    'uniqueCustomers' => [],
                    'discountGivenUsd' => 0.0,
                    'freeDeliverySavedUsd' => 0.0,
                    'attributableRevenueUsd' => 0.0,
                ];
            }
            $byPromo[$pid]['usageCount']++;
            if ($u->user_id !== null) {
                $byPromo[$pid]['uniqueCustomers'][$u->user_id] = true;
            }
            $disc = round((float) $u->discount_amount_usd + (float) $u->free_delivery_saved_usd, 2);
            $rev = round((float) $u->order->total, 2);
            $byPromo[$pid]['discountGivenUsd'] = round($byPromo[$pid]['discountGivenUsd'] + (float) $u->discount_amount_usd, 2);
            $byPromo[$pid]['freeDeliverySavedUsd'] = round($byPromo[$pid]['freeDeliverySavedUsd'] + (float) $u->free_delivery_saved_usd, 2);
            $byPromo[$pid]['attributableRevenueUsd'] = round($byPromo[$pid]['attributableRevenueUsd'] + $rev, 2);

            $totalDiscount = round($totalDiscount + $disc, 2);
            $totalAttrRevenue = round($totalAttrRevenue + $rev, 2);
        }

        $campaignRows = collect($byPromo)->map(static function (array $row): array {
            $cost = $row['discountGivenUsd'] + $row['freeDeliverySavedUsd'];
            $row['uniqueCustomers'] = count($row['uniqueCustomers']);
            $row['netIncrementalRoi'] = $cost > 0 ? round(($row['attributableRevenueUsd'] - $cost) / $cost, 2) : null;

            return $row;
        })->sortByDesc('attributableRevenueUsd')->values()->all();

        $activeCount = Promotion::query()->whereIn('restaurant_id', $restaurantIds ?: [0])->where('is_active', true)->count();

        return [
            'timezone' => $range['timezone'],
            'range' => ['from' => $range['fromStr'], 'to' => $range['toStr']],
            'summary' => [
                'activePromotionsCount' => $activeCount,
                'totalRedemptions' => collect($campaignRows)->sum('usageCount'),
                'totalDiscountCostUsd' => $totalDiscount,
                'attributableRevenueUsd' => $totalAttrRevenue,
                'overallNetRoiRatio' => $totalDiscount > 0 ? round(($totalAttrRevenue - $totalDiscount) / $totalDiscount, 2) : null,
            ],
            'campaigns' => $campaignRows,
        ];
    }

    /**
     * Executive Financial & Operating Profit Report integrating Phase 4 COGS & Expenses.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function profitAnalytics(User $actor, array $filters = []): array
    {
        ['restaurantIds' => $restaurantIds] = $this->resolveScope($actor, $filters, StaffPermission::ReportsProfit);
        $range = $this->resolveDateRange($filters);

        $core = $this->computeCoreWindowMetrics($restaurantIds, $range['from'], $range['to'], $range['timezone']);

        $expensesByCat = Expense::query()
            ->whereIn('restaurant_id', $restaurantIds ?: [0])
            ->where('status', ApprovalStatus::Approved->value)
            ->whereDate('expense_date', '>=', $range['fromStr'])
            ->whereDate('expense_date', '<=', $range['toStr'])
            ->with('category:id,code,name,name_km')
            ->get()
            ->groupBy('expense_category_id')
            ->map(static function (Collection $rows, $catId): array {
                $cat = $rows->first()?->category;

                return [
                    'categoryId' => (int) $catId,
                    'code' => $cat?->code,
                    'name' => $cat?->name ?? 'General Operating',
                    'nameKm' => $cat?->name_km,
                    'count' => $rows->count(),
                    'amountUsd' => round((float) $rows->sum('amount_usd'), 2),
                ];
            })
            ->values()
            ->all();

        return [
            'timezone' => $range['timezone'],
            'range' => ['from' => $range['fromStr'], 'to' => $range['toStr']],
            'summary' => $core['kpis'],
            'expensesByCategory' => $expensesByCat,
            'dailyTrend' => $core['dailyTrend'],
            'definitions' => [
                'netSales' => 'SUM(subtotal - discount - refunds) for qualifying non-cancelled, non-fully-refunded orders.',
                'actualIngredientCogs' => 'Actual inventory cost captured on consumed OrderItemCostSnapshots (falls back to theoretical snapshot cost when unconsumed).',
                'grossProfit' => 'netSales - actualIngredientCogs.',
                'operatingProfit' => 'grossProfit - approvedOperatingExpenses (approved waste is tracked separately to avoid double deduction from consumed COGS).',
            ],
        ];
    }

    /**
     * Neutralize CSV spreadsheet formula injection and serialize UTF-8 BOM CSV.
     *
     * @param  array<string, mixed>  $filters
     *
     * @throws AuthorizationException|ValidationException
     */
    public function exportCsv(User $actor, string $reportType, array $filters = []): string
    {
        $this->resolveScope($actor, $filters, StaffPermission::AnalyticsExport);

        $rows = [];
        $headers = [];

        switch (strtolower($reportType)) {
            case 'sales':
                $data = $this->salesReport($actor, $filters);
                $headers = ['Date', 'Orders', 'Gross Sales ($)', 'Discounts ($)', 'Refunds ($)', 'Net Sales ($)', 'Collected ($)'];
                foreach ($data['dailyTrend'] as $d) {
                    $rows[] = [$d['date'], $d['ordersCount'], $d['grossSales'], $d['discounts'], $d['refunds'], $d['netSales'], $d['collectedRevenue']];
                }
                break;

            case 'products':
                $data = $this->productAnalytics($actor, $filters);
                $headers = ['Food', 'Category', 'Combo', 'Qty Sold', 'Gross Revenue ($)', 'Net Revenue ($)', 'COGS ($)', 'Gross Profit ($)', 'Margin %'];
                foreach ($data['topSellingByRevenue'] as $p) {
                    $rows[] = [$p['name'], $p['category'], $p['isCombo'] ? 'Yes' : 'No', $p['qtySold'], $p['grossRevenue'], $p['netRevenue'], $p['ingredientCogs'], $p['grossProfit'], $p['marginPercent']];
                }
                break;

            case 'delivery':
                $data = $this->deliveryAnalytics($actor, $filters);
                $headers = ['Driver', 'Total Deliveries', 'Delivered', 'Failed', 'Avg Minutes', 'COD Collected ($)', 'COD Discrepancy ($)'];
                foreach ($data['byDriver'] as $drv) {
                    $rows[] = [$drv['driverName'], $drv['totalDeliveries'], $drv['deliveredCount'], $drv['failedCount'], $drv['averageMinutes'] ?? '', $drv['codCollected'], $drv['codDiscrepancy']];
                }
                break;

            case 'loyalty':
                $data = $this->loyaltyAnalytics($actor, $filters);
                $headers = ['Tier', 'Members Count'];
                foreach ($data['tierDistribution'] as $t) {
                    $rows[] = [$t['tier'], $t['count']];
                }
                break;

            case 'promotions':
                $data = $this->promotionAnalytics($actor, $filters);
                $headers = ['Campaign', 'Type', 'Happy Hour', 'Uses', 'Unique Customers', 'Discount ($)', 'Free Delivery ($)', 'Attributable Revenue ($)', 'ROI'];
                foreach ($data['campaigns'] as $c) {
                    $rows[] = [$c['name'], $c['type'], $c['isHappyHour'] ? 'Yes' : 'No', $c['usageCount'], $c['uniqueCustomers'], $c['discountGivenUsd'], $c['freeDeliverySavedUsd'], $c['attributableRevenueUsd'], $c['netIncrementalRoi'] ?? ''];
                }
                break;

            case 'customers':
                $data = $this->customerAnalytics($actor, $filters);
                $headers = ['Customer', 'Tier', 'Segment', 'Points Balance', 'Lifetime Orders', 'Lifetime Spent ($)', 'Period Orders', 'Period Spent ($)', 'Recency (Days)'];
                foreach ($data['topCustomers'] as $c) {
                    $rows[] = [$c['name'], $c['tierName'] ?? 'None', $c['segment'], $c['pointsBalance'], $c['lifetimeOrders'], $c['lifetimeSpent'], $c['periodOrders'], $c['periodSpent'], $c['recencyDays']];
                }
                break;

            default:
                $data = $this->profitAnalytics($actor, $filters);
                $headers = ['Metric', 'Value'];
                foreach ($data['summary'] as $k => $v) {
                    $rows[] = [$k, is_scalar($v) ? $v : json_encode($v)];
                }
                break;
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, array_map([$this, 'sanitizeCsvCell'], $headers));
        foreach ($rows as $row) {
            fputcsv($stream, array_map([$this, 'sanitizeCsvCell'], $row));
        }
        rewind($stream);
        $csv = stream_get_contents($stream) ?: '';
        fclose($stream);

        return $csv;
    }

    /**
     * @param  list<int>  $restaurantIds
     * @return array<string, mixed>
     */
    private function computeCoreWindowMetrics(array $restaurantIds, Carbon $from, Carbon $to, string $tz): array
    {
        $ids = $restaurantIds ?: [0];

        $orders = Order::query()
            ->whereIn('restaurant_id', $ids)
            ->whereBetween('placed_at', [$from, $to])
            ->get([
                'id', 'restaurant_id', 'user_id', 'channel', 'fulfilment', 'payment_method',
                'payment_status', 'status', 'subtotal', 'discount', 'promotion_discount',
                'loyalty_discount', 'tier_discount', 'delivery_fee', 'service_fee', 'total',
                'paid_amount', 'refunded_amount', 'placed_at',
            ]);

        $qualifying = $orders->filter(
            static fn (Order $o): bool => $o->status !== OrderStatus::Cancelled && $o->payment_status !== PaymentStatus::Refunded
        );

        $grossSales = 0.0;
        $discounts = 0.0;
        $refunds = 0.0;
        $netSales = 0.0;
        $deliveryAndServiceFees = 0.0;
        $collectedRevenue = 0.0;

        $daily = [];
        $curDay = $from->copy()->timezone($tz)->startOfDay();
        $endDay = $to->copy()->timezone($tz)->startOfDay();
        while ($curDay->lte($endDay)) {
            $k = $curDay->toDateString();
            $daily[$k] = [
                'date' => $k,
                'ordersCount' => 0,
                'grossSales' => 0.0,
                'discounts' => 0.0,
                'refunds' => 0.0,
                'netSales' => 0.0,
                'collectedRevenue' => 0.0,
            ];
            $curDay->addDay();
        }

        foreach ($qualifying as $ord) {
            $g = (float) $ord->subtotal;
            $d = (float) $ord->discount;
            $r = $ord->refundedAmountValue();
            $n = max($g - $d - $r, 0.0);
            $fees = (float) $ord->delivery_fee + (float) $ord->service_fee;
            $col = max($ord->collectedAmount() - $r, 0.0);

            $grossSales += $g;
            $discounts += $d;
            $refunds += $r;
            $netSales += $n;
            $deliveryAndServiceFees += $fees;
            $collectedRevenue += $col;

            $dk = $ord->placed_at->copy()->timezone($tz)->toDateString();
            if (isset($daily[$dk])) {
                $daily[$dk]['ordersCount']++;
                $daily[$dk]['grossSales'] = round($daily[$dk]['grossSales'] + $g, 2);
                $daily[$dk]['discounts'] = round($daily[$dk]['discounts'] + $d, 2);
                $daily[$dk]['refunds'] = round($daily[$dk]['refunds'] + $r, 2);
                $daily[$dk]['netSales'] = round($daily[$dk]['netSales'] + $n, 2);
                $daily[$dk]['collectedRevenue'] = round($daily[$dk]['collectedRevenue'] + $col, 2);
            }
        }

        $refundedOrdersCount = $orders->where('payment_status', PaymentStatus::Refunded)->count();
        $cancelledOrdersCount = $orders->where('status', OrderStatus::Cancelled)->count();
        foreach ($orders->where('payment_status', PaymentStatus::Refunded) as $ro) {
            $refunds += $ro->refundedAmountValue();
        }

        // Phase 4 COGS on qualifying orders
        $qualifyingIds = $qualifying->pluck('id')->all();
        $snapshots = $qualifyingIds !== []
            ? OrderItemCostSnapshot::query()->whereIn('order_id', $qualifyingIds)->get(['actual_total_cost', 'theoretical_total_cost'])
            : collect();

        $actualCogs = round((float) $snapshots->sum(static fn (OrderItemCostSnapshot $s): float => (float) ($s->actual_total_cost ?? $s->theoretical_total_cost ?? 0)), 2);
        $theoreticalCogs = round((float) $snapshots->sum('theoretical_total_cost'), 2);

        $approvedWaste = round(abs((float) InventoryTransaction::query()
            ->whereIn('restaurant_id', $ids)
            ->where('transaction_type', InventoryTransactionType::Waste->value)
            ->whereBetween('transaction_date', [$from, $to])
            ->sum('total_cost')), 2);

        $operatingExpenses = round((float) Expense::query()
            ->whereIn('restaurant_id', $ids)
            ->where('status', ApprovalStatus::Approved->value)
            ->whereDate('expense_date', '>=', $from->copy()->timezone($tz)->toDateString())
            ->whereDate('expense_date', '<=', $to->copy()->timezone($tz)->toDateString())
            ->sum('amount_usd'), 2);

        $netSales = round($netSales, 2);
        $grossProfit = round($netSales - $actualCogs, 2);
        $operatingProfit = round($grossProfit - $operatingExpenses, 2);
        $qCount = $qualifying->count();

        $channelBreakdown = [];
        foreach ([OrderChannel::Storefront, OrderChannel::Pos] as $ch) {
            $sub = $qualifying->where('channel', $ch);
            $channelBreakdown[] = [
                'channel' => $ch->value,
                'ordersCount' => $sub->count(),
                'netSales' => round((float) $sub->sum(fn (Order $o): float => $this->orderNetSales($o)), 2),
                'collectedRevenue' => round((float) $sub->sum(fn (Order $o): float => max($o->collectedAmount() - $o->refundedAmountValue(), 0.0)), 2),
            ];
        }

        $fulfilmentBreakdown = [];
        foreach ([FulfilmentType::Delivery, FulfilmentType::Pickup, FulfilmentType::DineIn] as $ft) {
            $sub = $qualifying->where('fulfilment', $ft);
            $fulfilmentBreakdown[] = [
                'fulfilment' => $ft->value,
                'ordersCount' => $sub->count(),
                'netSales' => round((float) $sub->sum(fn (Order $o): float => $this->orderNetSales($o)), 2),
            ];
        }

        $paymentBreakdown = [];
        foreach (PaymentMethod::cases() as $pm) {
            $sub = $qualifying->where('payment_method', $pm);
            if ($sub->isEmpty()) {
                continue;
            }
            $paymentBreakdown[] = [
                'method' => $pm->value,
                'ordersCount' => $sub->count(),
                'netSales' => round((float) $sub->sum(fn (Order $o): float => $this->orderNetSales($o)), 2),
            ];
        }

        $deliveries = Delivery::query()->whereIn('restaurant_id', $ids)->whereBetween('created_at', [$from, $to])->get(['status']);
        $delCompleted = $deliveries->where('status', DeliveryStatus::Delivered)->count();
        $delAttempted = $delCompleted + $deliveries->filter(static fn (Delivery $d): bool => in_array($d->status, [
            DeliveryStatus::DeliveryFailed, DeliveryStatus::CustomerUnavailable, DeliveryStatus::ReturnedToRestaurant,
        ], true))->count();

        $loyaltyTx = LoyaltyTransaction::query()->whereIn('restaurant_id', $ids)->whereBetween('occurred_at', [$from, $to])->get(['type', 'points']);
        $promoDiscounts = round((float) PromotionUsage::query()->whereIn('restaurant_id', $ids)->where('status', 'APPLIED')->whereBetween('used_at', [$from, $to])->sum('discount_amount_usd'), 2);

        return [
            'kpis' => [
                'ordersCount' => $qCount,
                'cancelledOrdersCount' => $cancelledOrdersCount,
                'refundedOrdersCount' => $refundedOrdersCount,
                'uniqueCustomersCount' => $qualifying->pluck('user_id')->filter()->unique()->count(),
                'grossSales' => round($grossSales, 2),
                'discounts' => round($discounts, 2),
                'refunds' => round($refunds, 2),
                'netSales' => $netSales,
                'averageOrderValue' => $qCount > 0 ? round($netSales / $qCount, 2) : 0.0,
                'deliveryAndServiceFees' => round($deliveryAndServiceFees, 2),
                'collectedRevenue' => round($collectedRevenue, 2),
                'actualIngredientCogs' => $actualCogs,
                'theoreticalRecipeCogs' => $theoreticalCogs,
                'foodCostPercent' => $netSales > 0 ? round(($actualCogs / $netSales) * 100, 1) : 0.0,
                'grossProfit' => $grossProfit,
                'grossMarginPercent' => $netSales > 0 ? round(($grossProfit / $netSales) * 100, 1) : 0.0,
                'approvedWasteCost' => $approvedWaste,
                'operatingExpenses' => $operatingExpenses,
                'operatingProfit' => $operatingProfit,
                'operatingMarginPercent' => $netSales > 0 ? round(($operatingProfit / $netSales) * 100, 1) : 0.0,
                'deliveriesTotal' => $deliveries->count(),
                'deliveriesCompleted' => $delCompleted,
                'deliveryCompletionRatePercent' => $delAttempted > 0 ? round(($delCompleted / $delAttempted) * 100, 1) : 100.0,
                'loyaltyPointsEarned' => (int) $loyaltyTx->where('type', LoyaltyTransactionType::Earned)->sum('points'),
                'loyaltyPointsRedeemed' => abs((int) $loyaltyTx->where('type', LoyaltyTransactionType::Redeemed)->sum('points')),
                'promotionDiscountUsd' => $promoDiscounts,
            ],
            'dailyTrend' => array_values($daily),
            'channelBreakdown' => $channelBreakdown,
            'fulfilmentBreakdown' => $fulfilmentBreakdown,
            'paymentBreakdown' => $paymentBreakdown,
        ];
    }

    private function orderNetSales(Order $order): float
    {
        return round(max((float) $order->subtotal - (float) $order->discount - $order->refundedAmountValue(), 0.0), 2);
    }

    private function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }
}
