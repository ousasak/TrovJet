<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\Delivery\DeliveryProofType;
use App\Enums\Delivery\DeliveryStatus;
use App\Enums\Delivery\DriverAvailabilityStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Delivery\DeliveryResource;
use App\Http\Resources\Delivery\DriverProfileResource;
use App\Models\Auth\User;
use App\Models\Delivery\Delivery;
use App\Models\Delivery\DriverProfile;
use App\Services\Delivery\DeliveryDispatchService;
use App\Services\Delivery\DriverService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DriverPortalController extends Controller
{
    public function profile(Request $request, DriverService $drivers): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();
        $profile = DriverProfile::query()->where('user_id', $driver->id)->with(['user', 'restaurant'])->firstOrFail();

        return ApiResponse::success(
            data: [
                'profile' => (new DriverProfileResource($profile))->resolve($request),
                'metrics' => $drivers->metricsForDriver($driver, $profile, $request->query('date_from'), $request->query('date_to')),
            ],
            message: 'Driver profile loaded',
        );
    }

    public function updateAvailability(Request $request, DriverService $drivers): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();
        $validated = $request->validate([
            'availability_status' => ['required', 'string', Rule::in([
                DriverAvailabilityStatus::Available->value,
                DriverAvailabilityStatus::OnBreak->value,
                DriverAvailabilityStatus::Offline->value,
            ])],
        ]);

        $profile = DriverProfile::query()->where('user_id', $driver->id)->firstOrFail();
        $updated = $drivers->updateAvailability($driver, $profile, DriverAvailabilityStatus::from($validated['availability_status']));

        return ApiResponse::success(
            data: (new DriverProfileResource($updated))->resolve($request),
            message: 'Availability updated',
        );
    }

    public function deliveries(Request $request, DriverService $drivers): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();
        $bucket = $request->query('bucket', 'active') === 'history' ? 'history' : 'active';
        $list = $drivers->driverDeliveries($driver, $bucket);

        return ApiResponse::success(
            data: DeliveryResource::collection($list)->resolve($request),
            message: 'Driver deliveries loaded',
        );
    }

    public function showDelivery(Request $request, Delivery $delivery, DeliveryDispatchService $dispatch): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();
        $detail = $dispatch->getDetail($driver, $delivery);

        return ApiResponse::success(
            data: (new DeliveryResource($detail))->resolve($request),
            message: 'Delivery loaded',
        );
    }

    public function respond(Request $request, Delivery $delivery, DeliveryDispatchService $dispatch): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();
        $validated = $request->validate([
            'accept' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $dispatch->driverRespond($driver, $delivery, (bool) $validated['accept'], $validated['reason'] ?? null);

        return ApiResponse::success(
            data: (new DeliveryResource($updated))->resolve($request),
            message: $validated['accept'] ? 'Delivery accepted' : 'Delivery declined',
        );
    }

    public function updateStatus(Request $request, Delivery $delivery, DeliveryDispatchService $dispatch): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::enum(DeliveryStatus::class)],
            'note' => ['nullable', 'string', 'max:255'],
            'failure_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $dispatch->transitionStatus($driver, $delivery, DeliveryStatus::from($validated['status']), $validated);

        return ApiResponse::success(
            data: (new DeliveryResource($updated))->resolve($request),
            message: 'Delivery status updated',
        );
    }

    public function updateLocation(Request $request, Delivery $delivery, DriverService $drivers): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_meters' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'heading' => ['nullable', 'numeric', 'min:0', 'max:360'],
            'speed_kmh' => ['nullable', 'numeric', 'min:0', 'max:300'],
        ]);

        $loc = $drivers->recordLocation($driver, $delivery, $validated);

        return ApiResponse::success(
            data: [
                'latitude' => (float) $loc->latitude,
                'longitude' => (float) $loc->longitude,
                'recordedAt' => $loc->recorded_at?->toIso8601String(),
            ],
            message: 'Location updated',
        );
    }

    public function submitProof(Request $request, Delivery $delivery, DriverService $drivers): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();
        $validated = $request->validate([
            'proof_type' => ['nullable', 'string', Rule::enum(DeliveryProofType::class)],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'photo_path' => ['nullable', 'string', 'max:255'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'signature_note' => ['nullable', 'string', 'max:255'],
            'pin_verified' => ['nullable', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $photoPath = $validated['photo_path'] ?? null;
        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            if (@getimagesize($file->getRealPath()) === false) {
                return ApiResponse::error(message: 'Uploaded file is not a valid raster image.', status: 422);
            }
            $ext = strtolower($file->guessExtension() ?: 'jpg');
            $filename = 'pod_'.$delivery->id.'_'.Str::random(8).'.'.$ext;
            $stored = $file->storeAs('uploads/delivery_proofs', $filename, 'public');
            $photoPath = Storage::url($stored);
        }

        $proof = $drivers->submitProof($driver, $delivery, array_merge($validated, [
            'photo_path' => $photoPath,
            'proof_type' => $photoPath ? DeliveryProofType::Photo->value : ($validated['proof_type'] ?? DeliveryProofType::SignatureNote->value),
        ]));

        return ApiResponse::success(
            data: [
                'id' => $proof->id,
                'proofType' => $proof->proof_type?->value ?? (string) $proof->proof_type,
                'photoPath' => $proof->photo_path,
                'recipientName' => $proof->recipient_name,
                'signatureNote' => $proof->signature_note,
                'capturedAt' => $proof->captured_at?->toIso8601String(),
            ],
            message: 'Proof of delivery saved',
            status: 201,
        );
    }

    public function collectCod(Request $request, Delivery $delivery, DeliveryDispatchService $dispatch): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();
        $validated = $request->validate([
            'collected_amount' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $cod = $dispatch->recordCodCollection($driver, $delivery, (float) $validated['collected_amount'], $validated['notes'] ?? null);

        return ApiResponse::success(
            data: [
                'id' => $cod->id,
                'status' => $cod->status?->value ?? (string) $cod->status,
                'expectedAmount' => (float) $cod->expected_amount,
                'collectedAmount' => (float) $cod->collected_amount,
                'discrepancyAmount' => (float) $cod->discrepancy_amount,
                'collectedAt' => $cod->collected_at?->toIso8601String(),
            ],
            message: 'COD collection submitted',
        );
    }
}
