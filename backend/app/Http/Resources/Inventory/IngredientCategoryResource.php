<?php

namespace App\Http\Resources\Inventory;

use App\Models\Inventory\IngredientCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IngredientCategory
 */
class IngredientCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'restaurantId' => (int) $this->restaurant_id,
            'code' => $this->code,
            'name' => $this->name,
            'nameKm' => $this->name_km,
            'description' => $this->description,
            'sortOrder' => (int) $this->sort_order,
            'isActive' => (bool) $this->is_active,
            'ingredientsCount' => $this->whenCounted('ingredients', (int) ($this->ingredients_count ?? 0)),
        ];
    }
}
