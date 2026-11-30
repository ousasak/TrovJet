"use client";

import { useLanguage } from "@/lib/i18n";
import { formatUsd } from "@/lib/utils";
import type { RevenueSeriesPoint } from "@/types";

export function RevenueBarChart({
  data,
}: {
  data: RevenueSeriesPoint[];
}) {
  const { locale, t } = useLanguage();
  const maxRevenue = Math.max(...data.map((d) => d.revenue), 1);

  return (
    <div className="space-y-3">
      <div className="flex h-44 items-end gap-2 pt-4">
        {data.map((point) => {
          const heightPercent =
            point.revenue > 0
              ? Math.max(Math.round((point.revenue / maxRevenue) * 100), 8)
              : 4;
          const dateObj = new Date(`${point.date}T00:00:00`);
          const shortLabel = Number.isNaN(dateObj.getTime())
            ? point.date.slice(5)
            : new Intl.DateTimeFormat(locale === "km" ? "km-KH" : "en-US", {
                month: "short",
                day: "numeric",
              }).format(dateObj);

          return (
            <div
              key={point.date}
              className="group flex flex-1 flex-col items-center gap-1.5"
              title={`${shortLabel}: ${formatUsd(point.revenue)} (${point.orders} ${t("orders.itemsLabel")})`}
            >
              <span className="text-[11px] font-semibold text-muted opacity-0 transition-opacity group-hover:opacity-100">
                {formatUsd(point.revenue)}
              </span>
              <div className="flex h-32 w-full items-end justify-center rounded-lg bg-background/80 px-1 pb-1">
                <div
                  style={{ height: `${heightPercent}%` }}
                  className="w-full max-w-[34px] rounded-md bg-primary transition-all group-hover:bg-primary-dark"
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
