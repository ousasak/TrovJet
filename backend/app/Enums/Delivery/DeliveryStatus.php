<?php

namespace App\Enums\Delivery;

enum DeliveryStatus: string
{
    case PendingAssignment = 'PENDING_ASSIGNMENT';
    case Assigned = 'ASSIGNED';
    case DriverAccepted = 'DRIVER_ACCEPTED';
    case PreparingForPickup = 'PREPARING_FOR_PICKUP';
    case ReadyForPickup = 'READY_FOR_PICKUP';
    case PickedUp = 'PICKED_UP';
    case OnTheWay = 'ON_THE_WAY';
    case Delivered = 'DELIVERED';
    case AssignmentFailed = 'ASSIGNMENT_FAILED';
    case DriverRejected = 'DRIVER_REJECTED';
    case DeliveryFailed = 'DELIVERY_FAILED';
    case CustomerUnavailable = 'CUSTOMER_UNAVAILABLE';
    case DeliveryCancelled = 'DELIVERY_CANCELLED';
    case ReturnedToRestaurant = 'RETURNED_TO_RESTAURANT';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }

    /**
     * @return list<self>
     */
    public static function activeDriverStatuses(): array
    {
        return [
            self::Assigned,
            self::DriverAccepted,
            self::PreparingForPickup,
            self::ReadyForPickup,
            self::PickedUp,
            self::OnTheWay,
        ];
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Delivered,
            self::DeliveryCancelled,
            self::ReturnedToRestaurant,
        ], true);
    }

    public function allowsLocationTracking(): bool
    {
        return in_array($this, [
            self::DriverAccepted,
            self::PreparingForPickup,
            self::ReadyForPickup,
            self::PickedUp,
            self::OnTheWay,
        ], true);
    }

    public function canTransitionTo(self $next): bool
    {
        if ($this === $next) {
            return true;
        }

        return match ($this) {
            self::PendingAssignment,
            self::AssignmentFailed,
            self::DriverRejected => in_array($next, [
                self::Assigned,
                self::PreparingForPickup,
                self::ReadyForPickup,
                self::AssignmentFailed,
                self::DeliveryCancelled,
            ], true),
            self::Assigned => in_array($next, [
                self::PendingAssignment,
                self::Assigned,
                self::DriverAccepted,
                self::DriverRejected,
                self::PreparingForPickup,
                self::ReadyForPickup,
                self::DeliveryCancelled,
            ], true),
            self::DriverAccepted => in_array($next, [
                self::Assigned,
                self::PreparingForPickup,
                self::ReadyForPickup,
                self::PickedUp,
                self::DriverRejected,
                self::DeliveryCancelled,
            ], true),
            self::PreparingForPickup => in_array($next, [
                self::Assigned,
                self::DriverAccepted,
                self::ReadyForPickup,
                self::PickedUp,
                self::DeliveryCancelled,
            ], true),
            self::ReadyForPickup => in_array($next, [
                self::Assigned,
                self::DriverAccepted,
                self::PickedUp,
                self::OnTheWay,
                self::DeliveryCancelled,
            ], true),
            self::PickedUp => in_array($next, [
                self::OnTheWay,
                self::Delivered,
                self::CustomerUnavailable,
                self::DeliveryFailed,
                self::ReturnedToRestaurant,
            ], true),
            self::OnTheWay => in_array($next, [
                self::Delivered,
                self::CustomerUnavailable,
                self::DeliveryFailed,
                self::ReturnedToRestaurant,
            ], true),
            self::CustomerUnavailable,
            self::DeliveryFailed => in_array($next, [
                self::Assigned,
                self::OnTheWay,
                self::Delivered,
                self::ReturnedToRestaurant,
                self::DeliveryCancelled,
            ], true),
            self::Delivered,
            self::DeliveryCancelled,
            self::ReturnedToRestaurant => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::PendingAssignment => 'Pending assignment',
            self::Assigned => 'Driver assigned',
            self::DriverAccepted => 'Driver accepted',
            self::PreparingForPickup => 'Preparing for pickup',
            self::ReadyForPickup => 'Ready for pickup',
            self::PickedUp => 'Picked up',
            self::OnTheWay => 'On the way',
            self::Delivered => 'Delivered',
            self::AssignmentFailed => 'Assignment failed',
            self::DriverRejected => 'Driver rejected',
            self::DeliveryFailed => 'Delivery failed',
            self::CustomerUnavailable => 'Customer unavailable',
            self::DeliveryCancelled => 'Delivery cancelled',
            self::ReturnedToRestaurant => 'Returned to restaurant',
        };
    }
}
