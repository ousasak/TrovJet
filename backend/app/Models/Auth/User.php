<?php

namespace App\Models\Auth;

use App\Enums\Auth\StaffPermission;
use App\Enums\Auth\StaffRole;
use App\Enums\Auth\UserRole;
use App\Models\Catalog\Restaurant;
use App\Models\Customer\CustomerAddress;
use App\Models\Delivery\Delivery;
use App\Models\Delivery\DriverProfile;
use App\Models\Loyalty\CustomerLoyaltyAccount;
use App\Models\Order\Order;
use Database\Factories\Auth\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'role',
        'staff_role',
        'permissions',
        'restaurant_id',
        'password',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'staff_role' => StaffRole::class,
            'permissions' => 'array',
            'restaurant_id' => 'integer',
        ];
    }

    /**
     * @return list<string>
     */
    public function resolvedPermissions(): array
    {
        if (in_array($this->role, [UserRole::Admin, UserRole::RestaurantOwner], true)) {
            return StaffPermission::allValues();
        }

        if ($this->role !== UserRole::RestaurantStaff) {
            return [];
        }

        if (is_array($this->permissions)) {
            return array_values(array_unique(array_map('strval', $this->permissions)));
        }

        $staffRole = $this->staff_role instanceof StaffRole
            ? $this->staff_role
            : ($this->staff_role !== null ? StaffRole::tryFrom((string) $this->staff_role) : null);

        return StaffPermission::defaultsForStaffRole($staffRole);
    }

    public function hasPermission(StaffPermission|string $permission): bool
    {
        $perm = $permission instanceof StaffPermission ? $permission->value : $permission;

        return in_array($perm, $this->resolvedPermissions(), true);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function canManageRestaurant(Restaurant $restaurant): bool
    {
        if ($this->role === UserRole::Admin) {
            return true;
        }

        if ($this->role === UserRole::RestaurantOwner) {
            return $restaurant->owner_id !== null && (int) $restaurant->owner_id === (int) $this->id;
        }

        if ($this->role === UserRole::RestaurantStaff) {
            return $this->restaurant_id !== null && (int) $this->restaurant_id === (int) $restaurant->id;
        }

        return false;
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function ownedRestaurants(): HasMany
    {
        return $this->hasMany(Restaurant::class, 'owner_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest('placed_at');
    }

    public function driverProfile(): HasOne
    {
        return $this->hasOne(DriverProfile::class);
    }

    public function assignedDeliveries(): HasMany
    {
        return $this->hasMany(Delivery::class, 'driver_user_id');
    }

    public function loyaltyAccounts(): HasMany
    {
        return $this->hasMany(CustomerLoyaltyAccount::class);
    }
}
