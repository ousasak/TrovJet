<?php

namespace App\Events\Admin;

use App\Enums\Catalog\RestaurantStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RestaurantStatusUpdated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Restaurant $restaurant,
        public readonly RestaurantStatus $previousStatus,
        public readonly RestaurantStatus $newStatus,
        public readonly ?User $actor = null,
    ) {}
}
