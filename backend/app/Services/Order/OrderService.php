<?php

namespace App\Services\Order;

use App\Enums\Auth\UserRole;
use App\Enums\Catalog\RestaurantStatus;
use App\Enums\Order\CashShiftStatus;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Enums\Order\PaymentTransactionStatus;
use App\Enums\Table\DiningSessionStatus;
use App\Enums\Table\ReservationStatus;
use App\Enums\Table\TableStatus;
use App\Events\Order\OrderPlaced;
use App\Events\Table\DiningSessionUpdated;
use App\Events\Table\TableStateUpdated;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\ExchangeRate;
use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use App\Models\Customer\CustomerAddress;
use App\Models\Order\CashShift;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderPayment;
use App\Models\Order\OrderStatusHistory;
use App\Models\Table\DiningSession;
use App\Models\Table\DiningSessionTable;
use App\Models\Table\DiningTable;
use App\Models\Table\TableReservation;
use App\Models\Table\TableStatusHistory;
use App\Services\Audit\FinancialAuditService;
use App\Services\Cashier\CashierShiftService;
use App\Services\Catalog\CouponValidationService;
use App\Services\Catalog\CurrentShopService;
use App\Services\Delivery\DeliveryDispatchService;
use App\Services\Delivery\DeliveryZoneService;
use App\Services\Inventory\StockDeductionService;
use App\Services\Kds\KdsService;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Promotion\PromotionPricingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        private readonly CurrentShopService $currentShop,
        private readonly CouponValidationService $couponValidator,
        private readonly KdsService $kdsService,
        private readonly PaymentLedgerService $paymentLedger,
        private readonly CashierShiftService $cashierShifts,
        private readonly FinancialAuditService $audit,
        private readonly StockDeductionService $stockDeduction,
        private readonly DeliveryZoneService $deliveryZones,
        private readonly DeliveryDispatchService $deliveryDispatch,
        private readonly LoyaltyService $loyalty,
        private readonly PromotionPricingService $promoPricing,
    ) {}

    /**
     * Authoritative dry-run pricing quote for POS cart & coupon verification.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws AuthorizationException|ValidationException
     */
    public function previewOrder(User $actor, array $payload, OrderChannel $channel = OrderChannel::Pos): array
    {
        $quote = $this->prepareQuote(
            actor: $actor,
            payload: $payload,
            channel: $channel,
            lockCoupon: false,
            requireDeliveryAddress: false,
            enforceMinimumOrder: false,
        );

        $minimumOrder = (float) ($quote['minimumOrder'] ?? $quote['restaurant']->minimum_order);
        $belowMinimumOrder = $channel !== OrderChannel::Pos
            && $quote['fulfilment'] === FulfilmentType::Delivery
            && $quote['subtotal'] < $minimumOrder;

        return [
            'restaurantSlug' => $quote['restaurant']->slug,
            'fulfilment' => $quote['fulfilment']->value,
            'couponCode' => $quote['coupon']?->code ?? ($quote['promotion']?->code ?? null),
            'exchangeRate' => $quote['exchangeRate'],
            'minimumOrder' => $minimumOrder,
            'belowMinimumOrder' => $belowMinimumOrder,
            'deliveryEligible' => (bool) ($quote['deliveryEligible'] ?? true),
            'deliveryZoneReason' => $quote['deliveryZoneReason'] ?? null,
            'deliveryZoneMessage' => $quote['deliveryZoneMessage'] ?? null,
            'deliveryZone' => $quote['deliveryZone'] !== null ? [
                'id' => $quote['deliveryZone']->id,
                'name' => $quote['deliveryZone']->name,
                'nameKm' => $quote['deliveryZone']->name_km,
                'estimatedMinutes' => (int) $quote['deliveryZone']->estimated_minutes,
                'minimumOrderAmount' => (float) $quote['deliveryZone']->minimum_order_amount,
            ] : null,
            'estimatedDeliveryMinutes' => $quote['estimatedDeliveryMinutes'],
            'appliedPromotions' => $quote['appliedPromotions'],
            'discountBreakdown' => $quote['discountBreakdown'],
            'summary' => [
                'subtotal' => $quote['subtotal'],
                'discount' => $quote['discount'],
                'promotionDiscount' => $quote['promotionDiscount'],
                'tierDiscount' => $quote['tierDiscount'],
                'loyaltyDiscount' => $quote['loyaltyDiscount'],
                'deliveryFee' => $quote['deliveryFee'],
                'serviceFee' => $quote['serviceFee'],
                'total' => $quote['total'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function placeOrder(?User $customer, array $payload, OrderChannel $channel = OrderChannel::Storefront): Order
    {
        $idempotencyKey = filled($payload['idempotency_key'] ?? null)
            ? trim((string) $payload['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = Order::query()
                ->where('idempotency_key', $idempotencyKey)
                ->with(['restaurant', 'user', 'items', 'statusHistories'])
                ->first();

            if ($existing !== null) {
                if ($channel !== OrderChannel::Pos && $customer !== null && $existing->user_id !== $customer->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Idempotency key belongs to another order.'],
                    ]);
                }

                // Ensure KDS ticket exists idempotently without creating duplicates
                $this->kdsService->syncTicketForOrder($existing, $customer);

                return $existing->refresh()->load([
                    'restaurant',
                    'user',
                    'items',
                    'statusHistories',
                    'kitchenTicket.items.station',
                    'payments',
                    'diningSession.primaryTable',
                    'diningSession.activeSessionTables.table',
                    'diningTable',
                    'originTable',
                ]);
            }
        }

        return DB::transaction(function () use ($customer, $payload, $channel, $idempotencyKey): Order {
            $quote = $this->prepareQuote($customer, $payload, $channel, lockCoupon: true);

            /** @var Restaurant $restaurant */
            $restaurant = $quote['restaurant'];
            /** @var FulfilmentType $fulfilment */
            $fulfilment = $quote['fulfilment'];
            /** @var PaymentMethod $paymentMethod */
            $paymentMethod = $quote['paymentMethod'];
            /** @var ?Coupon $coupon */
            $coupon = $quote['coupon'];
            $subtotal = $quote['subtotal'];
            $discount = $quote['discount'];
            $deliveryFee = $quote['deliveryFee'];
            $serviceFee = $quote['serviceFee'];
            $total = $quote['total'];
            $exchangeRate = $quote['exchangeRate'];
            $preparedItems = $quote['preparedItems'];

            $diningSession = null;
            $diningTable = null;
            $orderRound = 1;
            $createdSessionEvents = false;

            if ($fulfilment === FulfilmentType::DineIn || ! empty($payload['dining_session_id']) || ! empty($payload['dining_table_id'])) {
                if (! ($restaurant->dine_in_enabled ?? true)) {
                    throw ValidationException::withMessages([
                        'fulfilment' => ['Dine-in service is currently disabled in shop settings.'],
                    ]);
                }

                if (! empty($payload['dining_session_id'])) {
                    /** @var ?DiningSession $diningSession */
                    $diningSession = DiningSession::query()
                        ->where('restaurant_id', $restaurant->id)
                        ->lockForUpdate()
                        ->find((int) $payload['dining_session_id']);

                    if ($diningSession === null) {
                        throw ValidationException::withMessages([
                            'dining_session_id' => ['Selected dining session does not exist for this restaurant.'],
                        ]);
                    }

                    $sessionStatus = $diningSession->status instanceof DiningSessionStatus
                        ? $diningSession->status
                        : DiningSessionStatus::from((string) $diningSession->status);

                    if (! in_array($sessionStatus, [DiningSessionStatus::Open, DiningSessionStatus::BillRequested], true)) {
                        throw ValidationException::withMessages([
                            'dining_session_id' => ["Cannot add orders to a dining session with status {$sessionStatus->value}."],
                        ]);
                    }

                    /** @var DiningTable $diningTable */
                    $diningTable = DiningTable::query()
                        ->where('restaurant_id', $restaurant->id)
                        ->lockForUpdate()
                        ->findOrFail($diningSession->primary_table_id);

                    $tblStatus = $diningTable->status instanceof TableStatus
                        ? $diningTable->status
                        : TableStatus::from((string) $diningTable->status);

                    if (! $diningTable->is_active || $tblStatus === TableStatus::Inactive) {
                        throw ValidationException::withMessages([
                            'dining_table_id' => ['Cannot place orders for an inactive table.'],
                        ]);
                    }

                    if ($sessionStatus === DiningSessionStatus::BillRequested) {
                        $diningSession->update(['status' => DiningSessionStatus::Open->value]);
                        $attachedTableIds = DiningSessionTable::query()
                            ->where('dining_session_id', $diningSession->id)
                            ->where('status', 'ACTIVE')
                            ->pluck('dining_table_id')
                            ->all();
                        if ($attachedTableIds !== []) {
                            DiningTable::query()
                                ->whereIn('id', $attachedTableIds)
                                ->update(['status' => TableStatus::Occupied->value]);
                            foreach ($attachedTableIds as $tid) {
                                TableStatusHistory::query()->create([
                                    'restaurant_id' => $restaurant->id,
                                    'dining_table_id' => $tid,
                                    'dining_session_id' => $diningSession->id,
                                    'previous_status' => TableStatus::BillRequested->value,
                                    'new_status' => TableStatus::Occupied->value,
                                    'changed_by_user_id' => $customer?->id,
                                    'reason' => 'Reopened tab for additional order round',
                                    'occurred_at' => now(),
                                ]);
                            }
                        }
                    }
                } elseif (! empty($payload['dining_table_id'])) {
                    /** @var ?DiningTable $diningTable */
                    $diningTable = DiningTable::query()
                        ->where('restaurant_id', $restaurant->id)
                        ->lockForUpdate()
                        ->find((int) $payload['dining_table_id']);

                    if ($diningTable === null) {
                        throw ValidationException::withMessages([
                            'dining_table_id' => ['Selected dining table does not belong to this restaurant.'],
                        ]);
                    }

                    $tblStatus = $diningTable->status instanceof TableStatus
                        ? $diningTable->status
                        : TableStatus::from((string) $diningTable->status);

                    if (! $diningTable->is_active || $tblStatus === TableStatus::Inactive) {
                        throw ValidationException::withMessages([
                            'dining_table_id' => ['Inactive tables cannot receive orders.'],
                        ]);
                    }

                    if ($tblStatus === TableStatus::WaitingForCleaning) {
                        throw ValidationException::withMessages([
                            'dining_table_id' => ['Table is waiting for cleaning before seating new guests.'],
                        ]);
                    }

                    if ($diningTable->current_session_id !== null) {
                        /** @var DiningSession $diningSession */
                        $diningSession = DiningSession::query()
                            ->where('restaurant_id', $restaurant->id)
                            ->lockForUpdate()
                            ->findOrFail($diningTable->current_session_id);

                        $sessionStatus = $diningSession->status instanceof DiningSessionStatus
                            ? $diningSession->status
                            : DiningSessionStatus::from((string) $diningSession->status);

                        if (! in_array($sessionStatus, [DiningSessionStatus::Open, DiningSessionStatus::BillRequested], true)) {
                            throw ValidationException::withMessages([
                                'dining_table_id' => ["Table session is {$sessionStatus->value} and cannot accept new orders."],
                            ]);
                        }

                        if ($sessionStatus === DiningSessionStatus::BillRequested) {
                            $diningSession->update(['status' => DiningSessionStatus::Open->value]);
                            $diningTable->update(['status' => TableStatus::Occupied->value]);
                        }
                    } else {
                        if ($tblStatus === TableStatus::Reserved) {
                            $checkedInRes = TableReservation::query()
                                ->where('dining_table_id', $diningTable->id)
                                ->where('status', ReservationStatus::CheckedIn->value)
                                ->exists();
                            if ($checkedInRes) {
                                throw ValidationException::withMessages([
                                    'dining_table_id' => ['Table is held for a checked-in reservation. Seat the reservation instead.'],
                                ]);
                            }
                        }

                        if (! in_array($tblStatus, [TableStatus::Available, TableStatus::Reserved], true)) {
                            throw ValidationException::withMessages([
                                'dining_table_id' => ["Table status {$tblStatus->value} cannot accept a new dine-in session."],
                            ]);
                        }

                        $waiterId = isset($payload['waiter_user_id']) ? (int) $payload['waiter_user_id'] : $customer?->id;
                        $diningSession = DiningSession::query()->create([
                            'session_number' => 'SES-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                            'restaurant_id' => $restaurant->id,
                            'primary_table_id' => $diningTable->id,
                            'guest_count' => max(1, (int) ($payload['guest_count'] ?? 1)),
                            'waiter_user_id' => $waiterId,
                            'customer_name' => filled($payload['customer_name'] ?? null) ? trim((string) $payload['customer_name']) : null,
                            'customer_phone' => filled($payload['customer_phone'] ?? null) ? trim((string) $payload['customer_phone']) : null,
                            'status' => DiningSessionStatus::Open->value,
                            'started_by_user_id' => $customer?->id ?? $waiterId,
                            'started_at' => now(),
                        ]);

                        DiningSessionTable::query()->create([
                            'dining_session_id' => $diningSession->id,
                            'dining_table_id' => $diningTable->id,
                            'restaurant_id' => $restaurant->id,
                            'is_primary' => true,
                            'status' => 'ACTIVE',
                            'attached_at' => now(),
                            'attached_by_user_id' => $customer?->id,
                        ]);

                        $diningTable->update([
                            'status' => TableStatus::Occupied->value,
                            'current_session_id' => $diningSession->id,
                        ]);

                        TableStatusHistory::query()->create([
                            'restaurant_id' => $restaurant->id,
                            'dining_table_id' => $diningTable->id,
                            'dining_session_id' => $diningSession->id,
                            'previous_status' => $tblStatus->value,
                            'new_status' => TableStatus::Occupied->value,
                            'changed_by_user_id' => $customer?->id,
                            'reason' => "Dine-in session {$diningSession->session_number} started from POS",
                            'occurred_at' => now(),
                        ]);

                        $createdSessionEvents = true;
                    }
                } else {
                    throw ValidationException::withMessages([
                        'dining_table_id' => ['A dining table or active dining session is required for dine-in orders.'],
                    ]);
                }

                $orderRound = (int) (Order::query()->where('dining_session_id', $diningSession->id)->max('order_round') ?? 0) + 1;
            }

            $address = $quote['address'];
            $customerName = filled($payload['customer_name'] ?? null)
                ? trim((string) $payload['customer_name'])
                : ($address['recipientName']
                    ?? $diningSession?->customer_name
                    ?? ($diningTable !== null ? "Table {$diningTable->table_number}" : ($channel === OrderChannel::Pos ? 'Walk-in Customer' : $customer?->name)));
            $customerPhone = filled($payload['customer_phone'] ?? null)
                ? trim((string) $payload['customer_phone'])
                : ($address['phone'] ?? $diningSession?->customer_phone ?? ($channel === OrderChannel::Pos ? null : $customer?->phone));

            $paidAmount = null;
            $changeAmount = null;
            $paymentStatus = PaymentStatus::Unpaid;
            $paymentVerifiedAt = null;
            $paymentVerifiedByUserId = null;
            $initialStatus = OrderStatus::Pending;
            $cashierShift = null;
            $rawPaidAmount = null;
            $completeImmediately = false;

            if ($channel === OrderChannel::Pos) {
                if (! empty($payload['cash_shift_id'])) {
                    $requestedShift = CashShift::query()
                        ->where('restaurant_id', $restaurant->id)
                        ->lockForUpdate()
                        ->find((int) $payload['cash_shift_id']);
                    if ($requestedShift === null || $requestedShift->status !== CashShiftStatus::Open) {
                        throw ValidationException::withMessages([
                            'cash_shift_id' => ['Selected cashier shift is invalid or already closed.'],
                        ]);
                    }
                    if ($customer !== null && $customer->role === UserRole::RestaurantStaff && (int) $requestedShift->cashier_user_id !== (int) $customer->id) {
                        throw new AuthorizationException('Cashiers cannot assign POS orders to another cashier\'s shift.');
                    }
                    $cashierShift = $requestedShift;
                } elseif ($customer !== null) {
                    $cashierShift = $this->cashierShifts->findActiveShiftForCashier($customer, $restaurant->id);
                }

                $completeImmediately = filter_var($payload['complete_immediately'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $rawPaidAmount = isset($payload['paid_amount']) && $payload['paid_amount'] !== null && $payload['paid_amount'] !== ''
                    ? round((float) $payload['paid_amount'], 2)
                    : null;

                if ($paymentMethod === PaymentMethod::Cash) {
                    if ($rawPaidAmount !== null) {
                        if ($rawPaidAmount < $total) {
                            throw ValidationException::withMessages([
                                'paid_amount' => ['Received amount cannot be less than the order total.'],
                            ]);
                        }
                        $paidAmount = $rawPaidAmount;
                        $changeAmount = round($paidAmount - $total, 2);
                        $paymentStatus = PaymentStatus::Paid;
                        $paymentVerifiedAt = now();
                        $paymentVerifiedByUserId = $customer?->id;

                        if ($completeImmediately) {
                            $initialStatus = OrderStatus::Delivered;
                        }
                    }
                    // When no cash paid_amount is supplied, never trust mark_paid=true: keep UNPAID and PENDING.
                } else {
                    // Digital payments (KHQR, ABA, ACLEDA, Wing) MUST remain UNPAID/PENDING until verified.
                    if ($rawPaidAmount !== null && $rawPaidAmount > 0 && $rawPaidAmount < $total) {
                        $paidAmount = $rawPaidAmount;
                    }
                }
            }

            $orderCustomerUserId = $channel === OrderChannel::Pos
                ? (filled($payload['customer_user_id'] ?? null) ? (int) $payload['customer_user_id'] : null)
                : $customer?->id;

            $order = Order::query()->create([
                'order_number' => 'F24-'.strtoupper(Str::random(8)),
                'idempotency_key' => $idempotencyKey,
                'restaurant_id' => $restaurant->id,
                'user_id' => $orderCustomerUserId,
                'created_by_user_id' => $customer?->id,
                'cashier_id' => $channel === OrderChannel::Pos ? $customer?->id : null,
                'cash_shift_id' => $cashierShift?->id,
                'dining_session_id' => $diningSession?->id,
                'origin_dining_session_id' => $diningSession?->id,
                'dining_table_id' => $diningTable?->id,
                'origin_table_id' => $diningTable?->id,
                'order_round' => $orderRound,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code ?? ($quote['promotion']?->code ?? null),
                'coupon_restored' => false,
                'delivery_zone_id' => $quote['deliveryZone']?->id,
                'delivery_zone_name' => $quote['deliveryZone']?->name,
                'estimated_delivery_minutes' => $quote['estimatedDeliveryMinutes'],
                'promotion_id' => $quote['promotion']?->id,
                'promotion_discount' => $quote['promotionDiscount'],
                'loyalty_redemption_id' => $quote['loyaltyRedemption']?->id,
                'loyalty_discount' => $quote['loyaltyDiscount'],
                'tier_discount' => $quote['tierDiscount'],
                'applied_discounts_breakdown' => $quote['discountBreakdown'],
                'channel' => $channel->value,
                'fulfilment' => $fulfilment->value,
                'payment_method' => $paymentMethod->value,
                'payment_status' => $paymentStatus->value,
                'payment_reference' => null,
                'payment_verified_at' => $paymentVerifiedAt,
                'payment_verified_by_user_id' => $paymentVerifiedByUserId,
                'status' => $initialStatus->value,
                'currency' => 'USD',
                'exchange_rate' => $exchangeRate,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'delivery_fee' => $deliveryFee,
                'service_fee' => $serviceFee,
                'total' => $total,
                'paid_amount' => $paidAmount,
                'change_amount' => $changeAmount,
                'refunded_amount' => null,
                'delivery_address' => $fulfilment === FulfilmentType::Delivery ? $address : null,
                'special_instructions' => trim((string) ($payload['special_instructions'] ?? '')),
                'placed_at' => now(),
            ]);

            foreach ($preparedItems as $item) {
                OrderItem::query()->create([
                    'order_id' => $order->id,
                    'food_id' => $item['food']->id,
                    'food_slug' => $item['food']->slug,
                    'food_name' => $item['food']->name,
                    'emoji' => $item['food']->emoji,
                    'image_url' => $item['food']->image_url,
                    'unit_price' => $item['unit_price'],
                    'quantity' => $item['quantity'],
                    'line_total' => $item['line_total'],
                    'selections' => $item['selections'],
                    'addons' => $item['addons'],
                    'note' => $item['note'],
                ]);
            }

            $historyNote = $channel === OrderChannel::Pos
                ? ($paymentMethod !== PaymentMethod::Cash ? 'POS order created (awaiting digital payment verification)' : 'POS order created')
                : ($paymentMethod !== PaymentMethod::Cash ? 'Order placed (awaiting digital payment verification)' : 'Order placed');

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'status' => $initialStatus->value,
                'changed_by_user_id' => $customer?->id,
                'note' => $historyNote,
                'occurred_at' => now(),
            ]);

            if ($coupon !== null) {
                $coupon->increment('used_count');
            }

            $this->promoPricing->commitOrderPromotionsAndRedemption(
                order: $order,
                appliedPromotions: $quote['appliedPromotions'],
                loyaltyRedemption: $quote['loyaltyRedemption'],
                loyaltyDiscount: (float) $quote['loyaltyDiscount'],
                freeDeliverySavedUsd: (float) ($quote['baseDeliveryFee'] ?? $deliveryFee),
            );

            // Ensure delivery record exists for delivery orders
            $this->deliveryDispatch->ensureForOrder($order->fresh(['restaurant', 'user']), $customer);

            // Create payment ledger entry for immediate POS cash settlement or pending digital payment intent
            if ($channel === OrderChannel::Pos && $paymentMethod === PaymentMethod::Cash && $paidAmount !== null) {
                $this->paymentLedger->recordPayment($customer, $order, [
                    'payment_method' => PaymentMethod::Cash->value,
                    'amount' => $total,
                    'tendered_amount' => $paidAmount,
                    'currency' => 'USD',
                    'cash_shift_id' => $cashierShift?->id,
                    'dining_session_id' => $diningSession?->id,
                ]);
            } elseif ($paymentMethod !== PaymentMethod::Cash && $customer !== null) {
                $intentAmount = ($channel === OrderChannel::Pos && $rawPaidAmount !== null && $rawPaidAmount > 0 && $rawPaidAmount < $total)
                    ? $rawPaidAmount
                    : $total;
                $this->paymentLedger->recordPayment(
                    actor: $customer,
                    order: $order,
                    payload: [
                        'payment_method' => $paymentMethod->value,
                        'amount' => $intentAmount,
                        'currency' => 'USD',
                        'cash_shift_id' => $cashierShift?->id,
                        'dining_session_id' => $diningSession?->id,
                    ],
                    allowCustomerSelfInitiate: $channel !== OrderChannel::Pos,
                );
            }

            // Validate & reserve/consume recipe ingredients atomically before finalizing order
            $this->stockDeduction->handleOrderPlaced(
                order: $order->load('items.food'),
                actor: $customer,
                stockOverride: filter_var($payload['stock_override'] ?? false, FILTER_VALIDATE_BOOLEAN),
                overrideReason: filled($payload['stock_override_reason'] ?? null) ? trim((string) $payload['stock_override_reason']) : null,
            );

            // Route order to Kitchen Display System (KDS)
            $this->kdsService->syncTicketForOrder($order, $customer);

            // Idempotently award loyalty points when the order is already paid on creation (e.g. POS cash with linked customer)
            $order->refresh();
            if ($order->payment_status === PaymentStatus::Paid) {
                $this->loyalty->earnPointsForOrder($order, $customer);
            }

            $this->audit->log(
                actor: $customer,
                restaurantId: $restaurant->id,
                action: 'order.created',
                entityType: 'order',
                entityId: $order->id,
                previousState: null,
                newState: [
                    'orderNumber' => $order->order_number,
                    'channel' => $channel->value,
                    'total' => $total,
                    'paymentMethod' => $paymentMethod->value,
                    'paymentStatus' => $order->payment_status instanceof PaymentStatus ? $order->payment_status->value : (string) $order->payment_status,
                    'cashShiftId' => $cashierShift?->id,
                ],
                requestReference: $order->order_number,
            );

            DB::afterCommit(function () use ($order, $diningSession, $diningTable, $createdSessionEvents): void {
                event(new OrderPlaced($order->refresh()));
                if ($diningSession !== null) {
                    event(new DiningSessionUpdated($diningSession->refresh(), $createdSessionEvents ? 'started' : 'order_added'));
                }
                if ($createdSessionEvents && $diningTable !== null) {
                    event(new TableStateUpdated($diningTable->refresh(), 'occupied'));
                }
            });

            return $order->refresh()->load([
                'restaurant',
                'user',
                'items',
                'statusHistories',
                'kitchenTicket.items.station',
                'payments',
                'diningSession.primaryTable',
                'diningSession.activeSessionTables.table',
                'diningTable',
                'originTable',
                'delivery.zone',
                'delivery.driver',
                'delivery.codCollection',
            ]);
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function updateStatus(User $actor, Order $order, OrderStatus $status, ?string $note = null): Order
    {
        $order->loadMissing('restaurant');
        Gate::forUser($actor)->authorize('manage', $order);

        return DB::transaction(function () use ($actor, $order, $status, $note): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status instanceof OrderStatus ? $locked->status : OrderStatus::from((string) $locked->status);

            if (in_array($current, [OrderStatus::Delivered, OrderStatus::Cancelled], true) && $status !== $current) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot change order status once it is {$current->value}."],
                ]);
            }

            if ($current !== OrderStatus::Pending && $status === OrderStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => ['Cannot revert an active order back to PENDING.'],
                ]);
            }

            if (in_array($locked->fulfilment, [FulfilmentType::Pickup, FulfilmentType::DineIn], true) && $status === OrderStatus::OutForDelivery) {
                throw ValidationException::withMessages([
                    'status' => ['Non-delivery orders cannot be marked as OUT_FOR_DELIVERY.'],
                ]);
            }

            // DELIVERED must never automatically mark an unverified or unpaid order as PAID.
            $updates = ['status' => $status->value];
            if ($status === OrderStatus::Cancelled && filled($note)) {
                $updates['cancellation_reason'] = trim((string) $note);
            }
            $locked->update($updates);

            if ($status === OrderStatus::Cancelled && $current !== OrderStatus::Cancelled) {
                if ($locked->coupon_id !== null && ! $locked->coupon_restored) {
                    $locked->update(['coupon_restored' => true]);
                    Coupon::query()
                        ->where('id', $locked->coupon_id)
                        ->where('used_count', '>', 0)
                        ->decrement('used_count');
                }
                $this->promoPricing->reverseOrderPromotionUsages($locked);
                $this->loyalty->handleOrderReversedOrRefunded($locked->refresh(), $actor, true);
                $this->kdsService->cancelTicketForOrder($locked, $actor, $note);
            }

            $this->deliveryDispatch->syncFromOrderStatus($locked->refresh(), $status, $actor);
            $this->stockDeduction->handleOrderStatusTransition($locked->refresh(), $status, $actor);

            OrderStatusHistory::query()->create([
                'order_id' => $locked->id,
                'status' => $status->value,
                'changed_by_user_id' => $actor->id,
                'note' => $note ?: "Status updated to {$status->value}",
                'occurred_at' => now(),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: $status === OrderStatus::Cancelled ? 'order.cancelled' : 'order.status_updated',
                entityType: 'order',
                entityId: $locked->id,
                previousState: ['status' => $current->value],
                newState: ['status' => $status->value],
                reason: $note,
                requestReference: $locked->order_number,
            );

            return $locked->refresh()->load(['restaurant', 'user', 'items', 'statusHistories', 'kitchenTicket.items.station', 'payments']);
        });
    }

    /**
     * Cancel a single order item, notify KDS, and adjust unpaid order totals safely.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function cancelItem(User $actor, Order $order, OrderItem $item, string $reason): Order
    {
        $order->loadMissing('restaurant');
        Gate::forUser($actor)->authorize('manage', $order);

        if ((int) $item->order_id !== (int) $order->id) {
            throw ValidationException::withMessages([
                'item' => ['Order item does not belong to this order.'],
            ]);
        }

        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => ['A cancellation reason is required.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $order, $item, $reason): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            /** @var OrderItem $lockedItem */
            $lockedItem = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            $orderStatus = $lockedOrder->status instanceof OrderStatus ? $lockedOrder->status : OrderStatus::from((string) $lockedOrder->status);
            if (in_array($orderStatus, [OrderStatus::Delivered, OrderStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'order' => ["Cannot cancel items on a {$orderStatus->value} order."],
                ]);
            }

            if ($lockedItem->is_cancelled) {
                throw ValidationException::withMessages([
                    'item' => ['This item has already been cancelled.'],
                ]);
            }

            $lockedItem->update([
                'is_cancelled' => true,
                'cancelled_at' => now(),
                'cancellation_reason' => trim($reason),
            ]);

            $this->kdsService->cancelTicketItemForOrderItem($lockedItem, $actor, trim($reason));
            $this->stockDeduction->handleOrderItemCancelled($lockedItem, $actor, trim($reason));

            $activeItems = OrderItem::query()
                ->where('order_id', $lockedOrder->id)
                ->where('is_cancelled', false)
                ->get();

            $paymentStatus = $lockedOrder->payment_status instanceof PaymentStatus
                ? $lockedOrder->payment_status
                : PaymentStatus::from((string) $lockedOrder->payment_status);

            if ($activeItems->isEmpty()) {
                $lockedOrder->update([
                    'status' => OrderStatus::Cancelled->value,
                    'cancellation_reason' => trim($reason),
                ]);

                if ($lockedOrder->coupon_id !== null && ! $lockedOrder->coupon_restored) {
                    $lockedOrder->update(['coupon_restored' => true]);
                    Coupon::query()
                        ->where('id', $lockedOrder->coupon_id)
                        ->where('used_count', '>', 0)
                        ->decrement('used_count');
                }
            } elseif ($paymentStatus === PaymentStatus::Unpaid) {
                // Adjust unpaid order totals from remaining active items
                $newSubtotal = round((float) $activeItems->sum('line_total'), 2);
                $newDiscount = min((float) $lockedOrder->discount, $newSubtotal);
                $newTotal = round(max($newSubtotal - $newDiscount, 0) + (float) $lockedOrder->delivery_fee + (float) $lockedOrder->service_fee, 2);

                $lockedOrder->update([
                    'subtotal' => $newSubtotal,
                    'discount' => $newDiscount,
                    'total' => $newTotal,
                ]);
            }

            OrderStatusHistory::query()->create([
                'order_id' => $lockedOrder->id,
                'status' => ($lockedOrder->refresh()->status instanceof OrderStatus ? $lockedOrder->status->value : (string) $lockedOrder->status),
                'changed_by_user_id' => $actor->id,
                'note' => "Cancelled item '{$lockedItem->food_name}': ".trim($reason),
                'occurred_at' => now(),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $lockedOrder->restaurant_id,
                action: 'order.item_cancelled',
                entityType: 'order_item',
                entityId: $lockedItem->id,
                previousState: ['isCancelled' => false, 'lineTotal' => $lockedItem->line_total],
                newState: ['isCancelled' => true, 'orderTotal' => $lockedOrder->total],
                reason: trim($reason),
                requestReference: $lockedOrder->order_number,
            );

            return $lockedOrder->refresh()->load(['restaurant', 'user', 'items', 'statusHistories', 'kitchenTicket.items.station', 'payments']);
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function updatePaymentStatus(
        User $actor,
        Order $order,
        PaymentStatus $paymentStatus,
        ?float $paidAmount = null,
        ?string $paymentReference = null,
        ?string $note = null,
        ?float $refundedAmount = null,
        ?PaymentMethod $paymentMethod = null,
    ): Order {
        $order->loadMissing('restaurant');
        Gate::forUser($actor)->authorize('manage', $order);

        return DB::transaction(function () use ($actor, $order, $paymentStatus, $paidAmount, $paymentReference, $note, $refundedAmount, $paymentMethod): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $currentPayment = $locked->payment_status instanceof PaymentStatus
                ? $locked->payment_status
                : PaymentStatus::from((string) $locked->payment_status);
            $orderStatus = $locked->status instanceof OrderStatus
                ? $locked->status
                : OrderStatus::from((string) $locked->status);
            $method = $locked->payment_method instanceof PaymentMethod
                ? $locked->payment_method
                : PaymentMethod::from((string) $locked->payment_method);

            if ($paymentMethod !== null && $currentPayment !== PaymentStatus::Paid) {
                $method = $paymentMethod;
            }

            if ($currentPayment === $paymentStatus) {
                throw ValidationException::withMessages([
                    'payment_status' => ["Order payment status is already {$paymentStatus->value}."],
                ]);
            }

            if ($currentPayment === PaymentStatus::Refunded) {
                throw ValidationException::withMessages([
                    'payment_status' => ['Cannot change payment status after an order has been refunded.'],
                ]);
            }

            if ($currentPayment === PaymentStatus::Paid && in_array($paymentStatus, [PaymentStatus::Unpaid, PaymentStatus::Failed], true)) {
                throw ValidationException::withMessages([
                    'payment_status' => ["Cannot revert a PAID order back to {$paymentStatus->value}."],
                ]);
            }

            if ($paymentStatus === PaymentStatus::Refunded && $currentPayment !== PaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'payment_status' => ['Only PAID orders can be marked as REFUNDED.'],
                ]);
            }

            if ($paymentStatus === PaymentStatus::Paid && $orderStatus === OrderStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'payment_status' => ['Cannot mark a cancelled order as PAID.'],
                ]);
            }

            $updates = [
                'payment_status' => $paymentStatus->value,
                'payment_method' => $method->value,
            ];
            $total = round((float) $locked->total, 2);

            if ($paymentStatus === PaymentStatus::Paid) {
                $amountToVerify = $paidAmount !== null
                    ? round($paidAmount, 2)
                    : ($locked->paid_amount !== null ? round((float) $locked->paid_amount, 2) : $total);

                if ($amountToVerify < $total) {
                    throw ValidationException::withMessages([
                        'paid_amount' => ['Verified payment amount cannot be less than the order total.'],
                    ]);
                }

                if ($method !== PaymentMethod::Cash && $paidAmount !== null && $amountToVerify > $total) {
                    throw ValidationException::withMessages([
                        'paid_amount' => ['Digital payment amount cannot exceed the order total.'],
                    ]);
                }

                $updates['paid_amount'] = $amountToVerify;
                $updates['change_amount'] = $method === PaymentMethod::Cash
                    ? round($amountToVerify - $total, 2)
                    : 0.0;
                $updates['payment_verified_at'] = now();
                $updates['payment_verified_by_user_id'] = $actor->id;

                if (filled($paymentReference)) {
                    $updates['payment_reference'] = trim((string) $paymentReference);
                }
            } elseif ($paymentStatus === PaymentStatus::Refunded) {
                $refundValue = $refundedAmount !== null ? round($refundedAmount, 2) : $total;
                if ($refundValue <= 0 || $refundValue > $total) {
                    throw ValidationException::withMessages([
                        'refunded_amount' => ['Refunded amount must be greater than zero and not exceed order total.'],
                    ]);
                }
                $updates['refunded_amount'] = $refundValue;
            }

            $locked->update($updates);

            // Sync legacy payment update with order_payments ledger cleanly
            if ($paymentStatus === PaymentStatus::Paid) {
                $shift = $this->cashierShifts->findActiveShiftForCashier($actor, $locked->restaurant_id);
                $pendingLedger = OrderPayment::query()
                    ->where('order_id', $locked->id)
                    ->whereIn('status', [PaymentTransactionStatus::Pending->value, PaymentTransactionStatus::Processing->value])
                    ->orderBy('id')
                    ->first();

                $providerCode = match ($method) {
                    PaymentMethod::Cash => 'cash',
                    PaymentMethod::Khqr => 'bakong_khqr',
                    PaymentMethod::Aba => 'aba_payway',
                    PaymentMethod::Acleda => 'acleda',
                    PaymentMethod::Wing => 'wing',
                };

                if ($pendingLedger !== null && (int) round((float) $pendingLedger->amount * 100) === (int) round($total * 100)) {
                    $pendingLedger->update([
                        'cash_shift_id' => $shift?->id ?? $pendingLedger->cash_shift_id ?? $locked->cash_shift_id,
                        'cashier_user_id' => $pendingLedger->cashier_user_id ?? $actor->id,
                        'payment_method' => $method->value,
                        'provider' => $providerCode,
                        'status' => PaymentTransactionStatus::Paid->value,
                        'payment_reference' => $updates['payment_reference'] ?? $pendingLedger->payment_reference,
                        'provider_transaction_id' => $updates['payment_reference'] ?? $pendingLedger->provider_transaction_id,
                        'tendered_amount' => $updates['paid_amount'],
                        'change_amount' => $updates['change_amount'],
                        'paid_at' => now(),
                        'verified_at' => now(),
                        'verified_by_user_id' => $actor->id,
                        'verification_note' => $note ?: 'Verified via order payment update',
                    ]);
                } elseif (! OrderPayment::query()->where('order_id', $locked->id)->where('status', PaymentTransactionStatus::Paid->value)->exists()) {
                    OrderPayment::query()->create([
                        'payment_number' => 'PAY-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6)),
                        'order_id' => $locked->id,
                        'restaurant_id' => $locked->restaurant_id,
                        'cash_shift_id' => $shift?->id ?? $locked->cash_shift_id,
                        'dining_session_id' => $locked->dining_session_id,
                        'cashier_user_id' => $actor->id,
                        'payment_method' => $method->value,
                        'provider' => $providerCode,
                        'payment_reference' => $updates['payment_reference'] ?? null,
                        'provider_transaction_id' => $updates['payment_reference'] ?? null,
                        'amount' => $total,
                        'tendered_amount' => $updates['paid_amount'],
                        'change_amount' => $updates['change_amount'],
                        'currency' => 'USD',
                        'exchange_rate_snapshot' => (float) ($locked->exchange_rate ?: 4100),
                        'amount_khr' => round(($total * (float) ($locked->exchange_rate ?: 4100)) / 100) * 100,
                        'status' => PaymentTransactionStatus::Paid->value,
                        'refunded_amount' => 0,
                        'paid_at' => now(),
                        'verified_at' => now(),
                        'verified_by_user_id' => $actor->id,
                        'verification_note' => $note ?: 'Verified via order payment update',
                    ]);
                }
            } elseif ($paymentStatus === PaymentStatus::Refunded) {
                $refundVal = (float) ($updates['refunded_amount'] ?? $total);
                OrderPayment::query()
                    ->where('order_id', $locked->id)
                    ->where('status', PaymentTransactionStatus::Paid->value)
                    ->update([
                        'status' => $refundVal >= $total
                            ? PaymentTransactionStatus::Refunded->value
                            : PaymentTransactionStatus::PartiallyRefunded->value,
                        'refunded_amount' => $refundVal,
                    ]);
            }

            $historyNote = filled($note)
                ? trim((string) $note)
                : (filled($paymentReference)
                    ? "Payment marked as {$paymentStatus->value} (Ref: ".trim((string) $paymentReference).')'
                    : "Payment marked as {$paymentStatus->value}");

            OrderStatusHistory::query()->create([
                'order_id' => $locked->id,
                'status' => $orderStatus->value,
                'changed_by_user_id' => $actor->id,
                'note' => $historyNote,
                'occurred_at' => now(),
            ]);

            $locked->refresh();
            if ($paymentStatus === PaymentStatus::Paid) {
                $this->loyalty->earnPointsForOrder($locked, $actor);
            } elseif ($paymentStatus === PaymentStatus::Refunded) {
                $this->promoPricing->reverseOrderPromotionUsages($locked);
                $this->loyalty->handleOrderReversedOrRefunded($locked, $actor, true);
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'order.payment_status_updated',
                entityType: 'order',
                entityId: $locked->id,
                previousState: ['paymentStatus' => $currentPayment->value],
                newState: ['paymentStatus' => $paymentStatus->value, 'paidAmount' => $updates['paid_amount'] ?? $locked->paid_amount],
                reason: $historyNote,
                requestReference: $locked->order_number,
            );

            return $locked->refresh()->load(['restaurant', 'user', 'items', 'statusHistories', 'kitchenTicket.items.station', 'payments']);
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function cancelByCustomer(User $customer, Order $order, ?string $reason = null): Order
    {
        Gate::forUser($customer)->authorize('cancelAsCustomer', $order);

        return DB::transaction(function () use ($customer, $order, $reason): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $current = $locked->status instanceof OrderStatus ? $locked->status : OrderStatus::from((string) $locked->status);
            if ($current !== OrderStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => ['Only pending orders can be cancelled.'],
                ]);
            }

            $locked->update([
                'status' => OrderStatus::Cancelled->value,
                'cancellation_reason' => $reason ?: 'Cancelled by customer',
            ]);

            if ($locked->coupon_id !== null && ! $locked->coupon_restored) {
                $locked->update(['coupon_restored' => true]);
                Coupon::query()
                    ->where('id', $locked->coupon_id)
                    ->where('used_count', '>', 0)
                    ->decrement('used_count');
            }

            $this->promoPricing->reverseOrderPromotionUsages($locked);
            $this->loyalty->handleOrderReversedOrRefunded($locked->refresh(), $customer, true);
            $this->deliveryDispatch->syncFromOrderStatus($locked->refresh(), OrderStatus::Cancelled, $customer);
            $this->kdsService->cancelTicketForOrder($locked, $customer, $reason ?: 'Cancelled by customer');
            $this->stockDeduction->handleOrderStatusTransition($locked->refresh(), OrderStatus::Cancelled, $customer);

            OrderStatusHistory::query()->create([
                'order_id' => $locked->id,
                'status' => OrderStatus::Cancelled->value,
                'changed_by_user_id' => $customer->id,
                'note' => $reason ?: 'Cancelled by customer',
                'occurred_at' => now(),
            ]);

            $this->audit->log(
                actor: $customer,
                restaurantId: $locked->restaurant_id,
                action: 'order.customer_cancelled',
                entityType: 'order',
                entityId: $locked->id,
                previousState: ['status' => $current->value],
                newState: ['status' => OrderStatus::Cancelled->value],
                reason: $reason ?: 'Cancelled by customer',
                requestReference: $locked->order_number,
            );

            return $locked->refresh()->load(['restaurant', 'user', 'items', 'statusHistories', 'kitchenTicket.items.station', 'payments']);
        });
    }

    /**
     * Authoritative validation and total calculation shared by previewOrder() and placeOrder().
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *     restaurant: Restaurant,
     *     fulfilment: FulfilmentType,
     *     paymentMethod: PaymentMethod,
     *     coupon: ?Coupon,
     *     address: ?array<string, mixed>,
     *     exchangeRate: float,
     *     subtotal: float,
     *     discount: float,
     *     deliveryFee: float,
     *     serviceFee: float,
     *     total: float,
     *     preparedItems: list<array{
     *         food: Food,
     *         unit_price: float,
     *         quantity: int,
     *         line_total: float,
     *         selections: list<array<string, mixed>>,
     *         addons: list<array<string, mixed>>,
     *         note: string,
     *     }>
     * }
     *
     * @throws AuthorizationException|ValidationException
     */
    private function prepareQuote(
        ?User $actor,
        array $payload,
        OrderChannel $channel,
        bool $lockCoupon,
        bool $requireDeliveryAddress = true,
        bool $enforceMinimumOrder = true,
    ): array {
        $requestedSlug = filled($payload['restaurant_slug'] ?? null) ? trim((string) $payload['restaurant_slug']) : null;
        $restaurant = null;

        if ($requestedSlug !== null) {
            $restaurant = $this->currentShop->resolve($requestedSlug, requireApproved: true);
        } elseif ($channel === OrderChannel::Pos && $actor?->role === UserRole::RestaurantStaff) {
            $restaurant = $actor->restaurant_id !== null
                ? Restaurant::query()
                    ->with(['city', 'categories'])
                    ->where('status', RestaurantStatus::Approved->value)
                    ->find($actor->restaurant_id)
                : null;
        } elseif ($channel === OrderChannel::Pos && $actor?->role === UserRole::RestaurantOwner) {
            $restaurant = Restaurant::query()
                ->with(['city', 'categories'])
                ->where('status', RestaurantStatus::Approved->value)
                ->where('owner_id', $actor->id)
                ->orderByDesc('is_primary')
                ->orderBy('id')
                ->first();
        } else {
            $restaurant = $this->currentShop->resolve(null, requireApproved: true);
        }

        if ($restaurant === null) {
            if ($channel === OrderChannel::Pos && $actor !== null && in_array($actor->role, [UserRole::RestaurantStaff, UserRole::RestaurantOwner], true)) {
                throw new AuthorizationException('No approved store is assigned to this employee account.');
            }

            throw ValidationException::withMessages([
                'restaurant_slug' => ['Shop not found or unavailable.'],
            ]);
        }

        if ($channel === OrderChannel::Pos) {
            if ($actor === null) {
                throw new AuthorizationException('Authentication is required for POS orders.');
            }
            Gate::forUser($actor)->authorize('createForPos', [Order::class, $restaurant]);

            if (! $restaurant->pos_enabled) {
                throw ValidationException::withMessages([
                    'channel' => ['In-store POS is disabled in shop settings.'],
                ]);
            }
        }

        $fulfilment = FulfilmentType::from((string) ($payload['fulfilment'] ?? FulfilmentType::Delivery->value));
        $paymentMethod = PaymentMethod::from((string) ($payload['payment_method'] ?? PaymentMethod::Cash->value));

        if ($channel !== OrderChannel::Pos) {
            if (! $restaurant->isCurrentlyOpen()) {
                throw ValidationException::withMessages([
                    'restaurant_slug' => ["{$restaurant->name} is currently closed."],
                ]);
            }

            if ($fulfilment === FulfilmentType::Delivery && ! $restaurant->delivery_enabled) {
                throw ValidationException::withMessages([
                    'fulfilment' => ['Delivery is currently disabled.'],
                ]);
            }

            if ($fulfilment === FulfilmentType::Pickup && ! $restaurant->pickup_enabled) {
                throw ValidationException::withMessages([
                    'fulfilment' => ['Pick-up is currently disabled.'],
                ]);
            }

            if ($fulfilment === FulfilmentType::DineIn && ! ($restaurant->dine_in_enabled ?? true)) {
                throw ValidationException::withMessages([
                    'fulfilment' => ['Dine-in is currently disabled.'],
                ]);
            }
        }

        if (! in_array($paymentMethod->value, $restaurant->enabledPaymentMethods(), true)) {
            throw ValidationException::withMessages([
                'payment_method' => ['Selected payment method is not enabled for this shop.'],
            ]);
        }

        $resolvedAddress = is_array($payload['address'] ?? null) ? $payload['address'] : null;
        if (
            $fulfilment === FulfilmentType::Delivery
            && $resolvedAddress === null
            && filled($payload['address_id'] ?? null)
            && $actor !== null
            && $channel !== OrderChannel::Pos
        ) {
            $savedAddress = CustomerAddress::query()
                ->where('user_id', $actor->id)
                ->find((int) $payload['address_id']);

            if ($savedAddress === null) {
                throw ValidationException::withMessages([
                    'address_id' => ['Selected delivery address does not belong to this account.'],
                ]);
            }

            $resolvedAddress = [
                'id' => (string) $savedAddress->id,
                'label' => $savedAddress->label,
                'recipientName' => $savedAddress->recipient_name,
                'phone' => $savedAddress->phone,
                'province' => $savedAddress->province,
                'city' => $savedAddress->city,
                'district' => $savedAddress->district,
                'commune' => $savedAddress->commune,
                'street' => $savedAddress->street,
                'houseNumber' => $savedAddress->house_number,
                'additionalInfo' => (string) ($savedAddress->additional_info ?? ''),
                'latitude' => $savedAddress->latitude,
                'longitude' => $savedAddress->longitude,
            ];
        }

        if ($requireDeliveryAddress && $fulfilment === FulfilmentType::Delivery && empty($resolvedAddress)) {
            throw ValidationException::withMessages([
                'address' => ['Delivery address is required for delivery orders.'],
            ]);
        }

        $requestedSlugs = collect($payload['items'])->pluck('food_id')->unique()->values()->all();
        $foodsBySlug = Food::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('available', true)
            ->whereIn('slug', $requestedSlugs)
            ->with(['optionGroups.choices', 'addons'])
            ->get()
            ->keyBy('slug');

        $subtotal = 0.0;
        $preparedItems = [];

        foreach ($payload['items'] as $index => $line) {
            /** @var ?Food $food */
            $food = $foodsBySlug->get($line['food_id']);
            if ($food === null) {
                throw ValidationException::withMessages([
                    "items.{$index}.food_id" => ['Item is unavailable or does not belong to this shop.'],
                ]);
            }

            $basePrice = (float) ($food->discount_price ?? $food->price);
            $selections = [];
            $optionsDelta = 0.0;
            $seenGroupKeys = [];

            foreach (($line['selections'] ?? []) as $selectionInput) {
                $group = $food->optionGroups->firstWhere('key', $selectionInput['group_id']);
                $choice = $group?->choices->firstWhere('key', $selectionInput['choice_id']);

                if ($group === null || $choice === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.selections" => ['Invalid food option selection.'],
                    ]);
                }

                if (isset($seenGroupKeys[$group->key])) {
                    throw ValidationException::withMessages([
                        "items.{$index}.selections" => ["Duplicate selection for option group: {$group->name}."],
                    ]);
                }

                $delta = (float) $choice->price_delta;
                if ($delta < 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.selections" => ['Option price delta cannot be negative.'],
                    ]);
                }

                $seenGroupKeys[$group->key] = true;
                $optionsDelta += $delta;
                $selections[] = [
                    'groupId' => $group->key,
                    'groupName' => $group->name,
                    'choiceId' => $choice->key,
                    'choiceName' => $choice->name,
                    'priceDelta' => $delta,
                ];
            }

            foreach ($food->optionGroups as $optionGroup) {
                if ($optionGroup->required && ! isset($seenGroupKeys[$optionGroup->key])) {
                    throw ValidationException::withMessages([
                        "items.{$index}.selections" => ["Option group '{$optionGroup->name}' is required for {$food->name}."],
                    ]);
                }
            }

            $addons = [];
            $addonsTotal = 0.0;
            $seenAddonKeys = [];

            foreach (($line['addon_ids'] ?? []) as $addonKey) {
                $addon = $food->addons->firstWhere('key', $addonKey);
                if ($addon === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.addon_ids" => ["Invalid add-on: {$addonKey}."],
                    ]);
                }

                if (isset($seenAddonKeys[$addon->key])) {
                    throw ValidationException::withMessages([
                        "items.{$index}.addon_ids" => ["Duplicate add-on: {$addon->name}."],
                    ]);
                }

                $seenAddonKeys[$addon->key] = true;
                $addonPrice = (float) $addon->price;
                $addonsTotal += $addonPrice;
                $addons[] = [
                    'id' => $addon->key,
                    'name' => $addon->name,
                    'price' => $addonPrice,
                ];
            }

            $qty = max((int) $line['quantity'], 1);
            $unitPrice = round($basePrice + $optionsDelta + $addonsTotal, 2);
            $lineTotal = round($unitPrice * $qty, 2);
            $subtotal = round($subtotal + $lineTotal, 2);

            $preparedItems[] = [
                'food' => $food,
                'unit_price' => $unitPrice,
                'quantity' => $qty,
                'line_total' => $lineTotal,
                'selections' => $selections,
                'addons' => $addons,
                'note' => trim((string) ($line['note'] ?? '')),
            ];
        }

        $deliveryFee = 0.0;
        $baseDeliveryFee = 0.0;
        $serviceFee = 0.0;
        $deliveryZone = null;
        $deliveryEligible = true;
        $deliveryZoneReason = null;
        $deliveryZoneMessage = null;
        $minimumOrder = (float) ($restaurant->minimum_order ?? 0);
        $estimatedDeliveryMinutes = $fulfilment === FulfilmentType::Delivery
            ? (int) ($restaurant->default_delivery_eta_minutes ?? $restaurant->delivery_minutes ?? 35)
            : null;

        if ($fulfilment === FulfilmentType::Delivery) {
            if ($resolvedAddress !== null) {
                $zoneEval = $this->deliveryZones->evaluateAddressForRestaurant($restaurant, $resolvedAddress, $subtotal);
                $deliveryEligible = $zoneEval['eligible'];
                $deliveryZoneReason = $zoneEval['reason'];
                $deliveryZoneMessage = $zoneEval['message'];
                $deliveryZone = $zoneEval['zone'];
                $baseDeliveryFee = (float) $zoneEval['deliveryFee'];
                $deliveryFee = $baseDeliveryFee;
                $minimumOrder = (float) $zoneEval['minimumOrder'];
                $estimatedDeliveryMinutes = (int) $zoneEval['estimatedMinutes'];

                if ($requireDeliveryAddress && ! $deliveryEligible) {
                    throw ValidationException::withMessages([
                        'address' => [$deliveryZoneMessage ?: 'Selected address is outside delivery service coverage.'],
                    ]);
                }
            } else {
                $baseDeliveryFee = (float) $restaurant->delivery_fee;
                if ($restaurant->free_delivery_threshold !== null && $subtotal >= (float) $restaurant->free_delivery_threshold) {
                    $baseDeliveryFee = 0.0;
                }
                $deliveryFee = $baseDeliveryFee;
            }
            $serviceFee = (float) ($restaurant->service_fee ?? 0.25);
        }

        if ($enforceMinimumOrder && $channel !== OrderChannel::Pos && $fulfilment === FulfilmentType::Delivery && $subtotal < $minimumOrder) {
            throw ValidationException::withMessages([
                'items' => ['Order subtotal is below the minimum order amount ($'.number_format($minimumOrder, 2).').'],
            ]);
        }

        // Online self-pickup discount applies ONLY to online customer pickup channels, never to walk-in POS counter sales or dine-in.
        $pickupDiscount = 0.0;
        if ($channel !== OrderChannel::Pos && $fulfilment === FulfilmentType::Pickup && $restaurant->pickup_discount_percent) {
            $pickupDiscount = round($subtotal * ($restaurant->pickup_discount_percent / 100), 2);
        }

        $pricingCustomer = $channel === OrderChannel::Pos
            ? (filled($payload['customer_user_id'] ?? null) ? User::query()->find((int) $payload['customer_user_id']) : null)
            : $actor;

        $pricingLines = array_map(static fn (array $item): array => [
            'food' => $item['food'],
            'unitPrice' => (float) $item['unit_price'],
            'quantity' => (int) $item['quantity'],
            'lineTotal' => (float) $item['line_total'],
        ], $preparedItems);

        $promoResult = $this->promoPricing->evaluateOrderPricing(
            restaurant: $restaurant,
            customer: $pricingCustomer,
            channel: $channel,
            fulfilment: $fulfilment,
            lines: $pricingLines,
            subtotal: max($subtotal - $pickupDiscount, 0.0),
            baseDeliveryFee: $baseDeliveryFee,
            couponCode: filled($payload['coupon_code'] ?? null) ? (string) $payload['coupon_code'] : null,
            loyaltyRedemptionId: filled($payload['loyalty_redemption_id'] ?? null) ? (int) $payload['loyalty_redemption_id'] : null,
            lockCoupon: $lockCoupon,
        );

        if ($promoResult['freeDelivery']) {
            $deliveryFee = 0.0;
        }

        $discount = min(round($pickupDiscount + (float) $promoResult['totalDiscount'], 2), $subtotal);
        $total = round(max($subtotal - $discount, 0) + $deliveryFee + $serviceFee, 2);
        $exchangeRate = ExchangeRate::current()?->rate ?? (float) config('trovjet.khr_per_usd', 4100);

        $breakdown = $promoResult['breakdown'];
        $breakdown['pickupDiscount'] = round($pickupDiscount, 2);
        $breakdown['totalDiscount'] = round($discount, 2);

        return [
            'restaurant' => $restaurant,
            'fulfilment' => $fulfilment,
            'paymentMethod' => $paymentMethod,
            'coupon' => $promoResult['coupon'],
            'promotion' => $promoResult['promotion'],
            'promotionDiscount' => $promoResult['promotionDiscount'],
            'appliedPromotions' => $promoResult['appliedPromotions'],
            'tierDiscount' => $promoResult['tierDiscount'],
            'loyaltyRedemption' => $promoResult['loyaltyRedemption'],
            'loyaltyDiscount' => $promoResult['loyaltyDiscount'],
            'discountBreakdown' => $breakdown,
            'deliveryZone' => $deliveryZone,
            'deliveryEligible' => $deliveryEligible,
            'deliveryZoneReason' => $deliveryZoneReason,
            'deliveryZoneMessage' => $deliveryZoneMessage,
            'minimumOrder' => round($minimumOrder, 2),
            'estimatedDeliveryMinutes' => $estimatedDeliveryMinutes,
            'baseDeliveryFee' => round($baseDeliveryFee, 2),
            'address' => $resolvedAddress,
            'exchangeRate' => (float) $exchangeRate,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'deliveryFee' => round($deliveryFee, 2),
            'serviceFee' => round($serviceFee, 2),
            'total' => $total,
            'preparedItems' => $preparedItems,
        ];
    }
}
