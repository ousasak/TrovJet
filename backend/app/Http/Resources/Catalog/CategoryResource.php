<?php

namespace App\Http\Resources\Catalog;

use App\Enums\Catalog\CategoryKind;
use App\Models\Catalog\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'nameKm' => $this->name_km,
            'emoji' => $this->emoji,
            'kind' => $this->kind instanceof CategoryKind ? $this->kind->value : (string) $this->kind,
        ];
    }
}
