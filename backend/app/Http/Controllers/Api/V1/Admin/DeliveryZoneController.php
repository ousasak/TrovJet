<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Delivery\DeliveryFeeType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Delivery\DeliveryZoneResource;
use App\Models\Auth\User;
use App\Models\Delivery\DeliveryZone;
use App\Services\Delivery\DeliveryZoneService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeliveryZoneController extends Controller
{
    public function index(Request $request, DeliveryZoneService $zones): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $list = $zones->listForActor(
            $actor,
            $request->query('restaurant_slug'),
            filter_var($request->query('active_only', false), FILTER_VALIDATE_BOOLEAN),
        );

        return ApiResponse::success(
            data: DeliveryZoneResource::collection($list)->resolve($request),
            message: 'Delivery zones loaded',
        );
    }

    public function store(Request $request, DeliveryZoneService $zones): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'name_km' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'provinces' => ['nullable'],
            'cities' => ['nullable'],
            'districts' => ['nullable'],
            'communes' => ['nullable'],
            'center_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'center_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'max_radius_km' => ['nullable', 'numeric', 'min:0.1', 'max:500'],
            'fee_type' => ['nullable', 'string', Rule::enum(DeliveryFeeType::class)],
            'delivery_fee' => ['required', 'numeric', 'min:0'],
            'free_delivery_threshold' => ['nullable', 'numeric', 'min:0'],
            'minimum_order_amount' => ['nullable', 'numeric', 'min:0'],
            'distance_fee_per_km' => ['nullable', 'numeric', 'min:0'],
            'base_distance_km' => ['nullable', 'numeric', 'min:0'],
            'estimated_minutes' => ['nullable', 'integer', 'min:5', 'max:360'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $zone = $zones->create($actor, $validated);

        return ApiResponse::success(
            data: (new DeliveryZoneResource($zone))->resolve($request),
            message: 'Delivery zone created',
            status: 201,
        );
    }

    public function update(Request $request, DeliveryZone $deliveryZone, DeliveryZoneService $zones): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'name_km' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'provinces' => ['nullable'],
            'cities' => ['nullable'],
            'districts' => ['nullable'],
            'communes' => ['nullable'],
            'center_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'center_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'max_radius_km' => ['nullable', 'numeric', 'min:0.1', 'max:500'],
            'fee_type' => ['nullable', 'string', Rule::enum(DeliveryFeeType::class)],
            'delivery_fee' => ['sometimes', 'numeric', 'min:0'],
            'free_delivery_threshold' => ['nullable', 'numeric', 'min:0'],
            'minimum_order_amount' => ['nullable', 'numeric', 'min:0'],
            'distance_fee_per_km' => ['nullable', 'numeric', 'min:0'],
            'base_distance_km' => ['nullable', 'numeric', 'min:0'],
            'estimated_minutes' => ['nullable', 'integer', 'min:5', 'max:360'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $updated = $zones->update($actor, $deliveryZone, $validated);

        return ApiResponse::success(
            data: (new DeliveryZoneResource($updated))->resolve($request),
            message: 'Delivery zone updated',
        );
    }

    public function destroy(Request $request, DeliveryZone $deliveryZone, DeliveryZoneService $zones): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $res = $zones->remove($actor, $deliveryZone);

        return ApiResponse::success(
            data: $res,
            message: $res['deleted'] ? 'Delivery zone deleted' : 'Delivery zone deactivated because historical orders reference it',
        );
    }
}
