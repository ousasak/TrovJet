import type { StaffRole, UserRole } from "./auth";
import type { AdminOrder, OrderPaymentRecord, OrderStatus, PaymentStatus } from "./orders";
import type { KitchenStatus } from "./pos";
import type { PaymentMethod } from "./settings";

export type TableShape = "square" | "round" | "rectangle" | "group";
export type TableStatus =
  | "AVAILABLE"
  | "RESERVED"
  | "OCCUPIED"
  | "BILL_REQUESTED"
  | "WAITING_FOR_CLEANING"
  | "INACTIVE";
export type DiningSessionStatus =
  | "OPEN"
  | "BILL_REQUESTED"
  | "PAYMENT_PENDING"
  | "CLOSED"
  | "CANCELLED"
  | "MERGED";
export type ReservationStatus =
  | "PENDING"
  | "CONFIRMED"
  | "CHECKED_IN"
  | "SEATED"
  | "CANCELLED"
  | "NO_SHOW"
  | "COMPLETED";
export type ReservationSource = "walk_in" | "phone" | "staff" | "online";
export type SplitBillType = "EQUAL" | "BY_ITEMS" | "CUSTOM_AMOUNT" | "BY_GUEST";
export type SplitBillStatus = "UNPAID" | "PROCESSING" | "PARTIALLY_PAID" | "PAID" | "VOIDED";

export type RestaurantFloor = {
  id: number;
  restaurantId: number;
  name: string;
  nameKm: string | null;
  description: string | null;
  sortOrder: number;
  isActive: boolean;
  tablesCount: number;
  availableCount: number;
  occupiedCount: number;
  createdAt: string | null;
};

export type TableSessionSummary = {
  id: number;
  sessionNumber: string;
  status: DiningSessionStatus;
  guestCount: number;
  waiterUserId: number | null;
  waiterName: string | null;
  customerName: string | null;
  startedAt: string | null;
  elapsedMinutes: number;
  ordersCount: number;
  total: number;
  paidAmount: number;
  outstandingBalance: number;
  mergedTableNumbers: string[];
};

export type DiningTableRecord = {
  id: number;
  restaurantId: number;
  floorId: number;
  floorName: string | null;
  floorNameKm: string | null;
  tableNumber: string;
  displayLabel: string | null;
  capacity: number;
  shape: TableShape;
  status: TableStatus;
  positionX: number;
  positionY: number;
  width: number;
  height: number;
  rotation: number;
  isActive: boolean;
  notes: string | null;
  qrToken: string | null;
  currentSessionId: number | null;
  currentSession: TableSessionSummary | null;
  statusHistories?: Array<{
    id: number;
    previousStatus: string | null;
    newStatus: string;
    changedByName: string | null;
    reason: string | null;
    occurredAt: string | null;
  }>;
  reservations?: TableReservationRecord[];
  createdAt: string | null;
  updatedAt: string | null;
};

export type TablesSummaryStats = {
  totalTables: number;
  availableTables: number;
  occupiedTables: number;
  billRequestedTables: number;
  reservedTables: number;
  waitingForCleaningTables: number;
  inactiveTables: number;
  activeSessions: number;
  currentGuests: number;
};

export type TablesBoardResponse = {
  restaurantId: number;
  restaurantSlug: string;
  floors: RestaurantFloor[];
  tables: DiningTableRecord[];
  summary: TablesSummaryStats;
  sync: {
    mode: "websocket" | "polling";
    broadcastDriver: string;
    pollIntervalMs: number;
    serverTime: string;
  };
};

export type SplitBillItemRecord = {
  id: number;
  orderId: number;
  orderItemId: number;
  foodName: string | null;
  quantity: number;
  unitPrice: number;
  grossAmount: number;
  discountAmount: number;
  taxAmount: number;
  netAmount: number;
};

export type SplitBillRecord = {
  id: number;
  billNumber: string;
  restaurantId: number;
  diningSessionId: number;
  sessionNumber: string | null;
  tableNumber: string | null;
  splitType: SplitBillType;
  splitIndex: number;
  label: string;
  guestName: string | null;
  subtotal: number;
  discount: number;
  taxAmount: number;
  serviceCharge: number;
  totalAmount: number;
  paidAmount: number;
  remainingBalance: number;
  status: SplitBillStatus;
  notes: string | null;
  paidAt: string | null;
  createdAt: string | null;
  items?: SplitBillItemRecord[];
  payments?: OrderPaymentRecord[];
};

export type TableTransferRecord = {
  id: number;
  diningSessionId: number;
  sessionNumber: string | null;
  fromTableId: number;
  fromTableNumber: string | null;
  toTableId: number;
  toTableNumber: string | null;
  transferredByName: string | null;
  reason: string;
  transferredAt: string | null;
};

