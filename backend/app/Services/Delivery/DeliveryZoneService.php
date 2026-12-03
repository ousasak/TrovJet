<?php

namespace App\Services\Delivery;

use App\Enums\Auth\StaffPermission;
use App\Enums\Delivery\DeliveryFeeType;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Delivery\DeliveryZone;
use App\Services\Audit\FinancialAuditService;
use App\Services\Auth\StaffPermissionService;
use App\Services\Catalog\RestaurantScopeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryZoneService
{
    public function __construct(
        private readonly RestaurantScopeService $scope,
        private readonly StaffPermissionService $permissions,
        private readonly FinancialAuditService $audit,
    ) {}

    /**
     * @return Collection<int, DeliveryZone>
     *
     * @throws AuthorizationException
     */
    public function listForActor(User $actor, ?string $restaurantSlug = null, bool $activeOnly = false): Collection
    {
        if ($restaurantSlug !== null && $restaurantSlug !== '') {
            $restaurant = $this->scope->resolveForActor($actor, $restaurantSlug);
            $this->permissions->authorize($actor, $restaurant, StaffPermission::DeliveryView, StaffPermission::DeliveryZoneManage);
            $restaurantIds = [$restaurant->id];
        } else {
            $this->permissions->authorizeAction($actor, StaffPermission::DeliveryView, StaffPermission::DeliveryZoneManage);
            $restaurantIds = $this->scope->accessibleRestaurantIds($actor);
        }

        return DeliveryZone::query()
            ->when($restaurantIds !== null, fn ($q) => $q->whereIn('restaurant_id', $restaurantIds))
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->with('restaurant')
            ->orderBy('restaurant_id')
            ->orderBy('priority')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function create(User $actor, array $payload): DeliveryZone
    {
        $restaurant = $this->scope->resolveForActor($actor, $payload['restaurant_slug'] ?? null);
        $this->permissions->authorize($actor, $restaurant, StaffPermission::DeliveryZoneManage);

        $code = filled($payload['code'] ?? null) ? strtoupper(trim((string) $payload['code'])) : null;
        if ($code !== null && DeliveryZone::query()->where('restaurant_id', $restaurant->id)->where('code', $code)->exists()) {
            throw ValidationException::withMessages([
                'code' => ['Delivery zone code already exists for this branch.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $restaurant, $payload, $code): DeliveryZone {
            $zone = DeliveryZone::query()->create([
                'restaurant_id' => $restaurant->id,
                'code' => $code,
                'name' => trim((string) $payload['name']),
                'name_km' => filled($payload['name_km'] ?? null) ? trim((string) $payload['name_km']) : null,
                'description' => filled($payload['description'] ?? null) ? trim((string) $payload['description']) : null,
                'provinces' => $this->normalizeAreaList($payload['provinces'] ?? []),
                'cities' => $this->normalizeAreaList($payload['cities'] ?? []),
                'districts' => $this->normalizeAreaList($payload['districts'] ?? []),
                'communes' => $this->normalizeAreaList($payload['communes'] ?? []),
                'center_latitude' => isset($payload['center_latitude']) && $payload['center_latitude'] !== '' ? (float) $payload['center_latitude'] : null,
                'center_longitude' => isset($payload['center_longitude']) && $payload['center_longitude'] !== '' ? (float) $payload['center_longitude'] : null,
                'max_radius_km' => isset($payload['max_radius_km']) && $payload['max_radius_km'] !== '' ? (float) $payload['max_radius_km'] : null,
                'fee_type' => ($payload['fee_type'] ?? DeliveryFeeType::Fixed->value),
                'delivery_fee' => round((float) ($payload['delivery_fee'] ?? 0), 2),
                'free_delivery_threshold' => isset($payload['free_delivery_threshold']) && $payload['free_delivery_threshold'] !== '' ? round((float) $payload['free_delivery_threshold'], 2) : null,
                'minimum_order_amount' => round((float) ($payload['minimum_order_amount'] ?? 0), 2),
                'distance_fee_per_km' => round((float) ($payload['distance_fee_per_km'] ?? 0), 2),
                'base_distance_km' => round((float) ($payload['base_distance_km'] ?? 0), 2),
                'estimated_minutes' => max((int) ($payload['estimated_minutes'] ?? 30), 5),
                'priority' => (int) ($payload['priority'] ?? 10),
                'is_active' => (bool) ($payload['is_active'] ?? true),
            ]);

            $this->audit->log(
                actor: $actor,
                restaurantId: $restaurant->id,
                action: 'delivery_zone.created',
                entityType: 'delivery_zone',
                entityId: $zone->id,
                previousState: null,
                newState: [
                    'name' => $zone->name,
                    'fee_type' => $zone->fee_type instanceof DeliveryFeeType ? $zone->fee_type->value : (string) $zone->fee_type,
                    'delivery_fee' => $zone->delivery_fee,
                ],
                requestReference: $zone->code ?? $zone->name,
            );

            return $zone->load('restaurant');
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException|ValidationException
     */
    public function update(User $actor, DeliveryZone $zone, array $payload): DeliveryZone
    {
        $zone->loadMissing('restaurant');
        $this->permissions->authorize($actor, $zone->restaurant, StaffPermission::DeliveryZoneManage);

        $code = array_key_exists('code', $payload)
            ? (filled($payload['code']) ? strtoupper(trim((string) $payload['code'])) : null)
            : $zone->code;

        if ($code !== null && DeliveryZone::query()
            ->where('restaurant_id', $zone->restaurant_id)
            ->where('code', $code)
            ->where('id', '!=', $zone->id)
            ->exists()) {
            throw ValidationException::withMessages([
                'code' => ['Delivery zone code already exists for this branch.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $zone, $payload, $code): DeliveryZone {
            $previous = [
                'name' => $zone->name,
                'delivery_fee' => $zone->delivery_fee,
                'minimum_order_amount' => $zone->minimum_order_amount,
                'is_active' => $zone->is_active,
            ];

            $updates = ['code' => $code];
            foreach (['name', 'name_km', 'description', 'fee_type', 'delivery_fee', 'free_delivery_threshold', 'minimum_order_amount', 'distance_fee_per_km', 'base_distance_km', 'estimated_minutes', 'priority', 'is_active', 'center_latitude', 'center_longitude', 'max_radius_km'] as $field) {
                if (array_key_exists($field, $payload)) {
                    $updates[$field] = $payload[$field] === '' ? null : $payload[$field];
                }
            }
            foreach (['provinces', 'cities', 'districts', 'communes'] as $areaField) {
                if (array_key_exists($areaField, $payload)) {
                    $updates[$areaField] = $this->normalizeAreaList($payload[$areaField] ?? []);
                }
            }

            $zone->update($updates);
            $zone->refresh();

            $this->audit->log(
                actor: $actor,
                restaurantId: $zone->restaurant_id,
                action: 'delivery_zone.updated',
                entityType: 'delivery_zone',
                entityId: $zone->id,
                previousState: $previous,
                newState: [
                    'name' => $zone->name,
                    'delivery_fee' => $zone->delivery_fee,
                    'minimum_order_amount' => $zone->minimum_order_amount,
                    'is_active' => $zone->is_active,
                ],
                requestReference: $zone->code ?? $zone->name,
            );

            return $zone->load('restaurant');
        });
    }

    /**
     * Deactivate safely when historical deliveries or orders reference this zone; otherwise delete.
     *
     * @return array{deleted: bool, deactivated: bool, zone: DeliveryZone}
     *
     * @throws AuthorizationException
     */
    public function remove(User $actor, DeliveryZone $zone): array
    {
        $zone->loadMissing('restaurant');
        $this->permissions->authorize($actor, $zone->restaurant, StaffPermission::DeliveryZoneManage);

        $inUse = $zone->deliveries()->exists()
            || DB::table('orders')->where('delivery_zone_id', $zone->id)->exists();

        if ($inUse) {
            $zone->update(['is_active' => false]);
            $this->audit->log(
                actor: $actor,
                restaurantId: $zone->restaurant_id,
                action: 'delivery_zone.deactivated',
                entityType: 'delivery_zone',
                entityId: $zone->id,
                previousState: ['is_active' => true],
                newState: ['is_active' => false],
                requestReference: $zone->code ?? $zone->name,
            );

            return [
                'deleted' => false,
                'deactivated' => true,
                'zone' => $zone->refresh(),
            ];
        }

        $copy = clone $zone;
        $zone->delete();

        $this->audit->log(
            actor: $actor,
            restaurantId: $copy->restaurant_id,
            action: 'delivery_zone.deleted',
            entityType: 'delivery_zone',
            entityId: $copy->id,
            previousState: ['name' => $copy->name],
            newState: null,
            requestReference: $copy->code ?? $copy->name,
        );

        return [
            'deleted' => true,
            'deactivated' => false,
            'zone' => $copy,
        ];
    }

    /**
     * Authoritative delivery eligibility & fee calculation for a branch + address + subtotal.
     *
     * @param  array<string, mixed>  $address
     * @return array{
     *   eligible: bool,
     *   reason: ?string,
     *   message: ?string,
     *   zone: ?DeliveryZone,
     *   deliveryFee: float,
     *   minimumOrder: float,
     *   belowMinimumOrder: bool,
     *   estimatedMinutes: int,
     *   distanceKm: ?float
     * }
     */
    public function evaluateAddressForRestaurant(Restaurant $restaurant, array $address, float $subtotal): array
    {
        $zones = DeliveryZone::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        // When no active zones are defined, fall back cleanly to restaurant-level delivery settings
        if ($zones->isEmpty()) {
            $baseFee = (float) ($restaurant->delivery_fee ?? 0);
            $threshold = $restaurant->free_delivery_threshold;
            $fee = ($threshold !== null && $subtotal >= (float) $threshold) ? 0.0 : $baseFee;
            $minimumOrder = (float) ($restaurant->minimum_order ?? 0);

            return [
                'eligible' => true,
                'reason' => null,
                'message' => null,
                'zone' => null,
                'deliveryFee' => round($fee, 2),
                'minimumOrder' => round($minimumOrder, 2),
                'belowMinimumOrder' => $minimumOrder > 0 && $subtotal < $minimumOrder,
                'estimatedMinutes' => (int) ($restaurant->default_delivery_eta_minutes ?? $restaurant->delivery_minutes ?? 35),
                'distanceKm' => null,
            ];
        }

        $matchedZone = null;
        $matchedDistanceKm = null;

        foreach ($zones as $zone) {
            [$matches, $distanceKm] = $this->zoneMatchesAddress($zone, $address);
            if ($matches) {
                $matchedZone = $zone;
                $matchedDistanceKm = $distanceKm;
                break;
            }
        }

        if ($matchedZone === null) {
            return [
                'eligible' => false,
                'reason' => 'OUT_OF_DELIVERY_ZONE',
                'message' => 'Your delivery address is outside this branch\'s configured delivery zones.',
                'zone' => null,
                'deliveryFee' => 0.0,
                'minimumOrder' => round((float) ($restaurant->minimum_order ?? 0), 2),
                'belowMinimumOrder' => false,
                'estimatedMinutes' => (int) ($restaurant->default_delivery_eta_minutes ?? $restaurant->delivery_minutes ?? 35),
                'distanceKm' => null,
            ];
        }

        $fee = $this->calculateZoneFee($matchedZone, $subtotal, $matchedDistanceKm);
        $minimumOrder = max((float) $matchedZone->minimum_order_amount, (float) ($restaurant->minimum_order ?? 0));

        return [
            'eligible' => true,
            'reason' => null,
            'message' => null,
            'zone' => $matchedZone,
            'deliveryFee' => round($fee, 2),
            'minimumOrder' => round($minimumOrder, 2),
            'belowMinimumOrder' => $minimumOrder > 0 && $subtotal < $minimumOrder,
            'estimatedMinutes' => max((int) $matchedZone->estimated_minutes, 5),
            'distanceKm' => $matchedDistanceKm !== null ? round($matchedDistanceKm, 2) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array{0: bool, 1: ?float}
     */
    private function zoneMatchesAddress(DeliveryZone $zone, array $address): array
    {
        $addrLat = isset($address['latitude']) && is_numeric($address['latitude']) ? (float) $address['latitude'] : null;
        $addrLng = isset($address['longitude']) && is_numeric($address['longitude']) ? (float) $address['longitude'] : null;

        $distanceKm = null;
        if (
            $zone->center_latitude !== null
            && $zone->center_longitude !== null
            && $addrLat !== null
            && $addrLng !== null
        ) {
            $distanceKm = $this->haversineKm(
                (float) $zone->center_latitude,
                (float) $zone->center_longitude,
                $addrLat,
                $addrLng
            );
        }

        // If zone specifies radius and address has coords, enforce radius boundary
        if ($zone->max_radius_km !== null && $distanceKm !== null) {
            if ($distanceKm <= (float) $zone->max_radius_km) {
                return [true, $distanceKm];
            }
        }

        $addrProvince = $this->norm((string) ($address['province'] ?? ''));
        $addrCity = $this->norm((string) ($address['city'] ?? ''));
        $addrDistrict = $this->norm((string) ($address['district'] ?? ''));
        $addrCommune = $this->norm((string) ($address['commune'] ?? ''));

        $provinces = array_map([$this, 'norm'], (array) ($zone->provinces ?? []));
        $cities = array_map([$this, 'norm'], (array) ($zone->cities ?? []));
        $districts = array_map([$this, 'norm'], (array) ($zone->districts ?? []));
        $communes = array_map([$this, 'norm'], (array) ($zone->communes ?? []));

        $hasAreaRule = $provinces !== [] || $cities !== [] || $districts !== [] || $communes !== [];
        if (! $hasAreaRule) {
            // Radius-only zone without address coords cannot verify distance coverage
            return [$zone->max_radius_km !== null && $distanceKm !== null && $distanceKm <= (float) $zone->max_radius_km, $distanceKm];
        }

        if ($communes !== [] && ($addrCommune === '' || ! $this->matchesAnyArea($addrCommune, $communes))) {
            return [false, $distanceKm];
        }
        if ($districts !== [] && ($addrDistrict === '' || ! $this->matchesAnyArea($addrDistrict, $districts))) {
            return [false, $distanceKm];
        }
        if ($cities !== [] && ($addrCity === '' || ! $this->matchesAnyArea($addrCity, $cities))) {
            return [false, $distanceKm];
        }
        if ($provinces !== [] && ($addrProvince === '' || ! $this->matchesAnyArea($addrProvince, $provinces))) {
            return [false, $distanceKm];
        }

        if ($zone->max_radius_km !== null && $distanceKm !== null && $distanceKm > (float) $zone->max_radius_km) {
            return [false, $distanceKm];
        }

        return [true, $distanceKm];
    }

    private function calculateZoneFee(DeliveryZone $zone, float $subtotal, ?float $distanceKm): float
    {
        if ($zone->free_delivery_threshold !== null && $subtotal >= (float) $zone->free_delivery_threshold) {
            return 0.0;
        }

        $feeType = $zone->fee_type instanceof DeliveryFeeType
            ? $zone->fee_type
            : DeliveryFeeType::from((string) $zone->fee_type);

        $baseFee = (float) $zone->delivery_fee;

        if ($feeType === DeliveryFeeType::DistanceTiered && $distanceKm !== null) {
            $extraKm = max(0.0, $distanceKm - (float) $zone->base_distance_km);

            return round($baseFee + ($extraKm * (float) $zone->distance_fee_per_km), 2);
        }

        return round($baseFee, 2);
    }

    /**
     * @param  list<string>  $candidates
     */
    private function matchesAnyArea(string $needle, array $candidates): bool
    {
        foreach ($candidates as $item) {
            if ($item === '') {
                continue;
            }
            if ($needle === $item || str_contains($needle, $item) || str_contains($item, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function normalizeAreaList(mixed $items): array
    {
        if (is_string($items)) {
            $items = explode(',', $items);
        }

        if (! is_array($items)) {
            return [];
        }

        $clean = [];
        foreach ($items as $item) {
            $v = trim((string) $item);
            if ($v !== '') {
                $clean[] = $v;
            }
        }

        return array_values(array_unique($clean));
    }

    private function norm(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    private function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(max(1 - $a, 0)));

        return $earthRadiusKm * $c;
    }
}
