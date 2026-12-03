<?php

namespace App\Services\Catalog;

use App\Enums\Auth\UserRole;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Auth\Access\AuthorizationException;

class RestaurantScopeService
{
    public function __construct(
        private readonly CurrentShopService $currentShop,
    ) {}

    /**
     * Resolve the single restaurant an actor is allowed to operate on, or fail closed.
     *
     * @throws AuthorizationException
     */
    public function resolveForActor(User $actor, ?string $restaurantSlug = null): Restaurant
    {
        if ($actor->role === UserRole::Admin) {
            return $this->currentShop->resolveOrFail($restaurantSlug, requireApproved: false);
        }

        if ($actor->role === UserRole::RestaurantOwner) {
            $query = Restaurant::query()
                ->where('owner_id', $actor->id)
                ->orderByDesc('is_primary')
                ->orderBy('id');

            if (filled($restaurantSlug)) {
                $query->where('slug', trim((string) $restaurantSlug));
            }

            $restaurant = $query->first();
            if ($restaurant === null) {
                throw new AuthorizationException('No restaurant is owned by this account.');
            }

            return $restaurant;
        }

        if ($actor->role === UserRole::RestaurantStaff) {
            if ($actor->restaurant_id === null) {
                throw new AuthorizationException('No restaurant is assigned to this staff account.');
            }

            $restaurant = Restaurant::query()->find($actor->restaurant_id);
            if ($restaurant === null) {
                throw new AuthorizationException('Assigned restaurant was not found.');
            }

            if (filled($restaurantSlug) && $restaurant->slug !== trim((string) $restaurantSlug)) {
                throw new AuthorizationException('Staff cannot access another restaurant.');
            }

            return $restaurant;
        }

        throw new AuthorizationException('Forbidden.');
    }

    /**
     * @return list<int>
     */
    public function accessibleRestaurantIds(User $actor): array
    {
        if ($actor->role === UserRole::Admin) {
            return Restaurant::query()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        if ($actor->role === UserRole::RestaurantOwner) {
            return Restaurant::query()->where('owner_id', $actor->id)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        if ($actor->role === UserRole::RestaurantStaff) {
            return $actor->restaurant_id !== null ? [(int) $actor->restaurant_id] : [];
        }

        return [];
    }

    public function canManageOrderOrRestaurant(User $actor, Restaurant $restaurant): bool
    {
        return $actor->canManageRestaurant($restaurant);
    }

    public function isManagerOrAbove(User $actor): bool
    {
        return in_array($actor->role, [UserRole::Admin, UserRole::RestaurantOwner], true);
    }
}
