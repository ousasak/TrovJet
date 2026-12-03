<?php

namespace App\Http\Resources\Inventory;

use App\Enums\Inventory\UnitDimension;
use App\Models\Inventory\MeasurementUnit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MeasurementUnit
 */
class MeasurementUnitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'restaurantId' => $this->restaurant_id !== null ? (int) $this->restaurant_id : null,
            'code' => $this->code,
            'name' => $this->name,
            'nameKm' => $this->name_km,
            'dimension' => $this->dimension instanceof UnitDimension ? $this->dimension->value : (string) $this->dimension,
            'symbol' => $this->symbol,
            'isBase' => (bool) $this->is_base,
            'decimalPlaces' => (int) $this->decimal_places,
            'isSystem' => (bool) $this->is_system,
            'isActive' => (bool) $this->is_active,
        ];
    }
}
