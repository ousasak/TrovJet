<?php

namespace App\Services\Audit;

use App\Enums\Auth\UserRole;
use App\Models\Auth\User;
use App\Models\Order\FinancialAuditLog;

class FinancialAuditService
{
    /**
     * Sensitive keys that must never be persisted in audit payloads.
     *
     * @var list<string>
     */
    private const REDACTED_KEYS = [
        'password',
        'secret',
        'api_key',
        'apikey',
        'token',
        'access_token',
        'bot_token',
        'signature',
        'merchant_secret',
        'authorization',
    ];

    /**
     * @param  array<string, mixed>|null  $previousState
     * @param  array<string, mixed>|null  $newState
     */
    public function log(
        ?User $actor,
        ?int $restaurantId,
        string $action,
        string $entityType,
        string|int $entityId,
        ?array $previousState = null,
        ?array $newState = null,
        ?string $reason = null,
        ?string $requestReference = null,
    ): FinancialAuditLog {
        $role = $actor?->role instanceof UserRole
            ? $actor->role->value
            : ($actor?->role !== null ? (string) $actor->role : null);

        $ip = null;
        if (app()->bound('request')) {
            $ip = request()->ip();
        }

        return FinancialAuditLog::query()->create([
            'restaurant_id' => $restaurantId,
            'actor_user_id' => $actor?->id,
            'actor_role' => $role,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => (string) $entityId,
            'previous_state' => $previousState !== null ? $this->sanitize($previousState) : null,
            'new_state' => $newState !== null ? $this->sanitize($newState) : null,
            'reason' => $reason !== null ? mb_substr(trim($reason), 0, 255) : null,
            'request_reference' => $requestReference !== null ? mb_substr(trim($requestReference), 0, 100) : null,
            'ip_address' => $ip,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Recursively redact any secret-like fields before storing audit JSON.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function sanitize(array $data): array
    {
        $sanitized = [];
        foreach ($data as $key => $value) {
            $lower = strtolower((string) $key);
            $isSensitive = false;
            foreach (self::REDACTED_KEYS as $needle) {
                if (str_contains($lower, $needle)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $sanitized[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->sanitize($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }
}
