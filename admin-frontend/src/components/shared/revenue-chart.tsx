"use client";

import { useLanguage } from "@/components/providers/language-provider";
import { CAMBODIA_TIMEZONE, formatUsd } from "@/lib/utils";
import type { RevenueSeriesPoint } from "@/types";

export function RevenueBarChart({
  data,
}: {
  data: RevenueSeriesPoint[];
}) {
  const { locale, t } = useLanguage();
  const maxRevenue = Math.max(...data.map((d) => d.bookedRevenue ?? d.revenue), 1);

  return (
    <div className="space-y-3">
      <div className="flex h-44 items-end gap-2 pt-4">
        {data.map((point) => {
          const amount = point.bookedRevenue ?? point.revenue;
          const collected = point.collectedRevenue ?? amount;
          const heightPercent =
            amount > 0
              ? Math.max(Math.round((amount / maxRevenue) * 100), 8)
              : 4;
          const dateObj = new Date(`${point.date}T00:00:00+07:00`);
          const shortLabel = Number.isNaN(dateObj.getTime())
            ? point.date.slice(5)
            : new Intl.DateTimeFormat(locale === "km" ? "km-KH" : "en-US", {
                month: "short",
                day: "numeric",
                timeZone: CAMBODIA_TIMEZONE,
              }).format(dateObj);

          return (
            <div
              key={point.date}
              className="group flex flex-1 flex-col items-center gap-1.5"
              title={`${shortLabel}: ${formatUsd(amount)} (${t("dashboard.collectedRevenue")}: ${formatUsd(collected)} · ${point.orders} ${t("dashboard.ordersCountUnit")})`}
            >
              <span className="text-[11px] font-semibold text-muted opacity-0 transition-opacity group-hover:opacity-100">
                {formatUsd(amount)}
              </span>
              <div className="flex h-32 w-full items-end justify-center rounded-sm bg-background/80 px-1 pb-1">
                <div
                  style={{ height: `${heightPercent}%` }}
                  className="w-full max-w-[34px] rounded-xs bg-primary transition-all group-hover:bg-primary-dark"
                />
              </div>
              <span className="truncate text-[10px] font-medium text-muted">
                {shortLabel}
              </span>
            </div>
          );
        })}
      </div>
    </div>
  );
}
