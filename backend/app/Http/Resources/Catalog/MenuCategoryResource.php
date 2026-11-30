<?php

namespace App\Http\Resources\Catalog;

use App\Models\Catalog\MenuCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MenuCategory
 */
class MenuCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'imageUrl' => $this->image_url,
            'active' => (bool) $this->active,
            'position' => (int) $this->position,
            'foodsCount' => $this->foods_count ?? ($this->relationLoaded('foods') ? $this->foods->count() : 0),
        ];
    }
}
