<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Auth\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCouponRequest;
use App\Http\Resources\Catalog\CouponResource;
use App\Models\Catalog\Coupon;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $coupons = Coupon::query()
            ->orderByDesc('active')
            ->orderBy('code')
            ->get();

        return ApiResponse::success(
            data: CouponResource::collection($coupons)->resolve($request),
            message: 'Admin coupons loaded',
        );
    }

    public function store(SaveCouponRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $coupon = Coupon::query()->create([
            'code' => strtoupper(trim((string) $validated['code'])),
            'description' => $validated['description'] ?? null,
            'discount_type' => $validated['discount_type'],
            'value' => round((float) $validated['value'], 2),
            'minimum_order' => round((float) ($validated['minimum_order'] ?? 0), 2),
            'maximum_discount' => isset($validated['maximum_discount']) && $validated['maximum_discount'] !== null
                ? round((float) $validated['maximum_discount'], 2)
                : null,
            'usage_limit' => $validated['usage_limit'] ?? null,
            'usage_limit_per_user' => $validated['usage_limit_per_user'] ?? null,
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'used_count' => 0,
            'active' => (bool) ($validated['active'] ?? true),
        ]);

        return ApiResponse::success(
            data: (new CouponResource($coupon))->resolve($request),
            message: 'Coupon created',
            status: 201,
        );
    }

    public function update(SaveCouponRequest $request, Coupon $coupon): JsonResponse
    {
        $validated = $request->validated();

        $coupon->update([
            'code' => strtoupper(trim((string) $validated['code'])),
            'description' => $validated['description'] ?? null,
            'discount_type' => $validated['discount_type'],
            'value' => round((float) $validated['value'], 2),
            'minimum_order' => round((float) ($validated['minimum_order'] ?? 0), 2),
            'maximum_discount' => isset($validated['maximum_discount']) && $validated['maximum_discount'] !== null
                ? round((float) $validated['maximum_discount'], 2)
                : null,
            'usage_limit' => $validated['usage_limit'] ?? null,
            'usage_limit_per_user' => $validated['usage_limit_per_user'] ?? null,
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'active' => array_key_exists('active', $validated) ? (bool) $validated['active'] : $coupon->active,
        ]);

        $coupon->refresh();

        return ApiResponse::success(
            data: (new CouponResource($coupon))->resolve($request),
            message: 'Coupon updated',
        );
    }

    public function toggle(Request $request, Coupon $coupon): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $coupon->update(['active' => ! $coupon->active]);
        $coupon->refresh();

        return ApiResponse::success(
            data: (new CouponResource($coupon))->resolve($request),
            message: 'Coupon status updated',
        );
    }

    public function destroy(Request $request, Coupon $coupon): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            return ApiResponse::error(message: 'Forbidden', status: 403);
        }

        $coupon->delete();

        return ApiResponse::success(
            data: null,
            message: 'Coupon deleted',
        );
    }
}
