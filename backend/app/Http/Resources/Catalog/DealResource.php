<?php

namespace App\Http\Resources\Catalog;

use App\Enums\Catalog\DealSection;
use App\Models\Catalog\Deal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Deal
 */
class DealResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->key,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'restaurantSlug' => $this->restaurant->slug,
            'section' => $this->section instanceof DealSection ? $this->section->value : (string) $this->section,
            'tint' => [$this->tint_from ?: '#00008B', $this->tint_to ?: '#3B5BDB'],
            'emoji' => $this->emoji,
        ];
    }
}
