<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

final class ApiExceptionRenderer
{
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->shouldRenderJsonWhen(
            static fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! self::wantsApiJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: self::sanitizeClientMessage($e->getMessage(), 'Validation failed'),
                status: 422,
                errors: $e->errors(),
                code: 'ERR_VALIDATION',
            );
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! self::wantsApiJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: 'Unauthenticated',
                status: 401,
                code: 'ERR_UNAUTHENTICATED',
            );
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if (! self::wantsApiJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: self::sanitizeClientMessage($e->getMessage(), 'Forbidden'),
                status: 403,
                code: 'ERR_FORBIDDEN',
            );
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) {
            if (! self::wantsApiJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: 'Resource not found',
                status: 404,
                code: 'ERR_NOT_FOUND',
            );
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if (! self::wantsApiJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: 'Method not allowed',
                status: 405,
                code: 'ERR_METHOD_NOT_ALLOWED',
            );
        });

        $exceptions->render(function (ThrottleRequestsException|TooManyRequestsHttpException $e, Request $request) {
            if (! self::wantsApiJson($request)) {
                return null;
            }

            return ApiResponse::error(
                message: 'Too many requests. Please try again later.',
                status: 429,
                code: 'ERR_TOO_MANY_REQUESTS',
            );
        });

        $exceptions->render(function (QueryException|PDOException $e, Request $request) {
            if (! self::wantsApiJson($request)) {
                return null;
            }

            $errorId = self::generateErrorId();
            Log::error('Database exception handled safely on API route', [
                'error_id' => $errorId,
                'path' => $request->path(),
                'method' => $request->method(),
                'sqlstate' => $e->getCode(),
                'message' => $e->getMessage(),
            ]);

            return ApiResponse::error(
                message: 'A server database error occurred. Please contact support with error code ERR_DATABASE.',
                status: 500,
                code: 'ERR_DATABASE',
                errorId: $errorId,
            );
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! self::wantsApiJson($request)) {
                return null;
            }

            $status = $e->getStatusCode();
            if ($status >= 500) {
                $errorId = self::generateErrorId();
                Log::error('HTTP 5xx exception on API route', [
                    'error_id' => $errorId,
                    'status' => $status,
                    'path' => $request->path(),
                    'message' => $e->getMessage(),
                ]);

                return ApiResponse::error(
                    message: "Server error ({$status}). Please try again later.",
                    status: $status,
                    code: "ERR_SERVER_{$status}",
                    errorId: $errorId,
                );
            }

            return ApiResponse::error(
                message: self::sanitizeClientMessage($e->getMessage(), 'Request failed'),
                status: $status,
                code: "ERR_HTTP_{$status}",
            );
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! self::wantsApiJson($request)) {
                return null;
            }

            $errorId = self::generateErrorId();
            Log::error('Unhandled exception handled safely on API route', [
                'error_id' => $errorId,
                'exception' => $e::class,
                'path' => $request->path(),
                'method' => $request->method(),
                'message' => $e->getMessage(),
            ]);

            return ApiResponse::error(
                message: 'An unexpected server error occurred. Please try again later.',
                status: 500,
                code: 'ERR_INTERNAL_SERVER',
                errorId: $errorId,
            );
        });
    }

    private static function wantsApiJson(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    private static function generateErrorId(): string
    {
        return 'ERR-'.now('Asia/Phnom_Penh')->format('ymdHis').'-'.strtoupper(Str::random(5));
    }

    private static function sanitizeClientMessage(?string $message, string $fallback): string
    {
        $trimmed = trim((string) $message);
        if ($trimmed === '') {
            return $fallback;
        }

        $leakyPatterns = [
            '/SQLSTATE\[/i',
            '/PDOException/i',
            '/QueryException/i',
            '/Connection:\s*(pgsql|mysql|sqlite)/i',
            '/Database:\s*[a-z0-9_]+/i',
            '/No query results for model/i',
            '/App\\\\[A-Za-z\\\\]+/',
            '/vendor\/laravel/i',
            '/\.php\b/i',
        ];

        foreach ($leakyPatterns as $pattern) {
            if (preg_match($pattern, $trimmed) === 1) {
                return $fallback;
            }
        }

        return $trimmed;
    }
}
