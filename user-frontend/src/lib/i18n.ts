import kmAccount from "../locales/km/account.json" with { type: "json" };
import kmAuth from "../locales/km/auth.json" with { type: "json" };
import kmCommon from "../locales/km/common.json" with { type: "json" };
import kmMarketplace from "../locales/km/marketplace.json" with { type: "json" };
import kmOrders from "../locales/km/orders.json" with { type: "json" };

import enAccount from "../locales/en/account.json" with { type: "json" };
import enAuth from "../locales/en/auth.json" with { type: "json" };
import enCommon from "../locales/en/common.json" with { type: "json" };
import enMarketplace from "../locales/en/marketplace.json" with { type: "json" };
import enOrders from "../locales/en/orders.json" with { type: "json" };

import type { Locale, PaymentMethod, PaymentStatus } from "../types/api.ts";
import type { OrderStatus } from "../types/orders.ts";

export type { Locale };

const en = {
  ...enCommon,
  ...enAuth,
  ...enMarketplace,
  ...enOrders,
  ...enAccount,
} as const;

export type TranslationKey = keyof typeof en;

const km: Record<TranslationKey, string> = {
  ...kmCommon,
  ...kmAuth,
  ...kmMarketplace,
  ...kmOrders,
  ...kmAccount,
};

export const translations: Record<Locale, Record<TranslationKey, string>> = { en, km };

export function translate(
  locale: Locale,
  key: TranslationKey,
  vars?: Record<string, string | number>
): string {
  const template = translations[locale]?.[key] ?? translations.en[key];
  if (!vars) return template;

  return Object.entries(vars).reduce(
    (result, [name, value]) => result.replaceAll(`{${name}}`, String(value)),
    template
  );
}

export function translateOrderStatus(
  locale: Locale,
  status: OrderStatus,
  fulfilment?: "delivery" | "pickup" | "dine_in"
): string {
  if (status === "READY" && (fulfilment === "pickup" || fulfilment === "dine_in")) {
    return translate(locale, "statusReadyPickup");
  }

  const map: Record<OrderStatus, TranslationKey> = {
    PENDING: "statusPending",
    CONFIRMED: "statusConfirmed",
    PREPARING: "statusPreparing",
    READY: "statusReady",
    OUT_FOR_DELIVERY: "statusOutForDelivery",
    DELIVERED: "statusDelivered",
    CANCELLED: "statusCancelled",
  };
  return translate(locale, map[status] ?? "statusPending");
}

export function translatePaymentStatus(locale: Locale, status: PaymentStatus): string {
  const map: Record<PaymentStatus, TranslationKey> = {
    UNPAID: "paymentStatusUnpaid",
    PROCESSING: "paymentStatusProcessing",
    PARTIALLY_PAID: "paymentStatusPartiallyPaid",
    PAID: "paymentStatusPaid",
    PARTIALLY_REFUNDED: "paymentStatusPartiallyRefunded",
    REFUNDED: "paymentStatusRefunded",
    FAILED: "paymentStatusFailed",
  };
  return translate(locale, map[status] ?? "paymentStatusUnpaid");
}

export function translatePaymentMethod(locale: Locale, method: PaymentMethod): string {
  const map: Record<PaymentMethod, TranslationKey> = {
    cash: "paymentCashLabel",
    khqr: "paymentKhqrLabel",
    aba: "paymentAbaLabel",
    acleda: "paymentAcledaLabel",
    wing: "paymentWingLabel",
  };
  return translate(locale, map[method] ?? "paymentCashLabel");
}

export function translateDeliveryStatus(locale: Locale, status: string): string {
  const map: Record<string, TranslationKey> = {
    PENDING_DISPATCH: "deliveryStatusPendingDispatch",
    ASSIGNED: "deliveryStatusAssigned",
    DRIVER_ACCEPTED: "deliveryStatusDriverAccepted",
    PREPARING_FOR_PICKUP: "deliveryStatusPreparingForPickup",
    READY_FOR_PICKUP: "deliveryStatusReadyForPickup",
    PICKED_UP: "deliveryStatusPickedUp",
    ON_THE_WAY: "deliveryStatusOnTheWay",
    DELIVERED: "deliveryStatusDelivered",
    FAILED: "deliveryStatusFailed",
    CANCELLED: "deliveryStatusCancelled",
  };
  const key = map[status.toUpperCase()];
  return key ? translate(locale, key) : status;
}

export function translateVehicleType(locale: Locale, vehicleType: string | null | undefined): string {
  if (!vehicleType) return "—";
  const map: Record<string, TranslationKey> = {
    motorbike: "vehicleMotorcycle",
    motorcycle: "vehicleMotorcycle",
    bicycle: "vehicleBicycle",
    car: "vehicleCar",
    van: "vehicleVan",
    other: "vehicleOther",
    walker: "vehicleWalker",
  };
  const key = map[vehicleType.toLowerCase()];
  return key ? translate(locale, key) : vehicleType;
}

export function translateLoyaltyTxType(locale: Locale, txType: string): string {
  const map: Record<string, TranslationKey> = {
    EARNED: "loyaltyTxEarned",
    REDEEMED: "loyaltyTxRedeemed",
    REVERSED: "loyaltyTxReversed",
    EXPIRED: "loyaltyTxExpired",
    ADJUSTED: "loyaltyTxAdjusted",
    BONUS: "loyaltyTxBonus",
  };
  const key = map[txType.toUpperCase()];
  return key ? translate(locale, key) : txType;
}

export function translateRedemptionStatus(locale: Locale, status: string): string {
  const map: Record<string, TranslationKey> = {
    RESERVED: "redemptionStatusReserved",
    APPLIED: "redemptionStatusApplied",
    CANCELLED: "redemptionStatusCancelled",
    EXPIRED: "redemptionStatusExpired",
  };
  const key = map[status.toUpperCase()];
  return key ? translate(locale, key) : status;
}
