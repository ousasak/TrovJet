"use client";

import { useQuery } from "@tanstack/react-query";
import { Download } from "lucide-react";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { EmptyState, ErrorState, LoadingSkeleton } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { formatKhr, formatUsd } from "@/lib/utils";
import type { AdminShop, BusinessAnalyticsOverview } from "@/types";

type AnalyticsTab = "overview" | "sales" | "products" | "customers" | "delivery" | "loyalty" | "promotions" | "profit";

type TableRow = Record<string, string | number | boolean | null | undefined>;

function StructuredTable({
  title,
  columns,
  rows,
}: {
  title: string;
  columns: { key: string; label: string; currency?: boolean }[];
  rows: TableRow[];
}) {
  return (
    <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
      <div className="border-b border-border px-4 py-3">
        <h3 className="text-sm font-bold text-foreground">{title}</h3>
      </div>
      {rows.length === 0 ? (
        <div className="p-4">
          <EmptyState />
        </div>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="border-b border-border bg-surface/60 text-xs font-semibold text-muted uppercase">
              <tr>
                {columns.map((c) => (
                  <th key={c.key} className="px-4 py-2.5">{c.label}</th>
                ))}
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {rows.map((r, i) => (
                <tr key={i} className="hover:bg-surface/30">
                  {columns.map((c) => {
                    const val = r[c.key];
                    return (
                      <td key={c.key} className="px-4 py-2.5">
                        {c.currency && typeof val === "number"
                          ? formatUsd(val)
                          : typeof val === "boolean"
                            ? val ? "✓" : "—"
                            : String(val ?? "—")}
                      </td>
                    );
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}

export default function BusinessAnalyticsPage() {
  const { t } = useLanguage();
  const session = useAuthSession();

  const [tab, setTab] = useState<AnalyticsTab>("overview");
  const [preset, setPreset] = useState("30d");
  const [dateFrom, setDateFrom] = useState("");
  const [dateTo, setDateTo] = useState("");

  const shopQuery = useQuery({
    queryKey: ["primary-shop"],
    queryFn: async () => (await api.get<AdminShop>("/shop", { skipAuthRedirect: true })).data,
    enabled: Boolean(session.authenticated),
  });
  const khrRate = shopQuery.data?.exchangeRate ?? 4100;

  const qs = new URLSearchParams({ preset });
  if (dateFrom) qs.set("date_from", dateFrom);
  if (dateTo) qs.set("date_to", dateTo);
  const queryString = qs.toString();

  const overviewQuery = useQuery({
    queryKey: ["analytics-overview", queryString],
    queryFn: async () => (await api.get<BusinessAnalyticsOverview>(`/admin/analytics/overview?${queryString}`)).data,
    enabled: Boolean(session.authenticated && tab === "overview"),
  });

  const moduleQuery = useQuery({
    queryKey: ["analytics-module", tab, queryString],
    queryFn: async () => (await api.get<Record<string, unknown>>(`/admin/analytics/${tab}?${queryString}`)).data,
    enabled: Boolean(session.authenticated && tab !== "overview"),
  });

  async function handleExportCsv() {
    const type = tab === "overview" ? "sales" : tab;
    const res = await fetch(`/api/proxy/admin/analytics/export?type=${type}&${queryString}`, {
      credentials: "same-origin",
    });
    if (!res.ok) return;
    const blob = await res.blob();
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = `trovjet_${type}_report.csv`;
    a.click();
    URL.revokeObjectURL(url);
  }

  const tabs: { key: AnalyticsTab; label: string }[] = [
    { key: "overview", label: t("analytics.tabOverview") },
    { key: "sales", label: t("analytics.tabSales") },
    { key: "products", label: t("analytics.tabProducts") },
    { key: "customers", label: t("analytics.tabCustomers") },
    { key: "delivery", label: t("analytics.tabDelivery") },
    { key: "loyalty", label: t("analytics.tabLoyalty") },
    { key: "promotions", label: t("analytics.tabPromotions") },
    { key: "profit", label: t("analytics.tabProfit") },
  ];

  const ov = overviewQuery.data;
  const maxTrendSales = Math.max(1, ...(ov?.dailyTrend ?? []).map((d) => d.netSales));
  const activeQuery = tab === "overview" ? overviewQuery : moduleQuery;
  const mod = (moduleQuery.data ?? {}) as Record<string, unknown>;

  return (
    <AdminShell title={t("analytics.title")} subtitle={t("analytics.subtitle")}>
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex flex-wrap gap-1.5">
            {(["today", "yesterday", "7d", "30d", "this_month", "last_month"] as const).map((p) => (
              <Button
                key={p}
                size="sm"
                variant={preset === p && !dateFrom ? "default" : "outline"}
                onClick={() => {
                  setDateFrom("");
                  setDateTo("");
                  setPreset(p);
                }}
              >
                {p}
              </Button>
            ))}
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <input type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} className="h-8 rounded-sm border border-border bg-card px-2.5 text-xs" />
            <input type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} className="h-8 rounded-sm border border-border bg-card px-2.5 text-xs" />
            <Button size="sm" variant="outline" onClick={handleExportCsv}>
              <Download className="h-3.5 w-3.5" />
              {t("common.exportCsv")}
            </Button>
          </div>
        </div>

        <div className="flex flex-wrap gap-2 border-b border-border pb-3">
          {tabs.map((item) => (
            <Button key={item.key} size="sm" variant={tab === item.key ? "default" : "outline"} onClick={() => setTab(item.key)}>
              {item.label}
            </Button>
          ))}
        </div>

        {activeQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : activeQuery.isError ? (
          <ErrorState message={activeQuery.error instanceof Error ? activeQuery.error.message : null} onRetry={() => activeQuery.refetch()} />
        ) : tab === "overview" && ov ? (
          <div className="space-y-5">
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs text-muted">{t("profit.netSales")}</p>
                <p className="mt-1 text-2xl font-extrabold text-foreground">{formatUsd(ov.kpis.netSales)}</p>
                <p className="text-xs text-muted">{formatKhr(ov.kpis.netSales, khrRate)} · {ov.kpis.netSalesGrowthPercent >= 0 ? `+${ov.kpis.netSalesGrowthPercent}%` : `${ov.kpis.netSalesGrowthPercent}%`}</p>
              </div>
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs text-muted">{t("profit.grossProfit")}</p>
                <p className="mt-1 text-2xl font-extrabold text-foreground">{formatUsd(ov.kpis.grossProfit)}</p>
                <p className="text-xs text-muted">{ov.kpis.grossMarginPercent}% · {formatUsd(ov.kpis.actualIngredientCogs)}</p>
              </div>
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs text-muted">{t("profit.operatingProfit")}</p>
                <p className="mt-1 text-2xl font-extrabold text-foreground">{formatUsd(ov.kpis.operatingProfit)}</p>
                <p className="text-xs text-muted">{formatUsd(ov.kpis.operatingExpenses)} · {ov.kpis.operatingMarginPercent}%</p>
              </div>
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs text-muted">{t("nav.deliveries")}</p>
                <p className="mt-1 text-2xl font-extrabold text-foreground">{ov.kpis.deliveryCompletionRatePercent}%</p>
                <p className="text-xs text-muted">{ov.kpis.deliveriesCompleted}/{ov.kpis.deliveriesTotal} · +{ov.kpis.loyaltyPointsEarned}</p>
              </div>
            </div>

            <div className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-3">
              <h3 className="text-sm font-bold text-foreground">{t("analytics.tabSales")} ({ov.range.from} - {ov.range.to})</h3>
              <div className="flex h-36 items-end gap-1.5 overflow-x-auto pt-3">
                {ov.dailyTrend.map((d) => (
                  <div key={d.date} className="flex min-w-5 flex-1 flex-col items-center gap-1">
                    <div
                      title={`${d.date}: ${formatUsd(d.netSales)}`}
                      style={{ height: `${Math.max((d.netSales / maxTrendSales) * 100, 4)}%` }}
                      className="w-full rounded-t-md bg-primary/80 transition-all hover:bg-primary"
                    />
                    <span className="text-[9px] text-muted">{d.date.slice(5)}</span>
                  </div>
                ))}
              </div>
            </div>
          </div>
        ) : (
          <div className="space-y-5">
            {typeof mod.summary === "object" && mod.summary !== null && (
              <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {Object.entries(mod.summary as Record<string, unknown>).map(([k, v]) => (
                  <div key={k} className="rounded-[var(--radius)] border border-border bg-card p-4">
                    <p className="text-xs font-medium text-muted">{k}</p>
                    <p className="mt-1 text-xl font-extrabold text-foreground">
                      {typeof v === "number" ? (k.toLowerCase().includes("percent") || k.toLowerCase().includes("rate") ? `${v}%` : v.toLocaleString()) : String(v ?? "—")}
                    </p>
                  </div>
                ))}
              </div>
            )}

            {tab === "sales" && (
              <div className="grid gap-5 lg:grid-cols-2">
                <StructuredTable
                  title={t("analytics.tabSales")}
                  rows={(mod.dailyTrend as TableRow[]) ?? []}
                  columns={[
                    { key: "date", label: t("common.createdAt") },
                    { key: "ordersCount", label: t("orders.title") },
                    { key: "grossSales", label: t("profit.grossSales"), currency: true },
                    { key: "discounts", label: t("orders.discount"), currency: true },
                    { key: "netSales", label: t("profit.netSales"), currency: true },
                  ]}
                />
                <StructuredTable
                  title="Channel Mix"
                  rows={(mod.channelBreakdown as TableRow[]) ?? []}
                  columns={[
                    { key: "channel", label: "Channel" },
                    { key: "ordersCount", label: t("orders.title") },
                    { key: "netSales", label: t("profit.netSales"), currency: true },
                    { key: "collectedRevenue", label: t("orders.paid"), currency: true },
                  ]}
                />
              </div>
            )}

            {tab === "products" && (
              <div className="space-y-5">
                <StructuredTable
                  title={t("analytics.tabProducts")}
                  rows={(mod.topSellingByRevenue as TableRow[]) ?? []}
                  columns={[
                    { key: "name", label: t("foods.name") },
                    { key: "category", label: t("nav.categories") },
                    { key: "isCombo", label: t("nav.combos") },
                    { key: "qtySold", label: t("profit.itemsSold") },
                    { key: "netRevenue", label: t("profit.netSales"), currency: true },
                    { key: "ingredientCogs", label: t("profit.actualCogs"), currency: true },
                    { key: "grossProfit", label: t("profit.grossProfit"), currency: true },
                    { key: "marginPercent", label: t("profit.grossMargin") },
                  ]}
                />
                <StructuredTable
                  title={t("nav.combos")}
                  rows={(mod.comboPerformance as TableRow[]) ?? []}
                  columns={[
                    { key: "name", label: t("foods.name") },
                    { key: "qtySold", label: t("profit.itemsSold") },
                    { key: "netRevenue", label: t("profit.netSales"), currency: true },
                    { key: "grossProfit", label: t("profit.grossProfit"), currency: true },
                  ]}
                />
              </div>
            )}

            {tab === "customers" && (
              <div className="space-y-5">
                <StructuredTable
                  title={t("analytics.tabCustomers")}
                  rows={(mod.topCustomers as TableRow[]) ?? []}
                  columns={[
                    { key: "name", label: t("orders.colCustomer") },
                    { key: "tierName", label: t("loyalty.tabTiers") },
                    { key: "segment", label: "RFM" },
                    { key: "pointsBalance", label: "Points" },
                    { key: "lifetimeOrders", label: t("orders.title") },
                    { key: "lifetimeSpent", label: t("orders.colTotal"), currency: true },
                    { key: "recencyDays", label: "Recency" },
                  ]}
                />
                <StructuredTable
                  title="RFM Segments"
                  rows={(mod.rfmSegments as TableRow[]) ?? []}
                  columns={[
                    { key: "segment", label: "Segment" },
                    { key: "count", label: t("common.totalRecords") },
                  ]}
                />
              </div>
            )}

            {tab === "delivery" && (
              <div className="grid gap-5 lg:grid-cols-2">
                <StructuredTable
                  title={t("nav.drivers")}
                  rows={(mod.byDriver as TableRow[]) ?? []}
                  columns={[
                    { key: "driverName", label: t("deliv.driver") },
                    { key: "deliveredCount", label: t("deliv.statusDelivered") },
                    { key: "failedCount", label: t("deliv.statusDeliveryFailed") },
                    { key: "averageMinutes", label: "Avg Min" },
                    { key: "codCollected", label: t("deliv.codCollect"), currency: true },
                    { key: "codDiscrepancy", label: "Discrepancy", currency: true },
                  ]}
                />
                <StructuredTable
                  title={t("nav.deliveryZones")}
                  rows={(mod.byZone as TableRow[]) ?? []}
                  columns={[
                    { key: "zoneName", label: t("deliv.zone") },
                    { key: "totalDeliveries", label: t("common.totalRecords") },
                    { key: "deliveredCount", label: t("deliv.statusDelivered") },
                    { key: "deliveryFeesTotal", label: t("zone.fee"), currency: true },
                  ]}
                />
              </div>
            )}

            {tab === "loyalty" && (
              <div className="grid gap-5 lg:grid-cols-2">
                <StructuredTable
                  title={t("loyalty.tabTiers")}
                  rows={(mod.tierDistribution as TableRow[]) ?? []}
                  columns={[
                    { key: "tier", label: t("loyalty.tabTiers") },
                    { key: "count", label: t("common.totalRecords") },
                  ]}
                />
                <StructuredTable
                  title={t("loyalty.tabRewards")}
                  rows={(mod.topRewards as TableRow[]) ?? []}
                  columns={[
                    { key: "title", label: t("loyalty.tabRewards") },
                    { key: "count", label: t("common.totalRecords") },
                    { key: "pointsSpent", label: "Points" },
                    { key: "discountValueUsd", label: t("orders.discount"), currency: true },
                  ]}
                />
              </div>
            )}

            {tab === "promotions" && (
              <StructuredTable
                title={t("analytics.tabPromotions")}
                rows={(mod.campaigns as TableRow[]) ?? []}
                columns={[
                  { key: "name", label: t("nav.promotions") },
                  { key: "type", label: "Type" },
                  { key: "usageCount", label: t("common.totalRecords") },
                  { key: "uniqueCustomers", label: t("orders.colCustomer") },
                  { key: "discountGivenUsd", label: t("orders.discount"), currency: true },
                  { key: "attributableRevenueUsd", label: t("profit.netSales"), currency: true },
                  { key: "netIncrementalRoi", label: "ROI" },
                ]}
              />
            )}

            {tab === "profit" && (
              <StructuredTable
                title={t("nav.expenses")}
                rows={(mod.expensesByCategory as TableRow[]) ?? []}
                columns={[
                  { key: "name", label: t("nav.categories") },
                  { key: "count", label: t("common.totalRecords") },
                  { key: "amountUsd", label: t("exp.amount"), currency: true },
                ]}
              />
            )}
          </div>
        )}
      </div>
    </AdminShell>
  );
}
