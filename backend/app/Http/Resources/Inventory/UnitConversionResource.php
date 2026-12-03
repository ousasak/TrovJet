<?php

namespace App\Http\Resources\Inventory;

use App\Models\Inventory\UnitConversion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UnitConversion
 */
class UnitConversionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'restaurantId' => $this->restaurant_id !== null ? (int) $this->restaurant_id : null,
            'fromUnitId' => (int) $this->from_unit_id,
            'fromUnit' => $this->whenLoaded('fromUnit', fn (): ?array => $this->fromUnit ? (new MeasurementUnitResource($this->fromUnit))->resolve($request) : null),
            'toUnitId' => (int) $this->to_unit_id,
            'toUnit' => $this->whenLoaded('toUnit', fn (): ?array => $this->toUnit ? (new MeasurementUnitResource($this->toUnit))->resolve($request) : null),
            'factor' => (float) $this->factor,
            'isActive' => (bool) $this->is_active,
            'notes' => $this->notes,
        ];
    }
}
