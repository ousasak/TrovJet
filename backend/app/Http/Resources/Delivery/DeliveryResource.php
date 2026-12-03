<?php

namespace App\Http\Resources\Delivery;

use App\Enums\Auth\UserRole;
use App\Enums\Delivery\DeliveryAssignmentStatus;
use App\Enums\Delivery\DeliveryCodStatus;
use App\Enums\Delivery\DeliveryProofType;
use App\Enums\Delivery\DeliveryStatus;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Models\Delivery\Delivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Delivery
 */
class DeliveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isStaffOrDriver = $viewer !== null && in_array($viewer->role, [
            UserRole::Admin, UserRole::RestaurantOwner, UserRole::RestaurantStaff, UserRole::Driver,
        ], true);

        $status = $this->status instanceof DeliveryStatus ? $this->status : DeliveryStatus::from((string) $this->status);
        $showDriverPhone = $isStaffOrDriver || in_array($status, [
            DeliveryStatus::Assigned, DeliveryStatus::DriverAccepted, DeliveryStatus::PreparingForPickup,
            DeliveryStatus::ReadyForPickup, DeliveryStatus::PickedUp, DeliveryStatus::OnTheWay,
        ], true);

        return [
            'id' => $this->id,
            'restaurantId' => $this->restaurant_id,
            'orderId' => $this->order_id,
            'orderNumber' => $this->whenLoaded('order', fn () => $this->order?->order_number),
            'trackingCode' => $this->tracking_code,
            'status' => $status->value,
            'statusLabel' => $status->label(),
            'deliveryFee' => (float) $this->delivery_fee,
            'estimatedMinutes' => $this->estimated_minutes !== null ? (int) $this->estimated_minutes : null,
            'estimatedDeliveryAt' => $this->estimated_delivery_at?->toIso8601String(),
            'customerName' => $this->customer_name,
            'customerPhone' => $this->customer_phone,
            'deliveryAddress' => $this->delivery_address,
            'deliveryNotes' => $this->delivery_notes,
            'failureReason' => $this->failure_reason,
            'assignedAt' => $this->assigned_at?->toIso8601String(),
            'driverAcceptedAt' => $this->driver_accepted_at?->toIso8601String(),
            'readyForPickupAt' => $this->ready_for_pickup_at?->toIso8601String(),
            'pickedUpAt' => $this->picked_up_at?->toIso8601String(),
            'onTheWayAt' => $this->on_the_way_at?->toIso8601String(),
            'deliveredAt' => $this->delivered_at?->toIso8601String(),
            'failedAt' => $this->failed_at?->toIso8601String(),
            'cancelledAt' => $this->cancelled_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
            'restaurant' => $this->whenLoaded('restaurant', fn () => $this->restaurant ? [
                'id' => $this->restaurant->id,
                'slug' => $this->restaurant->slug,
                'name' => $this->restaurant->name,
                'phone' => $this->restaurant->phone,
                'address' => $this->restaurant->address,
            ] : null),
            'zone' => $this->whenLoaded('zone', fn () => $this->zone ? [
                'id' => $this->zone->id,
                'name' => $this->zone->name,
                'nameKm' => $this->zone->name_km,
                'estimatedMinutes' => (int) $this->zone->estimated_minutes,
            ] : null),
            'driver' => $this->whenLoaded('driver', fn () => $this->driver ? [
                'id' => $this->driver->id,
                'name' => $this->driver->name,
                'phone' => $showDriverPhone ? $this->driver->phone : null,
                'vehicleType' => $this->relationLoaded('driverProfile') ? ($this->driverProfile?->vehicle_type?->value ?? (string) $this->driverProfile?->vehicle_type) : null,
                'vehiclePlate' => $this->relationLoaded('driverProfile') ? $this->driverProfile?->vehicle_plate : null,
                'availabilityStatus' => $this->relationLoaded('driverProfile') ? ($this->driverProfile?->availability_status?->value ?? null) : null,
                'currentLatitude' => ($status->allowsLocationTracking() && $this->relationLoaded('driverProfile')) ? $this->driverProfile?->current_latitude : null,
                'currentLongitude' => ($status->allowsLocationTracking() && $this->relationLoaded('driverProfile')) ? $this->driverProfile?->current_longitude : null,
                'lastLocationAt' => ($status->allowsLocationTracking() && $this->relationLoaded('driverProfile')) ? $this->driverProfile?->last_location_at?->toIso8601String() : null,
            ] : null),
            'order' => $this->whenLoaded('order', fn () => $this->order ? [
                'id' => $this->order->id,
                'number' => $this->order->order_number,
                'status' => $this->order->status instanceof OrderStatus ? $this->order->status->value : (string) $this->order->status,
                'paymentMethod' => $this->order->payment_method instanceof PaymentMethod ? $this->order->payment_method->value : (string) $this->order->payment_method,
                'paymentStatus' => $this->order->payment_status instanceof PaymentStatus ? $this->order->payment_status->value : (string) $this->order->payment_status,
                'total' => (float) $this->order->total,
                'paidAmount' => (float) ($this->order->paid_amount ?? 0),
                'placedAt' => $this->order->placed_at?->toIso8601String(),
                'items' => $this->order->relationLoaded('items') ? $this->order->items->map(static fn ($it): array => [
                    'id' => $it->id,
                    'foodName' => $it->food_name,
                    'quantity' => (int) $it->quantity,
                    'unitPrice' => (float) $it->unit_price,
                    'lineTotal' => (float) $it->line_total,
                    'note' => $it->note,
                ])->values()->all() : [],
            ] : null),
            'codCollection' => $this->whenLoaded('codCollection', fn () => $this->codCollection ? [
                'id' => $this->codCollection->id,
                'status' => $this->codCollection->status instanceof DeliveryCodStatus ? $this->codCollection->status->value : (string) $this->codCollection->status,
                'expectedAmount' => (float) $this->codCollection->expected_amount,
                'collectedAmount' => (float) $this->codCollection->collected_amount,
                'discrepancyAmount' => (float) $this->codCollection->discrepancy_amount,
                'collectedAt' => $this->codCollection->collected_at?->toIso8601String(),
                'settledAt' => $this->codCollection->settled_at?->toIso8601String(),
                'notes' => $this->codCollection->notes,
            ] : null),
            'statusHistories' => $this->whenLoaded('statusHistories', fn () => $this->statusHistories->map(static fn ($h): array => [
                'id' => $h->id,
                'fromStatus' => $h->from_status,
                'toStatus' => $h->to_status,
                'actorName' => $h->relationLoaded('actor') ? $h->actor?->name : null,
                'actorRole' => $h->actor_role,
                'note' => $h->note,
                'occurredAt' => $h->occurred_at?->toIso8601String(),
            ])->values()->all()),
            'assignments' => $this->whenLoaded('assignments', fn () => $this->assignments->map(static fn ($a): array => [
                'id' => $a->id,
                'driverUserId' => $a->driver_user_id,
                'driverName' => $a->relationLoaded('driver') ? $a->driver?->name : null,
                'assignedByName' => $a->relationLoaded('assignedBy') ? $a->assignedBy?->name : null,
                'assignmentMode' => $a->assignment_mode,
                'status' => $a->status instanceof DeliveryAssignmentStatus ? $a->status->value : (string) $a->status,
                'isCurrent' => (bool) $a->is_current,
                'rejectionReason' => $a->rejection_reason,
                'reassignedReason' => $a->reassigned_reason,
                'assignedAt' => $a->assigned_at?->toIso8601String(),
                'respondedAt' => $a->responded_at?->toIso8601String(),
                'completedAt' => $a->completed_at?->toIso8601String(),
            ])->values()->all()),
            'proofs' => $this->whenLoaded('proofs', fn () => $this->proofs->map(static fn ($p): array => [
                'id' => $p->id,
                'proofType' => $p->proof_type instanceof DeliveryProofType ? $p->proof_type->value : (string) $p->proof_type,
                'photoPath' => $p->photo_path,
                'recipientName' => $p->recipient_name,
                'signatureNote' => $p->signature_note,
                'pinVerified' => (bool) $p->pin_verified,
                'latitude' => $p->latitude,
                'longitude' => $p->longitude,
                'capturedAt' => $p->captured_at?->toIso8601String(),
            ])->values()->all()),
            'locations' => $this->whenLoaded('locations', fn () => $status->allowsLocationTracking() ? $this->locations->map(static fn ($l): array => [
                'latitude' => (float) $l->latitude,
                'longitude' => (float) $l->longitude,
                'recordedAt' => $l->recorded_at?->toIso8601String(),
            ])->values()->all() : []),
        ];
    }
}
