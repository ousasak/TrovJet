"use client";

import { useExchangeRate } from "@/components/providers/providers";
import { useT } from "@/hooks";
import { formatMoney } from "@/lib/format";
import { useStore } from "@/hooks";
import { preferencesStore } from "@/stores/preferences-store";
import { cn } from "@/lib/utils";
import type { Currency, Locale } from "@/types";

function Choice<T extends string>({
  value,
  current,
  onSelect,
  label,
  hint,
}: {
  value: T;
  current: T;
  onSelect: (value: T) => void;
  label: string;
  hint: string;
}) {
  return (
    <button
      type="button"
      aria-pressed={current === value}
      onClick={() => onSelect(value)}
      className={cn(
        "flex-1 rounded-2xl border p-4 text-left",
        current === value ? "border-primary bg-primary-soft" : "border-border hover:border-primary"
      )}
    >
      <span className="block font-semibold">{label}</span>
      <span className="text-sm text-muted">{hint}</span>
    </button>
  );
}

export function SettingsView() {
  const t = useT();
  const exchangeRate = useExchangeRate();
  const preferences = useStore(preferencesStore);
  const setLocale = (locale: Locale) => preferencesStore.set((previous) => ({ ...previous, locale }));
  const setCurrency = (currency: Currency) => preferencesStore.set((previous) => ({ ...previous, currency }));

  return (
    <div className="space-y-5">
      <section className="rounded-3xl border border-border bg-card p-5 sm:p-6">
        <h2 className="font-display text-lg font-bold">{t("language")}</h2>
        <div className="mt-4 flex flex-col gap-3 sm:flex-row">
          <Choice
            value="km"
            current={preferences.locale}
            onSelect={setLocale}
            label={t("khmerName")}
            hint={t("khmerHint")}
          />
          <Choice
            value="en"
            current={preferences.locale}
            onSelect={setLocale}
            label={t("englishName")}
            hint={t("englishHint")}
          />
        </div>
      </section>

      <section className="rounded-3xl border border-border bg-card p-5 sm:p-6">
        <h2 className="font-display text-lg font-bold">{t("currency")}</h2>
        <div className="mt-4 flex flex-col gap-3 sm:flex-row">
          <Choice
            value="USD"
            current={preferences.currency}
            onSelect={setCurrency}
            label={t("usdName")}
            hint={t("usdHint")}
          />
          <Choice
            value="KHR"
            current={preferences.currency}
            onSelect={setCurrency}
            label={t("khrName")}
            hint={t("khrHint", { rate: formatMoney(1, "KHR", exchangeRate) })}
          />
        </div>
      </section>

      <section id="payments" className="scroll-mt-40 rounded-3xl border border-border bg-card p-5 sm:p-6">
        <h2 className="font-display text-lg font-bold">{t("payments")}</h2>
        <p className="mt-2 text-sm text-muted">{t("settingsPaymentsText")}</p>
      </section>

      <section id="notifications" className="scroll-mt-40 rounded-3xl border border-border bg-card p-5 sm:p-6">
        <h2 className="font-display text-lg font-bold">{t("settingsNotificationsTitle")}</h2>
        <p className="mt-2 text-sm text-muted">{t("settingsNotificationsText")}</p>
      </section>

      <section id="security" className="scroll-mt-40 rounded-3xl border border-border bg-card p-5 sm:p-6">
        <h2 className="font-display text-lg font-bold">{t("settingsSecurityTitle")}</h2>
        <p className="mt-2 text-sm text-muted">{t("settingsSecurityText")}</p>
      </section>
    </div>
  );
}
