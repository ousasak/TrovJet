<?php

namespace App\Services\Order;

use App\Enums\Auth\UserRole;
use App\Enums\Catalog\CouponDiscountType;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\ExchangeRate;
use App\Models\Catalog\Food;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderStatusHistory;
use App\Services\Catalog\CurrentShopService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        private readonly CurrentShopService $currentShop,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws ValidationException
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
                return $existing;
            }
        }

        $restaurant = $this->currentShop->resolve($payload['restaurant_slug'] ?? null, requireApproved: true);

        if ($restaurant === null) {
            throw ValidationException::withMessages([
                'restaurant_slug' => ['Shop not found or unavailable.'],
            ]);
        }

        $fulfilment = FulfilmentType::from((string) ($payload['fulfilment'] ?? FulfilmentType::Delivery->value));
        $paymentMethod = PaymentMethod::from((string) ($payload['payment_method'] ?? PaymentMethod::Cash->value));

        if ($channel === OrderChannel::Pos) {
            if (! $restaurant->pos_enabled) {
                throw ValidationException::withMessages([
                    'channel' => ['In-store POS is disabled in shop settings.'],
                ]);
            }
        } else {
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

        if ($fulfilment === FulfilmentType::Delivery && empty($payload['address'])) {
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

            foreach (($line['selections'] ?? []) as $selectionInput) {
                $group = $food->optionGroups->firstWhere('key', $selectionInput['group_id']);
                $choice = $group?->choices->firstWhere('key', $selectionInput['choice_id']);
                if ($group === null || $choice === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.selections" => ['Invalid food option selection.'],
                    ]);
                }

                $delta = (float) $choice->price_delta;
                $optionsDelta += $delta;
                $selections[] = [
                    'groupId' => $group->key,
                    'groupName' => $group->name,
                    'choiceId' => $choice->key,
                    'choiceName' => $choice->name,
                    'priceDelta' => $delta,
                ];
            }

            $addons = [];
            $addonsTotal = 0.0;
            foreach (($line['addon_ids'] ?? []) as $addonKey) {
                $addon = $food->addons->firstWhere('key', $addonKey);
                if ($addon === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.addon_ids" => ["Invalid add-on: {$addonKey}."],
                    ]);
                }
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

        if ($channel !== OrderChannel::Pos && $fulfilment === FulfilmentType::Delivery && $subtotal < (float) $restaurant->minimum_order) {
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

        $baseDiscount = 0.0;
        if ($fulfilment === FulfilmentType::Pickup && $restaurant->pickup_discount_percent) {
            $baseDiscount = round($subtotal * ($restaurant->pickup_discount_percent / 100), 2);
        }

        $address = is_array($payload['address'] ?? null) ? $payload['address'] : null;
        $customerName = filled($payload['customer_name'] ?? null)
            ? trim((string) $payload['customer_name'])
            : ($address['recipientName'] ?? ($channel === OrderChannel::Pos ? 'Walk-in Customer' : $customer?->name));
        $customerPhone = filled($payload['customer_phone'] ?? null)
            ? trim((string) $payload['customer_phone'])
            : ($address['phone'] ?? ($channel === OrderChannel::Pos ? null : $customer?->phone));

        $exchangeRate = ExchangeRate::current()?->rate ?? (float) config('trovjet.khr_per_usd', 4100);

        return DB::transaction(function () use (
            $restaurant,
            $customer,
            $customerName,
            $customerPhone,
            $channel,
            $fulfilment,
            $paymentMethod,
            $exchangeRate,
            $subtotal,
            $baseDiscount,
            $deliveryFee,
            $serviceFee,
            $payload,
            $idempotencyKey,
            $preparedItems
        ): Order {
            $discount = $baseDiscount;
            $coupon = null;

            if (! empty($payload['coupon_code'])) {
                $code = strtoupper(trim((string) $payload['coupon_code']));
                $coupon = Coupon::query()->where('code', $code)->lockForUpdate()->first();

                if ($coupon === null || ! $coupon->active) {
                    throw ValidationException::withMessages([
                        'coupon_code' => ['Coupon code is invalid or inactive.'],
                    ]);
                }

                $now = now();
                if ($coupon->starts_at !== null && $coupon->starts_at->isAfter($now)) {
                    throw ValidationException::withMessages([
                        'coupon_code' => ['Coupon is not active yet.'],
                    ]);
                }

                if ($coupon->ends_at !== null && $coupon->ends_at->isBefore($now)) {
                    throw ValidationException::withMessages([
                        'coupon_code' => ['Coupon has expired.'],
                    ]);
                }

                if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
                    throw ValidationException::withMessages([
                        'coupon_code' => ['Coupon usage limit has been reached.'],
                    ]);
                }

                if ($coupon->usage_limit_per_user !== null && $customer !== null && $channel !== OrderChannel::Pos) {
                    $customerUses = Order::query()
                        ->where('user_id', $customer->id)
                        ->where('coupon_id', $coupon->id)
                        ->where('status', '!=', OrderStatus::Cancelled->value)
                        ->count();

                    if ($customerUses >= $coupon->usage_limit_per_user) {
                        throw ValidationException::withMessages([
                            'coupon_code' => ['You have already reached the usage limit for this coupon.'],
                        ]);
                    }
                }

                if ($subtotal < (float) $coupon->minimum_order) {
                    throw ValidationException::withMessages([
                        'coupon_code' => ['Order does not meet minimum spend for this coupon.'],
                    ]);
                }

                if ($coupon->discount_type === CouponDiscountType::FreeDelivery) {
                    $deliveryFee = 0.0;
                } elseif ($coupon->discount_type === CouponDiscountType::Percent) {
                    $percentOff = round($subtotal * ((float) $coupon->value / 100), 2);
                    if ($coupon->maximum_discount !== null) {
                        $percentOff = min($percentOff, (float) $coupon->maximum_discount);
                    }
                    $discount = round($discount + $percentOff, 2);
                } elseif ($coupon->discount_type === CouponDiscountType::Fixed) {
                    $discount = round($discount + (float) $coupon->value, 2);
                }
            }

            $discount = min($discount, $subtotal);
            $total = round(max($subtotal - $discount, 0) + $deliveryFee + $serviceFee, 2);

            $paidAmount = isset($payload['paid_amount']) && $payload['paid_amount'] !== null
                ? round((float) $payload['paid_amount'], 2)
                : null;
            $changeAmount = null;
            $paymentStatus = PaymentStatus::Unpaid;
            $initialStatus = OrderStatus::Pending;

            if ($channel === OrderChannel::Pos) {
                $markPaid = filter_var($payload['mark_paid'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $completeImmediately = filter_var($payload['complete_immediately'] ?? false, FILTER_VALIDATE_BOOLEAN);

                if ($paidAmount !== null) {
                    if ($paymentMethod === PaymentMethod::Cash && $paidAmount < $total) {
                        throw ValidationException::withMessages([
                            'paid_amount' => ['Received amount cannot be less than the order total.'],
                        ]);
                    }
                    $changeAmount = $paidAmount >= $total ? round($paidAmount - $total, 2) : 0.0;
                    $paymentStatus = PaymentStatus::Paid;
                } elseif ($markPaid || $completeImmediately) {
                    $paidAmount = $total;
                    $changeAmount = 0.0;
                    $paymentStatus = PaymentStatus::Paid;
                }

                if ($completeImmediately) {
                    $initialStatus = OrderStatus::Delivered;
                }
            }

            $order = Order::query()->create([
                'order_number' => 'F24-'.strtoupper(Str::random(8)),
                'idempotency_key' => $idempotencyKey,
                'restaurant_id' => $restaurant->id,
                'user_id' => $channel === OrderChannel::Pos ? null : $customer?->id,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'channel' => $channel->value,
                'fulfilment' => $fulfilment->value,
                'payment_method' => $paymentMethod->value,
                'payment_status' => $paymentStatus->value,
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
                'delivery_address' => $fulfilment === FulfilmentType::Delivery ? ($payload['address'] ?? null) : null,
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

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'status' => $initialStatus->value,
                'changed_by_user_id' => $customer?->id,
                'note' => $channel === OrderChannel::Pos ? 'POS order created' : 'Order placed',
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

        $canManage = $actor->role === UserRole::Admin
            || $actor->role === UserRole::RestaurantStaff
            || ($actor->role === UserRole::RestaurantOwner && $order->restaurant->owner_id === $actor->id);

        if (! $canManage) {
            throw new AuthorizationException('You are not authorized to manage orders for this store.');
        }

        $current = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);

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

        if ($order->fulfilment === FulfilmentType::Pickup && $status === OrderStatus::OutForDelivery) {
            throw ValidationException::withMessages([
                'status' => ['Pickup orders cannot be marked as OUT_FOR_DELIVERY.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $order, $status, $note): Order {
            $updates = ['status' => $status->value];
            if ($status === OrderStatus::Delivered) {
                $updates['payment_status'] = PaymentStatus::Paid->value;
                if ($order->paid_amount === null) {
                    $updates['paid_amount'] = $order->total;
                }
            }

            $order->update($updates);

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'status' => $status->value,
                'changed_by_user_id' => $actor->id,
                'note' => $note ?: "Status updated to {$status->value}",
                'occurred_at' => now(),
            ]);

            return $order->refresh()->load(['restaurant', 'user', 'items', 'statusHistories']);
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function updatePaymentStatus(User $actor, Order $order, PaymentStatus $paymentStatus): Order
    {
        $order->loadMissing('restaurant');

        $canManage = $actor->role === UserRole::Admin
            || $actor->role === UserRole::RestaurantStaff
            || ($actor->role === UserRole::RestaurantOwner && $order->restaurant->owner_id === $actor->id);

        if (! $canManage) {
            throw new AuthorizationException('You are not authorized to manage payments for this store.');
        }

        $updates = ['payment_status' => $paymentStatus->value];
        if ($paymentStatus === PaymentStatus::Paid && $order->paid_amount === null) {
            $updates['paid_amount'] = $order->total;
        }

        $order->update($updates);

        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'status' => $order->status instanceof OrderStatus ? $order->status->value : (string) $order->status,
            'changed_by_user_id' => $actor->id,
            'note' => "Payment marked as {$paymentStatus->value}",
            'occurred_at' => now(),
        ]);

        return $order->refresh()->load(['restaurant', 'user', 'items', 'statusHistories']);
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function cancelByCustomer(User $customer, Order $order, ?string $reason = null): Order
    {
        if ($order->user_id !== $customer->id && ! $customer->isAdmin()) {
            throw new AuthorizationException('You are not authorized to cancel this order.');
        }

        $current = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);
        if ($current !== OrderStatus::Pending) {
            throw ValidationException::withMessages([
                'status' => ['Only pending orders can be cancelled.'],
            ]);
        }

        return DB::transaction(function () use ($customer, $order, $reason): Order {
            $order->update(['status' => OrderStatus::Cancelled->value]);

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'status' => OrderStatus::Cancelled->value,
                'changed_by_user_id' => $customer->id,
                'note' => $reason ?: 'Cancelled by customer',
                'occurred_at' => now(),
            ]);

            return $order->refresh()->load(['restaurant', 'user', 'items', 'statusHistories']);
        });
    }
}
