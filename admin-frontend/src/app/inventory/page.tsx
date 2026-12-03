"use client";

import { useQuery } from "@tanstack/react-query";
import {
  AlertTriangle,
  ArrowRight,
  Boxes,
  ChefHat,
  ClipboardCheck,
  DollarSign,
  PackageX,
  Plus,
  ShoppingCart,
  Trash2,
} from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { InventorySubnav } from "@/components/shared/inventory-subnav";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { ErrorState, LoadingSkeleton } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { cn, formatDateTime, formatKhr, formatUsd } from "@/lib/utils";
import type { AdminShop, InventoryDashboardData } from "@/types";

export default function InventoryDashboardPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const [dateFrom, setDateFrom] = useState("");
  const [dateTo, setDateTo] = useState("");

  const shopQuery = useQuery({
    queryKey: ["primary-shop"],
    queryFn: async () => (await api.get<AdminShop>("/shop", { skipAuthRedirect: true })).data,
    enabled: Boolean(session.authenticated),
  });
  const khrRate = shopQuery.data?.exchangeRate ?? 4100;

  const dashboardQuery = useQuery({
    queryKey: ["inventory-dashboard", dateFrom, dateTo],
    queryFn: async () => {
      const qs = new URLSearchParams();
      if (dateFrom) qs.set("date_from", dateFrom);
      if (dateTo) qs.set("date_to", dateTo);
      const q = qs.toString();
      const res = await api.get<InventoryDashboardData>(
        `/admin/reports/inventory-dashboard${q ? `?${q}` : ""}`
      );
      return res.data;
    },
    enabled: Boolean(session.authenticated),
  });

  const data = dashboardQuery.data;
  const maxTrend = Math.max(
    1,
    ...(data?.charts.trends ?? []).map((d) =>
      Math.max(d.purchasedCostUsd, d.consumedCogsUsd, d.wasteCostUsd)
    )
  );

  return (
    <AdminShell title={t("inv.dashboardTitle")} subtitle={t("inv.dashboardSubtitle")}>
      <InventorySubnav />

      <div className="space-y-5">
        {/* Filter Bar + Quick Actions */}
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius)] border border-border bg-card p-4">
          <div className="flex flex-wrap items-center gap-2 text-xs">
            <label className="flex items-center gap-1.5 font-semibold text-muted">
              <span>{t("common.dateFrom")}</span>
              <input
                type="date"
                value={dateFrom}
                onChange={(e) => setDateFrom(e.target.value)}
                className="h-9 rounded-sm border border-border bg-background px-2.5 text-foreground outline-none focus:border-primary"
              />
            </label>
            <label className="flex items-center gap-1.5 font-semibold text-muted">
              <span>{t("common.dateTo")}</span>
              <input
                type="date"
                value={dateTo}
                onChange={(e) => setDateTo(e.target.value)}
                className="h-9 rounded-sm border border-border bg-background px-2.5 text-foreground outline-none focus:border-primary"
              />
            </label>
          </div>

          <div className="flex flex-wrap gap-2">
            <Link href="/inventory/ingredients">
              <Button size="sm" variant="outline">
                <Plus className="h-3.5 w-3.5" aria-hidden />
                {t("inv.createIngredient")}
              </Button>
            </Link>
            <Link href="/inventory/purchases">
              <Button size="sm" variant="outline">
                <ShoppingCart className="h-3.5 w-3.5" aria-hidden />
                {t("po.createPo")}
              </Button>
            </Link>
            <Link href="/inventory/stock-counts">
              <Button size="sm" variant="outline">
                <ClipboardCheck className="h-3.5 w-3.5" aria-hidden />
                {t("count.createSession")}
              </Button>
            </Link>
            <Link href="/inventory/waste">
              <Button size="sm" variant="outline">
                <Trash2 className="h-3.5 w-3.5" aria-hidden />
                {t("waste.reportWaste")}
              </Button>
            </Link>
          </div>
        </div>

        {dashboardQuery.isLoading ? (
          <LoadingSkeleton rows={6} />
        ) : dashboardQuery.isError || !data ? (
          <ErrorState
            message={
              dashboardQuery.error instanceof Error
                ? dashboardQuery.error.message
                : t("common.errorTitle")
            }
            onRetry={() => dashboardQuery.refetch()}
          />
        ) : (
          <>
            {/* KPI Summary Cards */}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <KpiCard
                label={t("inv.valuationUsd")}
                value={formatUsd(data.cards.inventoryValuationUsd)}
                hint={formatKhr(data.cards.inventoryValuationUsd, khrRate)}
                icon={DollarSign}
                tone="primary"
              />
              <KpiCard
                label={t("inv.totalIngredients")}
                value={String(data.cards.totalIngredients)}
                hint={`${t("inv.lowStockAlerts")}: ${data.cards.lowStockIngredients}`}
                icon={Boxes}
                tone="info"
              />
              <KpiCard
                label={t("inv.lowStockAlerts")}
                value={String(data.cards.lowStockIngredients)}
                hint={`${t("inv.outOfStock")}: ${data.cards.outOfStockIngredients}`}
                icon={AlertTriangle}
                tone={data.cards.lowStockIngredients > 0 ? "warning" : "success"}
              />
              <KpiCard
                label={t("inv.outOfStock")}
                value={String(data.cards.outOfStockIngredients)}
                hint={`${t("inv.pendingPo")}: ${data.cards.pendingPurchaseOrders}`}
                icon={PackageX}
                tone={data.cards.outOfStockIngredients > 0 ? "error" : "success"}
              />
              <KpiCard
                label={t("inv.actualCogs")}
                value={formatUsd(data.cards.actualIngredientCogsUsd)}
                hint={formatKhr(data.cards.actualIngredientCogsUsd, khrRate)}
                icon={ChefHat}
                tone="primary"
              />
              <KpiCard
                label={t("inv.foodCostPct")}
                value={`${data.cards.foodCostPercent.toFixed(1)}%`}
                hint={formatUsd(data.cards.estimatedRecipeCostUsd)}
                icon={ChefHat}
                tone={data.cards.foodCostPercent > 40 ? "warning" : "success"}
              />
              <KpiCard
                label={t("inv.wasteCost")}
                value={formatUsd(data.cards.totalWasteCostUsd)}
                hint={formatKhr(data.cards.totalWasteCostUsd, khrRate)}
                icon={Trash2}
                tone={data.cards.totalWasteCostUsd > 0 ? "warning" : "info"}
              />
              <KpiCard
                label={t("inv.pendingPo")}
                value={String(data.cards.pendingPurchaseOrders)}
                hint={`${t("po.receiveGoods")}: ${data.cards.pendingGoodsReceipts}`}
                icon={ShoppingCart}
                tone="info"
              />
            </div>

            {/* Trends & Top Consumed */}
            <div className="grid gap-5 lg:grid-cols-3">
              <section className="rounded-[var(--radius)] border border-border bg-card p-5 lg:col-span-2">
                <div className="mb-4 flex items-center justify-between">
                  <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                    {t("inv.usageTrend")}
                  </h2>
                  <span className="text-xs text-muted">
                    {data.range.from} – {data.range.to}
                  </span>
                </div>
                {data.charts.trends.length === 0 ? (
                  <p className="py-12 text-center text-xs text-muted">{t("common.emptyTitle")}</p>
                ) : (
                  <div className="space-y-3">
                    <div className="flex h-44 items-end gap-2 overflow-x-auto pb-2">
                      {data.charts.trends.slice(-14).map((pt) => {
                        const cogsH = Math.max(4, Math.round((pt.consumedCogsUsd / maxTrend) * 140));
                        const purH = Math.max(2, Math.round((pt.purchasedCostUsd / maxTrend) * 140));
                        return (
                          <div
                            key={pt.date}
                            className="flex min-w-[36px] flex-1 flex-col items-center gap-1"
                            title={`${pt.date}: COGS ${formatUsd(pt.consumedCogsUsd)}, PO ${formatUsd(pt.purchasedCostUsd)}, Waste ${formatUsd(pt.wasteCostUsd)}`}
                          >
                            <div className="flex w-full items-end justify-center gap-1">
                              <div
                                className="w-2.5 rounded-t bg-primary transition-all"
                                style={{ height: `${cogsH}px` }}
                              />
                              <div
                                className="w-2.5 rounded-t bg-success/75 transition-all"
                                style={{ height: `${purH}px` }}
                              />
                            </div>
                            <span className="text-[10px] text-muted">{pt.date.slice(5)}</span>
                          </div>
                        );
                      })}
                    </div>
                    <div className="flex flex-wrap items-center gap-4 text-xs text-muted">
                      <span className="inline-flex items-center gap-1.5">
                        <span className="h-2.5 w-2.5 rounded bg-primary" />
                        {t("inv.actualCogs")}
                      </span>
                      <span className="inline-flex items-center gap-1.5">
                        <span className="h-2.5 w-2.5 rounded bg-success/75" />
                        {t("tx.purchaseReceived")}
                      </span>
                    </div>
                  </div>
                )}
              </section>

              <section className="rounded-[var(--radius)] border border-border bg-card p-5">
                <div className="mb-3 flex items-center justify-between">
                  <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                    {t("inv.topConsumed")}
                  </h2>
                  <Link
                    href="/inventory/transactions"
                    className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
                  >
                    <span>{t("dashboard.viewAll")}</span>
                    <ArrowRight className="h-3 w-3" aria-hidden />
                  </Link>
                </div>
                {data.charts.topConsumedIngredients.length === 0 ? (
                  <p className="py-10 text-center text-xs text-muted">{t("common.emptyTitle")}</p>
                ) : (
                  <ul className="space-y-2.5 text-xs">
                    {data.charts.topConsumedIngredients.slice(0, 6).map((row) => (
                      <li
                        key={row.ingredientId}
                        className="flex items-center justify-between rounded-sm border border-border bg-background/60 px-3 py-2"
                      >
                        <div className="min-w-0">
                          <Link
                            href={`/inventory/ingredients/${row.ingredientId}`}
                            className="truncate font-bold text-foreground hover:text-primary"
                          >
                            {row.name}
                          </Link>
                          <p className="text-[11px] text-muted">
                            {row.consumedQty} {row.unitCode ?? ""}
                          </p>
                        </div>
                        <span className="font-bold text-primary">
                          {formatUsd(row.totalCostUsd)}
                        </span>
                      </li>
                    ))}
                  </ul>
                )}
              </section>
            </div>

            {/* Alerts Grid: Low Stock / Out of Stock / Expiring Batches / Cost Changes */}
            <div className="grid gap-5 lg:grid-cols-2">
              <section className="rounded-[var(--radius)] border border-border bg-card p-5">
                <div className="mb-3 flex items-center justify-between">
                  <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                    {t("inv.lowStockAlerts")} & {t("inv.outOfStock")}
                  </h2>
                  <Link
                    href="/inventory/ingredients?stock_state=LOW_STOCK"
                    className="text-xs font-semibold text-primary hover:underline"
                  >
                    {t("dashboard.viewAll")}
                  </Link>
                </div>
                {data.alerts.outOfStock.length === 0 && data.alerts.lowStock.length === 0 ? (
                  <p className="py-8 text-center text-xs text-muted">{t("common.emptyTitle")}</p>
                ) : (
                  <div className="space-y-2 text-xs">
                    {data.alerts.outOfStock.map((item) => (
                      <Link
                        key={`oos-${item.ingredientId}`}
                        href={`/inventory/ingredients/${item.ingredientId}`}
                        className="flex items-center justify-between rounded-sm border border-error/30 bg-error/5 px-3 py-2 hover:bg-error/10"
                      >
                        <div>
                          <span className="font-bold text-error">{item.name}</span>
                          <p className="text-[11px] text-muted">{item.sku}</p>
                        </div>
                        <span className="font-bold text-error">
                          {item.availableStock} {item.unitCode ?? ""}
                        </span>
                      </Link>
                    ))}
                    {data.alerts.lowStock.map((item) => (
                      <Link
                        key={`low-${item.ingredientId}`}
                        href={`/inventory/ingredients/${item.ingredientId}`}
                        className="flex items-center justify-between rounded-sm border border-warning/30 bg-warning/5 px-3 py-2 hover:bg-warning/10"
                      >
                        <div>
                          <span className="font-bold text-foreground">{item.name}</span>
                          <p className="text-[11px] text-muted">
                            {t("inv.reorderLevel")}: {item.reorderLevel} {item.unitCode ?? ""}
                          </p>
                        </div>
                        <span className="font-bold text-warning">
                          {item.availableStock} {item.unitCode ?? ""}
                        </span>
                      </Link>
                    ))}
                  </div>
                )}
              </section>

              <section className="rounded-[var(--radius)] border border-border bg-card p-5">
                <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                  {t("inv.expiringSoon")} & {t("inv.costChanges")}
                </h2>
                {data.alerts.expiringBatches.length === 0 &&
                data.alerts.costIncreases.length === 0 ? (
                  <p className="py-8 text-center text-xs text-muted">{t("common.emptyTitle")}</p>
                ) : (
                  <div className="space-y-2 text-xs">
                    {data.alerts.expiringBatches.map((batch) => (
                      <div
                        key={`batch-${batch.batchId}`}
                        className="flex items-center justify-between rounded-sm border border-border bg-background/60 px-3 py-2"
                      >
                        <div>
                          <p className="font-bold text-foreground">{batch.ingredientName}</p>
                          <p className="text-[11px] text-muted">
                            {batch.batchNumber ?? batch.sku} · {batch.expiryDate}
                          </p>
                        </div>
                        <span className="font-semibold text-warning">
                          {batch.remainingQty} {batch.unitCode ?? ""} ({batch.daysLeft}d)
                        </span>
                      </div>
                    ))}
                    {data.alerts.costIncreases.map((chg, idx) => (
                      <div
                        key={`cost-${chg.ingredientId}-${idx}`}
                        className="flex items-center justify-between rounded-sm border border-border bg-background/60 px-3 py-2"
                      >
                        <div>
                          <p className="font-bold text-foreground">{chg.name}</p>
                          <p className="text-[11px] text-muted">
                            {chg.effectiveAt ? formatDateTime(chg.effectiveAt, locale) : chg.sku}
                          </p>
                        </div>
                        <span className="font-bold text-warning">
                          +{chg.percentChange.toFixed(1)}% ({formatUsd(chg.newCost)})
                        </span>
                      </div>
                    ))}
                  </div>
                )}
              </section>
            </div>
          </>
        )}
      </div>
    </AdminShell>
  );
}

function KpiCard({
  label,
  value,
  hint,
  icon: Icon,
  tone,
}: {
  label: string;
  value: string;
  hint: string;
  icon: typeof Boxes;
  tone: "primary" | "success" | "warning" | "error" | "info";
}) {
  const toneClasses = {
    primary: "bg-primary-soft text-primary",
    success: "bg-success/10 text-success",
    warning: "bg-warning/15 text-warning",
    error: "bg-error/10 text-error",
    info: "bg-secondary text-foreground",
  }[tone];

  return (
    <div className="rounded-[var(--radius)] border border-border bg-card p-4">
      <div className="flex items-start justify-between gap-2">
        <div>
          <p className="text-xs font-semibold text-muted">{label}</p>
          <p className="mt-1 font-[family-name:var(--font-display)] text-xl font-bold text-foreground">
            {value}
          </p>
          <p className="mt-1 text-[11px] text-muted">{hint}</p>
        </div>
        <div className={cn("grid h-9 w-9 place-items-center rounded-sm", toneClasses)}>
          <Icon className="h-4 w-4" aria-hidden />
        </div>
      </div>
    </div>
  );
}
