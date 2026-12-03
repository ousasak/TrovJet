import type { Address } from "./cart";

export type DeliveryZone = {
  id: number;
  restaurantId: number;
  restaurantSlug?: string | null;
  restaurantName?: string | null;
  code: string;
  name: string;
  nameKm: string | null;
  description: string | null;
  feeType: string;
  deliveryFee: number;
  freeDeliveryThreshold: number | null;
  minimumOrderAmount: number;
  estimatedMinutes: number;
  isActive: boolean;
};

export type DeliveryZoneCheckResult = {
  eligible: boolean;
  reason: string | null;
  message: string | null;
  deliveryFee: number;
  minimumOrder: number;
  belowMinimumOrder: boolean;
  estimatedMinutes: number;
  distanceKm: number | null;
  zone: {
    id: number;
    name: string;
    nameKm: string | null;
    freeDeliveryThreshold: number | null;
  } | null;
};

export type CustomerDeliveryTracking = {
  id: number;
  restaurantId: number;
  orderId: number;
  orderNumber: string | null;
  trackingCode: string;
  status: string;
  statusLabel: string;
  deliveryFee: number;
  estimatedMinutes: number | null;
  estimatedDeliveryAt: string | null;
  deliveryAddress: Partial<Address> | null;
  deliveryNotes: string | null;
  failureReason: string | null;
  assignedAt: string | null;
  driverAcceptedAt: string | null;
  readyForPickupAt: string | null;
  pickedUpAt: string | null;
  onTheWayAt: string | null;
  deliveredAt: string | null;
  failedAt: string | null;
  cancelledAt: string | null;
  zone: {
    id: number;
    name: string;
    nameKm: string | null;
    estimatedMinutes: number;
  } | null;
  driver: {
    id: number;
    name: string;
    phone: string | null;
    vehicleType: string | null;
    vehiclePlate: string | null;
    availabilityStatus: string | null;
    currentLatitude: number | null;
    currentLongitude: number | null;
    lastLocationAt: string | null;
  } | null;
  statusHistories: Array<{
    id: number;
    fromStatus: string | null;
    toStatus: string;
    actorName: string | null;
    actorRole: string | null;
    note: string | null;
    occurredAt: string | null;
  }>;
  proofs: Array<{
    id: number;
    proofType: string;
    photoPath: string | null;
    recipientName: string | null;
    signatureNote: string | null;
    pinVerified: boolean;
    capturedAt: string | null;
  }>;
};
