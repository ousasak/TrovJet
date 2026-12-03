"use client";

import { useQuery } from "@tanstack/react-query";
import {
  AlertTriangle,
  ArrowRight,
  BarChart3,
  ChefHat,
  Clock,
  DollarSign,
  Flame,
  Grid2x2,
  Package,
  PieChart,
  TicketPercent,
  TrendingUp,
  Truck,
  UtensilsCrossed,
  Wallet,
} from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { useLanguage } from "@/components/providers/language-provider";
import { ProductImage } from "@/components/shared/product-image";
import { RefreshButton } from "@/components/shared/refresh-button";
import { StatCard } from "@/components/shared/stat-card";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  StatusBadge,
} from "@/components/ui/state-views";
import { useAuthSession } from "@/stores/auth-store";
import {
  kitchenStatusLabelKey,
  orderStatusLabelKey,
  paymentMethodLabelKey,
  paymentStatusLabelKey,
} from "@/lib/labels";
import {
  CAMBODIA_TIMEZONE,
  cn,
  formatDateTime,
  formatKhr,
  formatUsd,
} from "@/lib/utils";
import { api } from "@/services/client";
import type {
  AdminOrder,
  AdminOverview,
  BusinessAnalyticsOverview,
  CashShiftRecord,
  DeliveryRecord,
  InventoryDashboardData,
  KdsBoardResponse,
  TablesBoardResponse,
} from "@/types";

