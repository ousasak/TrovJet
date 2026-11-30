<?php

namespace App\Services\Catalog;

use App\Enums\Catalog\RestaurantKind;
use App\Models\Catalog\Restaurant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class RestaurantQueryService
{
    public function paginateApprovedRestaurants(
        int $page = 1,
        int $perPage = 24,
        ?RestaurantKind $kind = null,
    ): LengthAwarePaginator {
        $query = Restaurant::query()
            ->approved()
            ->with([
                'city',
                'categories',
                'foods' => fn ($relation) => $relation
                    ->select(['id', 'restaurant_id', 'image_url', 'position'])
                    ->whereNotNull('image_url')
                    ->where('image_url', '!=', '')
                    ->orderBy('position'),
            ])
            ->withCount('foods')
            ->orderByDesc('is_primary')
            ->orderBy('name');

        if ($kind !== null) {
            $query->where('kind', $kind->value);
        }

        return $query->paginate(perPage: $perPage, page: $page);
    }

    public function findApprovedBySlug(string $slug): ?Restaurant
    {
        return Restaurant::query()
            ->approved()
            ->with([
                'city',
                'categories',
                'menuCategories' => fn ($q) => $q->withCount('foods'),
                'foods.menuCategory',
                'foods.addons',
                'foods.optionGroups.choices',
                'foods.restaurant',
            ])
            ->withCount('foods')
            ->where('slug', $slug)
            ->first();
    }
}
