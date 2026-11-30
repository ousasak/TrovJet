<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\Auth\UserRole;
use App\Models\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_register_and_receive_sanctum_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Sokha Chan',
            'email' => 'Sokha@Example.com',
            'phone' => '+85512345678',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'sokha@example.com')
            ->assertJsonPath('data.user.role', UserRole::Customer->value)
            ->assertJsonPath('data.tokenType', 'Bearer');

        $this->assertDatabaseHas('users', [
            'email' => 'sokha@example.com',
            'role' => UserRole::Customer->value,
        ]);
    }

    public function test_user_can_login_fetch_profile_update_and_logout(): void
    {
        $user = User::factory()->create([
            'email' => 'dara@example.com',
            'password' => '12345678',
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'dara@example.com',
            'password' => '12345678',
        ]);

        $login->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'dara@example.com');

        $token = $login->json('data.token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->withToken($token)
            ->patchJson('/api/v1/auth/me', [
                'name' => 'Dara Updated',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Dara Updated');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_invalid_login_returns_standard_error_envelope(): void
    {
        User::factory()->create([
            'email' => 'dara@example.com',
            'password' => '12345678',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'dara@example.com',
            'password' => 'wrong-pass',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }
}
