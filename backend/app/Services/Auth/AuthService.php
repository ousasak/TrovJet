<?php

namespace App\Services\Auth;

use App\Enums\Auth\UserRole;
use App\Models\Auth\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    /**
     * @param  array{name: string, email: string, phone?: ?string, password: string, device_name?: ?string}  $data
     * @return array{user: User, token: string}
     */
    public function register(array $data): array
    {
        $user = User::query()->create([
            'name' => $data['name'],
            'email' => strtolower(trim($data['email'])),
            'phone' => $data['phone'] ?? null,
            'role' => UserRole::Customer,
            'password' => $data['password'],
        ]);

        $token = $user->createToken($data['device_name'] ?? 'api-client')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
        ];
    }

    /**
     * @return array{user: User, token: string}
     *
     * @throws AuthenticationException
     */
    public function login(string $email, string $password, string $deviceName = 'api-client'): array
    {
        $trimmed = trim($email);
        $normalizedEmail = strtolower($trimmed);
        $phoneCandidates = $this->phoneLookupCandidates($trimmed);

        $user = User::query()
            ->where('email', $normalizedEmail)
            ->when($phoneCandidates !== [], fn ($query) => $query->orWhereIn('phone', $phoneCandidates))
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw new AuthenticationException('Invalid credentials');
        }

        $token = $user->createToken($deviceName)->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
        ];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }

    /**
     * @param  array{name?: string, email?: string, phone?: ?string}  $data
     */
    public function updateProfile(User $user, array $data): User
    {
        if (array_key_exists('email', $data) && $data['email'] !== null) {
            $data['email'] = strtolower(trim((string) $data['email']));
        }
        if (array_key_exists('name', $data) && $data['name'] !== null) {
            $data['name'] = trim((string) $data['name']);
        }

        $user->fill($data);
        $user->save();

        return $user->refresh();
    }

    public function changePassword(User $user, string $newPassword): void
    {
        $user->forceFill(['password' => $newPassword])->save();
    }

    /**
     * @return list<string>
     */
    private function phoneLookupCandidates(string $raw): array
    {
        $compact = preg_replace('/[\s\-().]+/', '', $raw) ?? '';
        if ($compact === '' || str_contains($compact, '@')) {
            return [];
        }

        $candidates = [$raw, $compact];
        if (str_starts_with($compact, '0') && strlen($compact) >= 9) {
            $candidates[] = '+855'.substr($compact, 1);
            $candidates[] = '855'.substr($compact, 1);
        } elseif (str_starts_with($compact, '+855') && strlen($compact) >= 12) {
            $candidates[] = '0'.substr($compact, 4);
            $candidates[] = '855'.substr($compact, 4);
        } elseif (str_starts_with($compact, '855') && strlen($compact) >= 11) {
            $candidates[] = '+'.$compact;
            $candidates[] = '0'.substr($compact, 3);
        }

        return array_values(array_unique(array_filter($candidates, static fn (string $value): bool => $value !== '')));
    }
}
