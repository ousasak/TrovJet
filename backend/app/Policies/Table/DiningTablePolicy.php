<?php

namespace App\Policies\Table;

use App\Enums\Auth\StaffPermission;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Table\DiningSession;
use App\Models\Table\DiningTable;
use App\Models\Table\RestaurantFloor;
use App\Models\Table\SplitBill;
use App\Models\Table\TableReservation;

class DiningTablePolicy
{
    public function viewAny(User $user, Restaurant $restaurant): bool
    {
        return $user->canManageRestaurant($restaurant) && $user->hasPermission(StaffPermission::TableView);
    }

    public function manageFloors(User $user, Restaurant $restaurant): bool
    {
        return $user->canManageRestaurant($restaurant) && $user->hasPermission(StaffPermission::TableManageFloor);
    }

    public function create(User $user, Restaurant $restaurant): bool
    {
        return $user->canManageRestaurant($restaurant) && $user->hasPermission(StaffPermission::TableCreate);
    }

    public function update(User $user, DiningTable $table): bool
    {
        $table->loadMissing('restaurant');

        return $table->restaurant !== null
            && $user->canManageRestaurant($table->restaurant)
            && $user->hasPermission(StaffPermission::TableUpdate);
    }

    public function delete(User $user, DiningTable $table): bool
    {
        $table->loadMissing('restaurant');

        return $table->restaurant !== null
            && $user->canManageRestaurant($table->restaurant)
            && $user->hasPermission(StaffPermission::TableDelete);
    }

    public function manageFloorRecord(User $user, RestaurantFloor $floor): bool
    {
        $floor->loadMissing('restaurant');

        return $floor->restaurant !== null
            && $user->canManageRestaurant($floor->restaurant)
            && $user->hasPermission(StaffPermission::TableManageFloor);
    }

    public function viewSession(User $user, DiningSession $session): bool
    {
        $session->loadMissing('restaurant');

        return $session->restaurant !== null
            && $user->canManageRestaurant($session->restaurant)
            && $user->hasPermission(StaffPermission::TableView);
    }

    public function viewReservation(User $user, TableReservation $reservation): bool
    {
        $reservation->loadMissing('restaurant');

        return $reservation->restaurant !== null
            && $user->canManageRestaurant($reservation->restaurant)
            && $user->hasPermission(StaffPermission::ReservationView);
    }

    public function viewSplitBill(User $user, SplitBill $splitBill): bool
    {
        $splitBill->loadMissing('restaurant');

        return $splitBill->restaurant !== null
            && $user->canManageRestaurant($splitBill->restaurant)
            && $user->hasPermission(StaffPermission::TableView);
    }
}
