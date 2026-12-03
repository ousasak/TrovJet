<?php

use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('restaurant.{restaurantId}.kds', function (User $user, int $restaurantId): bool {
    $restaurant = Restaurant::query()->find($restaurantId);

    return $restaurant !== null && $user->canManageRestaurant($restaurant);
});

Broadcast::channel('restaurant.{restaurantId}.tables', function (User $user, int $restaurantId): bool {
    $restaurant = Restaurant::query()->find($restaurantId);

    return $restaurant !== null && $user->canManageRestaurant($restaurant);
});
