<?php

namespace App\Http\Resources\Catalog;

use App\Models\Catalog\FoodOptionChoice;
use App\Models\Catalog\FoodOptionGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FoodOptionGroup
 */
class FoodOptionGroupResource extends JsonResource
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
            'required' => (bool) $this->required,
            'choices' => $this->choices->map(
                static fn (FoodOptionChoice $choice): array => [
                    'id' => $choice->key,
                    'dbId' => $choice->id,
                    'name' => $choice->name,
                    'priceDelta' => (float) $choice->price_delta,
                ]
            )->values()->all(),
        ];
    }
}
