import type { UserRole } from "./auth";
import type { PaymentMethod } from "./settings";
import type { KitchenStatus } from "./pos";

export type PaymentStatus =
  | "UNPAID"
  | "PROCESSING"
  | "PARTIALLY_PAID"
  | "PAID"
  | "PARTIALLY_REFUNDED"
  | "REFUNDED"
  | "FAILED";
export type PaymentTransactionStatus =
  | "PENDING"
  | "PROCESSING"
  | "PAID"
  | "FAILED"
  | "VOIDED"
  | "PARTIALLY_REFUNDED"
  | "REFUNDED";
export type CashShiftStatus = "OPEN" | "CLOSED";
export type CashMovementType =
  | "CASH_IN"
  | "CASH_OUT"
  | "CASH_DEPOSIT"
  | "CASH_WITHDRAWAL"
  | "CASH_SALE"
  | "CASH_REFUND"
  | "ADJUSTMENT";
export type RefundRequestStatus =
  | "PENDING_APPROVAL"
  | "APPROVED"
  | "REJECTED"
  | "PROCESSING"
  | "COMPLETED"
  | "FAILED";
export type RefundType = "FULL" | "PARTIAL" | "VOID";

export type OrderStatus =
  | "PENDING"
  | "CONFIRMED"
  | "PREPARING"
  | "READY"
  | "OUT_FOR_DELIVERY"
  | "DELIVERED"
  | "CANCELLED";

export type OrderLine = {
  id?: number;
  key: string;
  foodId: string;
  name: string;
  emoji: string | null;
  imageUrl: string | null;
  unitPrice: number;
  quantity: number;
  lineTotal: number;
  selections: Array<{
    groupId: string;
    groupName: string;
    choiceId: string;
    choiceName: string;
    priceDelta: number;
  }>;
  addons: Array<{
    id: string;
    name: string;
    price: number;
  }>;
  note: string;
  isCancelled?: boolean;
  cancelledAt?: string | null;
  cancellationReason?: string | null;
};

export type AdminOrder = {
  id: string;
  number: string;
  restaurantSlug: string;
  restaurantName: string;
  restaurantEmoji: string | null;
  channel: string;
  diningSessionId?: number | null;
  sessionNumber?: string | null;
  diningTableId?: number | null;
  tableNumber?: string | null;
  originTableId?: number | null;
  originTableNumber?: string | null;
  orderRound?: number;
  customerName: string | null;
  customerPhone: string | null;
  customer?: {
    id: number;
    name: string;
    email: string;
    phone: string | null;
  } | null;
  lines: OrderLine[];
  summary: {
    subtotal: number;
    discount: number;
    deliveryFee: number;
    serviceFee: number;
    total: number;
  };
  paidAmount: number | null;
  changeAmount: number | null;
  refundedAmount?: number | null;
  outstandingBalance?: number;
  couponCode: string | null;
  fulfilment: "delivery" | "pickup" | "dine_in";
  paymentMethod: PaymentMethod | string;
  paymentStatus: PaymentStatus | string;
  paymentReference?: string | null;
  paymentVerifiedAt?: string | null;
  createdByUserId?: number | null;
  cashierId?: number | null;
  cashShiftId?: number | null;
  status: OrderStatus;
  kitchenStatus?: KitchenStatus | null;
  address: Record<string, unknown> | null;
  specialInstructions: string;
  cancellationReason?: string | null;
  createdAt: string | null;
  timeline: Array<{
    status: OrderStatus;
    note: string | null;
    at: string | null;
  }>;
  payments?: Array<{
    id: number;
    paymentNumber: string;
    method: PaymentMethod | string;
    provider: string;
    providerTransactionId: string | null;
    paymentReference: string | null;
    amount: number;
    tenderedAmount: number | null;
    changeAmount: number | null;
    currency: string;
    amountKhr: number | null;
    exchangeRate: number;
    status: PaymentTransactionStatus;
    refundedAmount: number;
    remainingRefundable: number;
    cashShiftId: number | null;
    cashierUserId: number | null;
    paidAt: string | null;
    verifiedAt: string | null;
  }>;
  refundRequests?: Array<{
    id: number;
    refundNumber: string;
    type: RefundType;
    method: PaymentMethod | string;
    amount: number;
    status: RefundRequestStatus;
    reason: string;
    createdAt: string | null;
  }>;
};

export type ActivityLogItem = {
  id: number;
  orderNumber: string | null;
  channel: string | null;
  status: OrderStatus;
  note: string | null;
  actorName: string | null;
  actorRole: UserRole | null;
  occurredAt: string | null;
};

