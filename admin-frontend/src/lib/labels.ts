import type { TranslationKey } from "@/lib/i18n";
import type {
  CashMovementType,
  CashShiftStatus,
  DiningSessionStatus,
  KitchenStatus,
  OrderStatus,
  PaymentMethod,
  PaymentStatus,
  PaymentTransactionStatus,
  RefundRequestStatus,
  ReservationSource,
  ReservationStatus,
  RestaurantStatus,
  SplitBillStatus,
  SplitBillType,
  StaffRole,
  TableShape,
  TableStatus,
  UserRole,
} from "@/types";

const RESTAURANT_STATUS_KEYS: Record<RestaurantStatus, TranslationKey> = {
  pending: "restaurants.statusPending",
  approved: "restaurants.statusApproved",
  rejected: "restaurants.statusRejected",
  suspended: "restaurants.statusSuspended",
};

const ORDER_STATUS_KEYS: Record<OrderStatus, TranslationKey> = {
  PENDING: "orders.statusPending",
  CONFIRMED: "orders.statusConfirmed",
  PREPARING: "orders.statusPreparing",
  READY: "orders.statusReady",
  OUT_FOR_DELIVERY: "orders.statusOutForDelivery",
  DELIVERED: "orders.statusDelivered",
  CANCELLED: "orders.statusCancelled",
};

const PAYMENT_STATUS_KEYS: Record<string, TranslationKey> = {
  PAID: "orders.paid",
  UNPAID: "orders.unpaid",
  PENDING: "orders.statusPending",
  PROCESSING: "orders.processingPayment",
  PARTIALLY_PAID: "orders.partiallyPaid",
  PARTIALLY_REFUNDED: "orders.partiallyRefunded",
  REFUNDED: "orders.refunded",
  FAILED: "orders.failedPayment",
  VOIDED: "orders.voided",
};

const KITCHEN_STATUS_KEYS: Record<KitchenStatus, TranslationKey> = {
  NEW: "kds.statusNew",
  ACCEPTED: "kds.statusAccepted",
  PREPARING: "kds.statusPreparing",
  READY: "kds.statusReady",
  SERVED: "kds.statusServed",
  CANCELLED: "kds.statusCancelled",
};

const SHIFT_STATUS_KEYS: Record<CashShiftStatus, TranslationKey> = {
  OPEN: "shifts.statusOpen",
  CLOSED: "shifts.statusClosed",
};

const MOVEMENT_TYPE_KEYS: Record<CashMovementType, TranslationKey> = {
  CASH_IN: "shifts.cashIn",
  CASH_OUT: "shifts.cashOut",
  CASH_DEPOSIT: "shifts.cashIn",
  CASH_WITHDRAWAL: "shifts.cashOut",
  CASH_SALE: "shifts.cashSales",
  CASH_REFUND: "shifts.cashRefunds",
  ADJUSTMENT: "common.edit",
};

const REFUND_STATUS_KEYS: Record<RefundRequestStatus, TranslationKey> = {
  PENDING_APPROVAL: "refunds.statusPending",
  APPROVED: "refunds.statusApproved",
  REJECTED: "refunds.statusRejected",
  PROCESSING: "refunds.statusProcessing",
  COMPLETED: "refunds.statusCompleted",
  FAILED: "refunds.statusFailed",
};

const PAYMENT_METHOD_KEYS: Record<PaymentMethod, TranslationKey> = {
  cash: "payment.cash",
  khqr: "payment.khqr",
  aba: "payment.aba",
  acleda: "payment.acleda",
  wing: "payment.wing",
};

const USER_ROLE_KEYS: Record<UserRole, TranslationKey> = {
  admin: "common.roleAdmin",
  restaurant_owner: "common.roleOwner",
  restaurant_staff: "common.roleStaff",
  driver: "common.roleDriver",
  customer: "common.roleCustomer",
};

export function restaurantStatusLabelKey(status: RestaurantStatus): TranslationKey {
  return RESTAURANT_STATUS_KEYS[status] ?? "restaurants.statusPending";
}

