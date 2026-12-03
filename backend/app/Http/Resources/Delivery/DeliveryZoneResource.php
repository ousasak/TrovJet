<?php

namespace App\Http\Resources\Delivery;

use App\Enums\Delivery\DeliveryFeeType;
use App\Models\Delivery\DeliveryZone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DeliveryZone
 */
class DeliveryZoneResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'restaurantId' => $this->restaurant_id,
            'restaurantSlug' => $this->whenLoaded('restaurant', fn () => $this->restaurant?->slug),
            'restaurantName' => $this->whenLoaded('restaurant', fn () => $this->restaurant?->name),
            'code' => $this->code,
            'name' => $this->name,
            'nameKm' => $this->name_km,
            'description' => $this->description,
            'provinces' => $this->provinces ?? [],
            'cities' => $this->cities ?? [],
            'districts' => $this->districts ?? [],
            'communes' => $this->communes ?? [],
            'centerLatitude' => $this->center_latitude,
            'centerLongitude' => $this->center_longitude,
            'maxRadiusKm' => $this->max_radius_km,
            'feeType' => $this->fee_type instanceof DeliveryFeeType ? $this->fee_type->value : (string) $this->fee_type,
            'deliveryFee' => (float) $this->delivery_fee,
            'freeDeliveryThreshold' => $this->free_delivery_threshold,
            'minimumOrderAmount' => (float) $this->minimum_order_amount,
            'distanceFeePerKm' => (float) $this->distance_fee_per_km,
            'baseDistanceKm' => (float) $this->base_distance_km,
            'estimatedMinutes' => (int) $this->estimated_minutes,
            'priority' => (int) $this->priority,
            'isActive' => (bool) $this->is_active,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
