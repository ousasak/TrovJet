<?php

namespace App\Http\Resources\Delivery;

use App\Enums\Delivery\DriverAvailabilityStatus;
use App\Enums\Delivery\DriverVehicleType;
use App\Models\Delivery\DriverProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DriverProfile
 */
class DriverProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'userId' => $this->user_id,
            'restaurantId' => $this->restaurant_id,
            'restaurantSlug' => $this->whenLoaded('restaurant', fn () => $this->restaurant?->slug),
            'restaurantName' => $this->whenLoaded('restaurant', fn () => $this->restaurant?->name),
            'name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'email' => $this->whenLoaded('user', fn () => $this->user?->email),
            'phone' => $this->whenLoaded('user', fn () => $this->user?->phone),
            'vehicleType' => $this->vehicle_type instanceof DriverVehicleType ? $this->vehicle_type->value : (string) $this->vehicle_type,
            'vehiclePlate' => $this->vehicle_plate,
            'licenseNumber' => $this->license_number,
            'availabilityStatus' => $this->availability_status instanceof DriverAvailabilityStatus
                ? $this->availability_status->value
                : (string) $this->availability_status,
            'isActive' => (bool) $this->is_active,
            'maxConcurrentDeliveries' => (int) $this->max_concurrent_deliveries,
            'currentLatitude' => $this->current_latitude,
            'currentLongitude' => $this->current_longitude,
            'lastLocationAt' => $this->last_location_at?->toIso8601String(),
            'emergencyContact' => $this->emergency_contact,
            'notes' => $this->notes,
            'activeDeliveriesCount' => isset($this->active_deliveries_count) ? (int) $this->active_deliveries_count : null,
            'deliveredCount' => isset($this->delivered_count) ? (int) $this->delivered_count : null,
            'failedCount' => isset($this->failed_count) ? (int) $this->failed_count : null,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
