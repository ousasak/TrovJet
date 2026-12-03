export type DeliveryStatus =
  | "PENDING_ASSIGNMENT"
  | "ASSIGNED"
  | "DRIVER_ACCEPTED"
  | "PREPARING_FOR_PICKUP"
  | "READY_FOR_PICKUP"
  | "PICKED_UP"
  | "ON_THE_WAY"
  | "DELIVERED"
  | "ASSIGNMENT_FAILED"
  | "DRIVER_REJECTED"
  | "DELIVERY_FAILED"
  | "CUSTOMER_UNAVAILABLE"
  | "DELIVERY_CANCELLED"
  | "RETURNED_TO_RESTAURANT";

export type DriverAvailabilityStatus =
  | "AVAILABLE"
  | "BUSY"
  | "ON_BREAK"
  | "OFFLINE"
  | "SUSPENDED";

export type DriverVehicleType = "MOTORBIKE" | "BICYCLE" | "CAR" | "VAN" | "OTHER";

export type DeliveryZoneRecord = {
  id: number;
  restaurantId: number;
  restaurantSlug?: string | null;
  restaurantName?: string | null;
  code: string | null;
  name: string;
  nameKm: string | null;
  description: string | null;
  provinces: string[];
  cities: string[];
  districts: string[];
  communes: string[];
  centerLatitude: number | null;
  centerLongitude: number | null;
  maxRadiusKm: number | null;
  feeType: "FIXED" | "DISTANCE_TIERED" | "ORDER_THRESHOLD";
  deliveryFee: number;
  freeDeliveryThreshold: number | null;
  minimumOrderAmount: number;
  distanceFeePerKm: number;
  baseDistanceKm: number;
  estimatedMinutes: number;
  priority: number;
  isActive: boolean;
  createdAt: string | null;
};

export type DriverProfileRecord = {
  id: number;
  userId: number;
  restaurantId: number | null;
  restaurantSlug?: string | null;
  restaurantName?: string | null;
  name: string;
  email: string;
  phone: string | null;
  vehicleType: DriverVehicleType;
  vehiclePlate: string | null;
  licenseNumber: string | null;
  availabilityStatus: DriverAvailabilityStatus;
  isActive: boolean;
  maxConcurrentDeliveries: number;
  currentLatitude: number | null;
  currentLongitude: number | null;
  lastLocationAt: string | null;
  emergencyContact: string | null;
  notes: string | null;
  activeDeliveriesCount?: number | null;
  deliveredCount?: number | null;
  failedCount?: number | null;
  createdAt: string | null;
};

export type DriverMetrics = {
  driverProfileId: number;
  driverUserId: number;
  driverName: string | null;
  range: { from: string; to: string };
  totalAssignments: number;
  acceptedAssignments: number;
  rejectedAssignments: number;
  activeDeliveries: number;
  deliveredCount: number;
  failedCount: number;
  completionRatePercent: number;
  rejectionRatePercent: number;
  averageAssignmentToDeliveryMinutes: number | null;
  averageTransitMinutes: number | null;
  codExpectedTotal: number;
  codCollectedTotal: number;
  codDiscrepancyTotal: number;
};

export type DeliveryRecord = {
  id: number;
  restaurantId: number;
  orderId: number;
  orderNumber: string | null;
  trackingCode: string;
  status: DeliveryStatus;
  statusLabel: string;
  deliveryFee: number;
  estimatedMinutes: number | null;
  estimatedDeliveryAt: string | null;
  customerName: string | null;
  customerPhone: string | null;
  deliveryAddress: Record<string, string | number | null | undefined> | null;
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
  createdAt: string | null;
  restaurant?: {
    id: number;
    slug: string;
    name: string;
    phone?: string | null;
    address?: string | null;
  } | null;
  zone?: {
    id: number;
    name: string;
    nameKm: string | null;
    estimatedMinutes: number;
  } | null;
  driver?: {
    id: number;
    name: string;
    phone: string | null;
    vehicleType?: string | null;
    vehiclePlate?: string | null;
    availabilityStatus?: string | null;
    currentLatitude?: number | null;
    currentLongitude?: number | null;
    lastLocationAt?: string | null;
  } | null;
  order?: {
    id: number;
    number: string;
    status: string;
    paymentMethod: string;
    paymentStatus: string;
    total: number;
    paidAmount: number;
    placedAt: string | null;
    items?: Array<{
      id: number;
      foodName: string;
      quantity: number;
      unitPrice: number;
      lineTotal: number;
      note?: string | null;
    }>;
  } | null;
  codCollection?: {
    id: number;
    status: string;
    expectedAmount: number;
    collectedAmount: number;
    discrepancyAmount: number;
    collectedAt: string | null;
    settledAt: string | null;
    notes?: string | null;
  } | null;
  statusHistories?: Array<{
    id: number;
    fromStatus: string | null;
    toStatus: string;
    actorName: string | null;
    actorRole: string | null;
    note: string | null;
    occurredAt: string | null;
  }>;
  assignments?: Array<{
    id: number;
    driverUserId: number;
    driverName: string | null;
    assignedByName: string | null;
    assignmentMode: string;
    status: string;
    isCurrent: boolean;
    rejectionReason: string | null;
    reassignedReason: string | null;
    assignedAt: string | null;
    respondedAt: string | null;
    completedAt: string | null;
  }>;
  proofs?: Array<{
    id: number;
    proofType: string;
    photoPath: string | null;
    recipientName: string | null;
    signatureNote: string | null;
    pinVerified: boolean;
    latitude: number | null;
    longitude: number | null;
    capturedAt: string | null;
  }>;
  locations?: Array<{
    latitude: number;
    longitude: number;
    recordedAt: string | null;
  }>;
};
