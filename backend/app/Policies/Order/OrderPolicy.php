<?php

namespace App\Policies\Order;

use App\Enums\Auth\UserRole;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        if ($user->role === UserRole::Customer) {
            return $order->user_id !== null && (int) $order->user_id === (int) $user->id;
        }

        $order->loadMissing('restaurant');

        return $order->restaurant !== null && $user->canManageRestaurant($order->restaurant);
    }

    public function manage(User $user, Order $order): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        if (! in_array($user->role, [UserRole::RestaurantOwner, UserRole::RestaurantStaff], true)) {
            return false;
        }

        $order->loadMissing('restaurant');

        return $order->restaurant !== null && $user->canManageRestaurant($order->restaurant);
    }

    public function createForPos(User $user, Restaurant $restaurant): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        if (! in_array($user->role, [UserRole::RestaurantOwner, UserRole::RestaurantStaff], true)) {
            return false;
        }

        return $user->canManageRestaurant($restaurant);
    }

    public function cancelAsCustomer(User $user, Order $order): bool
    {
        return $user->isAdmin() || ($order->user_id !== null && (int) $order->user_id === (int) $user->id);
    }
}
