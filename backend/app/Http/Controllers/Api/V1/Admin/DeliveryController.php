<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Delivery\DeliveryProofType;
use App\Enums\Delivery\DeliveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Delivery\DeliveryResource;
use App\Models\Auth\User;
use App\Models\Delivery\Delivery;
use App\Models\Delivery\DriverProfile;
use App\Services\Delivery\DeliveryDispatchService;
use App\Services\Delivery\DriverService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeliveryController extends Controller
{
    public function index(Request $request, DeliveryDispatchService $dispatch): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $paginator = $dispatch->listDeliveries($actor, $request->only([
            'restaurant_slug', 'status', 'delivery_zone_id', 'driver_profile_id', 'unassigned_only', 'q', 'per_page', 'page',
        ]));

        return ApiResponse::success(
            data: DeliveryResource::collection($paginator->getCollection())->resolve($request),
            message: 'Deliveries loaded',
            meta: ApiResponse::paginationMeta($paginator),
        );
    }

    public function show(Request $request, Delivery $delivery, DeliveryDispatchService $dispatch): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $detail = $dispatch->getDetail($actor, $delivery);

        return ApiResponse::success(
            data: (new DeliveryResource($detail))->resolve($request),
            message: 'Delivery loaded',
        );
    }

    public function assign(Request $request, Delivery $delivery, DeliveryDispatchService $dispatch): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'driver_profile_id' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $driver = DriverProfile::query()->findOrFail((int) $validated['driver_profile_id']);
        $updated = $dispatch->assignDriver($actor, $delivery, $driver, $validated['reason'] ?? null);

        return ApiResponse::success(
            data: (new DeliveryResource($updated))->resolve($request),
            message: 'Driver assigned to delivery',
        );
    }

    public function autoAssign(Request $request, Delivery $delivery, DeliveryDispatchService $dispatch): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $dispatch->autoAssignDriver($actor, $delivery);

        return ApiResponse::success(
            data: (new DeliveryResource($updated))->resolve($request),
            message: 'Driver auto-assigned',
        );
    }

    public function updateStatus(Request $request, Delivery $delivery, DeliveryDispatchService $dispatch): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::enum(DeliveryStatus::class)],
            'note' => ['nullable', 'string', 'max:255'],
            'failure_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $dispatch->transitionStatus(
            $actor,
            $delivery,
            DeliveryStatus::from($validated['status']),
            $validated
        );

        return ApiResponse::success(
            data: (new DeliveryResource($updated))->resolve($request),
            message: 'Delivery status updated',
        );
    }

    public function collectCod(Request $request, Delivery $delivery, DeliveryDispatchService $dispatch): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'collected_amount' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $cod = $dispatch->recordCodCollection($actor, $delivery, (float) $validated['collected_amount'], $validated['notes'] ?? null);

        return ApiResponse::success(
            data: [
                'id' => $cod->id,
                'status' => $cod->status?->value ?? (string) $cod->status,
                'expectedAmount' => (float) $cod->expected_amount,
                'collectedAmount' => (float) $cod->collected_amount,
                'discrepancyAmount' => (float) $cod->discrepancy_amount,
                'collectedAt' => $cod->collected_at?->toIso8601String(),
                'settledAt' => $cod->settled_at?->toIso8601String(),
                'notes' => $cod->notes,
            ],
            message: 'COD collection recorded',
        );
    }

    public function settleCod(Request $request, Delivery $delivery, DeliveryDispatchService $dispatch): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'cash_shift_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $cod = $dispatch->settleCodCollection(
            $actor,
            $delivery,
            filled($validated['cash_shift_id'] ?? null) ? (int) $validated['cash_shift_id'] : null,
            $validated['notes'] ?? null,
        );

        return ApiResponse::success(
            data: [
                'id' => $cod->id,
                'status' => $cod->status?->value ?? (string) $cod->status,
                'cashShiftId' => $cod->cash_shift_id,
                'settledAt' => $cod->settled_at?->toIso8601String(),
                'notes' => $cod->notes,
            ],
            message: 'COD settled to cashier shift',
        );
    }

    public function submitProof(Request $request, Delivery $delivery, DriverService $drivers): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'proof_type' => ['nullable', 'string', Rule::enum(DeliveryProofType::class)],
            'photo_path' => ['nullable', 'string', 'max:255'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'signature_note' => ['nullable', 'string', 'max:255'],
            'pin_verified' => ['nullable', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $proof = $drivers->submitProof($actor, $delivery, $validated);

        return ApiResponse::success(
            data: [
                'id' => $proof->id,
                'proofType' => $proof->proof_type?->value ?? (string) $proof->proof_type,
                'photoPath' => $proof->photo_path,
                'recipientName' => $proof->recipient_name,
                'signatureNote' => $proof->signature_note,
                'capturedAt' => $proof->captured_at?->toIso8601String(),
            ],
            message: 'Delivery proof recorded',
            status: 201,
        );
    }
}
