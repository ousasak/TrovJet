"use client";

import { useQuery } from "@tanstack/react-query";
import { Download, Printer } from "lucide-react";
import { useState } from "react";
import { RefreshButton } from "@/components/shared/refresh-button";
import { RevenueBarChart } from "@/components/shared/revenue-chart";
import { AdminShell } from "@/components/layout/app-shell";
import { ReportsProfitStrip } from "@/components/shared/dashboard-strips";
import { Button } from "@/components/ui/button";
import { EmptyState, ErrorState, LoadingSkeleton } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { paymentMethodLabelKey } from "@/lib/labels";
import { formatDateInCambodia, formatUsd } from "@/lib/utils";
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
    enabled: Boolean(session.authenticated),
  });

  function applyPresetDays(daysBack: number) {
    const now = new Date();
    const toStr = formatDateInCambodia(now);
    const fromDate = new Date(now.getTime() - daysBack * 86_400_000);
    const fromStr = formatDateInCambodia(fromDate);
    setDateFrom(fromStr);
    setDateTo(toStr);
  }

  function exportCsv() {
    const report = reportQuery.data;
    if (!report) return;
    const rows = [
      ["Date", "Orders", "Booked Revenue (USD)", "Collected Revenue (USD)"],
      ...report.dailySeries.map((d) => [
        d.date,
        String(d.orders),
        (d.bookedRevenue ?? d.revenue).toFixed(2),
        (d.collectedRevenue ?? 0).toFixed(2),
      ]),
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
  const bookedRevenue = report?.summary.bookedRevenue ?? report?.summary.netRevenue ?? 0;
  const collectedRevenue = report?.summary.collectedRevenue ?? 0;
  const outstandingBalance = report?.summary.outstandingBalance ?? 0;
  const refundedAmount = report?.summary.refundedAmount ?? 0;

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
                className="h-10 rounded-sm border border-border bg-background px-3 text-xs font-medium outline-none focus:border-primary"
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
                className="h-10 rounded-sm border border-border bg-background px-3 text-xs font-medium outline-none focus:border-primary"
              />
            </label>
            <div className="flex flex-wrap gap-1.5 pb-0.5">
              <Button type="button" variant="outline" size="sm" onClick={() => applyPresetDays(0)}>
                {t("reports.presetToday")}
              </Button>
              <Button type="button" variant="outline" size="sm" onClick={() => applyPresetDays(6)}>
                {t("reports.presetWeek")}
              </Button>
              <Button type="button" variant="outline" size="sm" onClick={() => applyPresetDays(29)}>
                {t("reports.presetMonth")}
              </Button>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <RefreshButton
              onRefresh={() => reportQuery.refetch()}
              isFetching={reportQuery.isFetching}
            />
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
                <p className="text-xs font-semibold text-muted">{t("reports.bookedRevenue")}</p>
                <p className="mt-2 font-[family-name:var(--font-display)] text-2xl font-bold text-foreground">
                  {formatUsd(bookedRevenue)}
                </p>
                <p className="mt-1 text-xs text-muted">
                  {t("reports.grossSales")}: {formatUsd(report.summary.grossSales)}
                </p>
              </div>
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs font-semibold text-muted">{t("reports.collectedRevenue")}</p>
                <p className="mt-2 font-[family-name:var(--font-display)] text-2xl font-bold text-success">
                  {formatUsd(collectedRevenue)}
                </p>
                <p className="mt-1 text-xs text-muted">
                  {t("reports.avgOrder")}: {formatUsd(report.summary.averageOrderValue)}
                </p>
              </div>
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs font-semibold text-muted">{t("reports.outstandingBalance")}</p>
                <p className="mt-2 font-[family-name:var(--font-display)] text-2xl font-bold text-warning">
                  {formatUsd(outstandingBalance)}
                </p>
                <p className="mt-1 text-xs text-muted">
                  {t("reports.discounts")}: {formatUsd(report.summary.discounts)}
                </p>
              </div>
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs font-semibold text-muted">{t("reports.refundedAmount")}</p>
                <p className="mt-2 font-[family-name:var(--font-display)] text-2xl font-bold text-error">
                  {formatUsd(refundedAmount)}
                </p>
                <p className="mt-1 text-xs text-muted">
                  {report.summary.totalOrders} {t("dashboard.ordersCountUnit")}
                </p>
              </div>
            </section>

            {report.periods && (
              <section className="grid gap-4 sm:grid-cols-3">
                {(
                  [
                    { label: t("reports.presetToday"), data: report.periods.today },
                    { label: t("reports.thisWeek"), data: report.periods.week },
                    { label: t("reports.thisMonth"), data: report.periods.month },
                  ] as const
                ).map((period) => (
                  <div
                    key={period.label}
                    className="rounded-[var(--radius)] border border-border bg-card p-4 text-xs"
                  >
                    <p className="font-bold text-foreground">{period.label}</p>
                    <div className="mt-2 flex items-baseline justify-between">
                      <span className="text-muted">{t("reports.bookedRevenue")}</span>
                      <span className="font-bold text-foreground">
                        {formatUsd(period.data.bookedRevenue)}
                      </span>
                    </div>
                    <div className="mt-1 flex items-baseline justify-between">
                      <span className="text-muted">{t("reports.collectedRevenue")}</span>
                      <span className="font-bold text-success">
                        {formatUsd(period.data.collectedRevenue)}
                      </span>
                    </div>
                  </div>
                ))}
              </section>
            )}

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
                  <div className="flex items-center justify-between rounded-sm border border-border bg-background/60 p-3.5">
                    <div>
                      <p className="font-semibold text-foreground">
                        {t("orders.channelStorefront")}
                      </p>
                      <p className="text-xs text-muted">
                        {report.byChannel.storefront.orders} {t("dashboard.ordersCountUnit")} ·{" "}
                        {t("reports.collectedRevenue")}:{" "}
                        {formatUsd(report.byChannel.storefront.collectedRevenue ?? 0)}
                      </p>
                    </div>
                    <p className="font-bold text-foreground">
                      {formatUsd(report.byChannel.storefront.bookedRevenue ?? report.byChannel.storefront.revenue)}
                    </p>
                  </div>
                  <div className="flex items-center justify-between rounded-sm border border-border bg-background/60 p-3.5">
                    <div>
                      <p className="font-semibold text-foreground">
                        {t("orders.channelPos")}
                      </p>
                      <p className="text-xs text-muted">
                        {report.byChannel.pos.orders} {t("dashboard.ordersCountUnit")} ·{" "}
                        {t("reports.collectedRevenue")}:{" "}
                        {formatUsd(report.byChannel.pos.collectedRevenue ?? 0)}
                      </p>
                    </div>
                    <p className="font-bold text-foreground">
                      {formatUsd(report.byChannel.pos.bookedRevenue ?? report.byChannel.pos.revenue)}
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
                        className="flex items-center justify-between rounded-sm border border-border bg-background/60 p-3.5"
                      >
                        <div>
                          <p className="font-semibold text-foreground">
                            {t(paymentMethodLabelKey(item.method))}
                          </p>
                          <p className="text-xs text-muted">
                            {item.orders} {t("dashboard.ordersCountUnit")} ·{" "}
                            {t("reports.collectedRevenue")}:{" "}
                            {formatUsd(item.collectedRevenue ?? 0)}
                          </p>
                        </div>
                        <p className="font-bold text-foreground">
                          {formatUsd(item.bookedRevenue ?? item.revenue)}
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
                        <th className="py-2.5 pl-4 text-right">{t("reports.bookedRevenue")}</th>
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

            {report.paymentsLedger && (
              <section className="rounded-[var(--radius)] border border-border bg-card p-5">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                  <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                    {t("reports.ledgerReconciliation")}
                  </h2>
                </div>

                <div className="mb-5 grid gap-3 sm:grid-cols-3">
                  <div className="rounded-sm border border-border bg-background/60 p-3.5 text-sm">
                    <p className="text-xs font-semibold uppercase text-muted">
                      {t("payments.collectedTotal")}
                    </p>
                    <p className="mt-1 font-bold text-foreground">
                      {formatUsd(report.paymentsLedger.settledTotalUsd)}
                    </p>
                    <p className="text-xs text-muted">
                      {report.paymentsLedger.settledTransactionsCount}
                    </p>
                  </div>
                  <div className="rounded-sm border border-border bg-background/60 p-3.5 text-sm">
                    <p className="text-xs font-semibold uppercase text-muted">
                      {t("payments.pendingTotal")}
                    </p>
                    <p className="mt-1 font-bold text-foreground">
                      {formatUsd(report.paymentsLedger.pendingTotalUsd)}
                    </p>
                    <p className="text-xs text-muted">
                      {report.paymentsLedger.pendingTransactionsCount}
                    </p>
                  </div>
                  <div className="rounded-sm border border-border bg-background/60 p-3.5 text-sm">
                    <p className="text-xs font-semibold uppercase text-muted">
                      {t("payments.refundedTotal")}
                    </p>
                    <p className="mt-1 font-bold text-foreground">
                      {formatUsd(report.paymentsLedger.confirmedRefundsUsd)}
                    </p>
                  </div>
                </div>

                <h3 className="mb-2.5 text-sm font-bold text-foreground">
                  {t("reports.byCashier")}
                </h3>
                {report.paymentsLedger.byCashier.length === 0 ? (
                  <EmptyState />
                ) : (
                  <div className="overflow-x-auto">
                    <table className="w-full min-w-[520px] text-left text-sm">
                      <thead className="border-b border-border text-xs font-semibold uppercase text-muted">
                        <tr>
                          <th className="py-2.5 pr-4">{t("activity.colActor")}</th>
                          <th className="px-4 py-2.5">{t("dashboard.ordersCountUnit")}</th>
                          <th className="px-4 py-2.5 text-right">{t("payments.collectedTotal")}</th>
                          <th className="py-2.5 pl-4 text-right">{t("payments.refundedTotal")}</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border">
                        {report.paymentsLedger.byCashier.map((row, idx) => (
                          <tr key={`${row.cashierUserId ?? "unknown"}-${idx}`}>
                            <td className="py-3 pr-4 font-semibold text-foreground">
                              {row.cashierName}
                            </td>
                            <td className="px-4 py-3 text-muted">{row.transactions}</td>
                            <td className="px-4 py-3 text-right font-bold text-foreground">
                              {formatUsd(row.collectedUsd)}
                            </td>
                            <td className="py-3 pl-4 text-right text-muted">
                              {formatUsd(row.refundedUsd)}
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </section>
            )}
          </>
        )}
      </div>
      <ReportsProfitStrip />
    </AdminShell>
  );
}
