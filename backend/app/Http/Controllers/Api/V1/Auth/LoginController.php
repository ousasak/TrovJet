<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\Auth\UserResource;
use App\Models\Auth\User;
use App\Services\Auth\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    public function store(LoginRequest $request, AuthService $authService): JsonResponse
    {
        $result = $authService->login(
            email: $request->credential(),
            password: $request->string('password')->toString(),
            deviceName: $request->string('device_name', 'api-client')->toString(),
        );

        return ApiResponse::success(
            data: [
                'user' => new UserResource($result['user']),
                'token' => $result['token'],
                'tokenType' => 'Bearer',
                'expiresAt' => $result['expiresAt']->toIso8601String(),
            ],
            message: 'Logged in successfully',
        );
    }

    public function destroy(Request $request, AuthService $authService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $authService->logout($user);

        return ApiResponse::success(data: null, message: 'Logged out successfully');
    }
}
