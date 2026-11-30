<?php

namespace App\Services\Catalog;

use App\Enums\Catalog\RestaurantStatus;
use App\Events\Admin\RestaurantStatusUpdated;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;

class RestaurantService
{
    /**
     * Update a restaurant's approval/operating status and dispatch its domain event.
     */
    public function updateStatus(Restaurant $restaurant, RestaurantStatus $status, ?User $actor = null): Restaurant
    {
        $previous = $restaurant->status;

        $restaurant->update(['status' => $status]);

        RestaurantStatusUpdated::dispatch($restaurant, $previous, $status, $actor);

        return $restaurant->refresh();
    }
}
