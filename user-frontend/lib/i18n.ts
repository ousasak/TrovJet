"use client";

import en from "@/lib/locales/en.json";
import km from "@/lib/locales/km.json";
import { useStore } from "@/lib/store";
import { preferencesStore } from "@/lib/stores";
import type { Locale, OrderStatus, PaymentMethod, PaymentStatus } from "@/types";

export type TranslationKey = keyof typeof en;

const dictionaries: Record<Locale, Record<TranslationKey, string>> = { en, km };

export function useLocale() {
  return useStore(preferencesStore).locale;
}

export function translate(
  locale: Locale,
  key: TranslationKey,
  vars?: Record<string, string | number>
): string {
  const template = dictionaries[locale][key] ?? dictionaries.en[key];
  if (!vars) return template;

  return Object.entries(vars).reduce(
    (result, [name, value]) => result.replaceAll(`{${name}}`, String(value)),
    template
  );
}

export function useT() {
  const locale = useLocale();
  return (key: TranslationKey, vars?: Record<string, string | number>) => translate(locale, key, vars);
}

export function translateOrderStatus(
  locale: Locale,
  status: OrderStatus,
  fulfilment?: "delivery" | "pickup"
): string {
  if (status === "READY" && fulfilment === "pickup") {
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
    PAID: "paymentStatusPaid",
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
