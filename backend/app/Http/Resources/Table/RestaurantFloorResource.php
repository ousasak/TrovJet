<?php

namespace App\Http\Resources\Table;

use App\Enums\Table\TableStatus;
use App\Models\Table\RestaurantFloor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RestaurantFloor
 */
class RestaurantFloorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tables = $this->relationLoaded('tables') ? $this->tables : collect();

        return [
            'id' => $this->id,
            'restaurantId' => $this->restaurant_id,
            'name' => $this->name,
            'nameKm' => $this->name_km,
            'description' => $this->description,
            'sortOrder' => (int) $this->sort_order,
            'isActive' => (bool) $this->is_active,
            'tablesCount' => $tables->count(),
            'availableCount' => $tables->filter(static fn ($t): bool => ($t->status instanceof TableStatus ? $t->status : TableStatus::from((string) $t->status)) === TableStatus::Available)->count(),
            'occupiedCount' => $tables->filter(static fn ($t): bool => in_array($t->status instanceof TableStatus ? $t->status : TableStatus::from((string) $t->status), [TableStatus::Occupied, TableStatus::BillRequested], true))->count(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