export type TableMergeRecord = {
  id: number;
  primarySessionId: number;
  primarySessionNumber: string | null;
  primaryTableId: number;
  primaryTableNumber: string | null;
  secondaryTableIds: number[];
  absorbedSessionIds: number[];
  mergedByName: string | null;
  reason: string;
  details: Record<string, unknown>;
  mergedAt: string | null;
};

export type DiningSessionRecord = {
  id: number;
  sessionNumber: string;
  restaurantId: number;
  primaryTableId: number;
  primaryTableNumber: string | null;
  primaryFloorName: string | null;
  tableLabel: string;
  tableNumbers: string[];
  reservationId: number | null;
  reservationNumber: string | null;
  guestCount: number;
  waiterUserId: number | null;
  waiterName: string | null;
  customerUserId: number | null;
  customerName: string | null;
  customerPhone: string | null;
  status: DiningSessionStatus;
  startedByName: string | null;
  startedAt: string | null;
  billRequestedAt: string | null;
  closedByName: string | null;
  closedAt: string | null;
  closeOverrideReason: string | null;
  notes: string | null;
  mergedIntoSessionId: number | null;
  elapsedMinutes: number;
  ordersCount: number;
  financials: {
    subtotal: number;
    discount: number;
    total: number;
    paidAmount: number;
    refundedAmount: number;
    outstandingBalance: number;
  };
  tables?: Array<{
    id: number;
    tableId: number;
    tableNumber: string | null;
    floorName: string | null;
    isPrimary: boolean;
    status: string;
    attachedAt: string | null;
    detachedAt: string | null;
    notes: string | null;
  }>;
  orders?: AdminOrder[];
  payments?: OrderPaymentRecord[];
  splitBills?: SplitBillRecord[];
  transfers?: TableTransferRecord[];
  merges?: TableMergeRecord[];
};

export type DiningSessionBill = {
  sessionId: number;
  sessionNumber: string;
  status: DiningSessionStatus;
  restaurant: {
    name: string;
    phone: string | null;
    address: string | null;
    paymentMethods: PaymentMethod[];
  };
  tableNumber: string | null;
  tableLabel: string;
  guestCount: number;
  waiterName: string | null;
  customerName: string | null;
  startedAt: string | null;
  billRequestedAt: string | null;
  closedAt: string | null;
  exchangeRate: number;
  financials: {
    subtotal: number;
    discount: number;
    total: number;
    paidAmount: number;
    refundedAmount: number;
    outstandingBalance: number;
    totalKhr: number;
    outstandingKhr: number;
  };
  orders: Array<{
    id: number;
    orderNumber: string;
    orderRound: number;
    status: OrderStatus;
    paymentStatus: PaymentStatus;
    subtotal: number;
    discount: number;
    total: number;
    paidAmount: number;
    outstandingBalance: number;
    placedAt: string | null;
    items: Array<{
      id: number;
      orderId: number;
      foodName: string;
      quantity: number;
      unitPrice: number;
      lineTotal: number;
      netTotal: number;
      discountAllocated: number;
      selections: Array<{ groupId: string; groupName: string; choiceId: string; choiceName: string; priceDelta: number }>;
      addons: Array<{ id: string; name: string; price: number }>;
      note: string;
      isCancelled: boolean;
      kitchenStatus: KitchenStatus | null;
    }>;
  }>;
  payments: OrderPaymentRecord[];
  splitBills: SplitBillRecord[];
};

export type TableReservationRecord = {
  id: number;
  reservationNumber: string;
  restaurantId: number;
  diningTableId: number | null;
  tableNumber: string | null;
  floorName: string | null;
  tableIds: number[];
  diningSessionId: number | null;
  sessionNumber: string | null;
  customerUserId: number | null;
  customerName: string;
  customerPhone: string;
  guestCount: number;
  reservationDate: string;
  startTime: string;
  durationMinutes: number;
  startsAt: string | null;
  endsAt: string | null;
  status: ReservationStatus;
  source: ReservationSource;
  specialRequests: string | null;
  notes: string | null;
  createdByName: string | null;
  confirmedAt: string | null;
  checkedInAt: string | null;
  seatedAt: string | null;
  cancelledAt: string | null;
  cancellationReason: string | null;
  completedAt: string | null;
  createdAt: string | null;
};

export type WaiterStaffMember = {
  id: number;
  name: string;
  email: string;
  role: UserRole;
  staffRole: StaffRole | null;
};

export type WaiterOverviewResponse = {
  floors: RestaurantFloor[];
  tables: DiningTableRecord[];
  summary: TablesSummaryStats;
  mySessions: DiningSessionRecord[];
  activeSessions: DiningSessionRecord[];
  sync: {
    mode: "websocket" | "polling";
    broadcastDriver: string;
    pollIntervalMs: number;
    serverTime: string;
  };
};
