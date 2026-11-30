<?php

namespace App\Services\Catalog;

use App\Enums\Catalog\RestaurantStatus;
use App\Models\Catalog\Food;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class FoodQueryService
{
    public function paginateApprovedFoods(
        int $page = 1,
        int $perPage = 24,
        bool $popularOnly = false,
        ?string $restaurantSlug = null,
        ?string $search = null,
        ?int $menuCategoryId = null,
        ?bool $available = null,
        ?string $categoryName = null,
    ): LengthAwarePaginator {
        $query = Food::query()
            ->select('foods.*')
            ->join('restaurants', 'restaurants.id', '=', 'foods.restaurant_id')
            ->join('menu_categories', 'menu_categories.id', '=', 'foods.menu_category_id')
            ->where('restaurants.status', RestaurantStatus::Approved->value)
            ->with(['restaurant', 'menuCategory'])
            ->orderByDesc('foods.popular')
            ->orderBy('foods.position')
            ->orderBy('foods.id');

        if ($popularOnly) {
            $query->where('foods.popular', true);
        }

        if ($available !== null) {
            $query->where('foods.available', $available);
        }

        if ($menuCategoryId !== null) {
            $query->where('foods.menu_category_id', $menuCategoryId);
        }

        if (filled($categoryName)) {
            $query->where('menu_categories.name', trim((string) $categoryName));
        }

        if (filled($restaurantSlug)) {
            $query->where('restaurants.slug', trim((string) $restaurantSlug));
        }

        if (filled($search)) {
            $escaped = addcslashes(trim((string) $search), '%_\\');
            $pattern = '%'.$escaped.'%';
            $operator = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query->where(function (Builder $builder) use ($operator, $pattern): void {
                $builder
                    ->where('foods.name', $operator, $pattern)
                    ->orWhere('foods.description', $operator, $pattern)
                    ->orWhere('foods.sku', $operator, $pattern);
            });
        }

        return $query->paginate(perPage: $perPage, page: $page);
    }

    public function findApprovedBySlug(string $slug): ?Food
    {
        return Food::query()
            ->with([
                'restaurant',
                'menuCategory',
                'addons',
                'optionGroups.choices',
            ])
            ->whereHas('restaurant', fn (Builder $query): Builder => $query->where('status', RestaurantStatus::Approved->value))
            ->where('slug', $slug)
            ->first();
    }
}
