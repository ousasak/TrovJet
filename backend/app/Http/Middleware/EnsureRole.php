<?php

namespace App\Http\Middleware;

use App\Enums\Auth\UserRole;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return ApiResponse::error(message: 'Unauthenticated', status: 401);
        }

        $userRole = $user->role instanceof UserRole ? $user->role->value : (string) $user->role;

        if (! in_array($userRole, $roles, true)) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        return $next($request);
    }
}
