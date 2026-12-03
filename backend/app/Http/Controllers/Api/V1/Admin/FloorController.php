<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Table\RestaurantFloorResource;
use App\Models\Auth\User;
use App\Models\Table\RestaurantFloor;
use App\Services\Table\TableFloorService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FloorController extends Controller
{
    public function index(Request $request, TableFloorService $floorService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $includeInactive = ! $request->has('active_only') || filter_var($request->input('active_only'), FILTER_VALIDATE_BOOLEAN) === false;
        $floors = $floorService->listFloors($actor, $request->input('restaurant_slug'), $includeInactive);

        return ApiResponse::success(
            data: RestaurantFloorResource::collection($floors)->resolve($request),
            message: 'Floors loaded',
        );
    }

    public function store(Request $request, TableFloorService $floorService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'name_km' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $floor = $floorService->createFloor($actor, $validated);

        return ApiResponse::success(
            data: (new RestaurantFloorResource($floor))->resolve($request),
            message: 'Floor created',
            status: 201,
        );
    }

    public function update(Request $request, RestaurantFloor $floor, TableFloorService $floorService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:100'],
            'name_km' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $updated = $floorService->updateFloor($actor, $floor, $validated);

        return ApiResponse::success(
            data: (new RestaurantFloorResource($updated))->resolve($request),
            message: 'Floor updated',
        );
    }

    public function destroy(Request $request, RestaurantFloor $floor, TableFloorService $floorService): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $deactivateOnly = filter_var($request->input('deactivate', false), FILTER_VALIDATE_BOOLEAN);

        $result = $floorService->deleteOrDeactivateFloor($actor, $floor, $deactivateOnly);

        return ApiResponse::success(
            data: $result['floor'] !== null ? (new RestaurantFloorResource($result['floor']))->resolve($request) : null,
            message: $result['deleted'] ? 'Floor deleted' : 'Floor deactivated',
        );
    }
}
