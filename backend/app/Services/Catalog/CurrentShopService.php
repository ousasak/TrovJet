<?php

namespace App\Services\Catalog;

use App\Enums\Catalog\RestaurantStatus;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class CurrentShopService
{
    public const DEFAULT_SLUG = 'sovann-khmer-kitchen';

    public function resolve(?string $slug = null, bool $requireApproved = true): ?Restaurant
    {
        if (filled($slug)) {
            $query = Restaurant::query()->with(['city', 'categories'])->where('slug', trim((string) $slug));
            if ($requireApproved) {
                $query->where('status', RestaurantStatus::Approved->value);
            }

            return $query->first();
        }

        $primaryQuery = Restaurant::query()
            ->with(['city', 'categories'])
            ->where('is_primary', true);

        if ($requireApproved) {
            $primaryQuery->where('status', RestaurantStatus::Approved->value);
        }

        $primary = $primaryQuery->orderBy('id')->first();
        if ($primary !== null) {
            return $primary;
        }

        $defaultQuery = Restaurant::query()
            ->with(['city', 'categories'])
            ->where('slug', self::DEFAULT_SLUG);

        if ($requireApproved) {
            $defaultQuery->where('status', RestaurantStatus::Approved->value);
        }

        $fallback = $defaultQuery->first();
        if ($fallback !== null) {
            return $fallback;
        }

        $anyQuery = Restaurant::query()->with(['city', 'categories']);
        if ($requireApproved) {
            $anyQuery->where('status', RestaurantStatus::Approved->value);
        }

        return $anyQuery->orderBy('id')->first();
    }

    public function resolveOrFail(?string $slug = null, bool $requireApproved = true): Restaurant
    {
        $shop = $this->resolve($slug, $requireApproved);

        if ($shop === null) {
            throw (new ModelNotFoundException)->setModel(Restaurant::class);
        }

        return $shop;
    }

    public function resolveForAdmin(): Restaurant
    {
        return $this->resolveOrFail(requireApproved: false);
    }
}
