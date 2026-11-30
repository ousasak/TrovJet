<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\Auth\UserResource;
use App\Models\Auth\User;
use App\Services\Auth\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(
            data: new UserResource($request->user()),
            message: 'Profile loaded',
        );
    }

    public function update(UpdateProfileRequest $request, AuthService $authService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $authService->updateProfile($user, $request->validated());

        return ApiResponse::success(
            data: new UserResource($updated),
            message: 'Profile updated',
        );
    }

    public function updatePassword(ChangePasswordRequest $request, AuthService $authService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $authService->changePassword($user, $request->string('password')->toString());

        return ApiResponse::success(
            data: null,
            message: 'Password updated successfully',
        );
    }
}
