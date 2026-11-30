"use client";

import { useQuery } from "@tanstack/react-query";
import { Download, Printer, RefreshCw } from "lucide-react";
import { useState } from "react";
import { RevenueBarChart } from "@/components/charts/revenue-chart";
import { AdminShell } from "@/components/layout/admin-shell";
import { Button } from "@/components/ui/button";
import { EmptyState, ErrorState, LoadingSkeleton } from "@/components/ui/state-views";
import { api } from "@/lib/api";
import { useAuthSession } from "@/lib/auth";
import { useLanguage } from "@/lib/i18n";
import { paymentMethodLabelKey } from "@/lib/labels";
import { formatUsd } from "@/lib/utils";
import type { SalesReport } from "@/types";

export default function ReportsPage() {
  const { t } = useLanguage();
  const session = useAuthSession();

  const [dateFrom, setDateFrom] = useState("");
  const [dateTo, setDateTo] = useState("");

  const reportQuery = useQuery({
    queryKey: ["admin-reports", { dateFrom, dateTo }],
    queryFn: async () => {
      const params = new URLSearchParams();
      if (dateFrom) params.set("date_from", dateFrom);
      if (dateTo) params.set("date_to", dateTo);
      const suffix = params.toString() ? `?${params.toString()}` : "";
      const res = await api.get<SalesReport>(`/admin/reports${suffix}`);
      return res.data;
    },
    enabled: Boolean(session.token),
  });

  function exportCsv() {
    const report = reportQuery.data;
    if (!report) return;
    const rows = [
      ["Date", "Orders", "Revenue (USD)"],
      ...report.dailySeries.map((d) => [d.date, String(d.orders), d.revenue.toFixed(2)]),
    ];
    const csv = rows.map((r) => r.join(",")).join("\n");
    const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = `sales-report-${report.range.from}-to-${report.range.to}.csv`;
    link.click();
    URL.revokeObjectURL(url);
  }

  const report = reportQuery.data;

  return (
    <AdminShell title={t("reports.title")} subtitle={t("reports.subtitle")}>
      <div className="space-y-5">
        <div className="flex flex-wrap items-end justify-between gap-3 rounded-[var(--radius)] border border-border bg-card p-4 print:hidden">
          <div className="flex flex-wrap items-end gap-3">
            <label className="block">
              <span className="mb-1 block text-xs font-semibold text-muted">
                {t("orders.dateFrom")}
              </span>
              <input
                type="date"
                value={dateFrom}
                onChange={(e) => setDateFrom(e.target.value)}
                className="h-10 rounded-xl border border-border bg-background px-3 text-xs font-medium outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="mb-1 block text-xs font-semibold text-muted">
                {t("orders.dateTo")}
              </span>
              <input
                type="date"
                value={dateTo}
                onChange={(e) => setDateTo(e.target.value)}
                className="h-10 rounded-xl border border-border bg-background px-3 text-xs font-medium outline-none focus:border-primary"
              />
            </label>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <Button
              variant="outline"
              size="sm"
              onClick={() => void reportQuery.refetch()}
            >
              <RefreshCw className="h-3.5 w-3.5" aria-hidden />
              {t("common.refresh")}
            </Button>
            {report && (
              <>
                <Button variant="outline" size="sm" onClick={exportCsv}>
                  <Download className="h-3.5 w-3.5" aria-hidden />
                  {t("common.exportCsv")}
                </Button>
                <Button size="sm" onClick={() => window.print()}>
                  <Printer className="h-3.5 w-3.5" aria-hidden />
                  {t("common.print")}
                </Button>
              </>
            )}
          </div>
        </div>

        {reportQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : reportQuery.isError ? (
          <ErrorState
            message={reportQuery.error?.message}
            onRetry={() => void reportQuery.refetch()}
          />
        ) : !report ? (
          <EmptyState />
        ) : (
          <>
            <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs font-semibold text-muted">{t("reports.netRevenue")}</p>
                <p className="mt-2 font-[family-name:var(--font-display)] text-2xl font-bold text-foreground">
                  {formatUsd(report.summary.netRevenue)}
                </p>
              </div>
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs font-semibold text-muted">{t("reports.grossSales")}</p>
                <p className="mt-2 font-[family-name:var(--font-display)] text-2xl font-bold text-foreground">
                  {formatUsd(report.summary.grossSales)}
                </p>
              </div>
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs font-semibold text-muted">{t("reports.discounts")}</p>
                <p className="mt-2 font-[family-name:var(--font-display)] text-2xl font-bold text-warning">
                  {formatUsd(report.summary.discounts)}
                </p>
              </div>
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs font-semibold text-muted">{t("reports.avgOrder")}</p>
                <p className="mt-2 font-[family-name:var(--font-display)] text-2xl font-bold text-primary">
                  {formatUsd(report.summary.averageOrderValue)}
                </p>
              </div>
            </section>

            <section className="rounded-[var(--radius)] border border-border bg-card p-5">
              <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                {t("reports.dailyBreakdown")} ({report.range.from} — {report.range.to})
              </h2>
              <RevenueBarChart data={report.dailySeries.slice(-14)} />
            </section>

            <div className="grid gap-5 lg:grid-cols-2">
              <section className="rounded-[var(--radius)] border border-border bg-card p-5">
                <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                  {t("reports.byChannel")}
                </h2>
                <div className="space-y-3 text-sm">
                  <div className="flex items-center justify-between rounded-xl border border-border bg-background/60 p-3.5">
                    <div>
                      <p className="font-semibold text-foreground">
                        {t("orders.channelStorefront")}
                      </p>
                      <p className="text-xs text-muted">
                        {report.byChannel.storefront.orders} {t("dashboard.totalOrders")}
                      </p>
                    </div>
                    <p className="font-bold text-foreground">
                      {formatUsd(report.byChannel.storefront.revenue)}
                    </p>
                  </div>
                  <div className="flex items-center justify-between rounded-xl border border-border bg-background/60 p-3.5">
                    <div>
                      <p className="font-semibold text-foreground">
                        {t("orders.channelPos")}
                      </p>
                      <p className="text-xs text-muted">
                        {report.byChannel.pos.orders} {t("dashboard.totalOrders")}
                      </p>
                    </div>
                    <p className="font-bold text-foreground">
                      {formatUsd(report.byChannel.pos.revenue)}
                    </p>
                  </div>
                </div>
              </section>

              <section className="rounded-[var(--radius)] border border-border bg-card p-5">
                <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                  {t("reports.byPayment")}
                </h2>
                {report.byPaymentMethod.length === 0 ? (
                  <EmptyState />
                ) : (
                  <div className="space-y-3 text-sm">
                    {report.byPaymentMethod.map((item) => (
                      <div
                        key={item.method}
                        className="flex items-center justify-between rounded-xl border border-border bg-background/60 p-3.5"
                      >
                        <div>
                          <p className="font-semibold text-foreground">
                            {t(paymentMethodLabelKey(item.method))}
                          </p>
                          <p className="text-xs text-muted">
                            {item.orders} {t("dashboard.totalOrders")}
                          </p>
                        </div>
                        <p className="font-bold text-foreground">
                          {formatUsd(item.revenue)}
                        </p>
                      </div>
                    ))}
                  </div>
                )}
              </section>
            </div>

            <section className="rounded-[var(--radius)] border border-border bg-card p-5">
              <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                {t("reports.topProducts")}
              </h2>
              {report.topProducts.length === 0 ? (
                <EmptyState title={t("dashboard.topFoodsEmpty")} />
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full min-w-[520px] text-left text-sm">
                    <thead className="border-b border-border text-xs font-semibold uppercase text-muted">
                      <tr>
                        <th className="py-2.5 pr-4">{t("foods.name")}</th>
                        <th className="px-4 py-2.5">{t("reports.qtySold")}</th>
                        <th className="py-2.5 pl-4 text-right">{t("reports.netRevenue")}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {report.topProducts.map((item) => (
                        <tr key={item.foodId}>
                          <td className="py-3 pr-4 font-semibold text-foreground">
                            {item.emoji ?? "🍲"} {item.name}
                          </td>
                          <td className="px-4 py-3 text-muted">{item.quantitySold}</td>
                          <td className="py-3 pl-4 text-right font-bold text-foreground">
                            {formatUsd(item.revenue)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </section>
          </>
        )}
      </div>
    </AdminShell>
  );
}