export function DashboardManager() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const enabled = Boolean(session.authenticated);
  const [preset, setPreset] = useState<"7d" | "30d">("7d");

  const overviewQuery = useQuery({
    queryKey: ["admin-overview"],
    queryFn: async () => (await api.get<AdminOverview>("/admin/overview")).data,
    enabled,
  });

  const analyticsQuery = useQuery({
    queryKey: ["dashboard-analytics-overview", preset],
    queryFn: async () =>
      (
        await api.get<BusinessAnalyticsOverview>(
          `/admin/analytics/overview?preset=${preset}`,
        )
      ).data,
    enabled,
  });

  const recentOrdersQuery = useQuery({
    queryKey: ["admin-orders", { page: 1, perPage: 6 }],
    queryFn: async () =>
      (await api.get<AdminOrder[]>("/admin/orders?per_page=6")).data,
    enabled,
  });

  const shiftQuery = useQuery({
    queryKey: ["cashier-current-shift"],
    queryFn: async () =>
      (
        await api.get<{ activeShift: CashShiftRecord | null }>(
          "/admin/cashier/shifts/current",
        )
      ).data.activeShift,
    enabled,
    refetchInterval: 30_000,
  });

  const tablesQuery = useQuery({
    queryKey: ["dashboard-tables-summary"],
    queryFn: async () =>
      (await api.get<TablesBoardResponse>("/admin/tables")).data,
    enabled,
    refetchInterval: 15_000,
  });

  const kdsQuery = useQuery({
    queryKey: ["dashboard-kds-summary"],
    queryFn: async () =>
      (await api.get<KdsBoardResponse>("/admin/kds/board")).data,
    enabled,
    refetchInterval: 15_000,
  });

  const unassignedDelivQuery = useQuery({
    queryKey: ["dashboard-unassigned-deliveries"],
    queryFn: async () =>
      api.get<DeliveryRecord[]>(
        "/admin/deliveries?unassigned_only=1&per_page=1",
      ),
    enabled,
    refetchInterval: 20_000,
  });

  const invAlertQuery = useQuery({
    queryKey: ["overview-inventory-strip"],
    queryFn: async () =>
      (
        await api.get<InventoryDashboardData>(
          "/admin/reports/inventory-dashboard",
        )
      ).data,
    enabled,
  });

  function refreshAll() {
    return Promise.all([
      overviewQuery.refetch(),
      analyticsQuery.refetch(),
      recentOrdersQuery.refetch(),
      shiftQuery.refetch(),
      tablesQuery.refetch(),
      kdsQuery.refetch(),
      unassignedDelivQuery.refetch(),
      invAlertQuery.refetch(),
    ]);
  }

  const isRefreshing = overviewQuery.isFetching || analyticsQuery.isFetching;

  const overview = overviewQuery.data;
  const analytics = analyticsQuery.data;
  const shop = overview?.shop;
  const khrRate = shop?.exchangeRate ?? 4100;

  const activeShift = shiftQuery.data;
  const tableSummary = tablesQuery.data?.summary;
  const kdsCounts = kdsQuery.data?.counts;
  const activeTickets = (kdsQuery.data?.tickets ?? [])
    .filter((tk) => tk.status !== "SERVED" && tk.status !== "CANCELLED")
    .slice(0, 3);
  const floors = tablesQuery.data?.floors ?? [];
  const unassignedDeliveries = unassignedDelivQuery.data?.meta?.total ?? 0;
  const invData = invAlertQuery.data;
  const invCards = invData?.cards;
  const lowStockList = [
    ...(invData?.alerts.outOfStock.map((item) => ({
      key: `out-${item.ingredientId}`,
      sku: item.sku,
      name: locale === "km" && item.nameKm ? item.nameKm : item.name,
      available: item.availableStock,
      minimum: 0,
      unit: item.unitCode ?? "",
      isOut: true,
    })) ?? []),
    ...(invData?.alerts.lowStock.map((item) => ({
      key: `low-${item.ingredientId}`,
      sku: item.sku,
      name: locale === "km" && item.nameKm ? item.nameKm : item.name,
      available: item.availableStock,
      minimum: item.minimumStock,
      unit: item.unitCode ?? "",
      isOut: false,
    })) ?? []),
  ].slice(0, 3);

  const todayBooked =
    overview?.today.bookedRevenue ?? overview?.today.revenue ?? 0;
  const todayCollected = overview?.today.collectedRevenue ?? 0;
  const totalCollected = overview?.orders.collectedRevenue ?? 0;
  const totalOutstanding = overview?.orders.outstandingBalance ?? 0;
  const totalRefunded = overview?.orders.refundedAmount ?? 0;

  const kdsActiveCount =
    (kdsCounts?.NEW ?? 0) +
    (kdsCounts?.ACCEPTED ?? 0) +
    (kdsCounts?.PREPARING ?? 0);

  const alerts: Array<{
    key: string;
    label: string;
    value: string;
    href: string;
    tone: "warning" | "error";
  }> = [];
  if (overview && overview.orders.pending > 0) {
    alerts.push({
      key: "pending-orders",
      label: t("dashboard.alertPendingOrders"),
      value: overview.orders.pending.toLocaleString(),
      href: "/orders",
      tone: "warning",
    });
  }
  if ((kdsCounts?.DELAYED ?? 0) > 0) {
    alerts.push({
      key: "delayed-kds",
      label: t("dashboard.alertDelayedKds"),
      value: String(kdsCounts?.DELAYED ?? 0),
      href: "/kds",
      tone: "error",
    });
  }
  if (
    invCards &&
    invCards.lowStockIngredients + invCards.outOfStockIngredients > 0
  ) {
    alerts.push({
      key: "low-stock",
      label: t("dashboard.alertLowStock"),
      value: `${invCards.lowStockIngredients + invCards.outOfStockIngredients}`,
      href: "/inventory",
      tone: invCards.outOfStockIngredients > 0 ? "error" : "warning",
    });
  }
  if (totalOutstanding > 0) {
    alerts.push({
      key: "outstanding",
      label: t("dashboard.alertOutstanding"),
      value: formatUsd(totalOutstanding),
      href: "/orders/payments",
      tone: "warning",
    });
  }
  if (unassignedDeliveries > 0) {
    alerts.push({
      key: "unassigned-deliv",
      label: t("dashboard.alertUnassignedDeliv"),
      value: unassignedDeliveries.toLocaleString(),
      href: "/deliveries",
      tone: "warning",
    });
  }

  const metricCards = overview
    ? [
        {
          label: t("dashboard.todayRevenue"),
          value: formatUsd(todayBooked),
          sub: `${t("dashboard.collectedRevenue")}: ${formatUsd(todayCollected)} · ${formatKhr(todayBooked, khrRate)}`,
          icon: TrendingUp,
          href: "/reports",
        },
        {
          label: t("dashboard.collectedRevenue"),
          value: formatUsd(totalCollected),
          sub: `${t("dashboard.outstandingBalance")}: ${formatUsd(totalOutstanding)} · ${t("dashboard.refundedAmount")}: ${formatUsd(totalRefunded)}`,
          icon: DollarSign,
          href: "/orders/payments",
        },
        {
          label: t("dashboard.todayOrders"),
          value: overview.today.orders.toLocaleString(),
          sub: `${overview.today.onlineOrders} ${t("orders.channelStorefront")} · ${overview.today.posOrders} ${t("orders.channelPos")}`,
          icon: Clock,
          href: "/orders",
        },
        {
          label: t("dashboard.tablesLive"),
          value: tableSummary
            ? `${tableSummary.occupiedTables}/${tableSummary.totalTables}`
            : "—",
          sub: tableSummary
            ? `${tableSummary.availableTables} ${t("dashboard.tablesAvailableUnit")} · ${tableSummary.billRequestedTables} ${t("dashboard.tablesBillUnit")} · ${tableSummary.currentGuests} ${t("dashboard.guestsUnit")}`
            : t("common.loading"),
          icon: Grid2x2,
          href: "/tables",
        },
        {
          label: t("dashboard.kdsLive"),
          value: kdsCounts ? kdsActiveCount.toLocaleString() : "—",
          sub: kdsCounts
            ? `${kdsCounts.NEW} ${t("dashboard.kdsNewUnit")} · ${kdsCounts.PREPARING} ${t("dashboard.kdsPrepUnit")} · ${kdsCounts.READY} ${t("dashboard.kdsReadyUnit")}`
            : t("common.loading"),
          icon: ChefHat,
          href: "/kds",
        },
        {
          label: t("profit.grossProfit"),
          value: analytics ? formatUsd(analytics.kpis.grossProfit) : "—",
          sub: analytics
            ? `${t("profit.grossMargin")}: ${analytics.kpis.grossMarginPercent.toFixed(1)}% · ${t("reports.avgOrder")}: ${formatUsd(analytics.kpis.averageOrderValue)}`
            : t("common.loading"),
          icon: BarChart3,
          href: "/reports/analytics",
        },
      ]
    : [];

  const totalChannelOrders =
    (overview?.ordersByChannel.storefront ?? 0) +
    (overview?.ordersByChannel.pos ?? 0);
  const storefrontPct =
    totalChannelOrders > 0
      ? Math.round(
          ((overview?.ordersByChannel.storefront ?? 0) / totalChannelOrders) *
            100,
        )
      : 0;
  const posPct = totalChannelOrders > 0 ? 100 - storefrontPct : 0;

  const dailyTrend = analytics?.dailyTrend ?? [];
  const maxTrendSales = Math.max(...dailyTrend.map((d) => d.netSales), 1);

  const fulfilmentRows = analytics?.fulfilmentBreakdown ?? [];
  const totalFulfilmentSales = Math.max(
    fulfilmentRows.reduce((sum, r) => sum + r.netSales, 0),
    0,
  );

  const paymentRows = analytics?.paymentBreakdown ?? [];
  const totalPaymentSales = Math.max(
    paymentRows.reduce((sum, r) => sum + r.netSales, 0),
    0,
  );

  function fulfilmentLabel(key: string): string {
    if (key === "delivery") return t("orders.delivery");
    if (key === "pickup") return t("orders.pickup");
    if (key === "dine_in") return t("orders.dineIn");
    return key;
  }

  return (
    <AdminShell title={t("dashboard.title")} subtitle={t("dashboard.subtitle")}>
      <div className="space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2.5">
          <div className="flex flex-wrap items-center gap-2.5">
            {shop && (
              <div className="flex flex-wrap items-center gap-2.5 rounded-sm border border-border bg-card px-3 py-1.5">
                <span className="text-base">{shop.emoji ?? "🍲"}</span>
                <div>
                  <p className="text-sm font-bold leading-tight text-foreground">
                    {shop.name}
                  </p>
                  <p className="text-[11px] text-muted">
                    {shop.openingHours ??
                      `${shop.openingTime ?? "07:00"} – ${shop.closingTime ?? "22:00"}`}{" "}
                    · $1 = {khrRate.toLocaleString()} ៛
                  </p>
                </div>
                <StatusBadge
                  value={shop.currentlyOpen ? "approved" : "rejected"}
                  label={
                    shop.currentlyOpen
                      ? t("dashboard.shopOpenNow")
                      : t("dashboard.shopClosedNow")
                  }
                />
              </div>
            )}

            <Link
              href="/orders/shifts"
              className="flex items-center gap-2 rounded-sm border border-border bg-card px-3 py-1.5 transition-colors hover:border-primary/35"
            >
              <Wallet
                className="h-4 w-4 shrink-0 text-primary dark:text-blue-400"
                aria-hidden
              />
              <div>
                <p className="text-xs font-bold leading-tight text-foreground">
                  {activeShift
                    ? t("dashboard.shiftOpen")
                    : t("dashboard.shiftClosed")}
                </p>
                <p className="text-[11px] text-muted">
                  {activeShift
                    ? `${activeShift.cashier?.name ?? "—"} · ${formatUsd(activeShift.expectedCashUsd)}`
                    : t("dashboard.shiftNoneHint")}
                </p>
              </div>
            </Link>

            {overview && (
              <>
                <Link
                  href="/deliveries"
                  className="flex items-center gap-2 rounded-sm border border-border bg-card px-3 py-1.5 transition-colors hover:border-primary/35"
                >
                  <Truck
                    className="h-4 w-4 shrink-0 text-primary dark:text-blue-400"
                    aria-hidden
                  />
                  <div>
                    <p className="text-xs font-bold leading-tight text-foreground">
                      {t("dashboard.liveOperations")}
                    </p>
                    <p className="text-[11px] text-muted">
                      {overview.orders.active} {t("dashboard.activeOrders")} ·{" "}
                      {unassignedDeliveries} {t("dashboard.awaitingDriverUnit")}
                    </p>
                  </div>
                </Link>

                <Link
                  href="/menu/foods"
                  className="flex items-center gap-2 rounded-sm border border-border bg-card px-3 py-1.5 transition-colors hover:border-primary/35"
                >
                  <UtensilsCrossed
                    className="h-4 w-4 shrink-0 text-primary dark:text-blue-400"
                    aria-hidden
                  />
                  <div>
                    <p className="text-xs font-bold leading-tight text-foreground">
                      {t("dashboard.catalogLive")}
                    </p>
                    <p className="text-[11px] text-muted">
                      {overview.foods.available}/{overview.foods.total}{" "}
                      {t("dashboard.availableFoods")} ·{" "}
                      {overview.customers.toLocaleString()}{" "}
                      {t("dashboard.totalCustomers")}
                    </p>
                  </div>
                </Link>
              </>
            )}
          </div>

          <RefreshButton onRefresh={refreshAll} isFetching={isRefreshing} />
        </div>

        {alerts.length > 0 && (
          <section className="rounded-[var(--radius)] border border-warning/30 bg-warning/5 p-3">
            <div className="mb-2 flex items-center gap-1.5 text-xs font-bold text-warning">
              <AlertTriangle className="h-3.5 w-3.5" aria-hidden />
              <span>{t("dashboard.alertsTitle")}</span>
            </div>
            <div className="flex flex-wrap gap-2">
              {alerts.map((alert) => (
                <Link
                  key={alert.key}
                  href={alert.href}
                  className={
                    alert.tone === "error"
                      ? "inline-flex items-center gap-2 rounded-sm border border-error/30 bg-card px-2.5 py-1 text-xs font-semibold text-error transition-colors hover:bg-error/10"
                      : "inline-flex items-center gap-2 rounded-sm border border-warning/30 bg-card px-2.5 py-1 text-xs font-semibold text-warning transition-colors hover:bg-warning/10"
                  }
                >
                  <span>{alert.label}:</span>
                  <span className="font-bold">{alert.value}</span>
                </Link>
              ))}
            </div>
          </section>
        )}

        {overviewQuery.isLoading ? (
          <LoadingSkeleton rows={3} />
        ) : overviewQuery.isError ? (
          <ErrorState
            message={overviewQuery.error?.message}
            onRetry={() => void overviewQuery.refetch()}
          />
        ) : (
          <>
            <section className="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
              {metricCards.map((card) => (
                <StatCard
                  key={card.label}
                  label={card.label}
                  value={card.value}
                  sub={card.sub}
                  icon={card.icon}
                  href={card.href}
                />
              ))}
            </section>

            <div className="grid gap-4 lg:grid-cols-12">
              <section className="flex flex-col justify-between rounded-[var(--radius)] border border-border bg-card p-4 lg:col-span-7">
                <div>
                  <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <BarChart3
                        className="h-4 w-4 text-primary dark:text-blue-400"
                        aria-hidden
                      />
                      <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                        {t("dashboard.salesAnalysisTitle")}
                      </h2>
                    </div>

                    <div className="flex items-center gap-2">
                      <div className="inline-flex h-8 items-center rounded-sm border border-border bg-surface/70 p-0.5 text-xs font-semibold">
                        {(["7d", "30d"] as const).map((p) => (
                          <button
                            key={p}
                            type="button"
                            onClick={() => setPreset(p)}
                            className={cn(
                              "inline-flex h-full cursor-pointer items-center rounded-xs px-2.5 transition-colors",
                              preset === p
                                ? "bg-primary text-white"
                                : "text-muted hover:text-foreground",
                            )}
                          >
                            {p === "7d"
                              ? t("reports.presetWeek")
                              : t("reports.presetMonth")}
                          </button>
                        ))}
                      </div>
                      <Link
                        href="/reports/analytics"
                        className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline dark:text-blue-400"
                      >
                        {t("dashboard.viewAll")}
                        <ArrowRight className="h-3.5 w-3.5" aria-hidden />
                      </Link>
                    </div>
                  </div>

                  {analytics && (
                    <div className="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                      <div className="rounded-sm border border-border/70 bg-surface/40 p-2.5">
                        <p className="text-[11px] text-muted">
                          {t("profit.netSales")}
                        </p>
                        <p className="mt-0.5 text-sm font-bold text-foreground">
                          {formatUsd(analytics.kpis.netSales)}
                        </p>
                        <p
                          className={cn(
                            "text-[11px] font-semibold",
                            analytics.kpis.netSalesGrowthPercent >= 0
                              ? "text-success"
                              : "text-error",
                          )}
                        >
                          {analytics.kpis.netSalesGrowthPercent >= 0
                            ? `+${analytics.kpis.netSalesGrowthPercent}%`
                            : `${analytics.kpis.netSalesGrowthPercent}%`}
                        </p>
                      </div>
                      <div className="rounded-sm border border-border/70 bg-surface/40 p-2.5">
                        <p className="text-[11px] text-muted">
                          {t("reports.avgOrder")}
                        </p>
                        <p className="mt-0.5 text-sm font-bold text-foreground">
                          {formatUsd(analytics.kpis.averageOrderValue)}
                        </p>
                        <p className="text-[11px] text-muted">
                          {analytics.kpis.ordersCount}{" "}
                          {t("dashboard.ordersCountUnit")}
                        </p>
                      </div>
                      <div className="rounded-sm border border-border/70 bg-surface/40 p-2.5">
                        <p className="text-[11px] text-muted">
                          {t("inv.foodCostPct")}
                        </p>
                        <p className="mt-0.5 text-sm font-bold text-foreground">
                          {analytics.kpis.foodCostPercent.toFixed(1)}%
                        </p>
                        <p className="text-[11px] text-muted">
                          {formatUsd(analytics.kpis.actualIngredientCogs)}
                        </p>
                      </div>
                      <div className="rounded-sm border border-border/70 bg-surface/40 p-2.5">
                        <p className="text-[11px] text-muted">
                          {t("profit.operatingProfit")}
                        </p>
                        <p
                          className={cn(
                            "mt-0.5 text-sm font-bold",
                            analytics.kpis.operatingProfit >= 0
                              ? "text-success"
                              : "text-error",
                          )}
                        >
                          {formatUsd(analytics.kpis.operatingProfit)}
                        </p>
                        <p className="text-[11px] text-muted">
                          {analytics.kpis.operatingMarginPercent.toFixed(1)}%
                        </p>
                      </div>
                    </div>
                  )}

                  {analyticsQuery.isLoading ? (
                    <LoadingSkeleton rows={2} />
                  ) : dailyTrend.length === 0 ? (
                    <EmptyState title={t("dashboard.noAnalysisData")} />
                  ) : (
                    <div className="flex h-40 items-end gap-2 overflow-x-auto pt-4">
                      {dailyTrend.map((point) => {
                        const heightPercent =
                          point.netSales > 0
                            ? Math.max(
                                Math.round(
                                  (point.netSales / maxTrendSales) * 100,
                                ),
                                8,
                              )
                            : 4;
                        const dateObj = new Date(
                          `${point.date}T00:00:00+07:00`,
                        );
                        const shortLabel = Number.isNaN(dateObj.getTime())
                          ? point.date.slice(5)
                          : new Intl.DateTimeFormat(
                              locale === "km" ? "km-KH" : "en-US",
                              {
                                month: "short",
                                day: "numeric",
                                timeZone: CAMBODIA_TIMEZONE,
                              },
                            ).format(dateObj);

                        return (
                          <div
                            key={point.date}
                            className="group flex min-w-5 flex-1 flex-col items-center gap-1.5"
                            title={`${shortLabel}: ${formatUsd(point.netSales)} (${point.ordersCount} ${t("dashboard.ordersCountUnit")})`}
                          >
                            <div className="flex h-28 w-full items-end justify-center border-b border-border/70 px-0.5">
                              <div
                                style={{ height: `${heightPercent}%` }}
                                className="w-full max-w-[30px] rounded-t-xs bg-primary/90 transition-all group-hover:bg-primary"
                              />
                            </div>
                            <span className="truncate text-[11px] font-medium text-muted">
                              {preset === "30d"
                                ? point.date.slice(8)
                                : shortLabel}
                            </span>
                          </div>
                        );
                      })}
                    </div>
                  )}
                </div>

                {overview && (
                  <div className="mt-3 border-t border-border pt-3">
                    <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                      <span className="font-semibold text-muted">
                        {t("dashboard.channelMix")}
                      </span>
                      <span className="flex flex-wrap items-center gap-2.5 font-semibold text-foreground">
                        <span className="inline-flex items-center gap-1.5">
                          <span
                            className="h-2 w-2 rounded-full bg-primary"
                            aria-hidden
                          />
                          {t("orders.channelStorefront")}:{" "}
                          {overview.ordersByChannel.storefront} ({storefrontPct}
                          %)
                        </span>
                        <span className="inline-flex items-center gap-1.5">
                          <span
                            className="h-2 w-2 rounded-full bg-secondary"
                            aria-hidden
                          />
                          {t("orders.channelPos")}:{" "}
                          {overview.ordersByChannel.pos} ({posPct}%)
                        </span>
                      </span>
                    </div>
                    <div className="flex h-1.5 w-full gap-0.5 overflow-hidden rounded-xs bg-surface">
                      <div
                        className="bg-primary transition-all"
                        style={{ width: `${storefrontPct}%` }}
                      />
                      <div
                        className="bg-secondary/85 transition-all"
                        style={{ width: `${posPct}%` }}
                      />
                    </div>
                  </div>
                )}
              </section>

              <section className="flex flex-col justify-between gap-4 rounded-[var(--radius)] border border-border bg-card p-4 lg:col-span-5">
                <div>
                  <div className="mb-3 flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <PieChart
                        className="h-4 w-4 text-primary dark:text-blue-400"
                        aria-hidden
                      />
                      <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                        {t("dashboard.fulfilmentMix")}
                      </h2>
                    </div>
                    <Link
                      href="/reports/analytics"
                      className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline dark:text-blue-400"
                    >
                      {t("dashboard.viewAll")}
                      <ArrowRight className="h-3.5 w-3.5" aria-hidden />
                    </Link>
                  </div>

                  {fulfilmentRows.length === 0 ? (
                    <p className="text-xs text-muted">
                      {t("dashboard.noAnalysisData")}
                    </p>
                  ) : (
                    <div className="space-y-2.5">
                      {fulfilmentRows.map((row) => {
                        const pct =
                          totalFulfilmentSales > 0
                            ? Math.round(
                                (row.netSales / totalFulfilmentSales) * 100,
                              )
                            : 0;
                        return (
                          <div key={row.fulfilment} className="space-y-1">
                            <div className="flex items-center justify-between text-xs">
                              <span className="font-semibold text-foreground">
                                {fulfilmentLabel(row.fulfilment)} (
                                {row.ordersCount})
                              </span>
                              <span className="font-bold text-foreground">
                                {formatUsd(row.netSales)} · {pct}%
                              </span>
                            </div>
                            <div className="h-1.5 w-full overflow-hidden rounded-xs bg-surface">
                              <div
                                className="h-full bg-primary/90 transition-all"
                                style={{
                                  width: `${Math.max(pct, row.netSales > 0 ? 4 : 0)}%`,
                                }}
                              />
                            </div>
                          </div>
                        );
                      })}
                    </div>
                  )}
                </div>

                <div className="border-t border-border pt-3">
                  <div className="mb-2.5 flex items-center gap-2">
                    <DollarSign
                      className="h-4 w-4 text-secondary"
                      aria-hidden
                    />
                    <h3 className="font-[family-name:var(--font-display)] text-sm font-bold text-foreground">
                      {t("dashboard.paymentMix")}
                    </h3>
                  </div>

                  {paymentRows.length === 0 ? (
                    <p className="text-xs text-muted">
                      {t("dashboard.noAnalysisData")}
                    </p>
                  ) : (
                    <div className="space-y-2">
                      {paymentRows.map((row) => {
                        const pct =
                          totalPaymentSales > 0
                            ? Math.round(
                                (row.netSales / totalPaymentSales) * 100,
                              )
                            : 0;
                        return (
                          <div key={row.method} className="space-y-1">
                            <div className="flex items-center justify-between text-xs">
                              <span className="font-semibold text-foreground">
                                {t(paymentMethodLabelKey(row.method))} (
                                {row.ordersCount})
                              </span>
                              <span className="font-bold text-foreground">
                                {formatUsd(row.netSales)} · {pct}%
                              </span>
                            </div>
                            <div className="h-1.5 w-full overflow-hidden rounded-xs bg-surface">
                              <div
                                className="h-full bg-secondary/80 transition-all"
                                style={{
                                  width: `${Math.max(pct, row.netSales > 0 ? 4 : 0)}%`,
                                }}
                              />
                            </div>
                          </div>
                        );
                      })}
                    </div>
                  )}
                </div>
              </section>
            </div>
          </>
        )}

        {(overview || invCards) && (
          <div className="grid gap-4 lg:grid-cols-3">
            {overview && (
              <section className="flex flex-col justify-between rounded-[var(--radius)] border border-border bg-card p-4">
                <div>
                  <div className="mb-3 flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <Truck
                        className="h-4 w-4 text-primary dark:text-blue-400"
                        aria-hidden
                      />
                      <h2 className="font-[family-name:var(--font-display)] text-sm font-bold text-foreground">
                        {t("dashboard.orderFlowTitle")}
                      </h2>
                    </div>
                    <Link
                      href="/orders"
                      className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline dark:text-blue-400"
                    >
                      {t("dashboard.viewAll")}
                      <ArrowRight className="h-3.5 w-3.5" aria-hidden />
                    </Link>
                  </div>

                  <div className="grid grid-cols-2 gap-1.5">
                    {(
                      [
                        "PENDING",
                        "PREPARING",
                        "READY",
                        "OUT_FOR_DELIVERY",
                        "DELIVERED",
                        "CANCELLED",
                      ] as const
                    ).map((status) => (
                      <div
                        key={status}
                        className="flex items-center justify-between gap-2 rounded-sm border border-border/60 bg-surface/40 px-2.5 py-1.5"
                      >
                        <span className="truncate text-[11px] font-medium text-muted">
                          {t(orderStatusLabelKey(status))}
                        </span>
                        <span className="text-xs font-bold text-foreground">
                          {overview.ordersByStatus[status] ?? 0}
                        </span>
                      </div>
                    ))}
                  </div>
                </div>

                {analytics && (
                  <div className="mt-3 flex items-center justify-between gap-2 border-t border-border pt-2.5 text-[11px]">
                    <span className="text-muted">
                      {t("dashboard.deliveryRateLabel")}:{" "}
                      <strong className="text-foreground">
                        {analytics.kpis.deliveryCompletionRatePercent.toFixed(
                          0,
                        )}
                        %
                      </strong>
                    </span>
                    <span className="text-muted">
                      {t("dashboard.loyaltyPointsLabel")}:{" "}
                      <strong className="text-foreground">
                        +{analytics.kpis.loyaltyPointsEarned.toLocaleString()}
                      </strong>
                    </span>
                  </div>
                )}
              </section>
            )}

            <section className="flex flex-col justify-between rounded-[var(--radius)] border border-border bg-card p-4">
              <div>
                <div className="mb-3 flex items-center justify-between gap-2">
                  <div className="flex items-center gap-2">
                    <ChefHat
                      className="h-4 w-4 text-primary dark:text-blue-400"
                      aria-hidden
                    />
                    <h2 className="font-[family-name:var(--font-display)] text-sm font-bold text-foreground">
                      {t("dashboard.liveKitchenTablesTitle")}
                    </h2>
                  </div>
                  <Link
                    href="/kds"
                    className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline dark:text-blue-400"
                  >
                    {t("dashboard.viewAll")}
                    <ArrowRight className="h-3.5 w-3.5" aria-hidden />
                  </Link>
                </div>

                {activeTickets.length === 0 ? (
                  <p className="rounded-sm border border-border/60 bg-surface/40 px-3 py-2 text-xs text-muted">
                    {t("dashboard.noActiveTickets")}
                  </p>
                ) : (
                  <div className="space-y-1.5">
                    {activeTickets.map((ticket) => (
                      <Link
                        key={ticket.id}
                        href="/kds"
                        className="flex items-center justify-between gap-2 rounded-sm border border-border/60 bg-surface/40 px-2.5 py-1.5 text-xs transition-colors hover:border-primary/35 hover:bg-surface/70"
                      >
                        <div className="flex min-w-0 items-center gap-1.5">
                          <span className="font-bold text-foreground">
                            {ticket.orderNumber}
                          </span>
                          <StatusBadge
                            value={ticket.status}
                            label={t(kitchenStatusLabelKey(ticket.status))}
                          />
                        </div>
                        <span className="shrink-0 text-[11px] font-semibold text-muted">
                          {Math.max(1, Math.round(ticket.elapsedSeconds / 60))}{" "}
                          {t("dashboard.minWaitUnit")}
                        </span>
                      </Link>
                    ))}
                  </div>
                )}
              </div>

              {floors.length > 0 && (
                <div className="mt-3 space-y-1 border-t border-border pt-2.5">
                  {floors.slice(0, 3).map((floor) => (
                    <Link
                      key={floor.id}
                      href="/tables"
                      className="flex items-center justify-between text-[11px] text-muted hover:text-primary"
                    >
                      <span className="truncate font-semibold text-foreground">
                        {locale === "km" && floor.nameKm
                          ? floor.nameKm
                          : floor.name}
                      </span>
                      <span>
                        {floor.occupiedCount}/{floor.tablesCount} ·{" "}
                        {floor.availableCount} {t("tables.available")}
                      </span>
                    </Link>
                  ))}
                </div>
              )}
            </section>

            {invCards && (
              <section className="flex flex-col justify-between rounded-[var(--radius)] border border-border bg-card p-4">
                <div>
                  <div className="mb-3 flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <Package
                        className="h-4 w-4 text-primary dark:text-blue-400"
                        aria-hidden
                      />
                      <h2 className="font-[family-name:var(--font-display)] text-sm font-bold text-foreground">
                        {t("dashboard.inventoryOverviewTitle")}
                      </h2>
                    </div>
                    <Link
                      href="/inventory"
                      className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline dark:text-blue-400"
                    >
                      {t("dashboard.viewAll")}
                      <ArrowRight className="h-3.5 w-3.5" aria-hidden />
                    </Link>
                  </div>

                  <div className="grid grid-cols-2 gap-1.5">
                    <div className="rounded-sm border border-border/60 bg-surface/40 px-2.5 py-1.5">
                      <p className="text-[11px] text-muted">
                        {t("inv.valuationUsd")}
                      </p>
                      <p className="text-xs font-bold text-foreground">
                        {formatUsd(invCards.inventoryValuationUsd)}
                      </p>
                    </div>
                    <div className="rounded-sm border border-border/60 bg-surface/40 px-2.5 py-1.5">
                      <p className="text-[11px] text-muted">
                        {t("inv.pendingPo")}
                      </p>
                      <p className="text-xs font-bold text-foreground">
                        {invCards.pendingPurchaseOrders}
                      </p>
                    </div>
                    <div className="rounded-sm border border-border/60 bg-surface/40 px-2.5 py-1.5">
                      <p className="text-[11px] text-muted">
                        {t("inv.actualCogs")}
                      </p>
                      <p className="text-xs font-bold text-foreground">
                        {formatUsd(invCards.actualIngredientCogsUsd)}
                      </p>
                    </div>
                    <div className="rounded-sm border border-border/60 bg-surface/40 px-2.5 py-1.5">
                      <p className="text-[11px] text-muted">
                        {t("inv.wasteCost")}
                      </p>
                      <p className="text-xs font-bold text-foreground">
                        {formatUsd(invCards.totalWasteCostUsd)}
                      </p>
                    </div>
                  </div>
                </div>

                <div className="mt-3 border-t border-border pt-2.5">
                  {lowStockList.length === 0 ? (
                    <p className="text-[11px] text-muted">
                      {t("dashboard.noLowStockAlerts")}
                    </p>
                  ) : (
                    <div className="space-y-1">
                      {lowStockList.map((row) => (
                        <Link
                          key={row.key}
                          href="/inventory/ingredients"
                          className="flex items-center justify-between gap-2 text-[11px] hover:text-primary"
                        >
                          <span className="truncate font-semibold text-foreground">
                            {row.name}
                          </span>
                          <span
                            className={
                              row.isOut
                                ? "font-bold text-error"
                                : "font-bold text-warning"
                            }
                          >
                            {row.available} {row.unit}
                          </span>
                        </Link>
                      ))}
                    </div>
                  )}
                </div>
              </section>
            )}
          </div>
        )}

        <div className="grid gap-4 lg:grid-cols-2">
          <section className="rounded-[var(--radius)] border border-border bg-card p-4">
            <div className="mb-3 flex items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <Flame
                  className="h-4 w-4 text-primary dark:text-blue-400"
                  aria-hidden
                />
                <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                  {t("dashboard.topFoodsTitle")}
                </h2>
              </div>
              <Link
                href="/menu/foods"
                className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline dark:text-blue-400"
              >
                {t("dashboard.viewAll")}
                <ArrowRight className="h-3.5 w-3.5" aria-hidden />
              </Link>
            </div>

            {!overview?.topFoods || overview.topFoods.length === 0 ? (
              <EmptyState title={t("dashboard.topFoodsEmpty")} />
            ) : (
              <div className="space-y-2">
                {overview.topFoods.slice(0, 5).map((item) => (
                  <div
                    key={item.foodId}
                    className="flex items-center justify-between gap-3 rounded-sm border border-border/70 bg-surface/30 p-2.5"
                  >
                    <div className="flex min-w-0 items-center gap-2.5">
                      <ProductImage
                        imageUrl={item.imageUrl}
                        alt={item.name}
                        emoji={item.emoji}
                      />
                      <div className="min-w-0">
                        <p className="truncate text-sm font-semibold text-foreground">
                          {item.name}
                        </p>
                        <p className="text-xs text-muted">
                          {item.quantitySold} {t("dashboard.soldCount")}
                        </p>
                      </div>
                    </div>
                    <div className="shrink-0 text-right">
                      <p className="text-sm font-bold text-foreground">
                        {formatUsd(item.revenue)}
                      </p>
                      <p className="text-[11px] text-muted">
                        {formatKhr(item.revenue, khrRate)}
                      </p>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </section>

          <section className="rounded-[var(--radius)] border border-border bg-card p-4">
            <div className="mb-3 flex items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <TicketPercent
                  className="h-4 w-4 text-primary dark:text-blue-400"
                  aria-hidden
                />
                <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                  {t("dashboard.recentOrders")}
                </h2>
              </div>
              <Link
                href="/orders"
                className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline dark:text-blue-400"
              >
                {t("dashboard.viewAll")}
                <ArrowRight className="h-3.5 w-3.5" aria-hidden />
              </Link>
            </div>

            {recentOrdersQuery.isLoading ? (
              <LoadingSkeleton rows={4} />
            ) : recentOrdersQuery.isError ? (
              <ErrorState
                message={recentOrdersQuery.error?.message}
                onRetry={() => void recentOrdersQuery.refetch()}
              />
            ) : !recentOrdersQuery.data ||
              recentOrdersQuery.data.length === 0 ? (
              <EmptyState title={t("dashboard.recentOrdersEmpty")} />
            ) : (
              <div className="space-y-2">
                {recentOrdersQuery.data.map((order) => (
                  <Link
                    key={order.id}
                    href="/orders"
                    className="flex items-center justify-between gap-3 rounded-sm border border-border/70 bg-surface/30 p-2.5 transition-colors hover:border-primary/35 hover:bg-surface/60"
                  >
                    <div className="min-w-0">
                      <div className="flex flex-wrap items-center gap-1.5">
                        <p className="text-sm font-bold text-foreground">
                          {order.number}
                        </p>
                        <StatusBadge
                          value={order.status}
                          label={t(orderStatusLabelKey(order.status))}
                        />
                        <StatusBadge
                          value={order.paymentStatus}
                          label={t(paymentStatusLabelKey(order.paymentStatus))}
                        />
                      </div>
                      <p className="mt-0.5 truncate text-xs text-muted">
                        {order.customerName ?? t("pos.walkInDefault")} ·{" "}
                        {fulfilmentLabel(order.fulfilment)} ·{" "}
                        {order.channel === "pos"
                          ? t("orders.channelPos")
                          : t("orders.channelStorefront")}{" "}
                        · {formatDateTime(order.createdAt, locale)}
                      </p>
                    </div>
                    <div className="shrink-0 text-right">
                      <p className="text-sm font-bold text-foreground">
                        {formatUsd(order.summary.total)}
                      </p>
                      <p className="text-[11px] text-muted">
                        {order.lines.length} {t("orders.itemsLabel")} ·{" "}
                        {formatKhr(order.summary.total, khrRate)}
                      </p>
                    </div>
                  </Link>
                ))}
              </div>
            )}
          </section>
        </div>
      </div>
    </AdminShell>
  );
}
