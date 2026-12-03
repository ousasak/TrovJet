<?php

namespace App\Http\Resources\Inventory;

use App\Models\Inventory\ExpenseCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExpenseCategory
 */
class ExpenseCategoryResource extends JsonResource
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
            'isActive' => (bool) $this->is_active,
            'sortOrder' => (int) $this->sort_order,
            'expensesCount' => $this->whenCounted('expenses', (int) ($this->expenses_count ?? 0)),
        ];
    }
}
