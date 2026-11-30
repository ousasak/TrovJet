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
    ): JsonResponse {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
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
