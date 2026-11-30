<?php

namespace App\Services\Order;

use App\Enums\Auth\UserRole;
use App\Enums\Catalog\RestaurantStatus;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\ExchangeRate;
use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use App\Models\Customer\CustomerAddress;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderStatusHistory;
use App\Services\Catalog\CouponValidationService;
use App\Services\Catalog\CurrentShopService;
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

        $minimumOrder = (float) $quote['restaurant']->minimum_order;
        $belowMinimumOrder = $channel !== OrderChannel::Pos
            && $quote['fulfilment'] === FulfilmentType::Delivery
            && $quote['subtotal'] < $minimumOrder;

        return [
            'restaurantSlug' => $quote['restaurant']->slug,
            'fulfilment' => $quote['fulfilment']->value,
            'couponCode' => $quote['coupon']?->code,
            'exchangeRate' => $quote['exchangeRate'],
            'minimumOrder' => $minimumOrder,
            'belowMinimumOrder' => $belowMinimumOrder,
            'summary' => [
                'subtotal' => $quote['subtotal'],
                'discount' => $quote['discount'],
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

                return $existing;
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

            $address = $quote['address'];
            $customerName = filled($payload['customer_name'] ?? null)
                ? trim((string) $payload['customer_name'])
                : ($address['recipientName'] ?? ($channel === OrderChannel::Pos ? 'Walk-in Customer' : $customer?->name));
            $customerPhone = filled($payload['customer_phone'] ?? null)
                ? trim((string) $payload['customer_phone'])
                : ($address['phone'] ?? ($channel === OrderChannel::Pos ? null : $customer?->phone));

            $paidAmount = null;
            $changeAmount = null;
            $paymentStatus = PaymentStatus::Unpaid;
            $paymentVerifiedAt = null;
            $paymentVerifiedByUserId = null;
            $initialStatus = OrderStatus::Pending;

            if ($channel === OrderChannel::Pos) {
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

            $order = Order::query()->create([
                'order_number' => 'F24-'.strtoupper(Str::random(8)),
                'idempotency_key' => $idempotencyKey,
                'restaurant_id' => $restaurant->id,
                'user_id' => $channel === OrderChannel::Pos ? null : $customer?->id,
                'created_by_user_id' => $customer?->id,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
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

            return $order->load(['restaurant', 'user', 'items', 'statusHistories']);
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

            if ($locked->fulfilment === FulfilmentType::Pickup && $status === OrderStatus::OutForDelivery) {
                throw ValidationException::withMessages([
                    'status' => ['Pickup orders cannot be marked as OUT_FOR_DELIVERY.'],
                ]);
            }

            // DELIVERED must never automatically mark an unverified or unpaid order as PAID.
            $locked->update(['status' => $status->value]);

            if ($status === OrderStatus::Cancelled && $current !== OrderStatus::Cancelled && $locked->coupon_id !== null) {
                Coupon::query()
                    ->where('id', $locked->coupon_id)
                    ->where('used_count', '>', 0)
                    ->decrement('used_count');
            }

            OrderStatusHistory::query()->create([
                'order_id' => $locked->id,
                'status' => $status->value,
                'changed_by_user_id' => $actor->id,
                'note' => $note ?: "Status updated to {$status->value}",
                'occurred_at' => now(),
            ]);

            return $locked->refresh()->load(['restaurant', 'user', 'items', 'statusHistories']);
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
    ): Order {
        $order->loadMissing('restaurant');
        Gate::forUser($actor)->authorize('manage', $order);

        return DB::transaction(function () use ($actor, $order, $paymentStatus, $paidAmount, $paymentReference, $note, $refundedAmount): Order {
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

            $updates = ['payment_status' => $paymentStatus->value];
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

            return $locked->refresh()->load(['restaurant', 'user', 'items', 'statusHistories']);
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

            $locked->update(['status' => OrderStatus::Cancelled->value]);

            if ($locked->coupon_id !== null) {
                Coupon::query()
                    ->where('id', $locked->coupon_id)
                    ->where('used_count', '>', 0)
                    ->decrement('used_count');
            }

            OrderStatusHistory::query()->create([
                'order_id' => $locked->id,
                'status' => OrderStatus::Cancelled->value,
                'changed_by_user_id' => $customer->id,
                'note' => $reason ?: 'Cancelled by customer',
                'occurred_at' => now(),
            ]);

            return $locked->refresh()->load(['restaurant', 'user', 'items', 'statusHistories']);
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

        if ($enforceMinimumOrder && $channel !== OrderChannel::Pos && $fulfilment === FulfilmentType::Delivery && $subtotal < (float) $restaurant->minimum_order) {
            throw ValidationException::withMessages([
                'items' => ['Order subtotal is below the minimum order amount.'],
            ]);
        }

        $deliveryFee = 0.0;
        $serviceFee = 0.0;
        if ($fulfilment === FulfilmentType::Delivery) {
            $deliveryFee = (float) $restaurant->delivery_fee;
            if ($restaurant->free_delivery_threshold !== null && $subtotal >= (float) $restaurant->free_delivery_threshold) {
                $deliveryFee = 0.0;
            }
            $serviceFee = (float) ($restaurant->service_fee ?? 0.25);
        }

        // Online self-pickup discount applies ONLY to online customer channels, never to walk-in POS counter sales.
        $discount = 0.0;
        if ($channel !== OrderChannel::Pos && $fulfilment === FulfilmentType::Pickup && $restaurant->pickup_discount_percent) {
            $discount = round($subtotal * ($restaurant->pickup_discount_percent / 100), 2);
        }

        $coupon = null;
        if (! empty($payload['coupon_code'])) {
            if (! $restaurant->accepts_vouchers) {
                throw ValidationException::withMessages([
                    'coupon_code' => ['This restaurant does not accept vouchers.'],
                ]);
            }

            $couponResult = $this->couponValidator->validateAndCalculate(
                rawCode: (string) $payload['coupon_code'],
                subtotal: $subtotal,
                customer: $actor,
                channel: $channel,
                fulfilment: $fulfilment,
                lockForUpdate: $lockCoupon,
            );
            $coupon = $couponResult['coupon'];
            if ($couponResult['freeDelivery']) {
                $deliveryFee = 0.0;
            }
            $discount = round($discount + $couponResult['discount'], 2);
        }

        $discount = min($discount, $subtotal);
        $total = round(max($subtotal - $discount, 0) + $deliveryFee + $serviceFee, 2);
        $exchangeRate = ExchangeRate::current()?->rate ?? (float) config('trovjet.khr_per_usd', 4100);

        return [
            'restaurant' => $restaurant,
            'fulfilment' => $fulfilment,
            'paymentMethod' => $paymentMethod,
            'coupon' => $coupon,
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
