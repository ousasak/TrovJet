<?php

namespace App\Services\Auth;

use App\Enums\Auth\StaffPermission;
use App\Enums\Auth\UserRole;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Auth\Access\AuthorizationException;

class StaffPermissionService
{
    /**
     * Ensure the actor can operate within the restaurant and holds the required permission.
     *
     * @throws AuthorizationException
     */
    public function authorize(User $actor, Restaurant $restaurant, StaffPermission|string ...$requiredAny): void
    {
        if (! $actor->canManageRestaurant($restaurant)) {
            throw new AuthorizationException('You are not authorized to access this restaurant.');
        }

        if (in_array($actor->role, [UserRole::Admin, UserRole::RestaurantOwner], true)) {
            return;
        }

        if ($requiredAny === []) {
            return;
        }

        foreach ($requiredAny as $perm) {
            if ($actor->hasPermission($perm)) {
                return;
            }
        }

        $names = array_map(
            static fn (StaffPermission|string $p): string => $p instanceof StaffPermission ? $p->value : $p,
            $requiredAny
        );

        throw new AuthorizationException('Missing required permission: '.implode(' or ', $names).'.');
    }

    /**
     * Check permission for restaurant staff/owner/admin without a specific restaurant model yet.
     *
     * @throws AuthorizationException
     */
    public function authorizeAction(User $actor, StaffPermission|string ...$requiredAny): void
    {
        if (in_array($actor->role, [UserRole::Admin, UserRole::RestaurantOwner], true)) {
            return;
        }

        if ($actor->role !== UserRole::RestaurantStaff) {
            throw new AuthorizationException('Forbidden.');
        }

        if ($requiredAny === []) {
            return;
        }

        foreach ($requiredAny as $perm) {
            if ($actor->hasPermission($perm)) {
                return;
            }
        }

        $names = array_map(
            static fn (StaffPermission|string $p): string => $p instanceof StaffPermission ? $p->value : $p,
            $requiredAny
        );

        throw new AuthorizationException('Missing required permission: '.implode(' or ', $names).'.');
    }
}
