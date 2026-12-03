<?php

namespace App\Http\Resources\Catalog;

use App\Models\Catalog\FoodAddon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FoodAddon
 */
class FoodAddonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->key,
            'dbId' => $this->id,
            'name' => $this->name,
            'price' => (float) $this->price,
        ];
    }
}
