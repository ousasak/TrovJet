<?php

namespace App\Services\Table;

use App\Enums\Auth\StaffPermission;
use App\Enums\Kds\KitchenItemStatus;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentTransactionStatus;
use App\Enums\Table\DiningSessionStatus;
use App\Enums\Table\SplitBillStatus;
use App\Enums\Table\SplitBillType;
use App\Events\Table\DiningSessionUpdated;
use App\Models\Auth\User;
use App\Models\Catalog\ExchangeRate;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderPayment;
use App\Models\Table\DiningSession;
use App\Models\Table\SplitBill;
use App\Models\Table\SplitBillItem;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Order\PaymentLedgerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SplitBillService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly PaymentLedgerService $paymentLedger,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * Authoritative preliminary / final bill breakdown for a dining session.
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function buildSessionBill(User $actor, DiningSession $session): array
    {
        $session->loadMissing('restaurant');
        $this->permissions->authorize($actor, $session->restaurant, StaffPermission::TableView);

        $session->load([
            'restaurant',
            'primaryTable.floor',
            'waiter:id,name',
            'activeSessionTables.table',
            'orders.items.kitchenTicketItem.station',
            'orders.payments',
            'splitBills.items.orderItem',
            'splitBills.payments',
        ]);

        $exchangeRate = (float) (ExchangeRate::current()?->rate ?? config('trovjet.khr_per_usd', 4100));
        if ($exchangeRate <= 0) {
            $exchangeRate = 4100.0;
        }

        $activeOrders = $session->orders->filter(static function (Order $o): bool {
            $s = $o->status instanceof OrderStatus ? $o->status : OrderStatus::from((string) $o->status);

            return $s !== OrderStatus::Cancelled;
        })->values();

        $allocatedOrders = $this->computeOrderItemAllocations($activeOrders, useRemainingBalance: false);
        $summary = $session->financialSummary();

        $tableNumbers = $session->activeSessionTables
            ->map(static fn ($st): ?string => $st->table?->table_number)
            ->filter()
            ->values()
            ->all();
        if ($tableNumbers === [] && $session->primaryTable !== null) {
            $tableNumbers = [$session->primaryTable->table_number];
        }

        $activeSplitBills = $session->splitBills
            ->filter(static fn (SplitBill $sb): bool => ($sb->status instanceof SplitBillStatus ? $sb->status : SplitBillStatus::from((string) $sb->status)) !== SplitBillStatus::Voided)
            ->values();

        $totalKhr = (int) round(($summary['total'] * $exchangeRate) / 100) * 100;
        $outstandingKhr = (int) round(($summary['outstandingBalance'] * $exchangeRate) / 100) * 100;

        return [
            'sessionId' => $session->id,
            'sessionNumber' => $session->session_number,
            'status' => $session->status instanceof DiningSessionStatus ? $session->status->value : (string) $session->status,
            'restaurant' => [
                'name' => $session->restaurant->name,
                'phone' => $session->restaurant->phone,
                'address' => $session->restaurant->address,
                'paymentMethods' => $session->restaurant->enabledPaymentMethods(),
            ],
            'tableNumber' => $session->primaryTable?->table_number,
            'tableLabel' => implode(' + ', $tableNumbers),
            'guestCount' => (int) $session->guest_count,
            'waiterName' => $session->waiter?->name,
            'customerName' => $session->customer_name,
            'startedAt' => $session->started_at?->toIso8601String(),
            'billRequestedAt' => $session->bill_requested_at?->toIso8601String(),
            'closedAt' => $session->closed_at?->toIso8601String(),
            'exchangeRate' => $exchangeRate,
            'financials' => array_merge($summary, [
                'totalKhr' => $totalKhr,
                'outstandingKhr' => $outstandingKhr,
            ]),
            'orders' => $activeOrders->map(static function (Order $o) use ($allocatedOrders): array {
                $allocMap = $allocatedOrders[$o->id] ?? [];

                return [
                    'id' => $o->id,
                    'orderNumber' => $o->order_number,
                    'orderRound' => (int) ($o->order_round ?? 1),
                    'status' => $o->status instanceof OrderStatus ? $o->status->value : (string) $o->status,
                    'paymentStatus' => is_object($o->payment_status) ? $o->payment_status->value : (string) $o->payment_status,
                    'subtotal' => (float) $o->subtotal,
                    'discount' => (float) $o->discount,
                    'total' => (float) $o->total,
                    'paidAmount' => $o->collectedAmount(),
                    'outstandingBalance' => $o->outstandingAmount(),
                    'placedAt' => ($o->placed_at ?? $o->created_at)?->toIso8601String(),
                    'items' => $o->items->map(static function (OrderItem $item) use ($allocMap): array {
                        $alloc = $allocMap[$item->id] ?? null;

                        return [
                            'id' => $item->id,
                            'orderId' => $item->order_id,
                            'foodName' => $item->food_name,
                            'quantity' => (int) $item->quantity,
                            'unitPrice' => (float) $item->unit_price,
                            'lineTotal' => (float) $item->line_total,
                            'netTotal' => $alloc !== null ? round($alloc['netCents'] / 100, 2) : (float) $item->line_total,
                            'discountAllocated' => $alloc !== null ? round($alloc['discountCents'] / 100, 2) : 0.0,
                            'selections' => $item->selections ?? [],
                            'addons' => $item->addons ?? [],
                            'note' => (string) ($item->note ?? ''),
                            'isCancelled' => (bool) $item->is_cancelled,
                            'kitchenStatus' => $item->kitchenTicketItem?->status instanceof KitchenItemStatus
                                ? $item->kitchenTicketItem->status->value
                                : ($item->kitchenTicketItem?->status ? (string) $item->kitchenTicketItem->status : null),
                        ];
                    })->values()->all(),
                ];
            })->values()->all(),
            'payments' => $activeOrders->flatMap(static fn (Order $o) => $o->payments)->sortBy('id')->values(),
            'splitBills' => $activeSplitBills,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, SplitBill>
     *
     * @throws AuthorizationException
     */
    public function listSplitBills(User $actor, array $filters = []): Collection
    {
        $restaurant = $this->scope->resolveForActor($actor, $filters['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::TableView);

        $query = SplitBill::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['session.primaryTable', 'items.orderItem', 'payments'])
            ->latest('id');

        if (! empty($filters['dining_session_id'])) {
            $query->where('dining_session_id', (int) $filters['dining_session_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', strtoupper((string) $filters['status']));
        } else {
            $query->where('status', '!=', SplitBillStatus::Voided->value);
        }

        return $query->limit(100)->get();
    }

    /**
     * Create deterministic split bills (EQUAL, BY_ITEMS, CUSTOM_AMOUNT, BY_GUEST) inside a transaction.
     *
     * @param  array<string, mixed>  $payload
     * @return Collection<int, SplitBill>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createSplitBills(User $actor, DiningSession $session, array $payload): Collection
    {
        $session->loadMissing('restaurant');
        $this->permissions->authorize($actor, $session->restaurant, StaffPermission::SplitBillCreate);

        $splitType = SplitBillType::from((string) ($payload['split_type'] ?? SplitBillType::Equal->value));

        return DB::transaction(function () use ($actor, $session, $payload, $splitType): Collection {
            /** @var DiningSession $lockedSession */
            $lockedSession = DiningSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $sessionStatus = $lockedSession->status instanceof DiningSessionStatus
                ? $lockedSession->status
                : DiningSessionStatus::from((string) $lockedSession->status);

            if (! $sessionStatus->isActive()) {
                throw ValidationException::withMessages([
                    'session' => ["Cannot split bills for a dining session with status {$sessionStatus->value}."],
                ]);
            }

            $existingSplits = SplitBill::query()
                ->where('dining_session_id', $lockedSession->id)
                ->where('status', '!=', SplitBillStatus::Voided->value)
                ->lockForUpdate()
                ->get();

            $hasSettledOrProcessing = $existingSplits->contains(static function (SplitBill $sb): bool {
                $st = $sb->status instanceof SplitBillStatus ? $sb->status : SplitBillStatus::from((string) $sb->status);

                return in_array($st, [SplitBillStatus::Processing, SplitBillStatus::PartiallyPaid, SplitBillStatus::Paid], true);
            });

            if ($hasSettledOrProcessing) {
                throw ValidationException::withMessages([
                    'split_bills' => ['Split bill payments have already been initiated or collected. Voiding or replacing paid split bills is not allowed.'],
                ]);
            }

            if ($existingSplits->isNotEmpty()) {
                SplitBill::query()
                    ->whereIn('id', $existingSplits->pluck('id'))
                    ->update(['status' => SplitBillStatus::Voided->value]);
            }

            $orders = Order::query()
                ->where('dining_session_id', $lockedSession->id)
                ->where('status', '!=', OrderStatus::Cancelled->value)
                ->with(['items' => fn ($q) => $q->orderBy('id')])
                ->lockForUpdate()
                ->orderBy('order_round')
                ->orderBy('id')
                ->get();

            if ($orders->isEmpty()) {
                throw ValidationException::withMessages([
                    'session' => ['Dining session has no active orders to split.'],
                ]);
            }

            $hasInFlight = OrderPayment::query()
                ->whereIn('order_id', $orders->pluck('id'))
                ->whereIn('status', [PaymentTransactionStatus::Pending->value, PaymentTransactionStatus::Processing->value])
                ->exists();
            if ($hasInFlight) {
                throw ValidationException::withMessages([
                    'payment' => ['Cannot split bills while digital payments are pending verification.'],
                ]);
            }

            $totalPayableCents = 0;
            $grossSubtotalCents = 0;
            $discountCentsTotal = 0;
            foreach ($orders as $ord) {
                $ordTotalCents = (int) round((float) $ord->total * 100);
                $ordSettledCents = $this->paymentLedger->settledAmountCents($ord);
                $ordRemain = max($ordTotalCents - $ordSettledCents, 0);
                $totalPayableCents += $ordRemain;

                if ($ordTotalCents > 0 && $ordRemain > 0) {
                    $ratio = $ordRemain / $ordTotalCents;
                    $grossSubtotalCents += (int) round((float) $ord->subtotal * 100 * $ratio);
                    $discountCentsTotal += (int) round((float) $ord->discount * 100 * $ratio);
                }
            }

            if ($totalPayableCents <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Remaining unpaid balance for this dining session is $0.00.'],
                ]);
            }

            $billSpecs = match ($splitType) {
                SplitBillType::Equal => $this->buildEqualSplitSpecs($payload, $totalPayableCents, $grossSubtotalCents, $discountCentsTotal),
                SplitBillType::ByGuest => $this->buildGuestSplitSpecs($payload, $orders, $totalPayableCents, $grossSubtotalCents, $discountCentsTotal),
                SplitBillType::CustomAmount => $this->buildCustomAmountSpecs($payload, $totalPayableCents, $grossSubtotalCents, $discountCentsTotal),
                SplitBillType::ByItems => $this->buildByItemsSpecs($payload, $orders, $totalPayableCents),
            };

            $createdIds = [];
            foreach ($billSpecs as $idx => $spec) {
                $sb = SplitBill::query()->create([
                    'bill_number' => 'SB-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                    'restaurant_id' => $lockedSession->restaurant_id,
                    'dining_session_id' => $lockedSession->id,
                    'split_type' => $splitType->value,
                    'split_index' => $idx + 1,
                    'label' => $spec['label'],
                    'guest_name' => $spec['guest_name'] ?? null,
                    'subtotal' => round($spec['subtotalCents'] / 100, 2),
                    'discount' => round($spec['discountCents'] / 100, 2),
                    'tax_amount' => 0,
                    'service_charge' => 0,
                    'total_amount' => round($spec['totalCents'] / 100, 2),
                    'paid_amount' => 0,
                    'status' => SplitBillStatus::Unpaid->value,
                    'notes' => $spec['notes'] ?? null,
                    'created_by_user_id' => $actor->id,
                ]);

                foreach ($spec['items'] ?? [] as $itemRow) {
                    SplitBillItem::query()->create([
                        'split_bill_id' => $sb->id,
                        'order_id' => $itemRow['order_id'],
                        'order_item_id' => $itemRow['order_item_id'],
                        'quantity' => $itemRow['quantity'],
                        'unit_price' => round($itemRow['unitPriceCents'] / 100, 2),
                        'gross_amount' => round($itemRow['grossCents'] / 100, 2),
                        'discount_amount' => round($itemRow['discountCents'] / 100, 2),
                        'tax_amount' => 0,
                        'net_amount' => round($itemRow['netCents'] / 100, 2),
                    ]);
                }

                $createdIds[] = $sb->id;
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedSession->restaurant_id,
                action: 'split_bill.created',
                entityType: 'dining_session',
                entityId: $lockedSession->id,
                previousState: null,
                newState: [
                    'splitType' => $splitType->value,
                    'billCount' => count($createdIds),
                    'totalAllocated' => round($totalPayableCents / 100, 2),
                ],
                requestReference: $lockedSession->session_number,
            );

            DB::afterCommit(fn () => event(new DiningSessionUpdated($lockedSession->refresh(), 'split_bills_created')));

            return SplitBill::query()
                ->whereIn('id', $createdIds)
                ->with(['items.orderItem', 'payments', 'session.primaryTable'])
                ->orderBy('split_index')
                ->get();
        });
    }

    /**
     * Void unpaid split bills on a session so staff can re-split.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function resetUnpaidSplitBills(User $actor, DiningSession $session): void
    {
        $session->loadMissing('restaurant');
        $this->permissions->authorize($actor, $session->restaurant, StaffPermission::SplitBillManage);

        DB::transaction(function () use ($actor, $session): void {
            /** @var DiningSession $locked */
            $locked = DiningSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            $active = SplitBill::query()
                ->where('dining_session_id', $locked->id)
                ->where('status', '!=', SplitBillStatus::Voided->value)
                ->lockForUpdate()
                ->get();

            $blocked = $active->contains(static function (SplitBill $sb): bool {
                $st = $sb->status instanceof SplitBillStatus ? $sb->status : SplitBillStatus::from((string) $sb->status);

                return in_array($st, [SplitBillStatus::Processing, SplitBillStatus::PartiallyPaid, SplitBillStatus::Paid], true);
            });

            if ($blocked) {
                throw ValidationException::withMessages([
                    'split_bills' => ['Cannot reset split bills once payments have been initiated or collected.'],
                ]);
            }

            SplitBill::query()
                ->where('dining_session_id', $locked->id)
                ->where('status', SplitBillStatus::Unpaid->value)
                ->update(['status' => SplitBillStatus::Voided->value]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'split_bill.reset',
                entityType: 'dining_session',
                entityId: $locked->id,
                previousState: null,
                newState: ['voidedCount' => $active->count()],
                requestReference: $locked->session_number,
            );
        });
    }

    /**
     * Void a single unpaid split bill only if no other paid split bills depend on the partition,
     * or void all unpaid bills cleanly.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function voidSplitBill(User $actor, SplitBill $splitBill): void
    {
        $splitBill->loadMissing('session.restaurant');
        $this->permissions->authorize($actor, $splitBill->session->restaurant, StaffPermission::SplitBillManage);
        $this->resetUnpaidSplitBills($actor, $splitBill->session);
    }

    /**
     * Pay a single split bill using the Phase 2 PaymentLedgerService.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function paySplitBill(User $actor, SplitBill $splitBill, array $payload): array
    {
        $splitBill->loadMissing('session.restaurant');
        $this->permissions->authorize($actor, $splitBill->session->restaurant, StaffPermission::SplitBillPay);

        $result = $this->paymentLedger->recordDiningPayment(
            actor: $actor,
            session: $splitBill->session,
            payload: $payload,
            splitBill: $splitBill,
        );

        return [
            'splitBill' => $splitBill->refresh()->load(['items.orderItem', 'payments', 'allocations']),
            'payments' => $result['payments'],
            'allocations' => $result['allocations'],
            'totalAppliedUsd' => $result['totalAppliedUsd'],
            'changeAmount' => $result['changeAmount'],
            'currency' => $result['currency'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function buildEqualSplitSpecs(array $payload, int $totalPayableCents, int $grossSubtotalCents, int $discountCentsTotal): array
    {
        $count = (int) ($payload['split_count'] ?? 0);
        $labels = is_array($payload['labels'] ?? null) ? array_values($payload['labels']) : [];
        if ($count < 2 && count($labels) >= 2) {
            $count = count($labels);
        }

        if ($count < 2 || $count > 20) {
            throw ValidationException::withMessages([
                'split_count' => ['Equal split count must be between 2 and 20.'],
            ]);
        }

        $totals = $this->distributeEqually($totalPayableCents, $count);
        $subtotals = $this->distributeProportionalByWeights($grossSubtotalCents, $totals);
        $discounts = $this->distributeProportionalByWeights($discountCentsTotal, $totals);

        $specs = [];
        for ($i = 0; $i < $count; $i++) {
            $label = isset($labels[$i]) && filled($labels[$i]) ? trim((string) $labels[$i]) : 'Split #'.($i + 1);
            $specs[] = [
                'label' => $label,
                'guest_name' => $label,
                'subtotalCents' => $subtotals[$i],
                'discountCents' => $discounts[$i],
                'totalCents' => $totals[$i],
                'items' => [],
            ];
        }

        return $specs;
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function buildGuestSplitSpecs(array $payload, Collection $orders, int $totalPayableCents, int $grossSubtotalCents, int $discountCentsTotal): array
    {
        if (! empty($payload['bills']) && is_array($payload['bills'])) {
            $first = $payload['bills'][0] ?? [];
            if (is_array($first) && ! empty($first['items'])) {
                return $this->buildByItemsSpecs($payload, $orders, $totalPayableCents);
            }
            if (is_array($first) && isset($first['amount'])) {
                return $this->buildCustomAmountSpecs($payload, $totalPayableCents, $grossSubtotalCents, $discountCentsTotal);
            }
        }

        $guests = is_array($payload['guests'] ?? null) ? array_values($payload['guests']) : [];
        $count = count($guests) >= 2 ? count($guests) : (int) ($payload['split_count'] ?? 0);

        if ($count < 2 || $count > 20) {
            throw ValidationException::withMessages([
                'split_count' => ['Provide at least 2 guests or a split count between 2 and 20.'],
            ]);
        }

        $totals = $this->distributeEqually($totalPayableCents, $count);
        $subtotals = $this->distributeProportionalByWeights($grossSubtotalCents, $totals);
        $discounts = $this->distributeProportionalByWeights($discountCentsTotal, $totals);

        $specs = [];
        for ($i = 0; $i < $count; $i++) {
            $rawGuest = $guests[$i] ?? null;
            $name = is_array($rawGuest)
                ? trim((string) ($rawGuest['name'] ?? $rawGuest['label'] ?? 'Guest '.($i + 1)))
                : (is_string($rawGuest) && filled($rawGuest) ? trim($rawGuest) : 'Guest '.($i + 1));

            $specs[] = [
                'label' => $name,
                'guest_name' => $name,
                'subtotalCents' => $subtotals[$i],
                'discountCents' => $discounts[$i],
                'totalCents' => $totals[$i],
                'items' => [],
            ];
        }

        return $specs;
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function buildCustomAmountSpecs(array $payload, int $totalPayableCents, int $grossSubtotalCents, int $discountCentsTotal): array
    {
        $billsInput = $payload['bills'] ?? [];
        if (! is_array($billsInput) || count($billsInput) < 2) {
            throw ValidationException::withMessages([
                'bills' => ['Custom amount split requires at least 2 bills.'],
            ]);
        }

        $totals = [];
        $sumCents = 0;
        foreach ($billsInput as $idx => $bill) {
            $amountCents = (int) round((float) ($bill['amount'] ?? 0) * 100);
            if ($amountCents <= 0) {
                throw ValidationException::withMessages([
                    "bills.{$idx}.amount" => ['Each split bill amount must be greater than zero.'],
                ]);
            }
            $totals[] = $amountCents;
            $sumCents += $amountCents;
        }

        if ($sumCents !== $totalPayableCents) {
            throw ValidationException::withMessages([
                'bills' => ['Custom split amounts ($'.number_format($sumCents / 100, 2).') must equal remaining payable balance ($'.number_format($totalPayableCents / 100, 2).').'],
            ]);
        }

        $subtotals = $this->distributeProportionalByWeights($grossSubtotalCents, $totals);
        $discounts = $this->distributeProportionalByWeights($discountCentsTotal, $totals);

        $specs = [];
        foreach ($billsInput as $idx => $bill) {
            $label = filled($bill['label'] ?? null) ? trim((string) $bill['label']) : 'Split #'.($idx + 1);
            $specs[] = [
                'label' => $label,
                'guest_name' => filled($bill['guest_name'] ?? null) ? trim((string) $bill['guest_name']) : $label,
                'subtotalCents' => $subtotals[$idx],
                'discountCents' => $discounts[$idx],
                'totalCents' => $totals[$idx],
                'notes' => filled($bill['notes'] ?? null) ? trim((string) $bill['notes']) : null,
                'items' => [],
            ];
        }

        return $specs;
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function buildByItemsSpecs(array $payload, Collection $orders, int $totalPayableCents): array
    {
        $billsInput = $payload['bills'] ?? [];
        if (! is_array($billsInput) || count($billsInput) < 1) {
            throw ValidationException::withMessages([
                'bills' => ['Provide at least 1 split bill item allocation.'],
            ]);
        }

        $allocatedOrders = $this->computeOrderItemAllocations($orders, useRemainingBalance: true);

        // Flatten active OrderItems with exact per-unit cent arrays
        $itemPool = [];
        foreach ($orders as $order) {
            $orderAlloc = $allocatedOrders[$order->id] ?? [];
            foreach ($order->items as $item) {
                if ($item->is_cancelled) {
                    continue;
                }
                $alloc = $orderAlloc[$item->id] ?? null;
                if ($alloc === null) {
                    continue;
                }

                $qty = max(1, (int) $item->quantity);
                $netUnits = $this->distributeEqually($alloc['netCents'], $qty);
                $grossUnits = $this->distributeEqually($alloc['grossCents'], $qty);
                $discUnits = [];
                for ($u = 0; $u < $qty; $u++) {
                    $discUnits[$u] = max($grossUnits[$u] - $netUnits[$u], 0);
                }

                $itemPool[$item->id] = [
                    'item' => $item,
                    'qty' => $qty,
                    'consumed' => 0,
                    'netUnits' => $netUnits,
                    'grossUnits' => $grossUnits,
                    'discUnits' => $discUnits,
                ];
            }
        }

        $specs = [];
        $allocatedTotalCents = 0;

        foreach ($billsInput as $billIdx => $bill) {
            $billItemsInput = $bill['items'] ?? [];
            if (! is_array($billItemsInput) || $billItemsInput === []) {
                throw ValidationException::withMessages([
                    "bills.{$billIdx}.items" => ['Each item-based split bill must include at least one item.'],
                ]);
            }

            $seenInBill = [];
            $billItems = [];
            $billSubtotalCents = 0;
            $billDiscountCents = 0;
            $billTotalCents = 0;

            foreach ($billItemsInput as $itemIdx => $line) {
                $itemId = (int) ($line['order_item_id'] ?? 0);
                $rawQty = $line['quantity'] ?? 1;

                // Reject non-integer fractional splitting safely
                if (! is_numeric($rawQty) || (float) $rawQty != (float) ((int) $rawQty) || (int) $rawQty < 1) {
                    throw ValidationException::withMessages([
                        "bills.{$billIdx}.items.{$itemIdx}.quantity" => ['Split quantity must be a whole integer unit >= 1 (single-unit items cannot be fractionally split).'],
                    ]);
                }
                $reqQty = (int) $rawQty;

                if (! isset($itemPool[$itemId])) {
                    throw ValidationException::withMessages([
                        "bills.{$billIdx}.items.{$itemIdx}.order_item_id" => ['Selected item is cancelled or does not belong to an unpaid order in this session.'],
                    ]);
                }

                if (isset($seenInBill[$itemId])) {
                    throw ValidationException::withMessages([
                        "bills.{$billIdx}.items.{$itemIdx}.order_item_id" => ['Duplicate item allocation inside the same split bill.'],
                    ]);
                }
                $seenInBill[$itemId] = true;

                $poolEntry = &$itemPool[$itemId];
                if ($poolEntry['qty'] < $poolEntry['consumed'] + $reqQty) {
                    throw ValidationException::withMessages([
                        "bills.{$billIdx}.items.{$itemIdx}.quantity" => ["Cannot allocate {$reqQty} units of {$poolEntry['item']->food_name}; only ".($poolEntry['qty'] - $poolEntry['consumed']).' remaining.'],
                    ]);
                }

                $start = $poolEntry['consumed'];
                $netSum = 0;
                $grossSum = 0;
                $discSum = 0;
                for ($u = $start; $u < $start + $reqQty; $u++) {
                    $netSum += $poolEntry['netUnits'][$u];
                    $grossSum += $poolEntry['grossUnits'][$u];
                    $discSum += $poolEntry['discUnits'][$u];
                }
                $poolEntry['consumed'] += $reqQty;
                unset($poolEntry);

                /** @var OrderItem $oi */
                $oi = $itemPool[$itemId]['item'];
                $billItems[] = [
                    'order_id' => $oi->order_id,
                    'order_item_id' => $oi->id,
                    'quantity' => $reqQty,
                    'unitPriceCents' => (int) round((float) $oi->unit_price * 100),
                    'grossCents' => $grossSum,
                    'discountCents' => $discSum,
                    'netCents' => $netSum,
                ];

                $billSubtotalCents += $grossSum;
                $billDiscountCents += $discSum;
                $billTotalCents += $netSum;
            }

            $allocatedTotalCents += $billTotalCents;
            $label = filled($bill['label'] ?? null) ? trim((string) $bill['label']) : 'Split #'.($billIdx + 1);
            $specs[] = [
                'label' => $label,
                'guest_name' => filled($bill['guest_name'] ?? null) ? trim((string) $bill['guest_name']) : $label,
                'subtotalCents' => $billSubtotalCents,
                'discountCents' => $billDiscountCents,
                'totalCents' => $billTotalCents,
                'notes' => filled($bill['notes'] ?? null) ? trim((string) $bill['notes']) : null,
                'items' => $billItems,
            ];
        }

        // Collect any unassigned units into a Remainder bill if requested
        $remainingItems = [];
        $remSubtotal = 0;
        $remDiscount = 0;
        $remTotal = 0;

        foreach ($itemPool as $entry) {
            if ($entry['consumed'] >= $entry['qty']) {
                continue;
            }
            $remQty = $entry['qty'] - $entry['consumed'];
            $netSum = 0;
            $grossSum = 0;
            $discSum = 0;
            for ($u = $entry['consumed']; $u < $entry['qty']; $u++) {
                $netSum += $entry['netUnits'][$u];
                $grossSum += $entry['grossUnits'][$u];
                $discSum += $entry['discUnits'][$u];
            }

            /** @var OrderItem $oi */
            $oi = $entry['item'];
            $remainingItems[] = [
                'order_id' => $oi->order_id,
                'order_item_id' => $oi->id,
                'quantity' => $remQty,
                'unitPriceCents' => (int) round((float) $oi->unit_price * 100),
                'grossCents' => $grossSum,
                'discountCents' => $discSum,
                'netCents' => $netSum,
            ];
            $remSubtotal += $grossSum;
            $remDiscount += $discSum;
            $remTotal += $netSum;
        }

        $autoRemainder = filter_var($payload['auto_remainder'] ?? true, FILTER_VALIDATE_BOOLEAN);
        if ($remainingItems !== []) {
            if (! $autoRemainder) {
                throw ValidationException::withMessages([
                    'bills' => ['All active items must be allocated across split bills.'],
                ]);
            }

            $specs[] = [
                'label' => 'Remaining Balance',
                'guest_name' => 'Remaining Balance',
                'subtotalCents' => $remSubtotal,
                'discountCents' => $remDiscount,
                'totalCents' => $remTotal,
                'notes' => 'Auto-assigned unallocated items',
                'items' => $remainingItems,
            ];
            $allocatedTotalCents += $remTotal;
        }

        if ($allocatedTotalCents !== $totalPayableCents) {
            throw ValidationException::withMessages([
                'bills' => ['Split bill total ($'.number_format($allocatedTotalCents / 100, 2).') does not match payable balance ($'.number_format($totalPayableCents / 100, 2).').'],
            ]);
        }

        return $specs;
    }

    /**
     * Deterministically allocate each order's payable total (after discount/fees) across its active items using Hamilton largest-remainder rounding.
     *
     * @param  Collection<int, Order>  $orders
     * @return array<int, array<int, array{grossCents: int, netCents: int, discountCents: int}>>
     */
    private function computeOrderItemAllocations(Collection $orders, bool $useRemainingBalance): array
    {
        $result = [];

        foreach ($orders as $order) {
            $activeItems = $order->items->where('is_cancelled', false)->values();
            if ($activeItems->isEmpty()) {
                $result[$order->id] = [];

                continue;
            }

            $orderTotalCents = (int) round((float) $order->total * 100);
            $targetOrderCents = $useRemainingBalance
                ? max($orderTotalCents - $this->paymentLedger->settledAmountCents($order), 0)
                : $orderTotalCents;

            $grossWeights = $activeItems->map(static fn (OrderItem $i): int => max(0, (int) round((float) $i->line_total * 100)))->all();
            $netShares = $this->distributeProportionalByWeights($targetOrderCents, $grossWeights);

            $orderMap = [];
            foreach ($activeItems as $idx => $item) {
                $gross = $grossWeights[$idx];
                $net = $netShares[$idx];
                $orderMap[$item->id] = [
                    'grossCents' => $gross,
                    'netCents' => $net,
                    'discountCents' => max($gross - $net, 0),
                ];
            }
            $result[$order->id] = $orderMap;
        }

        return $result;
    }

    /**
     * @return list<int>
     */
    private function distributeEqually(int $totalCents, int $count): array
    {
        if ($count <= 0) {
            return [];
        }
        $base = intdiv($totalCents, $count);
        $rem = $totalCents % $count;
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = $base + ($i < $rem ? 1 : 0);
        }

        return $out;
    }

    /**
     * Hamilton largest-remainder proportional cent distribution guaranteeing exact sum === $totalCents.
     *
     * @param  list<int>  $weights
     * @return list<int>
     */
    private function distributeProportionalByWeights(int $totalCents, array $weights): array
    {
        $n = count($weights);
        if ($n === 0) {
            return [];
        }

        $sumWeights = array_sum($weights);
        if ($sumWeights <= 0) {
            return $this->distributeEqually($totalCents, $n);
        }

        $floors = [];
        $remainders = [];
        $allocated = 0;

        foreach ($weights as $idx => $w) {
            $exact = ($totalCents * $w) / $sumWeights;
            $floor = (int) floor($exact);
            $floors[$idx] = $floor;
            $remainders[$idx] = $exact - $floor;
            $allocated += $floor;
        }

        $leftover = $totalCents - $allocated;
        if ($leftover > 0) {
            $indices = array_keys($remainders);
            usort($indices, static fn (int $a, int $b): int => $remainders[$b] <=> $remainders[$a]);
            for ($k = 0; $k < $leftover; $k++) {
                $floors[$indices[$k % $n]]++;
            }
        }

        return array_values($floors);
    }
}
