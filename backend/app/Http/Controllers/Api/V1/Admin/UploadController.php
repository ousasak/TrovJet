<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\StaffPermission;
use App\Enums\Auth\UserRole;
use App\Http\Controllers\Controller;
use App\Services\Auth\StaffPermissionService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class UploadController extends Controller
{
    public function store(Request $request, StaffPermissionService $permissions): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        if ($user->role !== UserRole::Admin) {
            $permissions->authorizeAction(
                $user,
                StaffPermission::InventoryCreate,
                StaffPermission::InventoryUpdate,
                StaffPermission::InventoryWasteCreate,
                StaffPermission::ExpenseCreate,
                StaffPermission::DeliveryManage,
                StaffPermission::LoyaltyManage,
                StaffPermission::PromotionsManage,
                StaffPermission::DriversManage,
            );
        }

        $validated = $request->validate([
            'image' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp,gif',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif',
                'max:4096',
            ],
            'folder' => ['nullable', 'string', Rule::in([
                'foods', 'categories', 'shop', 'branding', 'ingredients', 'waste', 'expenses',
                'delivery_proofs', 'rewards', 'promotions', 'drivers',
            ])],
        ]);

        $file = $request->file('image');
        $realPath = $file?->getRealPath();

        if ($file === null || $realPath === false || @getimagesize($realPath) === false) {
            return ApiResponse::error(
                message: 'Uploaded file is not a valid raster image.',
                status: 422,
                errors: ['image' => ['Uploaded file must be a valid JPG, PNG, WebP, or GIF image.']],
            );
        }

        $folder = (string) ($validated['folder'] ?? 'foods');
        $path = Storage::disk('public')->putFile("uploads/{$folder}", $file);

        if ($path === false) {
            return ApiResponse::error(message: 'Failed to save uploaded file', status: 500);
        }

        $relativePath = "/storage/{$path}";

        return ApiResponse::success(
            data: [
                'path' => $relativePath,
                'url' => url($relativePath),
            ],
            message: 'Image uploaded successfully',
            status: 201,
        );
    }
}
