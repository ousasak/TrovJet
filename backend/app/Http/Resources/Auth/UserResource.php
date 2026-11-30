<?php

namespace App\Http\Resources\Auth;

use App\Enums\Auth\UserRole;
use App\Models\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role instanceof UserRole ? $this->role->value : (string) $this->role,
            'restaurantId' => $this->restaurant_id !== null ? (int) $this->restaurant_id : null,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
