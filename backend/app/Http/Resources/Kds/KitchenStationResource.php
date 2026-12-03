<?php

namespace App\Http\Resources\Kds;

use App\Models\Kds\KitchenStation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin KitchenStation
 */
class KitchenStationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'restaurantId' => $this->restaurant_id,
            'code' => $this->code,
            'name' => $this->name,
            'nameKm' => $this->name_km,
            'color' => $this->color,
            'sortOrder' => (int) $this->sort_order,
            'isDefault' => (bool) $this->is_default,
            'isActive' => (bool) $this->is_active,
        ];
    }
}
