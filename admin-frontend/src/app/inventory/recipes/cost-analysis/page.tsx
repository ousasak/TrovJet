"use client";

import { useQuery } from "@tanstack/react-query";
import { AlertTriangle, ArrowLeft } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { ErrorState, LoadingSkeleton, StatusBadge } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { formatUsd } from "@/lib/utils";
import type { MenuProfitabilityReport } from "@/types";

export default function MenuCostAnalysisPage() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const [dateFrom, setDateFrom] = useState("");
  const [dateTo, setDateTo] = useState("");

  const query = useQuery({
    queryKey: ["menu-profitability", dateFrom, dateTo],
    queryFn: async () => {
      const qs = new URLSearchParams();
      if (dateFrom) qs.set("date_from", dateFrom);
      if (dateTo) qs.set("date_to", dateTo);
      const q = qs.toString();
      return (
        await api.get<MenuProfitabilityReport>(
          `/admin/reports/menu-profitability${q ? `?${q}` : ""}`
        )
      ).data;
    },
    enabled: Boolean(session.authenticated),
  });

  const data = query.data;

  return (
    <AdminShell title={t("rec.costAnalysisTitle")} subtitle={t("rec.costAnalysisSubtitle")}>
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-[var(--radius)] border border-border bg-card p-4 text-xs">
          <Link href="/inventory/recipes">
            <Button size="sm" variant="outline">
              <ArrowLeft className="h-3.5 w-3.5" aria-hidden />
              {t("nav.recipes")}
            </Button>
          </Link>
          <div className="flex flex-wrap items-center gap-2">
            <input
              type="date"
              value={dateFrom}
              onChange={(e) => setDateFrom(e.target.value)}
              className="h-9 rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
            />
            <input
              type="date"
              value={dateTo}
              onChange={(e) => setDateTo(e.target.value)}
              className="h-9 rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
            />
          </div>
        </div>

        {query.isLoading ? (
          <LoadingSkeleton rows={6} />
        ) : query.isError || !data ? (
          <ErrorState
            message={query.error instanceof Error ? query.error.message : t("common.errorTitle")}
            onRetry={() => query.refetch()}
          />
        ) : (
          <>
            {data.highlights.missingRecipes.length > 0 && (
              <div className="rounded-sm border border-warning/30 bg-warning/5 p-4 text-xs">
                <p className="flex items-center gap-1.5 font-bold text-warning">
                  <AlertTriangle className="h-4 w-4" aria-hidden />
                  {t("nav.recipes")}: {data.highlights.missingRecipes.length}
                </p>
                <p className="mt-1 text-muted">
                  {data.highlights.missingRecipes.map((m) => m.name).join(", ")}
                </p>
              </div>
            )}

            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[920px] text-left text-xs">
                  <thead className="border-b border-border bg-background/60 uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3 font-semibold">{t("rec.foodItem")}</th>
                      <th className="px-4 py-3 font-semibold">{t("rec.sellingPrice")}</th>
                      <th className="px-4 py-3 font-semibold">{t("rec.costPerServing")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.foodCostPct")}</th>
                      <th className="px-4 py-3 font-semibold">{t("rec.grossProfit")}</th>
                      <th className="px-4 py-3 font-semibold">{t("profit.grossMargin")}</th>
                      <th className="px-4 py-3 font-semibold">{t("profit.itemsSold")}</th>
                      <th className="px-4 py-3 font-semibold">{t("profit.netSales")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {data.items.map((row) => (
                      <tr key={`${row.foodId}-${row.recipeId ?? "none"}`} className="hover:bg-background/40">
                        <td className="px-4 py-3">
                          <p className="font-bold text-foreground">
                            {row.name}
                            {row.variationName ? ` (${row.variationName})` : ""}
                          </p>
                          <p className="text-[11px] text-muted">{row.category ?? "—"}</p>
                        </td>
                        <td className="px-4 py-3 font-semibold">{formatUsd(row.sellingPrice)}</td>
                        <td className="px-4 py-3 font-bold text-primary">
                          {row.costPerServing !== null ? formatUsd(row.costPerServing) : "—"}
                        </td>
                        <td className="px-4 py-3">
                          {row.foodCostPercent !== null ? (
                            <StatusBadge
                              value={row.foodCostPercent > 40 ? "PENDING" : "APPROVED"}
                              label={`${row.foodCostPercent.toFixed(1)}%`}
                            />
                          ) : (
                            "—"
                          )}
                        </td>
                        <td className="px-4 py-3 font-bold text-success">
                          {row.estimatedGrossProfit !== null ? formatUsd(row.estimatedGrossProfit) : "—"}
                        </td>
                        <td className="px-4 py-3">
                          {row.grossMarginPercent !== null ? `${row.grossMarginPercent.toFixed(1)}%` : "—"}
                        </td>
                        <td className="px-4 py-3 font-semibold">{row.qtySold}</td>
                        <td className="px-4 py-3 font-bold">{formatUsd(row.periodNetSales)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>

            <p className="text-xs text-muted">{data.taxBasis}</p>
          </>
        )}
      </div>
    </AdminShell>
  );
}
