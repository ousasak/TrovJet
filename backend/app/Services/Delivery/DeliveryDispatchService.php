<?php

namespace App\Services\Delivery;

use App\Enums\Auth\StaffPermission;
use App\Enums\Auth\UserRole;
use App\Enums\Delivery\DeliveryAssignmentStatus;
use App\Enums\Delivery\DeliveryCodStatus;
use App\Enums\Delivery\DeliveryStatus;
use App\Enums\Delivery\DriverAvailabilityStatus;
use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Integrations\Telegram\TelegramNotificationService;
use App\Models\Auth\User;
use App\Models\Delivery\Delivery;
use App\Models\Delivery\DeliveryAssignment;
use App\Models\Delivery\DeliveryCodCollection;
use App\Models\Delivery\DeliveryStatusHistory;
use App\Models\Delivery\DriverProfile;
use App\Models\Kds\KitchenNotification;
use App\Models\Order\CashShift;
use App\Models\Order\Order;
use App\Models\Order\OrderStatusHistory;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Cashier\CashierShiftService;
use App\Services\Catalog\RestaurantScopeService;
use App\Services\Order\PaymentLedgerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DeliveryDispatchService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly FinancialAuditService $audit,
        private readonly PaymentLedgerService $payments,
        private readonly CashierShiftService $shifts,
        private readonly TelegramNotificationService $telegram,
    ) {}

    /**
     * Create a Delivery record idempotently for a delivery-fulfilment Order.
     * Called inside OrderService::placeOrder() DB transaction.
     */
    public function ensureForOrder(Order $order, ?User $actor = null): ?Delivery
    {
        $fulfilment = $order->fulfilment instanceof FulfilmentType
            ? $order->fulfilment
            : FulfilmentType::from((string) $order->fulfilment);

        if ($fulfilment !== FulfilmentType::Delivery) {
            return null;
        }

        $existing = Delivery::query()->where('order_id', $order->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $order->loadMissing('restaurant');
        $restaurant = $order->restaurant;

        $etaMinutes = max((int) ($order->estimated_delivery_minutes ?? $restaurant?->default_delivery_eta_minutes ?? $restaurant?->delivery_minutes ?? 35), 5);
        $trackingCode = 'DLV-'.now('Asia/Phnom_Penh')->format('ymd').'-'.strtoupper(Str::random(6));

        $delivery = Delivery::query()->create([
            'restaurant_id' => $order->restaurant_id,
            'order_id' => $order->id,
            'delivery_zone_id' => $order->delivery_zone_id,
            'tracking_code' => $trackingCode,
            'status' => DeliveryStatus::PendingAssignment->value,
            'delivery_fee' => round((float) $order->delivery_fee, 2),
            'estimated_minutes' => $etaMinutes,
            'estimated_delivery_at' => now()->addMinutes($etaMinutes),
            'customer_name' => $order->customer_name ?: $order->user?->name,
            'customer_phone' => $order->customer_phone ?: $order->user?->phone,
            'delivery_address' => $order->delivery_address,
            'delivery_notes' => $order->special_instructions,
            'created_by_user_id' => $actor?->id ?? $order->user_id,
        ]);

        DeliveryStatusHistory::query()->create([
            'delivery_id' => $delivery->id,
            'actor_user_id' => $actor?->id,
            'actor_role' => $actor?->role instanceof UserRole ? $actor->role->value : null,
            'from_status' => null,
            'to_status' => DeliveryStatus::PendingAssignment->value,
            'note' => 'Delivery created from order '.$order->order_number,
            'occurred_at' => now(),
        ]);

        $paymentMethod = $order->payment_method instanceof PaymentMethod
            ? $order->payment_method
            : PaymentMethod::from((string) $order->payment_method);
        $outstanding = $order->outstandingAmount();
        $isCod = $paymentMethod === PaymentMethod::Cash && $outstanding > 0;

        DeliveryCodCollection::query()->create([
            'delivery_id' => $delivery->id,
            'restaurant_id' => $order->restaurant_id,
            'order_id' => $order->id,
            'expected_amount' => $isCod ? $outstanding : 0.0,
            'collected_amount' => 0.0,
            'discrepancy_amount' => 0.0,
            'status' => $isCod ? DeliveryCodStatus::Pending->value : DeliveryCodStatus::NotApplicable->value,
        ]);

        // Optional branch setting: workload-aware auto-dispatch
        if ($restaurant !== null && ($restaurant->auto_assign_driver ?? false)) {
            $eligible = $this->findBestEligibleDriver($delivery);
            if ($eligible !== null) {
                $this->performAssign($actor ?? $order->createdBy, $delivery, $eligible, 'AUTO', 'Auto-assigned upon order placement');
            }
        }

        return $delivery->refresh();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<Delivery>
     *
     * @throws AuthorizationException
     */
    public function listDeliveries(User $actor, array $filters = []): LengthAwarePaginator
    {
        if (filled($filters['restaurant_slug'] ?? null)) {
            $restaurant = $this->scope->resolveForActor($actor, (string) $filters['restaurant_slug']);
            $this->permissions->authorize($actor, $restaurant, StaffPermission::DeliveryView);
            $restaurantIds = [$restaurant->id];
        } else {
            $this->permissions->authorizeAction($actor, StaffPermission::DeliveryView);
            $restaurantIds = $this->scope->accessibleRestaurantIds($actor);
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        $query = Delivery::query()
            ->when($restaurantIds !== null, fn ($q) => $q->whereIn('restaurant_id', $restaurantIds))
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('status', (string) $filters['status']))
            ->when(filled($filters['delivery_zone_id'] ?? null), fn ($q) => $q->where('delivery_zone_id', (int) $filters['delivery_zone_id']))
            ->when(filled($filters['driver_profile_id'] ?? null), fn ($q) => $q->where('driver_profile_id', (int) $filters['driver_profile_id']))
            ->when(
                filter_var($filters['unassigned_only'] ?? false, FILTER_VALIDATE_BOOLEAN),
                fn ($q) => $q->whereNull('driver_user_id')->whereIn('status', [
                    DeliveryStatus::PendingAssignment->value,
                    DeliveryStatus::AssignmentFailed->value,
                    DeliveryStatus::DriverRejected->value,
                ])
            )
            ->when(filled($filters['q'] ?? null), function ($q) use ($filters): void {
                $pattern = '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%';
                $op = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
                $q->where(function ($sub) use ($op, $pattern): void {
                    $sub->where('tracking_code', $op, $pattern)
                        ->orWhere('customer_name', $op, $pattern)
                        ->orWhere('customer_phone', $op, $pattern)
                        ->orWhereHas('order', fn ($oq) => $oq->where('order_number', $op, $pattern));
                });
            })
            ->with([
                'restaurant:id,slug,name',
                'zone:id,name,name_km,estimated_minutes',
                'driver:id,name,phone',
                'driverProfile:id,user_id,vehicle_type,vehicle_plate,availability_status',
                'order:id,order_number,total,payment_method,payment_status,paid_amount,status,placed_at',
                'codCollection',
            ])
            ->orderByDesc('id');

        return $query->paginate(perPage: $perPage, page: $page);
    }

    /**
     * @throws AuthorizationException
     */
    public function getDetail(User $actor, Delivery $delivery): Delivery
    {
        $delivery->loadMissing('restaurant');

        if ($actor->role === UserRole::Driver) {
            if ((int) $delivery->driver_user_id !== (int) $actor->id) {
                throw new AuthorizationException('Drivers can only view their own assigned deliveries.');
            }
        } else {
            $this->permissions->authorize($actor, $delivery->restaurant, StaffPermission::DeliveryView);
        }

        return $delivery->load([
            'restaurant:id,slug,name,phone,address',
            'zone',
            'driver:id,name,phone,email',
            'driverProfile',
            'order.items',
            'order.kitchenTicket',
            'order.payments',
            'assignments.driver:id,name,phone',
            'assignments.assignedBy:id,name',
            'statusHistories.actor:id,name,role',
            'locations' => fn ($q) => $q->limit(25),
            'proofs.driver:id,name',
            'codCollection.cashShift',
        ]);
    }

    /**
     * Manually assign or reassign a delivery to a specific driver.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function assignDriver(User $actor, Delivery $delivery, DriverProfile $driverProfile, ?string $reason = null): Delivery
    {
        $delivery->loadMissing('restaurant');
        $this->permissions->authorize($actor, $delivery->restaurant, StaffPermission::DeliveryAssign);

        return DB::transaction(function () use ($actor, $delivery, $driverProfile, $reason): Delivery {
            /** @var Delivery $lockedDelivery */
            $lockedDelivery = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            /** @var DriverProfile $lockedDriver */
            $lockedDriver = DriverProfile::query()->with('user')->whereKey($driverProfile->id)->lockForUpdate()->firstOrFail();

            $this->validateDriverEligibility($lockedDelivery, $lockedDriver);

            return $this->performAssign($actor, $lockedDelivery, $lockedDriver, 'MANUAL', $reason);
        });
    }

    /**
     * Automatically pick an eligible available driver using balanced active workload + tie-breaking.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function autoAssignDriver(User $actor, Delivery $delivery): Delivery
    {
        $delivery->loadMissing('restaurant');
        $this->permissions->authorize($actor, $delivery->restaurant, StaffPermission::DeliveryAssign);

        return DB::transaction(function () use ($actor, $delivery): Delivery {
            /** @var Delivery $lockedDelivery */
            $lockedDelivery = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            $current = $lockedDelivery->status instanceof DeliveryStatus
                ? $lockedDelivery->status
                : DeliveryStatus::from((string) $lockedDelivery->status);

            if ($current->isTerminal()) {
                throw ValidationException::withMessages([
                    'delivery' => ["Cannot dispatch a delivery with status {$current->value}."],
                ]);
            }

            $best = $this->findBestEligibleDriver($lockedDelivery);
            if ($best === null) {
                $lockedDelivery->update(['status' => DeliveryStatus::AssignmentFailed->value]);
                $this->appendHistory($lockedDelivery, $actor, $current->value, DeliveryStatus::AssignmentFailed->value, 'Auto-assign found no eligible available driver with remaining capacity.');

                throw ValidationException::withMessages([
                    'driver' => ['No eligible active driver with spare capacity is currently available for this branch.'],
                ]);
            }

            return $this->performAssign($actor, $lockedDelivery, $best, 'AUTO', 'Auto-assigned based on availability and active workload');
        });
    }

    /**
     * Driver accepts or declines their assigned delivery.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function driverRespond(User $driver, Delivery $delivery, bool $accept, ?string $reason = null): Delivery
    {
        if ($driver->role !== UserRole::Driver || (int) $delivery->driver_user_id !== (int) $driver->id) {
            throw new AuthorizationException('You can only respond to deliveries currently assigned to you.');
        }

        return DB::transaction(function () use ($driver, $delivery, $accept, $reason): Delivery {
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status instanceof DeliveryStatus
                ? $locked->status
                : DeliveryStatus::from((string) $locked->status);

            if (! in_array($current, [DeliveryStatus::Assigned, DeliveryStatus::DriverAccepted], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Delivery cannot be responded to while in {$current->value} state."],
                ]);
            }

            /** @var ?DeliveryAssignment $currentAssignment */
            $currentAssignment = DeliveryAssignment::query()
                ->where('delivery_id', $locked->id)
                ->where('is_current', true)
                ->where('driver_user_id', $driver->id)
                ->lockForUpdate()
                ->first();

            $driverProfile = DriverProfile::query()->where('user_id', $driver->id)->lockForUpdate()->first();

            if ($accept) {
                if ($current === DeliveryStatus::DriverAccepted) {
                    return $locked->load(['order', 'zone', 'driver', 'driverProfile', 'codCollection', 'statusHistories']);
                }

                $locked->update([
                    'status' => DeliveryStatus::DriverAccepted->value,
                    'driver_accepted_at' => now(),
                ]);

                if ($currentAssignment !== null) {
                    $currentAssignment->update([
                        'status' => DeliveryAssignmentStatus::Accepted->value,
                        'responded_at' => now(),
                    ]);
                }

                $this->appendHistory($locked, $driver, $current->value, DeliveryStatus::DriverAccepted->value, 'Driver accepted delivery');
                $this->notifyRestaurant($locked, 'delivery.driver_accepted', "Driver {$driver->name} accepted {$locked->tracking_code}");
            } else {
                $cleanReason = filled($reason) ? trim((string) $reason) : 'Driver declined assignment';

                $locked->update([
                    'status' => DeliveryStatus::DriverRejected->value,
                    'driver_profile_id' => null,
                    'driver_user_id' => null,
                ]);

                if ($currentAssignment !== null) {
                    $currentAssignment->update([
                        'status' => DeliveryAssignmentStatus::Rejected->value,
                        'responded_at' => now(),
                        'rejection_reason' => mb_substr($cleanReason, 0, 255),
                        'is_current' => false,
                    ]);
                }

                if ($driverProfile !== null) {
                    $this->refreshDriverBusyState($driverProfile);
                }

                $this->appendHistory($locked, $driver, $current->value, DeliveryStatus::DriverRejected->value, $cleanReason);
                $this->notifyRestaurant($locked, 'delivery.driver_rejected', "Driver {$driver->name} rejected {$locked->tracking_code}: {$cleanReason}", true);

                $this->audit->log(
                    actor: $driver,
                    restaurantId: $locked->restaurant_id,
                    action: 'delivery.driver_rejected',
                    entityType: 'delivery',
                    entityId: $locked->id,
                    previousState: ['status' => $current->value, 'driver_user_id' => $driver->id],
                    newState: ['status' => DeliveryStatus::DriverRejected->value, 'driver_user_id' => null],
                    reason: $cleanReason,
                    requestReference: $locked->tracking_code,
                );
            }

            return $locked->refresh()->load(['order', 'zone', 'driver', 'driverProfile', 'codCollection', 'statusHistories', 'assignments']);
        });
    }

    /**
     * Advance delivery status strictly along allowed state transitions.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function transitionStatus(User $actor, Delivery $delivery, DeliveryStatus $nextStatus, array $payload = []): Delivery
    {
        $delivery->loadMissing(['restaurant', 'order']);

        $isDriver = $actor->role === UserRole::Driver;
        if ($isDriver) {
            if ((int) $delivery->driver_user_id !== (int) $actor->id) {
                throw new AuthorizationException('Drivers can only update deliveries assigned to them.');
            }
            $driverAllowedTargets = [
                DeliveryStatus::DriverAccepted,
                DeliveryStatus::PickedUp,
                DeliveryStatus::OnTheWay,
                DeliveryStatus::Delivered,
                DeliveryStatus::CustomerUnavailable,
                DeliveryStatus::DeliveryFailed,
                DeliveryStatus::ReturnedToRestaurant,
            ];
            if (! in_array($nextStatus, $driverAllowedTargets, true)) {
                throw new AuthorizationException("Drivers cannot transition deliveries directly to {$nextStatus->value}.");
            }
        } else {
            $this->permissions->authorize($actor, $delivery->restaurant, StaffPermission::DeliveryManage);
        }

        if ($nextStatus === DeliveryStatus::Assigned) {
            throw ValidationException::withMessages([
                'status' => ['Use the assign endpoint to dispatch a driver to this delivery.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $delivery, $nextStatus, $payload): Delivery {
            /** @var Delivery $locked */
            $locked = Delivery::query()->with(['order', 'codCollection', 'driverProfile'])->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status instanceof DeliveryStatus
                ? $locked->status
                : DeliveryStatus::from((string) $locked->status);

            if ($current === $nextStatus) {
                return $locked->load(['order', 'zone', 'driver', 'driverProfile', 'codCollection', 'statusHistories']);
            }

            if (! $current->canTransitionTo($nextStatus)) {
                throw ValidationException::withMessages([
                    'status' => ["Invalid delivery transition from {$current->value} to {$nextStatus->value}."],
                ]);
            }

            if (in_array($nextStatus, [DeliveryStatus::DeliveryFailed, DeliveryStatus::CustomerUnavailable, DeliveryStatus::DeliveryCancelled, DeliveryStatus::ReturnedToRestaurant], true)
                && ! filled($payload['failure_reason'] ?? $payload['note'] ?? null)) {
                throw ValidationException::withMessages([
                    'failure_reason' => ['A reason or note is required for failed, unavailable, cancelled, or returned deliveries.'],
                ]);
            }

            $note = filled($payload['note'] ?? null) ? trim((string) $payload['note']) : null;
            $reason = filled($payload['failure_reason'] ?? null) ? trim((string) $payload['failure_reason']) : $note;

            $updates = ['status' => $nextStatus->value];
            match ($nextStatus) {
                DeliveryStatus::DriverAccepted => $updates['driver_accepted_at'] = $locked->driver_accepted_at ?? now(),
                DeliveryStatus::ReadyForPickup => $updates['ready_for_pickup_at'] = $locked->ready_for_pickup_at ?? now(),
                DeliveryStatus::PickedUp => $updates['picked_up_at'] = $locked->picked_up_at ?? now(),
                DeliveryStatus::OnTheWay => $updates['on_the_way_at'] = $locked->on_the_way_at ?? now(),
                DeliveryStatus::Delivered => $updates['delivered_at'] = now(),
                DeliveryStatus::DeliveryFailed, DeliveryStatus::CustomerUnavailable => $updates += ['failed_at' => now(), 'failure_reason' => $reason],
                DeliveryStatus::DeliveryCancelled => $updates += ['cancelled_at' => now(), 'failure_reason' => $reason],
                DeliveryStatus::ReturnedToRestaurant => $updates['failure_reason'] = $reason,
                default => null,
            };

            $locked->update($updates);
            $locked->refresh();

            // Sync COD collection driver reference & cancellation cleanly; NEVER auto-mark unpaid orders PAID!
            if ($locked->codCollection !== null) {
                if ($nextStatus === DeliveryStatus::DeliveryCancelled && $locked->codCollection->status === DeliveryCodStatus::Pending) {
                    $locked->codCollection->update(['status' => DeliveryCodStatus::Cancelled->value]);
                } elseif ($locked->driver_user_id !== null && $locked->codCollection->driver_user_id === null) {
                    $locked->codCollection->update(['driver_user_id' => $locked->driver_user_id]);
                }
            }

            // Close current assignment and free driver capacity on terminal transitions
            if ($nextStatus->isTerminal()) {
                $assignStatus = $nextStatus === DeliveryStatus::Delivered
                    ? DeliveryAssignmentStatus::Completed->value
                    : DeliveryAssignmentStatus::Cancelled->value;

                DeliveryAssignment::query()
                    ->where('delivery_id', $locked->id)
                    ->where('is_current', true)
                    ->update([
                        'status' => $assignStatus,
                        'completed_at' => now(),
                        'is_current' => false,
                    ]);

                if ($locked->driverProfile !== null) {
                    $this->refreshDriverBusyState($locked->driverProfile);
                }
            }

            // Synchronize parent Order status cleanly without altering payment status!
            $this->syncOrderFromDeliveryTransition($locked, $nextStatus, $actor, $reason);

            $this->appendHistory($locked, $actor, $current->value, $nextStatus->value, $reason ?? $nextStatus->label());

            if (in_array($nextStatus, [DeliveryStatus::ReadyForPickup, DeliveryStatus::PickedUp, DeliveryStatus::Delivered, DeliveryStatus::DeliveryFailed, DeliveryStatus::CustomerUnavailable], true)) {
                $urgent = in_array($nextStatus, [DeliveryStatus::DeliveryFailed, DeliveryStatus::CustomerUnavailable], true);
                $this->notifyRestaurant($locked, 'delivery.'.strtolower($nextStatus->value), "Delivery {$locked->tracking_code} -> {$nextStatus->label()}", $urgent);
            }

            $this->audit->log(
                actor: $actor,
                restaurantId: $locked->restaurant_id,
                action: 'delivery.status_updated',
                entityType: 'delivery',
                entityId: $locked->id,
                previousState: ['status' => $current->value],
                newState: ['status' => $nextStatus->value],
                reason: $reason,
                requestReference: $locked->tracking_code,
            );

            return $locked->refresh()->load(['order', 'zone', 'driver', 'driverProfile', 'codCollection', 'statusHistories', 'proofs']);
        });
    }

    /**
     * Sync delivery status when an Order advances via Kitchen/Order/POS without violating existing rules.
     */
    public function syncFromOrderStatus(Order $order, OrderStatus $newOrderStatus, User $actor): void
    {
        if ($order->fulfilment !== FulfilmentType::Delivery) {
            return;
        }

        $delivery = Delivery::query()->where('order_id', $order->id)->lockForUpdate()->first();
        if ($delivery === null) {
            return;
        }

        $current = $delivery->status instanceof DeliveryStatus
            ? $delivery->status
            : DeliveryStatus::from((string) $delivery->status);

        if ($current->isTerminal()) {
            return;
        }

        $target = match ($newOrderStatus) {
            OrderStatus::Preparing => $current === DeliveryStatus::DriverAccepted ? DeliveryStatus::PreparingForPickup : null,
            OrderStatus::Ready => in_array($current, [DeliveryStatus::PendingAssignment, DeliveryStatus::Assigned, DeliveryStatus::DriverAccepted, DeliveryStatus::PreparingForPickup], true)
                ? DeliveryStatus::ReadyForPickup
                : null,
            OrderStatus::OutForDelivery => in_array($current, [DeliveryStatus::Assigned, DeliveryStatus::DriverAccepted, DeliveryStatus::PreparingForPickup, DeliveryStatus::ReadyForPickup, DeliveryStatus::PickedUp], true)
                ? DeliveryStatus::OnTheWay
                : null,
            OrderStatus::Cancelled => DeliveryStatus::DeliveryCancelled,
            default => null,
        };

        if ($target === null || $target === $current || ! $current->canTransitionTo($target)) {
            return;
        }

        $updates = ['status' => $target->value];
        if ($target === DeliveryStatus::ReadyForPickup) {
            $updates['ready_for_pickup_at'] = $delivery->ready_for_pickup_at ?? now();
        } elseif ($target === DeliveryStatus::OnTheWay) {
            $updates['on_the_way_at'] = $delivery->on_the_way_at ?? now();
        } elseif ($target === DeliveryStatus::DeliveryCancelled) {
            $updates['cancelled_at'] = now();
            $updates['failure_reason'] = $order->cancellation_reason ?: 'Parent order cancelled';
            if ($delivery->codCollection !== null && $delivery->codCollection->status === DeliveryCodStatus::Pending) {
                $delivery->codCollection->update(['status' => DeliveryCodStatus::Cancelled->value]);
            }
            DeliveryAssignment::query()
                ->where('delivery_id', $delivery->id)
                ->where('is_current', true)
                ->update(['status' => DeliveryAssignmentStatus::Cancelled->value, 'completed_at' => now(), 'is_current' => false]);
            if ($delivery->driverProfile !== null) {
                $this->refreshDriverBusyState($delivery->driverProfile);
            }
        }

        $delivery->update($updates);
        $this->appendHistory($delivery, $actor, $current->value, $target->value, 'Synced from order status '.$newOrderStatus->value);
    }

    /**
     * Record Cash-on-Delivery collection by the assigned driver or cashier, synced idempotently to PaymentLedger.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function recordCodCollection(User $actor, Delivery $delivery, float $collectedAmount, ?string $notes = null): DeliveryCodCollection
    {
        $delivery->loadMissing(['restaurant', 'order']);
        /** @var Order $order */
        $order = $delivery->order;

        $isDriver = $actor->role === UserRole::Driver;
        if ($isDriver) {
            if ((int) $delivery->driver_user_id !== (int) $actor->id) {
                throw new AuthorizationException('Drivers can only record COD for their own assigned delivery.');
            }
        } else {
            $this->permissions->authorize($actor, $delivery->restaurant, StaffPermission::DeliveryCodCollect, StaffPermission::DeliveryManage);
        }

        if ($collectedAmount < 0) {
            throw ValidationException::withMessages([
                'collected_amount' => ['Collected COD amount cannot be negative.'],
            ]);
        }

        $orderStatus = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);
        if ($orderStatus === OrderStatus::Cancelled) {
            throw ValidationException::withMessages([
                'delivery' => ['Cannot collect COD for a cancelled order.'],
            ]);
        }

        $orderPaymentMethod = $order->payment_method instanceof PaymentMethod
            ? $order->payment_method
            : PaymentMethod::from((string) $order->payment_method);

        if ($orderPaymentMethod !== PaymentMethod::Cash) {
            throw ValidationException::withMessages([
                'payment_method' => ['This order is not a Cash-on-Delivery order.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $delivery, $order, $collectedAmount, $notes, $isDriver): DeliveryCodCollection {
            /** @var DeliveryCodCollection $cod */
            $cod = DeliveryCodCollection::query()
                ->where('delivery_id', $delivery->id)
                ->lockForUpdate()
                ->firstOrCreate(
                    ['delivery_id' => $delivery->id],
                    [
                        'restaurant_id' => $delivery->restaurant_id,
                        'order_id' => $order->id,
                        'driver_user_id' => $delivery->driver_user_id,
                        'expected_amount' => $order->outstandingAmount(),
                        'collected_amount' => 0,
                        'discrepancy_amount' => 0,
                        'status' => DeliveryCodStatus::Pending->value,
                    ]
                );

            if (in_array($cod->status, [DeliveryCodStatus::Collected, DeliveryCodStatus::Settled], true)) {
                return $cod->load(['cashShift', 'orderPayment', 'driver']);
            }

            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $expected = $cod->expected_amount > 0 ? (float) $cod->expected_amount : $lockedOrder->outstandingAmount();
            $collected = round($collectedAmount, 2);
            $discrepancy = round($collected - $expected, 2);

            if ($collected > $lockedOrder->outstandingAmount() + 0.01) {
                throw ValidationException::withMessages([
                    'collected_amount' => ['Collected amount cannot exceed remaining order balance ($'.number_format($lockedOrder->outstandingAmount(), 2).').'],
                ]);
            }

            $paymentId = $cod->order_payment_id;
            $shiftId = $cod->cash_shift_id;
            if ($collected > 0 && $paymentId === null && $lockedOrder->outstandingAmount() > 0) {
                $cashShift = ! $isDriver ? $this->shifts->findActiveShiftForCashier($actor, $lockedOrder->restaurant_id) : null;
                $orderPayment = $this->payments->recordPayment(
                    actor: $actor,
                    order: $lockedOrder,
                    payload: [
                        'payment_method' => PaymentMethod::Cash->value,
                        'amount' => $collected,
                        'tendered_amount' => $collected,
                        'currency' => 'USD',
                        'cash_shift_id' => $cashShift?->id,
                        'idempotency_key' => "cod_collection:delivery:{$delivery->id}",
                        'notes' => $notes ?: "COD collected for {$delivery->tracking_code}",
                    ],
                    allowCustomerSelfInitiate: false,
                    allowAssignedDriverCod: $isDriver,
                );
                $paymentId = $orderPayment->id;
                $shiftId = $orderPayment->cash_shift_id;
            }

            $nextCodStatus = abs($discrepancy) < 0.01
                ? (! $isDriver && $shiftId !== null ? DeliveryCodStatus::Settled : DeliveryCodStatus::Collected)
                : DeliveryCodStatus::Discrepancy;

            $cod->update([
                'driver_user_id' => $delivery->driver_user_id ?? ($isDriver ? $actor->id : $cod->driver_user_id),
                'order_payment_id' => $paymentId,
                'cash_shift_id' => $shiftId,
                'expected_amount' => round($expected, 2),
                'collected_amount' => $collected,
                'discrepancy_amount' => $discrepancy,
                'status' => $nextCodStatus->value,
                'collected_at' => now(),
                'settled_at' => $nextCodStatus === DeliveryCodStatus::Settled ? now() : null,
                'settled_by_user_id' => $nextCodStatus === DeliveryCodStatus::Settled ? $actor->id : null,
                'notes' => filled($notes) ? mb_substr(trim($notes), 0, 255) : $cod->notes,
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $delivery->restaurant_id,
                action: 'delivery.cod_collected',
                entityType: 'delivery_cod_collection',
                entityId: $cod->id,
                previousState: ['status' => DeliveryCodStatus::Pending->value],
                newState: [
                    'expected_amount' => $cod->expected_amount,
                    'collected_amount' => $cod->collected_amount,
                    'discrepancy_amount' => $cod->discrepancy_amount,
                    'status' => $nextCodStatus->value,
                ],
                reason: $notes,
                requestReference: $delivery->tracking_code,
            );

            return $cod->refresh()->load(['cashShift', 'orderPayment', 'driver']);
        });
    }

    /**
     * Cashier or manager reconciles and settles a driver's COD collection into the open cashier shift.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function settleCodCollection(User $actor, Delivery $delivery, ?int $cashShiftId = null, ?string $notes = null): DeliveryCodCollection
    {
        $delivery->loadMissing('restaurant');
        $this->permissions->authorize($actor, $delivery->restaurant, StaffPermission::DeliveryCodCollect, StaffPermission::DeliveryManage);

        return DB::transaction(function () use ($actor, $delivery, $cashShiftId, $notes): DeliveryCodCollection {
            /** @var ?DeliveryCodCollection $cod */
            $cod = DeliveryCodCollection::query()
                ->where('delivery_id', $delivery->id)
                ->with('orderPayment')
                ->lockForUpdate()
                ->first();

            if ($cod === null || $cod->status === DeliveryCodStatus::NotApplicable) {
                throw ValidationException::withMessages([
                    'cod' => ['No pending or collected COD record exists for this delivery.'],
                ]);
            }

            if ($cod->status === DeliveryCodStatus::Settled) {
                return $cod->load(['cashShift', 'orderPayment', 'driver', 'settledBy']);
            }

            if ($cod->status === DeliveryCodStatus::Pending) {
                throw ValidationException::withMessages([
                    'cod' => ['Record COD collection before settling with a cashier shift.'],
                ]);
            }

            $shift = $cashShiftId !== null
                ? CashShift::query()->where('restaurant_id', $delivery->restaurant_id)->where('status', 'OPEN')->find($cashShiftId)
                : $this->shifts->findActiveShiftForCashier($actor, $delivery->restaurant_id);

            if ($cashShiftId !== null && $shift === null) {
                throw ValidationException::withMessages([
                    'cash_shift_id' => ['Selected cashier shift is not open for this branch.'],
                ]);
            }

            if ($cod->orderPayment !== null && $cod->orderPayment->cash_shift_id === null && $shift !== null) {
                $cod->orderPayment->update(['cash_shift_id' => $shift->id]);
            }

            $prevStatus = $cod->status instanceof DeliveryCodStatus ? $cod->status->value : (string) $cod->status;
            $cod->update([
                'cash_shift_id' => $cod->cash_shift_id ?? $shift?->id,
                'status' => DeliveryCodStatus::Settled->value,
                'settled_at' => now(),
                'settled_by_user_id' => $actor->id,
                'notes' => filled($notes) ? mb_substr(trim($notes), 0, 255) : $cod->notes,
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $delivery->restaurant_id,
                action: 'delivery.cod_settled',
                entityType: 'delivery_cod_collection',
                entityId: $cod->id,
                previousState: ['status' => $prevStatus],
                newState: ['status' => DeliveryCodStatus::Settled->value, 'cash_shift_id' => $cod->cash_shift_id],
                reason: $notes,
                requestReference: $delivery->tracking_code,
            );

            return $cod->refresh()->load(['cashShift', 'orderPayment', 'driver', 'settledBy']);
        });
    }

    private function validateDriverEligibility(Delivery $delivery, DriverProfile $driverProfile): void
    {
        $current = $delivery->status instanceof DeliveryStatus
            ? $delivery->status
            : DeliveryStatus::from((string) $delivery->status);

        if ($current->isTerminal()) {
            throw ValidationException::withMessages([
                'delivery' => ["Cannot assign driver while delivery is {$current->value}."],
            ]);
        }

        if ($driverProfile->restaurant_id !== null && (int) $driverProfile->restaurant_id !== (int) $delivery->restaurant_id) {
            throw ValidationException::withMessages([
                'driver_profile_id' => ['Selected driver belongs to a different branch.'],
            ]);
        }

        if (! $driverProfile->is_active) {
            throw ValidationException::withMessages([
                'driver_profile_id' => ['Selected driver is inactive.'],
            ]);
        }

        $avail = $driverProfile->availability_status instanceof DriverAvailabilityStatus
            ? $driverProfile->availability_status
            : DriverAvailabilityStatus::from((string) $driverProfile->availability_status);

        if (in_array($avail, [DriverAvailabilityStatus::Offline, DriverAvailabilityStatus::Suspended, DriverAvailabilityStatus::OnBreak], true)) {
            throw ValidationException::withMessages([
                'driver_profile_id' => ["Driver is currently {$avail->value} and unavailable for dispatch."],
            ]);
        }

        $activeStatuses = array_map(static fn (DeliveryStatus $s): string => $s->value, DeliveryStatus::activeDriverStatuses());
        $activeCount = Delivery::query()
            ->where('driver_profile_id', $driverProfile->id)
            ->where('id', '!=', $delivery->id)
            ->whereIn('status', $activeStatuses)
            ->count();

        $maxConcurrent = max((int) $driverProfile->max_concurrent_deliveries, 1);
        if ($activeCount >= $maxConcurrent) {
            throw ValidationException::withMessages([
                'driver_profile_id' => ["Driver already has {$activeCount}/{$maxConcurrent} active deliveries."],
            ]);
        }
    }

    private function performAssign(?User $actor, Delivery $delivery, DriverProfile $driverProfile, string $mode, ?string $reason): Delivery
    {
        $prevStatus = $delivery->status instanceof DeliveryStatus
            ? $delivery->status->value
            : (string) $delivery->status;
        $prevDriverId = $delivery->driver_user_id;

        $prevDriverProfileId = $delivery->driver_profile_id;

        DeliveryAssignment::query()
            ->where('delivery_id', $delivery->id)
            ->where('is_current', true)
            ->update([
                'status' => DeliveryAssignmentStatus::Reassigned->value,
                'reassigned_reason' => $reason ? mb_substr(trim($reason), 0, 255) : 'Reassigned to another driver',
                'is_current' => false,
            ]);

        DeliveryAssignment::query()->create([
            'delivery_id' => $delivery->id,
            'restaurant_id' => $delivery->restaurant_id,
            'driver_profile_id' => $driverProfile->id,
            'driver_user_id' => $driverProfile->user_id,
            'assigned_by_user_id' => $actor?->id,
            'assignment_mode' => $mode,
            'status' => DeliveryAssignmentStatus::Offered->value,
            'assigned_at' => now(),
            'is_current' => true,
        ]);

        $delivery->update([
            'driver_profile_id' => $driverProfile->id,
            'driver_user_id' => $driverProfile->user_id,
            'status' => DeliveryStatus::Assigned->value,
            'assigned_at' => now(),
            'driver_accepted_at' => null,
        ]);

        if ($delivery->codCollection !== null && $delivery->codCollection->status === DeliveryCodStatus::Pending) {
            $delivery->codCollection->update(['driver_user_id' => $driverProfile->user_id]);
        }

        $this->refreshDriverBusyState($driverProfile);
        if ($prevDriverProfileId !== null && (int) $prevDriverProfileId !== (int) $driverProfile->id) {
            $oldProfile = DriverProfile::query()->find($prevDriverProfileId);
            if ($oldProfile !== null) {
                $this->refreshDriverBusyState($oldProfile);
            }
        }

        $driverName = $driverProfile->user?->name ?? 'Driver #'.$driverProfile->id;
        $note = $reason ? "{$driverName} assigned ({$mode}): {$reason}" : "{$driverName} assigned ({$mode})";
        $this->appendHistory($delivery, $actor, $prevStatus, DeliveryStatus::Assigned->value, $note);
        $this->notifyRestaurant($delivery, 'delivery.assigned', "Delivery {$delivery->tracking_code} assigned to {$driverName}");

        $this->audit->log(
            actor: $actor,
            restaurantId: $delivery->restaurant_id,
            action: $prevDriverId !== null ? 'delivery.reassigned' : 'delivery.assigned',
            entityType: 'delivery',
            entityId: $delivery->id,
            previousState: ['status' => $prevStatus, 'driver_user_id' => $prevDriverId],
            newState: ['status' => DeliveryStatus::Assigned->value, 'driver_user_id' => $driverProfile->user_id, 'mode' => $mode],
            reason: $reason,
            requestReference: $delivery->tracking_code,
        );

        return $delivery->refresh()->load(['order', 'zone', 'driver', 'driverProfile', 'codCollection', 'statusHistories', 'assignments']);
    }

    private function findBestEligibleDriver(Delivery $delivery): ?DriverProfile
    {
        $activeStatuses = array_map(static fn (DeliveryStatus $s): string => $s->value, DeliveryStatus::activeDriverStatuses());

        $candidates = DriverProfile::query()
            ->where('restaurant_id', $delivery->restaurant_id)
            ->where('is_active', true)
            ->where('availability_status', DriverAvailabilityStatus::Available->value)
            ->with('user')
            ->withCount([
                'deliveries as active_deliveries_count' => fn ($q) => $q->whereIn('status', $activeStatuses),
            ])
            ->get()
            ->filter(static fn (DriverProfile $p): bool => (int) $p->active_deliveries_count < max((int) $p->max_concurrent_deliveries, 1))
            ->sort(static function (DriverProfile $a, DriverProfile $b): int {
                $cmp = (int) $a->active_deliveries_count <=> (int) $b->active_deliveries_count;

                return $cmp !== 0 ? $cmp : ($a->id <=> $b->id);
            });

        return $candidates->first();
    }

    private function refreshDriverBusyState(DriverProfile $profile): void
    {
        $avail = $profile->availability_status instanceof DriverAvailabilityStatus
            ? $profile->availability_status
            : DriverAvailabilityStatus::from((string) $profile->availability_status);

        if (in_array($avail, [DriverAvailabilityStatus::Offline, DriverAvailabilityStatus::Suspended, DriverAvailabilityStatus::OnBreak], true)) {
            return;
        }

        $activeStatuses = array_map(static fn (DeliveryStatus $s): string => $s->value, DeliveryStatus::activeDriverStatuses());
        $activeCount = Delivery::query()
            ->where('driver_profile_id', $profile->id)
            ->whereIn('status', $activeStatuses)
            ->count();

        $max = max((int) $profile->max_concurrent_deliveries, 1);
        $nextAvail = $activeCount >= $max
            ? DriverAvailabilityStatus::Busy->value
            : DriverAvailabilityStatus::Available->value;

        if ($avail->value !== $nextAvail) {
            $profile->update(['availability_status' => $nextAvail]);
        }
    }

    private function syncOrderFromDeliveryTransition(Delivery $delivery, DeliveryStatus $nextStatus, User $actor, ?string $reason): void
    {
        /** @var ?Order $order */
        $order = $delivery->order;
        if ($order === null) {
            return;
        }

        $orderStatus = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);
        if (in_array($orderStatus, [OrderStatus::Delivered, OrderStatus::Cancelled], true)) {
            return;
        }

        $targetOrderStatus = match ($nextStatus) {
            DeliveryStatus::PickedUp, DeliveryStatus::OnTheWay => OrderStatus::OutForDelivery,
            DeliveryStatus::Delivered => OrderStatus::Delivered,
            default => null,
        };

        if ($targetOrderStatus === null || $orderStatus === $targetOrderStatus) {
            return;
        }

        // Delivered never alters payment_status; unpaid COD remains UNPAID until settled via COD collection or PaymentLedger.
        $order->update(['status' => $targetOrderStatus->value]);
        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'status' => $targetOrderStatus->value,
            'changed_by_user_id' => $actor->id,
            'note' => $reason ?: "Synced from delivery {$delivery->tracking_code} ({$nextStatus->value})",
            'occurred_at' => now(),
        ]);
    }

    private function appendHistory(Delivery $delivery, ?User $actor, ?string $fromStatus, string $toStatus, ?string $note): void
    {
        DeliveryStatusHistory::query()->create([
            'delivery_id' => $delivery->id,
            'actor_user_id' => $actor?->id,
            'actor_role' => $actor?->role instanceof UserRole ? $actor->role->value : ($actor?->role !== null ? (string) $actor->role : null),
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'note' => $note !== null ? mb_substr($note, 0, 255) : null,
            'occurred_at' => now(),
        ]);
    }

    private function notifyRestaurant(Delivery $delivery, string $type, string $message, bool $sendTelegram = false): void
    {
        KitchenNotification::query()->firstOrCreate(
            ['dedupe_key' => "delivery:{$delivery->id}:{$type}:".now()->format('YmdHis')],
            [
                'restaurant_id' => $delivery->restaurant_id,
                'order_id' => $delivery->order_id,
                'type' => $type,
                'title' => "Delivery {$delivery->tracking_code}",
                'message' => mb_substr($message, 0, 500),
                'payload' => ['deliveryId' => $delivery->id, 'trackingCode' => $delivery->tracking_code],
            ]
        );

        if ($sendTelegram) {
            $this->telegram->sendOrderAlert("🚚 <b>{$delivery->tracking_code}</b>\n{$message}");
        }
    }
}
