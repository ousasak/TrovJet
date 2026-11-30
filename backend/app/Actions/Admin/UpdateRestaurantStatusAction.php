<?php

namespace App\Actions\Admin;

use App\Enums\Catalog\RestaurantStatus;
use App\Events\Admin\RestaurantStatusUpdated;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;

class UpdateRestaurantStatusAction
{
    public function execute(Restaurant $restaurant, RestaurantStatus $status, ?User $actor = null): Restaurant
    {
        $previous = $restaurant->status;

        $restaurant->update(['status' => $status]);

        RestaurantStatusUpdated::dispatch($restaurant, $previous, $status, $actor);

        return $restaurant->refresh();
    }
}