export type OrderPaymentRecord = {
  id: number;
  paymentNumber: string;
  orderId: number;
  orderNumber: string | null;
  orderTotal: number | null;
  orderPaymentStatus: PaymentStatus | string | null;
  restaurantId: number;
  cashShiftId: number | null;
  shiftNumber: string | null;
  cashierUserId: number | null;
  cashierName: string | null;
  paymentMethod: PaymentMethod | string;
  provider: string;
  providerTransactionId: string | null;
  paymentReference: string | null;
  amount: number;
  tenderedAmount: number | null;
  changeAmount: number | null;
  currency: "USD" | "KHR" | string;
  exchangeRate: number;
  amountKhr: number | null;
  status: PaymentTransactionStatus;
  refundedAmount: number;
  remainingRefundable: number;
  qrPayload: string | null;
  providerExpiresAt: string | null;
  paidAt: string | null;
  verifiedAt: string | null;
  verifiedByUserId: number | null;
  verifiedByName: string | null;
  verificationNote: string | null;
  metadata: Record<string, unknown>;
  hasDiscrepancy: boolean;
  createdAt: string | null;
  events?: Array<{
    id: number;
    eventType: string;
    previousStatus: string | null;
    newStatus: string;
    provider: string | null;
    providerTransactionId: string | null;
    actorName: string | null;
    note: string | null;
    occurredAt: string | null;
  }>;
};

export type CashRegisterOption = {
  id: number;
  code: string;
  name: string;
  isActive?: boolean;
};

export type CashMovementRecord = {
  id: number;
  cashShiftId?: number;
  shiftNumber?: string | null;
  type: CashMovementType;
  amount: number;
  currency: "USD" | "KHR" | string;
  reason: string;
  reference: string | null;
  createdByName: string | null;
  approvedByName: string | null;
  occurredAt: string | null;
};

export type CashShiftRecord = {
  id: number;
  shiftNumber: string;
  restaurantId: number;
  register: CashRegisterOption | null;
  cashier: {
    id: number;
    name: string;
    email: string;
  } | null;
  status: CashShiftStatus;
  openingFloatUsd: number;
  openingFloatKhr: number;
  openingNotes: string | null;
  openedAt: string | null;
  openedByName: string | null;
  expectedCashUsd: number;
  expectedCashKhr: number;
  countedCashUsd: number | null;
  countedCashKhr: number | null;
  varianceUsd: number | null;
  varianceKhr: number | null;
  closingNotes: string | null;
  closedAt: string | null;
  closedByName: string | null;
  reviewedAt: string | null;
  reviewedByName: string | null;
  reviewNotes: string | null;
  metrics: {
    openingFloatUsd: number;
    openingFloatKhr: number;
    cashSalesUsd: number;
    cashSalesKhr: number;
    cashRefundsUsd: number;
    cashRefundsKhr: number;
    cashInUsd: number;
    cashInKhr: number;
    cashOutUsd: number;
    cashOutKhr: number;
    expectedCashUsd: number;
    expectedCashKhr: number;
    digitalPayments: Array<{ method: string; count: number; amountUsd: number }>;
    digitalCollectedUsd: number;
    pendingDigitalCount: number;
    pendingDigitalAmountUsd: number;
    orderCount: number;
    cancelledOrdersCount: number;
    splitPaymentOrdersCount: number;
    refundCount: number;
    shiftDurationMinutes: number;
  };
  movements?: CashMovementRecord[];
};

export type RefundRequestRecord = {
  id: number;
  refundNumber: string;
  orderId: number;
  orderNumber: string | null;
  orderTotal: number | null;
  orderPaymentStatus: PaymentStatus | string | null;
  restaurantId: number;
  orderPaymentId: number | null;
  originalPaymentNumber: string | null;
  refundType: RefundType;
  refundMethod: PaymentMethod | string;
  amount: number;
  currency: string;
  exchangeRate: number;
  reason: string;
  notes: string | null;
  supportingReference: string | null;
  refundItems: unknown[];
  status: RefundRequestStatus;
  requestedByUserId: number;
  requestedByName: string | null;
  approvedByUserId: number | null;
  approvedByName: string | null;
  approvedAt: string | null;
  rejectedByName: string | null;
  rejectedAt: string | null;
  rejectionReason: string | null;
  processedByName: string | null;
  processedAt: string | null;
  couponRestored: boolean;
  createdAt: string | null;
  transactions?: Array<{
    id: number;
    orderPaymentId: number;
    cashShiftId: number | null;
    refundMethod: PaymentMethod | string;
    provider: string | null;
    providerRefundId: string | null;
    amount: number;
    currency: string;
    amountKhr: number | null;
    status: "PENDING" | "PROCESSING" | "SUCCESS" | "FAILED";
    failureReason: string | null;
    processedAt: string | null;
  }>;
};

export type FinancialAuditLogItem = {
  id: number;
  action: string;
  entityType: string;
  entityId: string;
  previousState: Record<string, unknown> | null;
  newState: Record<string, unknown> | null;
  reason: string | null;
  requestReference: string | null;
  actorName: string | null;
  actorRole: UserRole | string | null;
  restaurantName: string | null;
  occurredAt: string | null;
};