export function orderStatusLabelKey(status: OrderStatus): TranslationKey {
  return ORDER_STATUS_KEYS[status] ?? "orders.statusPending";
}

export function paymentStatusLabelKey(status: string): TranslationKey {
  return PAYMENT_STATUS_KEYS[status as PaymentStatus | PaymentTransactionStatus] ?? "orders.unpaid";
}

export function kitchenStatusLabelKey(status: string): TranslationKey {
  return KITCHEN_STATUS_KEYS[status as KitchenStatus] ?? "kds.statusNew";
}

export function shiftStatusLabelKey(status: string): TranslationKey {
  return SHIFT_STATUS_KEYS[status as CashShiftStatus] ?? "shifts.statusOpen";
}

export function movementTypeLabelKey(type: string): TranslationKey {
  return MOVEMENT_TYPE_KEYS[type as CashMovementType] ?? "shifts.cashIn";
}

export function refundStatusLabelKey(status: string): TranslationKey {
  return REFUND_STATUS_KEYS[status as RefundRequestStatus] ?? "refunds.statusPending";
}

export function paymentMethodLabelKey(method: string): TranslationKey {
  return PAYMENT_METHOD_KEYS[method as PaymentMethod] ?? "payment.cash";
}

export function userRoleLabelKey(role: UserRole): TranslationKey {
  return USER_ROLE_KEYS[role] ?? "common.roleCustomer";
}

const TABLE_STATUS_KEYS: Record<TableStatus, TranslationKey> = {
  AVAILABLE: "tables.available",
  RESERVED: "tables.reserved",
  OCCUPIED: "tables.occupied",
  BILL_REQUESTED: "tables.billRequested",
  WAITING_FOR_CLEANING: "tables.waitingCleaning",
  INACTIVE: "tables.inactive",
};

const TABLE_SHAPE_KEYS: Record<TableShape, TranslationKey> = {
  square: "tables.shapeSquare",
  round: "tables.shapeRound",
  rectangle: "tables.shapeRectangle",
  group: "tables.shapeGroup",
};

const SESSION_STATUS_KEYS: Record<DiningSessionStatus, TranslationKey> = {
  OPEN: "sessions.statusOpen",
  BILL_REQUESTED: "sessions.statusBillRequested",
  PAYMENT_PENDING: "sessions.statusPaymentPending",
  CLOSED: "sessions.statusClosed",
  CANCELLED: "sessions.statusCancelled",
  MERGED: "sessions.statusMerged",
};

const RESERVATION_STATUS_KEYS: Record<ReservationStatus, TranslationKey> = {
  PENDING: "reservations.statusPending",
  CONFIRMED: "reservations.statusConfirmed",
  CHECKED_IN: "reservations.statusCheckedIn",
  SEATED: "reservations.statusSeated",
  CANCELLED: "reservations.statusCancelled",
  NO_SHOW: "reservations.statusNoShow",
  COMPLETED: "reservations.statusCompleted",
};

const RESERVATION_SOURCE_KEYS: Record<ReservationSource, TranslationKey> = {
  phone: "reservations.sourcePhone",
  walk_in: "reservations.sourceWalkIn",
  staff: "reservations.sourceStaff",
  online: "reservations.sourceOnline",
};

const SPLIT_BILL_TYPE_KEYS: Record<SplitBillType, TranslationKey> = {
  EQUAL: "splitBills.typeEqual",
  BY_ITEMS: "splitBills.typeByItems",
  CUSTOM_AMOUNT: "splitBills.typeCustom",
  BY_GUEST: "splitBills.typeByGuest",
};

const SPLIT_BILL_STATUS_KEYS: Record<SplitBillStatus, TranslationKey> = {
  UNPAID: "orders.unpaid",
  PROCESSING: "orders.processingPayment",
  PARTIALLY_PAID: "orders.partiallyPaid",
  PAID: "orders.paid",
  VOIDED: "orders.voided",
};

