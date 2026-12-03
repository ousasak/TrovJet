<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Delivery\DriverAvailabilityStatus;
use App\Enums\Delivery\DriverVehicleType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Delivery\DriverProfileResource;
use App\Models\Auth\User;
use App\Models\Delivery\DriverProfile;
use App\Services\Delivery\DriverService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DriverController extends Controller
{
    public function index(Request $request, DriverService $drivers): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $list = $drivers->listDrivers($actor, $request->only(['restaurant_slug', 'availability_status', 'is_active']));

        return ApiResponse::success(
            data: DriverProfileResource::collection($list)->resolve($request),
            message: 'Drivers loaded',
        );
    }

    public function store(Request $request, DriverService $drivers): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'string', 'min:8', 'max:100'],
            'vehicle_type' => ['nullable', 'string', Rule::enum(DriverVehicleType::class)],
            'vehicle_plate' => ['nullable', 'string', 'max:40'],
            'license_number' => ['nullable', 'string', 'max:60'],
            'availability_status' => ['nullable', 'string', Rule::enum(DriverAvailabilityStatus::class)],
            'max_concurrent_deliveries' => ['nullable', 'integer', 'min:1', 'max:10'],
            'emergency_contact' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $profile = $drivers->createDriver($actor, $validated);

        return ApiResponse::success(
            data: (new DriverProfileResource($profile))->resolve($request),
            message: 'Driver created',
            status: 201,
        );
    }

    public function show(Request $request, DriverProfile $driverProfile, DriverService $drivers): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $metrics = $drivers->metricsForDriver($actor, $driverProfile, $request->query('date_from'), $request->query('date_to'));
        $driverProfile->load(['user', 'restaurant']);

        return ApiResponse::success(
            data: [
                'driver' => (new DriverProfileResource($driverProfile))->resolve($request),
                'metrics' => $metrics,
            ],
            message: 'Driver details loaded',
        );
    }

    public function update(Request $request, DriverProfile $driverProfile, DriverService $drivers): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'vehicle_type' => ['nullable', 'string', Rule::enum(DriverVehicleType::class)],
            'vehicle_plate' => ['nullable', 'string', 'max:40'],
            'license_number' => ['nullable', 'string', 'max:60'],
            'availability_status' => ['nullable', 'string', Rule::enum(DriverAvailabilityStatus::class)],
            'max_concurrent_deliveries' => ['nullable', 'integer', 'min:1', 'max:10'],
            'emergency_contact' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $updated = $drivers->updateDriver($actor, $driverProfile, $validated);

        return ApiResponse::success(
            data: (new DriverProfileResource($updated))->resolve($request),
            message: 'Driver updated',
        );
    }

    public function updateAvailability(Request $request, DriverProfile $driverProfile, DriverService $drivers): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'availability_status' => ['required', 'string', Rule::enum(DriverAvailabilityStatus::class)],
        ]);

        $updated = $drivers->updateAvailability($actor, $driverProfile, DriverAvailabilityStatus::from($validated['availability_status']));

        return ApiResponse::success(
            data: (new DriverProfileResource($updated))->resolve($request),
            message: 'Driver availability updated',
        );
    }
}
