<?php

namespace Database\Factories\Auth;

use App\Enums\Auth\UserRole;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'role' => UserRole::Customer->value,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (): array => [
            'role' => UserRole::Admin->value,
        ]);
    }

    public function owner(): static
    {
        return $this->state(fn (): array => [
            'role' => UserRole::RestaurantOwner->value,
        ]);
    }

    public function staff(Restaurant|int|null $restaurant = null): static
    {
        return $this->state(fn (): array => [
            'role' => UserRole::RestaurantStaff->value,
            'restaurant_id' => $restaurant instanceof Restaurant ? $restaurant->id : $restaurant,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn (): array => [
            'email_verified_at' => null,
        ]);
    }
}
