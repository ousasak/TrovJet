"use client";

import { useQuery } from "@tanstack/react-query";
import { Download } from "lucide-react";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { ErrorState, LoadingSkeleton } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { formatKhr, formatUsd } from "@/lib/utils";
import type { AdminShop, ProfitReport } from "@/types";

export default function ProfitReportPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const [dateFrom, setDateFrom] = useState("");
  const [dateTo, setDateTo] = useState("");

  const enabled = Boolean(session.authenticated);

  const shopQuery = useQuery({
    queryKey: ["primary-shop"],
    queryFn: async () => (await api.get<AdminShop>("/shop", { skipAuthRedirect: true })).data,
    enabled,
  });
  const khrRate = shopQuery.data?.exchangeRate ?? 4100;

  const profitQuery = useQuery({
    queryKey: ["profit-report", dateFrom, dateTo],
    queryFn: async () => {
      const qs = new URLSearchParams();
      if (dateFrom) qs.set("date_from", dateFrom);
      if (dateTo) qs.set("date_to", dateTo);
      const q = qs.toString();
      return (await api.get<ProfitReport>(`/admin/reports/profit${q ? `?${q}` : ""}`)).data;
    },
    enabled,
  });

  function applyDaysPreset(days: number) {
    const end = new Date();
    const start = new Date();
    start.setDate(end.getDate() - (days - 1));
    setDateFrom(start.toISOString().slice(0, 10));
    setDateTo(end.toISOString().slice(0, 10));
  }

  function exportCsv() {
    if (!profitQuery.data) return;
    const s = profitQuery.data.summary;
    const rows = [
      ["Metric", "USD", "KHR"],
      ["Gross Sales", s.grossSales, Math.round(s.grossSales * khrRate)],
      ["Discounts", s.discounts, Math.round(s.discounts * khrRate)],
      ["Refunds", s.refunds, Math.round(s.refunds * khrRate)],
      ["Net Sales", s.netSales, Math.round(s.netSales * khrRate)],
      ["Actual Ingredient COGS", s.actualIngredientCogs, Math.round(s.actualIngredientCogs * khrRate)],
      ["Theoretical Recipe COGS", s.theoreticalRecipeCogs, Math.round(s.theoreticalRecipeCogs * khrRate)],
      ["Gross Profit", s.grossProfit, Math.round(s.grossProfit * khrRate)],
      ["Approved Waste Cost", s.approvedWasteCost, Math.round(s.approvedWasteCost * khrRate)],
      ["Operating Expenses", s.operatingExpenses, Math.round(s.operatingExpenses * khrRate)],
      ["Operating Profit", s.operatingProfit, Math.round(s.operatingProfit * khrRate)],
    ];
    const csv = rows.map((r) => r.join(",")).join("\n");
    const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = `profit-report-${profitQuery.data.range.from}-to-${profitQuery.data.range.to}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  }

  const data = profitQuery.data;

  return (
    <AdminShell title={t("profit.title")} subtitle={t("profit.subtitle")}>
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-[var(--radius)] border border-border bg-card p-4 text-xs">
          <div className="flex flex-wrap items-center gap-2">
            <Button size="sm" variant="outline" onClick={() => applyDaysPreset(7)}>
              7d
            </Button>
            <Button size="sm" variant="outline" onClick={() => applyDaysPreset(30)}>
              30d
            </Button>
            <input
              type="date"
              value={dateFrom}
              onChange={(e) => setDateFrom(e.target.value)}
              className="h-9 rounded-sm border border-border bg-background px-2.5 outline-none"
            />
            <input
              type="date"
              value={dateTo}
              onChange={(e) => setDateTo(e.target.value)}
              className="h-9 rounded-sm border border-border bg-background px-2.5 outline-none"
            />
          </div>

          <Button size="sm" variant="outline" onClick={exportCsv} disabled={!data}>
            <Download className="h-3.5 w-3.5" aria-hidden />
            {t("common.exportCsv")}
          </Button>
        </div>

        {profitQuery.isLoading ? (
          <LoadingSkeleton rows={6} />
        ) : profitQuery.isError || !data ? (
          <ErrorState
            message={
              profitQuery.error instanceof Error ? profitQuery.error.message : t("common.errorTitle")
            }
            onRetry={() => profitQuery.refetch()}
          />
        ) : (
          <>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <MetricBox
                label={t("profit.netSales")}
                value={formatUsd(data.summary.netSales)}
                sub={formatKhr(data.summary.netSales, khrRate)}
              />
              <MetricBox
                label={t("profit.actualCogs")}
                value={formatUsd(data.summary.actualIngredientCogs)}
                sub={`${t("inv.foodCostPct")}: ${data.summary.foodCostPercent.toFixed(1)}%`}
              />
              <MetricBox
                label={t("profit.grossProfit")}
                value={formatUsd(data.summary.grossProfit)}
                sub={`${t("profit.grossMargin")}: ${data.summary.grossMarginPercent.toFixed(1)}%`}
              />
              <MetricBox
                label={t("profit.operatingProfit")}
                value={formatUsd(data.summary.operatingProfit)}
                sub={`${t("profit.operatingMargin")}: ${data.summary.operatingMarginPercent.toFixed(1)}%`}
              />
            </div>

            <div className="grid gap-5 lg:grid-cols-2">
              {/* P&L Statement */}
              <section className="rounded-[var(--radius)] border border-border bg-card p-5 text-xs">
                <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold">
                  {t("profit.title")}
                </h2>
                <dl className="divide-y divide-border">
                  <Row label={t("profit.grossSales")} usd={data.summary.grossSales} khrRate={khrRate} />
                  <Row label={t("orders.discount")} usd={-data.summary.discounts} khrRate={khrRate} />
                  <Row label={t("nav.refunds")} usd={-data.summary.refunds} khrRate={khrRate} />
                  <Row label={t("profit.netSales")} usd={data.summary.netSales} khrRate={khrRate} bold />
                  <Row label={t("profit.actualCogs")} usd={-data.summary.actualIngredientCogs} khrRate={khrRate} />
                  <Row label={t("profit.theoreticalCogs")} usd={data.summary.theoreticalRecipeCogs} khrRate={khrRate} />
                  <Row label={t("profit.grossProfit")} usd={data.summary.grossProfit} khrRate={khrRate} bold />
                  <Row label={t("profit.operatingExpenses")} usd={-data.summary.operatingExpenses} khrRate={khrRate} />
                  <Row label={t("profit.operatingProfit")} usd={data.summary.operatingProfit} khrRate={khrRate} bold />
                  <Row label={t("inv.wasteCost")} usd={data.summary.approvedWasteCost} khrRate={khrRate} />
                </dl>
              </section>

              {/* Expense Breakdown by Category */}
              <section className="rounded-[var(--radius)] border border-border bg-card p-5 text-xs">
                <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold">
                  {t("exp.title")}
                </h2>
                {data.expensesByCategory.length === 0 ? (
                  <p className="py-6 text-muted">{t("common.emptyTitle")}</p>
                ) : (
                  <div className="space-y-2">
                    {data.expensesByCategory.map((cat) => (
                      <div
                        key={cat.categoryId}
                        className="flex items-center justify-between rounded-sm border border-border bg-background/60 px-3 py-2.5"
                      >
                        <div>
                          <p className="font-bold text-foreground">
                            {locale === "km" && cat.nameKm ? cat.nameKm : cat.name}
                          </p>
                          <p className="text-[11px] text-muted">{cat.count}x</p>
                        </div>
                        <span className="font-bold text-foreground">{formatUsd(cat.amountUsd)}</span>
                      </div>
                    ))}
                  </div>
                )}
              </section>
            </div>

            <section className="rounded-[var(--radius)] border border-border bg-card p-5 text-xs text-muted">
              <h3 className="mb-2 font-bold text-foreground">{t("profit.scopeTitle")}</h3>
              <ul className="list-disc space-y-1 pl-5">
                <li>{data.calculationScope.taxBasis}</li>
                <li>{data.calculationScope.cogsBasis}</li>
                <li>{data.calculationScope.operatingProfitBasis}</li>
              </ul>
            </section>
          </>
        )}
      </div>
    </AdminShell>
  );
}

function MetricBox({ label, value, sub }: { label: string; value: string; sub: string }) {
  return (
    <div className="rounded-[var(--radius)] border border-border bg-card p-4">
      <p className="text-xs font-semibold text-muted">{label}</p>
      <p className="mt-1 font-[family-name:var(--font-display)] text-xl font-bold text-foreground">
        {value}
      </p>
      <p className="mt-1 text-[11px] text-muted">{sub}</p>
    </div>
  );
}

function Row({
  label,
  usd,
  khrRate,
  bold,
}: {
  label: string;
  usd: number;
  khrRate: number;
  bold?: boolean;
}) {
  return (
    <div className="flex items-center justify-between py-2.5">
      <dt className={bold ? "font-bold text-foreground" : "text-muted"}>{label}</dt>
      <dd className={bold ? "font-bold text-primary" : "font-semibold text-foreground"}>
        {formatUsd(usd)} ({formatKhr(usd, khrRate)})
      </dd>
    </div>
  );
}
