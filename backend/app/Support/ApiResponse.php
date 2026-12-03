<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

final class ApiResponse
{
    /**
     * Return a standardized success JSON payload.
     *
     * @param  array<string, mixed>|null  $meta
     */
    public static function success(
        mixed $data = null,
        string $message = 'OK',
        int $status = 200,
        ?array $meta = null,
    ): JsonResponse {
        $payload = [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];

        if ($meta !== null) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    /**
     * Return a standardized error JSON payload.
     *
     * @param  array<string, mixed>|null  $errors
     */
    public static function error(
        string $message,
        int $status = 422,
        ?array $errors = null,
        ?string $code = null,
        ?string $errorId = null,
    ): JsonResponse {
        $payload = [
            'success' => false,
            'code' => $code ?? self::defaultErrorCode($status),
            'message' => $message,
        ];

        if ($errorId !== null) {
            $payload['error_id'] = $errorId;
        }

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }

    private static function defaultErrorCode(int $status): string
    {
        return match ($status) {
            400 => 'ERR_BAD_REQUEST',
            401 => 'ERR_UNAUTHENTICATED',
            403 => 'ERR_FORBIDDEN',
            404 => 'ERR_NOT_FOUND',
            405 => 'ERR_METHOD_NOT_ALLOWED',
            409 => 'ERR_CONFLICT',
            422 => 'ERR_VALIDATION',
            429 => 'ERR_TOO_MANY_REQUESTS',
            default => $status >= 500 ? 'ERR_INTERNAL_SERVER' : "ERR_HTTP_{$status}",
        };
    }

    /**
     * Format pagination metadata matching the TrovJet frontend contract.
     *
     * @return array{current_page: int, per_page: int, total: int, total_pages: int}
     */
    public static function paginationMeta(LengthAwarePaginator $paginator): array
    {
        $total = $paginator->total();
        $perPage = max($paginator->perPage(), 1);

        return [
            'current_page' => $paginator->currentPage(),
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }
}
