import type { TranslationKey } from "@/lib/i18n";
import type { OrderStatus, PaymentMethod, PaymentStatus, RestaurantStatus, UserRole } from "@/types";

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

const PAYMENT_STATUS_KEYS: Record<PaymentStatus, TranslationKey> = {
  PAID: "orders.paid",
  UNPAID: "orders.unpaid",
  REFUNDED: "orders.refunded",
  FAILED: "orders.failedPayment",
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
  customer: "common.roleCustomer",
};

export function restaurantStatusLabelKey(status: RestaurantStatus): TranslationKey {
  return RESTAURANT_STATUS_KEYS[status] ?? "restaurants.statusPending";
}

export function orderStatusLabelKey(status: OrderStatus): TranslationKey {
  return ORDER_STATUS_KEYS[status] ?? "orders.statusPending";
}

export function paymentStatusLabelKey(status: string): TranslationKey {
  return PAYMENT_STATUS_KEYS[status as PaymentStatus] ?? "orders.unpaid";
}

export function paymentMethodLabelKey(method: string): TranslationKey {
  return PAYMENT_METHOD_KEYS[method as PaymentMethod] ?? "payment.cash";
}

export function userRoleLabelKey(role: UserRole): TranslationKey {
  return USER_ROLE_KEYS[role] ?? "common.roleCustomer";
}