const STAFF_ROLE_KEYS: Record<StaffRole, TranslationKey> = {
  waiter: "common.roleWaiter",
  cashier: "common.roleCashier",
  manager: "common.roleManager",
  kitchen: "common.roleKitchen",
  inventory_clerk: "common.roleInventoryClerk",
  accountant: "common.roleAccountant",
};

const STOCK_STATE_KEYS: Record<string, TranslationKey> = {
  IN_STOCK: "inv.stockIn",
  LOW_STOCK: "inv.stockLow",
  OUT_OF_STOCK: "inv.stockOut",
};

const PO_STATUS_KEYS: Record<string, TranslationKey> = {
  DRAFT: "po.statusDraft",
  SUBMITTED: "po.statusSubmitted",
  APPROVED: "po.statusApproved",
  PARTIALLY_RECEIVED: "po.statusPartial",
  RECEIVED: "po.statusReceived",
  REJECTED: "po.statusRejected",
  CANCELLED: "po.statusCancelled",
  CLOSED: "po.statusClosed",
};

const APPROVAL_STATUS_KEYS: Record<string, TranslationKey> = {
  DRAFT: "po.statusDraft",
  SUBMITTED: "po.statusSubmitted",
  APPROVED: "po.statusApproved",
  REJECTED: "po.statusRejected",
};

const STOCK_COUNT_STATUS_KEYS: Record<string, TranslationKey> = {
  DRAFT: "po.statusDraft",
  IN_PROGRESS: "count.statusInProgress",
  SUBMITTED: "po.statusSubmitted",
  APPROVED: "po.statusApproved",
  APPLIED: "count.statusApplied",
  REJECTED: "po.statusRejected",
};

const STOCK_TRANSFER_STATUS_KEYS: Record<string, TranslationKey> = {
  DRAFT: "po.statusDraft",
  SUBMITTED: "po.statusSubmitted",
  APPROVED: "po.statusApproved",
  DISPATCHED: "transfer.statusDispatched",
  RECEIVED: "po.statusReceived",
  CANCELLED: "po.statusCancelled",
};

const WASTE_CATEGORY_KEYS: Record<string, TranslationKey> = {
  SPOILAGE: "waste.catSpoilage",
  EXPIRED: "waste.catExpired",
  DAMAGED: "waste.catDamaged",
  OVERPRODUCTION: "waste.catOverproduction",
  PREP_LOSS: "waste.catPrepLoss",
  OTHER: "waste.catOther",
};

const TX_TYPE_KEYS: Record<string, TranslationKey> = {
  OPENING_STOCK: "tx.openingStock",
  PURCHASE_RECEIVED: "tx.purchaseReceived",
  RECIPE_CONSUMPTION: "tx.recipeConsumption",
  STOCK_ADJUSTMENT_IN: "tx.adjustmentIn",
  STOCK_ADJUSTMENT_OUT: "tx.adjustmentOut",
  WASTE: "tx.waste",
  EXPIRED_STOCK: "tx.expiredStock",
  RETURN_TO_SUPPLIER: "tx.returnToSupplier",
  STOCK_TRANSFER_IN: "tx.transferIn",
  STOCK_TRANSFER_OUT: "tx.transferOut",
  STOCK_COUNT_GAIN: "tx.countGain",
  STOCK_COUNT_LOSS: "tx.countLoss",
  RESERVATION: "tx.reservation",
  RESERVATION_RELEASE: "tx.reservationRelease",
  CONSUMPTION_REVERSAL: "tx.consumptionReversal",
};

export function stockStateLabelKey(state: string): TranslationKey {
  return STOCK_STATE_KEYS[state] ?? "inv.stockIn";
}

export function poStatusLabelKey(status: string): TranslationKey {
  return PO_STATUS_KEYS[status] ?? "po.statusDraft";
}

export function approvalStatusLabelKey(status: string): TranslationKey {
  return APPROVAL_STATUS_KEYS[status] ?? "po.statusDraft";
}

