"use client";

import { useExchangeRate } from "@/components/providers";
import { appConfig } from "@/lib/config";
import { useStore } from "@/lib/store";
import { preferencesStore } from "@/lib/stores";
import type { Currency } from "@/types";

export function formatMoney(usd: number, currency: Currency, khrRate = appConfig.khrPerUsd) {
  if (currency === "KHR") {
    const riel = Math.round((usd * khrRate) / 100) * 100;
    return `៛${riel.toLocaleString("en-US")}`;
  }
  return `$${usd.toFixed(2)}`;
}

export function useMoney(overrideRate?: number) {
  const { currency } = useStore(preferencesStore);
  const bootstrapRate = useExchangeRate();
  const effectiveRate = overrideRate && overrideRate > 0 ? overrideRate : bootstrapRate;
  return (usd: number) => formatMoney(usd, currency, effectiveRate);
}
