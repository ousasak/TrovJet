"use client";

import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useState } from "react";
import {
  DateRangeFilter,
  FilterBar,
  FilterResetButton,
  FilterSearch,
  FilterSelect,
} from "@/components/shared/filter-bar";
import { InventorySubnav } from "@/components/shared/inventory-subnav";
import { AdminShell } from "@/components/layout/app-shell";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  PaginationControls,
  StatusBadge,
} from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { inventoryTxTypeLabelKey } from "@/lib/labels";
import { formatDateTime, formatUsd } from "@/lib/utils";
import type { Ingredient, InventoryTransaction } from "@/types";

const TX_TYPES = [
  "OPENING_STOCK",
  "PURCHASE_RECEIVED",
  "RECIPE_CONSUMPTION",
  "STOCK_ADJUSTMENT_IN",
  "STOCK_ADJUSTMENT_OUT",
  "WASTE",
  "EXPIRED_STOCK",
  "RETURN_TO_SUPPLIER",
  "STOCK_TRANSFER_IN",
  "STOCK_TRANSFER_OUT",
  "STOCK_COUNT_GAIN",
  "STOCK_COUNT_LOSS",
  "RESERVATION",
  "RESERVATION_RELEASE",
  "CONSUMPTION_REVERSAL",
];

export default function InventoryLedgerPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const [page, setPage] = useState(1);
  const [ingredientId, setIngredientId] = useState("");
  const [txType, setTxType] = useState("");
  const [dateFrom, setDateFrom] = useState("");
  const [dateTo, setDateTo] = useState("");
  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");

  const enabled = Boolean(session.authenticated);

  const ingredientsQuery = useQuery({
    queryKey: ["ingredients-mini"],
    queryFn: async () => (await api.get<Ingredient[]>("/admin/ingredients?per_page=100&status=ALL")).data,
    enabled,
  });

  const txQuery = useQuery({
    queryKey: ["admin-inventory-transactions", page, ingredientId, txType, dateFrom, dateTo, searchQuery],
    queryFn: async () => {
      const qs = new URLSearchParams({ page: String(page), per_page: "25" });
      if (ingredientId) qs.set("ingredient_id", ingredientId);
      if (txType) qs.set("transaction_type", txType);
      if (dateFrom) qs.set("date_from", dateFrom);
      if (dateTo) qs.set("date_to", dateTo);
      if (searchQuery) qs.set("q", searchQuery);
      return api.get<InventoryTransaction[]>(`/admin/ingredients/transactions?${qs.toString()}`);
    },
    enabled,
  });

  const hasActiveFilters = Boolean(
    ingredientId || txType || dateFrom || dateTo || searchInput.trim() || searchQuery
  );

  function resetFilters() {
    setIngredientId("");
    setTxType("");
    setDateFrom("");
    setDateTo("");
    setSearchInput("");
    setSearchQuery("");
    setPage(1);
  }

  const items = txQuery.data?.data ?? [];
  const meta = txQuery.data?.meta;

  return (
    <AdminShell title={t("inv.ledgerTitle")} subtitle={t("inv.ledgerSubtitle")}>
      <InventorySubnav />

      <div className="space-y-4">
        <FilterBar>
          <FilterSearch
            value={searchInput}
            onChange={setSearchInput}
            onSearch={(q) => {
              setSearchQuery(q);
              setPage(1);
            }}
            placeholder={t("common.search")}
          />

          <FilterSelect
            label={t("nav.ingredients")}
            value={ingredientId}
            onChange={(val) => {
              setIngredientId(val);
              setPage(1);
            }}
            options={(ingredientsQuery.data ?? []).map((ing) => ({
              value: String(ing.id),
              label: `${ing.name} (${ing.sku})`,
            }))}
          />

          <FilterSelect
            label={t("common.status")}
            value={txType}
            onChange={(val) => {
              setTxType(val);
              setPage(1);
            }}
            options={TX_TYPES.map((tp) => ({
              value: tp,
              label: t(inventoryTxTypeLabelKey(tp)),
            }))}
          />

          <DateRangeFilter
            dateFrom={dateFrom}
            dateTo={dateTo}
            onChange={(from, to) => {
              setDateFrom(from);
              setDateTo(to);
              setPage(1);
            }}
          />

          <FilterResetButton visible={hasActiveFilters} onReset={resetFilters} />
        </FilterBar>

        {txQuery.isLoading ? (
          <LoadingSkeleton rows={6} />
        ) : txQuery.isError ? (
          <ErrorState
            message={txQuery.error instanceof Error ? txQuery.error.message : t("common.errorTitle")}
            onRetry={() => txQuery.refetch()}
          />
        ) : items.length === 0 ? (
          <EmptyState title={t("common.emptyTitle")} />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[960px] text-left text-xs">
                  <thead className="border-b border-border bg-background/60 uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3 font-semibold">{t("common.createdAt")}</th>
                      <th className="px-4 py-3 font-semibold">{t("nav.ingredients")}</th>
                      <th className="px-4 py-3 font-semibold">{t("common.status")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.onHandStock")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.avgUnitCost")}</th>
                      <th className="px-4 py-3 font-semibold">{t("po.invoiceNumber")}</th>
                      <th className="px-4 py-3 font-semibold">{t("common.notes")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {items.map((tx) => (
                      <tr key={tx.id} className="hover:bg-background/40">
                        <td className="px-4 py-3 text-muted">
                          <div className="font-mono text-[11px] font-semibold text-foreground">
                            {tx.transactionNumber}
                          </div>
                          {tx.transactionDate ? formatDateTime(tx.transactionDate, locale) : "—"}
                        </td>
                        <td className="px-4 py-3">
                          <Link
                            href={`/inventory/ingredients/${tx.ingredientId}`}
                            className="font-bold text-foreground hover:text-primary"
                          >
                            {tx.ingredientName ?? `#${tx.ingredientId}`}
                          </Link>
                          <p className="text-[11px] text-muted">{tx.locationName ?? "—"}</p>
                        </td>
                        <td className="px-4 py-3">
                          <StatusBadge
                            value={tx.direction > 0 ? "APPROVED" : tx.direction < 0 ? "PENDING" : "CONFIRMED"}
                            label={t(inventoryTxTypeLabelKey(tx.transactionType))}
                          />
                        </td>
                        <td className="px-4 py-3 font-bold text-foreground">
                          {tx.direction > 0 ? "+" : tx.direction < 0 ? "-" : ""}
                          {tx.quantity} {tx.unitCode ?? ""}
                          <span className="ml-1 font-normal text-muted">
                            ({tx.beforeQty} {"->"} {tx.afterQty})
                          </span>
                        </td>
                        <td className="px-4 py-3 font-semibold text-foreground">
                          {tx.totalCost !== null ? formatUsd(tx.totalCost) : "—"}
                        </td>
                        <td className="px-4 py-3 font-mono text-[11px] text-muted">
                          {tx.referenceNumber ?? tx.referenceType ?? "—"}
                        </td>
                        <td className="max-w-xs truncate px-4 py-3 text-muted">
                          {tx.notes ?? tx.createdByName ?? "—"}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
            <PaginationControls meta={meta} onPageChange={setPage} />
          </>
        )}
      </div>
    </AdminShell>
  );
}