export function stockCountStatusLabelKey(status: string): TranslationKey {
  return STOCK_COUNT_STATUS_KEYS[status] ?? "po.statusDraft";
}

export function stockTransferStatusLabelKey(status: string): TranslationKey {
  return STOCK_TRANSFER_STATUS_KEYS[status] ?? "po.statusDraft";
}

export function wasteCategoryLabelKey(cat: string): TranslationKey {
  return WASTE_CATEGORY_KEYS[cat] ?? "waste.catOther";
}

export function inventoryTxTypeLabelKey(type: string): TranslationKey {
  return TX_TYPE_KEYS[type] ?? "tx.adjustmentIn";
}

export function tableStatusLabelKey(status: string): TranslationKey {
  return TABLE_STATUS_KEYS[status as TableStatus] ?? "tables.available";
}

export function tableShapeLabelKey(shape: string): TranslationKey {
  return TABLE_SHAPE_KEYS[shape as TableShape] ?? "tables.shapeSquare";
}

export function sessionStatusLabelKey(status: string): TranslationKey {
  return SESSION_STATUS_KEYS[status as DiningSessionStatus] ?? "sessions.statusOpen";
}

export function reservationStatusLabelKey(status: string): TranslationKey {
  return RESERVATION_STATUS_KEYS[status as ReservationStatus] ?? "reservations.statusPending";
}

export function reservationSourceLabelKey(source: string): TranslationKey {
  return RESERVATION_SOURCE_KEYS[source as ReservationSource] ?? "reservations.sourceStaff";
}

export function splitBillTypeLabelKey(type: string): TranslationKey {
  return SPLIT_BILL_TYPE_KEYS[type as SplitBillType] ?? "splitBills.typeEqual";
}

export function splitBillStatusLabelKey(status: string): TranslationKey {
  return SPLIT_BILL_STATUS_KEYS[status as SplitBillStatus] ?? "orders.unpaid";
}

export function staffRoleLabelKey(staffRole: string | null | undefined): TranslationKey {
  if (!staffRole) return "common.roleStaff";
  return STAFF_ROLE_KEYS[staffRole as StaffRole] ?? "common.roleStaff";
}

const DELIVERY_STATUS_KEYS: Record<string, TranslationKey> = {
  PENDING_ASSIGNMENT: "deliv.statusPendingAssignment",
  ASSIGNED: "deliv.statusAssigned",
  DRIVER_ACCEPTED: "deliv.statusDriverAccepted",
  PREPARING_FOR_PICKUP: "deliv.statusPreparingForPickup",
  READY_FOR_PICKUP: "deliv.statusReadyForPickup",
  PICKED_UP: "deliv.statusPickedUp",
  ON_THE_WAY: "deliv.statusOnTheWay",
  DELIVERED: "deliv.statusDelivered",
  ASSIGNMENT_FAILED: "deliv.statusAssignmentFailed",
  DRIVER_REJECTED: "deliv.statusDriverRejected",
  DELIVERY_FAILED: "deliv.statusDeliveryFailed",
  CUSTOMER_UNAVAILABLE: "deliv.statusCustomerUnavailable",
  DELIVERY_CANCELLED: "deliv.statusDeliveryCancelled",
  RETURNED_TO_RESTAURANT: "deliv.statusReturned",
};

export function deliveryStatusLabelKey(status: string): TranslationKey {
  return DELIVERY_STATUS_KEYS[status] ?? "deliv.statusPendingAssignment";
}

const DRIVER_AVAIL_KEYS: Record<string, TranslationKey> = {
  AVAILABLE: "drv.availAvailable",
  BUSY: "drv.availBusy",
  ON_BREAK: "drv.availOnBreak",
  OFFLINE: "drv.availOffline",
  SUSPENDED: "drv.availSuspended",
};

export function driverAvailabilityLabelKey(status: string): TranslationKey {
  return DRIVER_AVAIL_KEYS[status] ?? "drv.availOffline";
}
