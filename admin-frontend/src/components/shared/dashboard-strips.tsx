"use client";

import { useQuery } from "@tanstack/react-query";
import { AlertTriangle, ArrowRight, Boxes, TrendingUp } from "lucide-react";
import Link from "next/link";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { formatKhr, formatUsd } from "@/lib/utils";
import type { InventoryDashboardData, ProfitReport } from "@/types";

export function DashboardInventoryStrip({ khrRate = 4100 }: { khrRate?: number }) {
  const { t } = useLanguage();
  const session = useAuthSession();

  const invQuery = useQuery({
    queryKey: ["overview-inventory-strip"],
    queryFn: async () =>
      (await api.get<InventoryDashboardData>("/admin/reports/inventory-dashboard")).data,
    enabled: Boolean(session.authenticated),
  });

  if (!invQuery.data) return null;
  const c = invQuery.data.cards;

  return (
    <section className="mt-4 rounded-[var(--radius)] border border-border bg-card p-4">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 className="inline-flex items-center gap-2 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
          <Boxes className="h-4 w-4 text-primary" aria-hidden />
          {t("inv.dashboardTitle")}
        </h2>
        <div className="flex flex-wrap gap-3 text-xs font-semibold">
          <Link href="/inventory" className="inline-flex items-center gap-1 text-primary hover:underline">
            {t("nav.inventory")}
            <ArrowRight className="h-3 w-3" aria-hidden />
          </Link>
          <Link href="/inventory/recipes" className="text-primary hover:underline">
            {t("nav.recipes")}
          </Link>
          <Link href="/reports/profit" className="text-primary hover:underline">
            {t("nav.profitReport")}
          </Link>
        </div>
      </div>

      <div className="grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-4">
        <div className="rounded-sm bg-background p-3">
          <span className="text-muted">{t("inv.valuationUsd")}</span>
          <p className="mt-1 text-base font-bold text-foreground">{formatUsd(c.inventoryValuationUsd)}</p>
          <p className="text-[11px] text-muted">{formatKhr(c.inventoryValuationUsd, khrRate)}</p>
        </div>
        <div className="rounded-sm bg-background p-3">
          <span className="text-muted">{t("inv.lowStockAlerts")}</span>
          <p className="mt-1 flex items-center gap-1.5 text-base font-bold text-warning">
            {c.lowStockIngredients > 0 && <AlertTriangle className="h-4 w-4" aria-hidden />}
            {c.lowStockIngredients} / {c.outOfStockIngredients} {t("inv.stockOut")}
          </p>
        </div>
        <div className="rounded-sm bg-background p-3">
          <span className="text-muted">{t("inv.actualCogs")}</span>
          <p className="mt-1 text-base font-bold text-primary">{formatUsd(c.actualIngredientCogsUsd)}</p>
          <p className="text-[11px] text-muted">{t("inv.foodCostPct")}: {c.foodCostPercent.toFixed(1)}%</p>
        </div>
        <div className="rounded-sm bg-background p-3">
          <span className="text-muted">{t("inv.pendingPo")}</span>
          <p className="mt-1 text-base font-bold text-foreground">{c.pendingPurchaseOrders}</p>
        </div>
      </div>
    </section>
  );
}

export function ReportsProfitStrip({ khrRate = 4100 }: { khrRate?: number }) {
  const { t } = useLanguage();
  const session = useAuthSession();

  const profitQuery = useQuery({
    queryKey: ["reports-profit-strip"],
    queryFn: async () => (await api.get<ProfitReport>("/admin/reports/profit")).data,
    enabled: Boolean(session.authenticated),
  });

  if (!profitQuery.data) return null;
  const s = profitQuery.data.summary;

  return (
    <section className="mt-4 rounded-[var(--radius)] border border-border bg-card p-4">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 className="inline-flex items-center gap-2 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
          <TrendingUp className="h-4 w-4 text-primary" aria-hidden />
          {t("profit.title")}
        </h2>
        <div className="flex flex-wrap gap-3 text-xs font-semibold">
          <Link href="/inventory/recipes/cost-analysis" className="text-primary hover:underline">
            {t("nav.menuCostAnalysis")}
          </Link>
          <Link href="/reports/profit" className="inline-flex items-center gap-1 text-primary hover:underline">
            {t("common.viewDetails")}
            <ArrowRight className="h-3 w-3" aria-hidden />
          </Link>
        </div>
      </div>

      <div className="grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-4">
        <div className="rounded-sm bg-background p-3">
          <span className="text-muted">{t("profit.actualCogs")}</span>
          <p className="mt-1 text-base font-bold text-foreground">{formatUsd(s.actualIngredientCogs)}</p>
          <p className="text-[11px] text-muted">{t("inv.foodCostPct")}: {s.foodCostPercent.toFixed(1)}%</p>
        </div>
        <div className="rounded-sm bg-background p-3">
          <span className="text-muted">{t("profit.grossProfit")}</span>
          <p className="mt-1 text-base font-bold text-success">{formatUsd(s.grossProfit)}</p>
          <p className="text-[11px] text-muted">{t("profit.grossMargin")}: {s.grossMarginPercent.toFixed(1)}%</p>
        </div>
        <div className="rounded-sm bg-background p-3">
          <span className="text-muted">{t("profit.operatingExpenses")}</span>
          <p className="mt-1 text-base font-bold text-foreground">{formatUsd(s.operatingExpenses)}</p>
          <p className="text-[11px] text-muted">{formatKhr(s.operatingExpenses, khrRate)}</p>
        </div>
        <div className="rounded-sm bg-background p-3">
          <span className="text-muted">{t("profit.operatingProfit")}</span>
          <p className="mt-1 text-base font-bold text-primary">{formatUsd(s.operatingProfit)}</p>
          <p className="text-[11px] text-muted">{t("profit.operatingMargin")}: {s.operatingMarginPercent.toFixed(1)}%</p>
        </div>
      </div>
    </section>
  );
}
