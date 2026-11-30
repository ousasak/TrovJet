<?php

namespace App\Policies\Catalog;

use App\Enums\Auth\UserRole;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;

class RestaurantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function updateStatus(User $user, Restaurant $restaurant): bool
    {
        return $user->role === UserRole::Admin;
    }
}
