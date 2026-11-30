"use client";

import { useQuery } from "@tanstack/react-query";
import {
  ArrowRight,
  BarChart3,
  Calculator,
  Clock,
  DollarSign,
  Flame,
  ReceiptText,
  RefreshCw,
  Settings,
  TicketPercent,
  TrendingUp,
  Users,
  UtensilsCrossed,
} from "lucide-react";
import Link from "next/link";
import { RevenueBarChart } from "@/components/charts/revenue-chart";
import { AdminShell } from "@/components/layout/admin-shell";
import { Button } from "@/components/ui/button";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  StatusBadge,
} from "@/components/ui/state-views";
import { API_BASE_URL, api } from "@/lib/api";
import { useAuthSession } from "@/lib/auth";
import { useLanguage } from "@/lib/i18n";
import { orderStatusLabelKey } from "@/lib/labels";
import { formatDateTime, formatKhr, formatUsd, resolveMediaUrl } from "@/lib/utils";
import type { AdminOrder, AdminOverview } from "@/types";

export default function AdminDashboardPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const enabled = Boolean(session.token);

  const overviewQuery = useQuery({
    queryKey: ["admin-overview"],
    queryFn: async () => {
      const res = await api.get<AdminOverview>("/admin/overview");
      return res.data;
    },
    enabled,
  });

  const recentOrdersQuery = useQuery({
    queryKey: ["admin-orders", { page: 1, perPage: 6 }],
    queryFn: async () => {
      const res = await api.get<AdminOrder[]>("/admin/orders?per_page=6");
      return res.data;
    },
    enabled,
  });

  function refreshAll() {
    void Promise.all([overviewQuery.refetch(), recentOrdersQuery.refetch()]);
  }

  const overview = overviewQuery.data;
  const shop = overview?.shop;
  const khrRate = shop?.exchangeRate ?? 4100;

  const todayBooked = overview?.today.bookedRevenue ?? overview?.today.revenue ?? 0;
  const todayCollected = overview?.today.collectedRevenue ?? 0;
  const totalBooked = overview?.orders.bookedRevenue ?? overview?.orders.revenue ?? 0;
  const totalCollected = overview?.orders.collectedRevenue ?? 0;
  const totalOutstanding = overview?.orders.outstandingBalance ?? 0;
  const totalRefunded = overview?.orders.refundedAmount ?? 0;

  const metricCards = overview
    ? [
        {
          label: `${t("dashboard.todayRevenue")} (${t("dashboard.bookedRevenue")})`,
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
          href: "/reports",
        },
        {
          label: t("dashboard.todayOrders"),
          value: overview.today.orders.toLocaleString(),
          sub: `${overview.today.onlineOrders} ${t("orders.channelStorefront")} · ${overview.today.posOrders} ${t("orders.channelPos")}`,
          icon: Clock,
          href: "/orders",
        },
        {
          label: t("dashboard.totalOrders"),
          value: overview.orders.total.toLocaleString(),
          sub: `${overview.orders.pending} ${t("dashboard.pendingOrders")} · ${overview.orders.active} ${t("dashboard.activeOrders")} · ${overview.orders.delivered} ${t("dashboard.deliveredOrders")}`,
          icon: ReceiptText,
          href: "/orders",
        },
        {
          label: t("dashboard.bookedRevenue"),
          value: formatUsd(totalBooked),
          sub: formatKhr(totalBooked, khrRate),
          icon: UtensilsCrossed,
          href: "/reports",
        },
        {
          label: t("dashboard.totalCustomers"),
          value: overview.customers.toLocaleString(),
          sub: `${overview.foods.available}/${overview.foods.total} ${t("dashboard.availableFoods")} · ${overview.coupons} ${t("dashboard.activeCoupons")}`,
          icon: Users,
          href: "/users",
        },
      ]
    : [];

  return (
    <AdminShell title={t("dashboard.title")} subtitle={t("dashboard.subtitle")}>
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          {shop ? (
            <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-border bg-card px-4 py-2.5">
              <span className="text-lg">{shop.emoji ?? "🍲"}</span>
              <div>
                <p className="text-sm font-bold text-foreground">{shop.name}</p>
                <p className="text-xs text-muted">
                  {shop.openingHours ?? `${shop.openingTime ?? "07:00"} – ${shop.closingTime ?? "22:00"}`}
                </p>
              </div>
              <StatusBadge
                value={shop.currentlyOpen ? "approved" : "rejected"}
                label={shop.currentlyOpen ? t("dashboard.shopOpenNow") : t("dashboard.shopClosedNow")}
              />
            </div>
          ) : (
            <div />
          )}

          <div className="flex flex-wrap items-center gap-2">
            <Link href="/pos">
              <Button size="sm">
                <Calculator className="h-4 w-4" aria-hidden />
                {t("dashboard.quickPos")}
              </Button>
            </Link>
            <Link href="/settings">
              <Button variant="outline" size="sm">
                <Settings className="h-4 w-4" aria-hidden />
                {t("dashboard.quickSettings")}
              </Button>
            </Link>
            <Button variant="outline" size="sm" onClick={refreshAll}>
              <RefreshCw className="h-4 w-4" aria-hidden />
              {t("common.refresh")}
            </Button>
          </div>
        </div>

        {overviewQuery.isLoading ? (
          <LoadingSkeleton rows={3} />
        ) : overviewQuery.isError ? (
          <ErrorState
            message={overviewQuery.error?.message}
            onRetry={() => void overviewQuery.refetch()}
          />
        ) : (
          <>
            <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
              {metricCards.map((card) => {
                const Icon = card.icon;
                return (
                  <Link
                    key={card.label}
                    href={card.href}
                    className="group rounded-[var(--radius)] border border-border bg-card p-5 transition-colors hover:border-primary/40"
                  >
                    <div className="flex items-start justify-between gap-3">
                      <div className="min-w-0">
                        <p className="text-xs font-semibold uppercase tracking-wide text-muted">
                          {card.label}
                        </p>
                        <p className="mt-2 font-[family-name:var(--font-display)] text-2xl font-bold text-foreground">
                          {card.value}
                        </p>
                        <p className="mt-1 truncate text-xs text-muted">{card.sub}</p>
                      </div>
                      <div className="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-primary-soft text-primary transition-colors group-hover:bg-primary group-hover:text-white">
                        <Icon className="h-5 w-5" aria-hidden />
                      </div>
                    </div>
                  </Link>
                );
              })}
            </section>

            <div className="grid gap-6 lg:grid-cols-2">
              <section className="rounded-[var(--radius)] border border-border bg-card p-5">
                <div className="mb-2 flex items-center justify-between gap-2">
                  <div className="flex items-center gap-2">
                    <BarChart3 className="h-4 w-4 text-primary" aria-hidden />
                    <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                      {t("dashboard.revenueChartTitle")}
                    </h2>
                  </div>
                  <Link
                    href="/reports"
                    className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
                  >
                    {t("dashboard.viewAll")}
                    <ArrowRight className="h-3.5 w-3.5" aria-hidden />
                  </Link>
                </div>
                <RevenueBarChart data={overview?.revenueSeries ?? []} />
              </section>

              <section className="rounded-[var(--radius)] border border-border bg-card p-5">
                <div className="mb-4 flex items-center justify-between gap-2">
                  <div className="flex items-center gap-2">
                    <Flame className="h-4 w-4 text-primary" aria-hidden />
                    <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                      {t("dashboard.topFoodsTitle")}
                    </h2>
                  </div>
                  <Link
                    href="/foods"
                    className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
                  >
                    {t("dashboard.viewAll")}
                    <ArrowRight className="h-3.5 w-3.5" aria-hidden />
                  </Link>
                </div>

                {!overview?.topFoods || overview.topFoods.length === 0 ? (
                  <EmptyState title={t("dashboard.topFoodsEmpty")} />
                ) : (
                  <div className="space-y-2.5">
                    {overview.topFoods.map((item) => {
                      const img = resolveMediaUrl(item.imageUrl, API_BASE_URL);
                      return (
                        <div
                          key={item.foodId}
                          className="flex items-center justify-between gap-3 rounded-xl border border-border bg-background/60 p-3"
                        >
                          <div className="flex min-w-0 items-center gap-3">
                            {img ? (
                              // eslint-disable-next-line @next/next/no-img-element
                              <img
                                src={img}
                                alt={item.name}
                                className="h-10 w-10 shrink-0 rounded-lg border border-border object-cover"
                              />
                            ) : (
                              <div className="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-primary-soft text-lg">
                                {item.emoji ?? "🍲"}
                              </div>
                            )}
                            <div className="min-w-0">
                              <p className="truncate text-sm font-semibold text-foreground">
                                {item.name}
                              </p>
                              <p className="text-xs text-muted">
                                {item.quantitySold} {t("dashboard.soldCount")}
                              </p>
                            </div>
                          </div>
                          <p className="shrink-0 text-sm font-bold text-foreground">
                            {formatUsd(item.revenue)}
                          </p>
                        </div>
                      );
                    })}
                  </div>
                )}
              </section>
            </div>
          </>
        )}

        <section className="rounded-[var(--radius)] border border-border bg-card p-5">
          <div className="mb-4 flex items-center justify-between gap-2">
            <div className="flex items-center gap-2">
              <TicketPercent className="h-4 w-4 text-primary" aria-hidden />
              <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                {t("dashboard.recentOrders")}
              </h2>
            </div>
            <Link
              href="/orders"
              className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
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
          ) : !recentOrdersQuery.data || recentOrdersQuery.data.length === 0 ? (
            <EmptyState title={t("dashboard.recentOrdersEmpty")} />
          ) : (
            <div className="grid gap-3 md:grid-cols-2">
              {recentOrdersQuery.data.map((order) => (
                <Link
                  key={order.id}
                  href="/orders"
                  className="flex items-center justify-between gap-3 rounded-xl border border-border bg-background/60 p-3.5 transition-colors hover:border-primary/40"
                >
                  <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                      <p className="text-sm font-bold text-foreground">{order.number}</p>
                      <StatusBadge
                        value={order.status}
                        label={t(orderStatusLabelKey(order.status))}
                      />
                    </div>
                    <p className="mt-0.5 truncate text-xs text-muted">
                      {order.customerName ?? t("pos.walkInDefault")} ·{" "}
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
                    <p className="text-xs text-muted">
                      {order.lines.length} {t("orders.itemsLabel")}
                    </p>
                  </div>
                </Link>
              ))}
            </div>
          )}
        </section>
      </div>
    </AdminShell>
  );
}
