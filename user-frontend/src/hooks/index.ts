"use client";

import { useExchangeRate } from "@/components/providers/providers";
import { formatMoney } from "@/lib/format";
import { translate, type TranslationKey } from "@/lib/i18n";
import { useStore } from "@/lib/store";
import { preferencesStore } from "@/stores/preferences-store";

export { useStore } from "@/lib/store";

export function useLocale() {
  return useStore(preferencesStore).locale;
}

export function useT() {
  const locale = useLocale();
  return (key: TranslationKey, vars?: Record<string, string | number>) =>
    translate(locale, key, vars);
}

export function useMoney(overrideRate?: number) {
  const { currency } = useStore(preferencesStore);
  const bootstrapRate = useExchangeRate();
  const effectiveRate = overrideRate && overrideRate > 0 ? overrideRate : bootstrapRate;
  return (usd: number) => formatMoney(usd, currency, effectiveRate);
}
