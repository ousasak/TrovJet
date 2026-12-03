<?php

namespace App\Http\Resources\Catalog;

use App\Models\Catalog\Food;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Food
 */
class FoodResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->slug,
            'dbId' => $this->id,
            'sku' => $this->sku,
            'menuCategoryId' => $this->menu_category_id,
            'kitchenStationId' => $this->kitchen_station_id !== null ? (int) $this->kitchen_station_id : null,
            'kitchenStationName' => $this->relationLoaded('kitchenStation') ? $this->kitchenStation?->name : null,
            'restaurantSlug' => $this->restaurant->slug,
            'restaurantName' => $this->restaurant->name,
            'category' => $this->menuCategory->name,
            'name' => $this->name,
            'description' => $this->description,
            'price' => (float) $this->price,
            'discountPrice' => $this->discount_price !== null ? (float) $this->discount_price : null,
            'emoji' => $this->emoji,
            'imageUrl' => $this->image_url,
            'popular' => (bool) $this->popular,
            'available' => (bool) $this->available,
            'isCombo' => (bool) ($this->is_combo ?? false),
            'prepMinutes' => (int) $this->prep_minutes,
            'position' => (int) $this->position,
            'optionGroups' => FoodOptionGroupResource::collection($this->optionGroups)->resolve($request),
            'addons' => FoodAddonResource::collection($this->addons)->resolve($request),
        ];
    }
}
