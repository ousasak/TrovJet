<?php

namespace App\Services\Delivery;

use App\Enums\Auth\StaffPermission;
use App\Enums\Auth\UserRole;
use App\Enums\Delivery\DeliveryStatus;
use App\Enums\Delivery\DriverAvailabilityStatus;
use App\Enums\Delivery\DriverVehicleType;
use App\Models\Auth\User;
use App\Models\Delivery\Delivery;
use App\Models\Delivery\DeliveryCodCollection;
use App\Models\Delivery\DeliveryDriverLocation;
use App\Models\Delivery\DeliveryProof;
use App\Models\Delivery\DriverProfile;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class DriverService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, DriverProfile>
     *
     * @throws AuthorizationException
     */
    public function listDrivers(User $actor, array $filters = []): Collection
    {
        $restaurantSlug = isset($filters['restaurant_slug']) ? (string) $filters['restaurant_slug'] : null;
        if ($restaurantSlug !== null && $restaurantSlug !== '') {
            $restaurant = $this->scope->resolveForActor($actor, $restaurantSlug);
            $this->permissions->authorize($actor, $restaurant, StaffPermission::DriversView, StaffPermission::DeliveryAssign);
            $restaurantIds = [$restaurant->id];
        } else {
            $this->permissions->authorizeAction($actor, StaffPermission::DriversView, StaffPermission::DeliveryAssign, StaffPermission::DeliveryView);
            $restaurantIds = $this->scope->accessibleRestaurantIds($actor);
        }

        $activeStatuses = array_map(static fn (DeliveryStatus $s): string => $s->value, DeliveryStatus::activeDriverStatuses());

        return DriverProfile::query()
            ->when($restaurantIds !== null, fn ($q) => $q->whereIn('restaurant_id', $restaurantIds))
            ->when(
                filled($filters['availability_status'] ?? null),
                fn ($q) => $q->where('availability_status', (string) $filters['availability_status'])
            )
            ->when(
                array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '',
                fn ($q) => $q->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN))
            )
            ->with(['user', 'restaurant'])
            ->withCount([
                'deliveries as active_deliveries_count' => fn ($q) => $q->whereIn('status', $activeStatuses),
                'deliveries as delivered_count' => fn ($q) => $q->where('status', DeliveryStatus::Delivered->value),
                'deliveries as failed_count' => fn ($q) => $q->whereIn('status', [
                    DeliveryStatus::DeliveryFailed->value,
                    DeliveryStatus::CustomerUnavailable->value,
                    DeliveryStatus::ReturnedToRestaurant->value,
                ]),
            ])
            ->orderByDesc('is_active')
            ->orderBy('availability_status')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function createDriver(User $actor, array $payload): DriverProfile
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::DriversManage);

        $email = strtolower(trim((string) $payload['email']));
        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => ['An account with this email already exists.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $restaurant, $payload, $email): DriverProfile {
            $user = User::query()->create([
                'name' => trim((string) $payload['name']),
                'email' => $email,
                'phone' => filled($payload['phone'] ?? null) ? trim((string) $payload['phone']) : null,
                'password' => Hash::make((string) $payload['password']),
                'role' => UserRole::Driver->value,
                'restaurant_id' => $restaurant->id,
            ]);

            $profile = DriverProfile::query()->create([
                'user_id' => $user->id,
                'restaurant_id' => $restaurant->id,
                'vehicle_type' => ($payload['vehicle_type'] ?? DriverVehicleType::Motorbike->value),
                'vehicle_plate' => filled($payload['vehicle_plate'] ?? null) ? strtoupper(trim((string) $payload['vehicle_plate'])) : null,
                'license_number' => filled($payload['license_number'] ?? null) ? trim((string) $payload['license_number']) : null,
                'availability_status' => ($payload['availability_status'] ?? DriverAvailabilityStatus::Available->value),
                'is_active' => (bool) ($payload['is_active'] ?? true),
                'max_concurrent_deliveries' => max((int) ($payload['max_concurrent_deliveries'] ?? 2), 1),
                'emergency_contact' => filled($payload['emergency_contact'] ?? null) ? trim((string) $payload['emergency_contact']) : null,
                'notes' => filled($payload['notes'] ?? null) ? trim((string) $payload['notes']) : null,
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'driver.created',
                entityType: 'driver_profile',
                entityId: $profile->id,
                previousState: null,
                newState: [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'vehicle_type' => $profile->vehicle_type?->value,
                    'availability_status' => $profile->availability_status?->value,
                ],
                requestReference: $user->email,
            );

            return $profile->load(['user', 'restaurant']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateDriver(User $actor, DriverProfile $profile, array $payload): DriverProfile
    {
        $profile->loadMissing(['user', 'restaurant']);
        if ($profile->restaurant !== null) {
            $this->permissions->authorize($actor, $profile->restaurant, StaffPermission::DriversManage);
        } else {
            $this->permissions->authorizeAction($actor, StaffPermission::DriversManage);
        }

        return DB::transaction(function () use ($actor, $profile, $payload): DriverProfile {
            $user = $profile->user;
            $previous = [
                'name' => $user->name,
                'phone' => $user->phone,
                'availability_status' => $profile->availability_status instanceof DriverAvailabilityStatus
                    ? $profile->availability_status->value
                    : (string) $profile->availability_status,
                'is_active' => $profile->is_active,
            ];

            $userUpdates = [];
            if (array_key_exists('name', $payload)) {
                $userUpdates['name'] = trim((string) $payload['name']);
            }
            if (array_key_exists('phone', $payload)) {
                $userUpdates['phone'] = filled($payload['phone']) ? trim((string) $payload['phone']) : null;
            }
            if (filled($payload['password'] ?? null)) {
                $userUpdates['password'] = Hash::make((string) $payload['password']);
            }
            if ($userUpdates !== []) {
                $user->update($userUpdates);
            }

            $profileUpdates = [];
            foreach (['vehicle_type', 'vehicle_plate', 'license_number', 'availability_status', 'is_active', 'max_concurrent_deliveries', 'emergency_contact', 'notes'] as $field) {
                if (array_key_exists($field, $payload)) {
                    $profileUpdates[$field] = $payload[$field] === '' ? null : $payload[$field];
                }
            }
            if ($profileUpdates !== []) {
                $profile->update($profileUpdates);
            }

            $profile->refresh()->load(['user', 'restaurant']);

            $this->audit->log(
                actor: $actor,
                restaurantId: $profile->restaurant_id,
                action: 'driver.updated',
                entityType: 'driver_profile',
                entityId: $profile->id,
                previousState: $previous,
                newState: [
                    'name' => $profile->user->name,
                    'availability_status' => $profile->availability_status instanceof DriverAvailabilityStatus
                        ? $profile->availability_status->value
                        : (string) $profile->availability_status,
                    'is_active' => $profile->is_active,
                ],
                requestReference: $profile->user->email,
            );

            return $profile;
        });
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function updateAvailability(User $actor, DriverProfile $profile, DriverAvailabilityStatus $status): DriverProfile
    {
        $profile->loadMissing(['user', 'restaurant']);

        $isSelf = (int) $profile->user_id === (int) $actor->id && $actor->role === UserRole::Driver;
        if (! $isSelf) {
            if ($profile->restaurant !== null) {
                $this->permissions->authorize($actor, $profile->restaurant, StaffPermission::DriversManage, StaffPermission::DeliveryAssign);
            } else {
                $this->permissions->authorizeAction($actor, StaffPermission::DriversManage);
            }
        } else {
            if (! $profile->is_active || $profile->availability_status === DriverAvailabilityStatus::Suspended) {
                throw new AuthorizationException('Suspended or inactive drivers cannot change availability.');
            }
            if ($status === DriverAvailabilityStatus::Suspended) {
                throw new AuthorizationException('Drivers cannot self-suspend.');
            }
        }

        $previous = $profile->availability_status instanceof DriverAvailabilityStatus
            ? $profile->availability_status->value
            : (string) $profile->availability_status;

        $profile->update(['availability_status' => $status->value]);

        $this->audit->log(
            actor: $actor,
            restaurantId: $profile->restaurant_id,
            action: 'driver.availability_updated',
            entityType: 'driver_profile',
            entityId: $profile->id,
            previousState: ['availability_status' => $previous],
            newState: ['availability_status' => $status->value],
            requestReference: $profile->user?->email,
        );

        return $profile->refresh()->load(['user', 'restaurant']);
    }

    /**
     * Authoritative performance metrics for one driver profile.
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function metricsForDriver(User $actor, DriverProfile $profile, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $profile->loadMissing(['user', 'restaurant']);
        $isSelf = (int) $profile->user_id === (int) $actor->id && $actor->role === UserRole::Driver;

        if (! $isSelf) {
            if ($profile->restaurant !== null) {
                $this->permissions->authorize($actor, $profile->restaurant, StaffPermission::DriversView, StaffPermission::AnalyticsView);
            } else {
                $this->permissions->authorizeAction($actor, StaffPermission::DriversView, StaffPermission::AnalyticsView);
            }
        }

        $tz = config('app.timezone', 'Asia/Phnom_Penh');
        $from = filled($dateFrom) ? Carbon::parse($dateFrom, $tz)->startOfDay() : now($tz)->subDays(29)->startOfDay();
        $to = filled($dateTo) ? Carbon::parse($dateTo, $tz)->endOfDay() : now($tz)->endOfDay();

        $deliveries = Delivery::query()
            ->where('driver_profile_id', $profile->id)
            ->whereBetween('created_at', [$from, $to])
            ->get();

        $totalAssigned = $profile->assignments()->whereBetween('assigned_at', [$from, $to])->count();
        $acceptedCount = $profile->assignments()->whereBetween('assigned_at', [$from, $to])->whereIn('status', ['ACCEPTED', 'COMPLETED'])->count();
        $rejectedCount = $profile->assignments()->whereBetween('assigned_at', [$from, $to])->where('status', 'REJECTED')->count();

        $delivered = $deliveries->where('status', DeliveryStatus::Delivered);
        $failed = $deliveries->filter(static fn (Delivery $d): bool => in_array($d->status, [
            DeliveryStatus::DeliveryFailed,
            DeliveryStatus::CustomerUnavailable,
            DeliveryStatus::ReturnedToRestaurant,
        ], true));
        $activeCount = $deliveries->filter(static fn (Delivery $d): bool => in_array($d->status, DeliveryStatus::activeDriverStatuses(), true))->count();

        $durationMinutes = $delivered
            ->filter(static fn (Delivery $d): bool => $d->assigned_at !== null && $d->delivered_at !== null)
            ->map(static fn (Delivery $d): float => max(0, $d->assigned_at->diffInSeconds($d->delivered_at) / 60.0));

        $transitMinutes = $delivered
            ->filter(static fn (Delivery $d): bool => $d->picked_up_at !== null && $d->delivered_at !== null)
            ->map(static fn (Delivery $d): float => max(0, $d->picked_up_at->diffInSeconds($d->delivered_at) / 60.0));

        $codRows = DeliveryCodCollection::query()
            ->where('driver_user_id', $profile->user_id)
            ->whereBetween('created_at', [$from, $to])
            ->where('status', '!=', 'NOT_APPLICABLE')
            ->get();

        $attempted = $delivered->count() + $failed->count();

        return [
            'driverProfileId' => $profile->id,
            'driverUserId' => $profile->user_id,
            'driverName' => $profile->user?->name,
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'totalAssignments' => $totalAssigned,
            'acceptedAssignments' => $acceptedCount,
            'rejectedAssignments' => $rejectedCount,
            'activeDeliveries' => $activeCount,
            'deliveredCount' => $delivered->count(),
            'failedCount' => $failed->count(),
            'completionRatePercent' => $attempted > 0 ? round(($delivered->count() / $attempted) * 100, 1) : 100.0,
            'rejectionRatePercent' => $totalAssigned > 0 ? round(($rejectedCount / $totalAssigned) * 100, 1) : 0.0,
            'averageAssignmentToDeliveryMinutes' => $durationMinutes->isNotEmpty() ? round((float) $durationMinutes->avg(), 1) : null,
            'averageTransitMinutes' => $transitMinutes->isNotEmpty() ? round((float) $transitMinutes->avg(), 1) : null,
            'codExpectedTotal' => round((float) $codRows->sum('expected_amount'), 2),
            'codCollectedTotal' => round((float) $codRows->sum('collected_amount'), 2),
            'codDiscrepancyTotal' => round((float) $codRows->sum('discrepancy_amount'), 2),
        ];
    }

    /**
     * Driver-only delivery queue: strictly scoped to the authenticated driver's own deliveries.
     *
     * @return Collection<int, Delivery>
     *
     * @throws AuthorizationException
     */
    public function driverDeliveries(User $driver, string $bucket = 'active'): Collection
    {
        if ($driver->role !== UserRole::Driver) {
            throw new AuthorizationException('Only driver accounts can access driver portal deliveries.');
        }

        $activeStatuses = array_map(static fn (DeliveryStatus $s): string => $s->value, DeliveryStatus::activeDriverStatuses());

        return Delivery::query()
            ->where('driver_user_id', $driver->id)
            ->when(
                $bucket === 'history',
                fn ($q) => $q->whereNotIn('status', $activeStatuses),
                fn ($q) => $q->whereIn('status', $activeStatuses)
            )
            ->with([
                'restaurant:id,slug,name,phone,address',
                'zone:id,name,name_km,estimated_minutes',
                'order:id,order_number,total,subtotal,discount,delivery_fee,service_fee,payment_method,payment_status,paid_amount,status,special_instructions,placed_at',
                'order.items:id,order_id,food_name,quantity,unit_price,line_total,note',
                'codCollection',
                'proofs',
                'statusHistories',
            ])
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Driver-only location ping while actively handling a delivery.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function recordLocation(User $driver, Delivery $delivery, array $payload): DeliveryDriverLocation
    {
        if ($driver->role !== UserRole::Driver || (int) $delivery->driver_user_id !== (int) $driver->id) {
            throw new AuthorizationException('You can only update location for your own assigned deliveries.');
        }

        $status = $delivery->status instanceof DeliveryStatus
            ? $delivery->status
            : DeliveryStatus::from((string) $delivery->status);

        if (! $status->allowsLocationTracking()) {
            throw ValidationException::withMessages([
                'delivery' => ["Location tracking is stopped when delivery status is {$status->value}."],
            ]);
        }

        /** @var DriverProfile $profile */
        $profile = DriverProfile::query()->where('user_id', $driver->id)->firstOrFail();

        $lat = round((float) $payload['latitude'], 7);
        $lng = round((float) $payload['longitude'], 7);

        return DB::transaction(function () use ($delivery, $profile, $payload, $lat, $lng): DeliveryDriverLocation {
            $loc = DeliveryDriverLocation::query()->create([
                'delivery_id' => $delivery->id,
                'driver_profile_id' => $profile->id,
                'latitude' => $lat,
                'longitude' => $lng,
                'accuracy_meters' => isset($payload['accuracy_meters']) ? (float) $payload['accuracy_meters'] : null,
                'heading' => isset($payload['heading']) ? (float) $payload['heading'] : null,
                'speed_kmh' => isset($payload['speed_kmh']) ? (float) $payload['speed_kmh'] : null,
                'recorded_at' => now(),
            ]);

            $profile->update([
                'current_latitude' => $lat,
                'current_longitude' => $lng,
                'last_location_at' => now(),
            ]);

            return $loc;
        });
    }

    /**
     * Record proof of delivery for an assigned delivery.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function submitProof(User $actor, Delivery $delivery, array $payload): DeliveryProof
    {
        $delivery->loadMissing('restaurant');
        if ($actor->role === UserRole::Driver) {
            if ((int) $delivery->driver_user_id !== (int) $actor->id) {
                throw new AuthorizationException('You can only upload proof for your own assigned delivery.');
            }
        } else {
            $this->permissions->authorize($actor, $delivery->restaurant, StaffPermission::DeliveryManage);
        }

        $status = $delivery->status instanceof DeliveryStatus
            ? $delivery->status
            : DeliveryStatus::from((string) $delivery->status);

        if (in_array($status, [DeliveryStatus::DeliveryCancelled, DeliveryStatus::ReturnedToRestaurant], true)) {
            throw ValidationException::withMessages([
                'delivery' => ['Cannot attach proof to a cancelled or returned delivery.'],
            ]);
        }

        return DeliveryProof::query()->create([
            'delivery_id' => $delivery->id,
            'driver_user_id' => $actor->id,
            'proof_type' => (string) ($payload['proof_type'] ?? 'SIGNATURE_NOTE'),
            'photo_path' => filled($payload['photo_path'] ?? null) ? trim((string) $payload['photo_path']) : null,
            'recipient_name' => filled($payload['recipient_name'] ?? null) ? trim((string) $payload['recipient_name']) : null,
            'signature_note' => filled($payload['signature_note'] ?? null) ? trim((string) $payload['signature_note']) : null,
            'pin_verified' => (bool) ($payload['pin_verified'] ?? false),
            'latitude' => isset($payload['latitude']) ? (float) $payload['latitude'] : null,
            'longitude' => isset($payload['longitude']) ? (float) $payload['longitude'] : null,
            'captured_at' => now(),
        ]);
    }
}
