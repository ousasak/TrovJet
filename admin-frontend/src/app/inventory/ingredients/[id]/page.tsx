"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Plus, Trash2 } from "lucide-react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useState } from "react";
import { InventorySubnav } from "@/components/shared/inventory-subnav";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { ErrorState, LoadingSkeleton, StatusBadge } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { inventoryTxTypeLabelKey, stockStateLabelKey } from "@/lib/labels";
import { formatDateTime, formatUsd } from "@/lib/utils";
import type {
  Ingredient,
  IngredientCostHistory,
  InventoryTransaction,
  MeasurementUnit,
} from "@/types";

export default function IngredientDetailPage() {
  const params = useParams();
  const id = String(params?.id ?? "");
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [fromUnitId, setFromUnitId] = useState("");
  const [toUnitId, setToUnitId] = useState("");
  const [factor, setFactor] = useState("");
  const [notes, setNotes] = useState("");
  const [confirmConvId, setConfirmConvId] = useState<number | null>(null);

  const enabled = Boolean(session.authenticated && id);

  const detailQuery = useQuery({
    queryKey: ["ingredient-detail", id],
    queryFn: async () => (await api.get<Ingredient>(`/admin/ingredients/${id}`)).data,
    enabled,
  });

  const unitsQuery = useQuery({
    queryKey: ["measurement-units"],
    queryFn: async () => (await api.get<MeasurementUnit[]>("/admin/units?active_only=1")).data,
    enabled,
  });

  const txQuery = useQuery({
    queryKey: ["ingredient-transactions", id],
    queryFn: async () =>
      api.get<InventoryTransaction[]>(
        `/admin/ingredients/transactions?ingredient_id=${id}&per_page=30`
      ),
    enabled,
  });

  const costHistoryQuery = useQuery({
    queryKey: ["ingredient-cost-history", id],
    queryFn: async () =>
      (await api.get<IngredientCostHistory[]>(`/admin/ingredients/${id}/cost-history`)).data,
    enabled,
  });

  const addConversionMutation = useMutation({
    mutationFn: async () =>
      api.post(`/admin/ingredients/${id}/conversions`, {
        from_unit_id: Number(fromUnitId),
        to_unit_id: Number(toUnitId),
        factor: Number(factor),
        notes: notes.trim() || undefined,
      }),
    onSuccess: async () => {
      setFactor("");
      setNotes("");
      await queryClient.invalidateQueries({ queryKey: ["ingredient-detail", id] });
    },
  });

  const removeConversionMutation = useMutation({
    mutationFn: async (convId: number) =>
      api.delete(`/admin/ingredients/${id}/conversions/${convId}`),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["ingredient-detail", id] });
    },
    onSettled: () => setConfirmConvId(null),
  });

  const ing = detailQuery.data;
  const units = unitsQuery.data ?? [];
  const baseCode = ing?.baseUnit?.code ?? "";

  return (
    <AdminShell
      title={ing ? `${ing.name} (${ing.sku})` : t("inv.ingredientsTitle")}
      subtitle={ing?.category?.name ?? undefined}
    >
      <InventorySubnav />

      <div className="mb-4">
        <Link href="/inventory/ingredients">
          <Button size="sm" variant="outline">
            <ArrowLeft className="h-3.5 w-3.5" aria-hidden />
            {t("nav.ingredients")}
          </Button>
        </Link>
      </div>

      {detailQuery.isLoading ? (
        <LoadingSkeleton rows={6} />
      ) : detailQuery.isError || !ing ? (
        <ErrorState
          message={detailQuery.error instanceof Error ? detailQuery.error.message : t("common.errorTitle")}
          onRetry={() => detailQuery.refetch()}
        />
      ) : (
        <div className="space-y-5">
          {/* Metrics Summary */}
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <StatBox label={t("inv.onHandStock")} value={`${ing.currentStock} ${baseCode}`} />
            <StatBox label={t("inv.reservedStock")} value={`${ing.reservedStock} ${baseCode}`} />
            <StatBox label={t("inv.availableStock")} value={`${ing.availableStock} ${baseCode}`} />
            <StatBox
              label={t("inv.avgUnitCost")}
              value={ing.averageUnitCost !== null ? `${formatUsd(ing.averageUnitCost)}/${baseCode}` : "—"}
            />
            <div className="rounded-[var(--radius)] border border-border bg-card p-4">
              <p className="text-xs font-semibold text-muted">{t("common.status")}</p>
              <div className="mt-2">
                <StatusBadge value={ing.stockState} label={t(stockStateLabelKey(ing.stockState))} />
              </div>
              <p className="mt-1 text-[11px] text-muted">
                {t("inv.minStock")}: {ing.minimumStock} {baseCode}
              </p>
            </div>
          </div>

          {/* Location Balances + Batches */}
          <div className="grid gap-5 lg:grid-cols-2">
            <section className="rounded-[var(--radius)] border border-border bg-card p-5">
              <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold">
                {t("inv.balancesByLocation")}
              </h2>
              {(ing.balances ?? []).length === 0 ? (
                <p className="text-xs text-muted">{t("common.emptyTitle")}</p>
              ) : (
                <div className="space-y-2 text-xs">
                  {(ing.balances ?? []).map((bal) => (
                    <div
                      key={bal.id}
                      className="flex items-center justify-between rounded-sm border border-border bg-background/60 px-3 py-2"
                    >
                      <span className="font-semibold text-foreground">{bal.locationName ?? `#${bal.locationId}`}</span>
                      <span className="font-bold text-primary">
                        {bal.onHandQty} {baseCode} ({t("inv.reservedStock")}: {bal.reservedQty})
                      </span>
                    </div>
                  ))}
                </div>
              )}
            </section>

            <section className="rounded-[var(--radius)] border border-border bg-card p-5">
              <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold">
                {t("inv.activeBatches")}
              </h2>
              {(ing.batches ?? []).length === 0 ? (
                <p className="text-xs text-muted">{t("common.emptyTitle")}</p>
              ) : (
                <div className="space-y-2 text-xs">
                  {(ing.batches ?? []).map((b) => (
                    <div
                      key={b.id}
                      className="flex items-center justify-between rounded-sm border border-border bg-background/60 px-3 py-2"
                    >
                      <div>
                        <p className="font-bold text-foreground">{b.batchNumber ?? `#${b.id}`}</p>
                        <p className="text-[11px] text-muted">{b.expiryDate ?? "—"}</p>
                      </div>
                      <span className="font-semibold text-foreground">
                        {b.remainingQty} {baseCode}
                      </span>
                    </div>
                  ))}
                </div>
              )}
            </section>
          </div>

          {/* Ingredient Specific Packaging / Density Conversions */}
          <section className="rounded-[var(--radius)] border border-border bg-card p-5">
            <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold">
              {t("unit.ingredientConversions")}
            </h2>
            <div className="mb-4 space-y-2 text-xs">
              {(ing.conversions ?? []).map((conv) => (
                <div
                  key={conv.id}
                  className="flex items-center justify-between rounded-sm border border-border bg-background/60 px-3 py-2"
                >
                  <span>
                    1 <strong>{conv.fromUnit?.code}</strong> = <strong>{conv.factor}</strong>{" "}
                    <strong>{conv.toUnit?.code}</strong>{" "}
                    {conv.notes && <span className="text-muted">({conv.notes})</span>}
                  </span>
                  <Button
                    size="sm"
                    variant="outline"
                    disabled={removeConversionMutation.isPending}
                    onClick={() => setConfirmConvId(conv.id)}
                  >
                    <Trash2 className="h-3.5 w-3.5 text-error" aria-hidden />
                  </Button>
                </div>
              ))}
            </div>

            <form
              onSubmit={(e) => {
                e.preventDefault();
                addConversionMutation.mutate();
              }}
              className="grid gap-2 text-xs sm:grid-cols-5"
            >
              <select
                required
                value={fromUnitId}
                onChange={(e) => setFromUnitId(e.target.value)}
                className="h-9 rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
              >
                <option value="">{t("unit.fromUnit")}</option>
                {units.map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.name} ({u.code})
                  </option>
                ))}
              </select>
              <select
                required
                value={toUnitId}
                onChange={(e) => setToUnitId(e.target.value)}
                className="h-9 rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
              >
                <option value="">{t("unit.toUnit")}</option>
                {units.map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.name} ({u.code})
                  </option>
                ))}
              </select>
              <input
                required
                type="number"
                step="0.0001"
                min="0.000001"
                placeholder={t("unit.factor")}
                value={factor}
                onChange={(e) => setFactor(e.target.value)}
                className="h-9 rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
              <input
                placeholder={t("common.notes")}
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                className="h-9 rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
              <Button type="submit" size="sm" disabled={addConversionMutation.isPending}>
                <Plus className="h-3.5 w-3.5" aria-hidden />
                {t("common.add")}
              </Button>
            </form>
            {addConversionMutation.isError && (
              <p role="alert" className="mt-2 text-xs font-medium text-error">
                {addConversionMutation.error instanceof Error
                  ? addConversionMutation.error.message
                  : t("common.errorTitle")}
              </p>
            )}
          </section>

          {/* Cost History */}
          <section className="rounded-[var(--radius)] border border-border bg-card p-5">
            <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold">
              {t("inv.costHistory")}
            </h2>
            {(costHistoryQuery.data ?? []).length === 0 ? (
              <p className="text-xs text-muted">{t("common.emptyTitle")}</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead className="border-b border-border text-muted">
                    <tr>
                      <th className="py-2 pr-3">{t("common.createdAt")}</th>
                      <th className="py-2 pr-3">{t("po.invoiceNumber")}</th>
                      <th className="py-2 pr-3">{t("inv.avgUnitCost")}</th>
                      <th className="py-2 pr-3">{t("common.notes")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {(costHistoryQuery.data ?? []).map((h) => (
                      <tr key={h.id}>
                        <td className="py-2 pr-3 text-muted">
                          {h.effectiveAt ? formatDateTime(h.effectiveAt, locale) : "—"}
                        </td>
                        <td className="py-2 pr-3 font-mono">{h.referenceNumber ?? h.sourceType}</td>
                        <td className="py-2 pr-3 font-bold text-foreground">
                          {h.previousCost !== null ? `${formatUsd(h.previousCost)} -> ` : ""}
                          {formatUsd(h.newCost)}/{baseCode}
                        </td>
                        <td className="py-2 pr-3 text-muted">{h.note ?? "—"}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>

          {/* Ledger History */}
          <section className="rounded-[var(--radius)] border border-border bg-card p-5">
            <h2 className="mb-3 font-[family-name:var(--font-display)] text-base font-bold">
              {t("inv.ledgerTitle")}
            </h2>
            {(txQuery.data?.data ?? []).length === 0 ? (
              <p className="text-xs text-muted">{t("common.emptyTitle")}</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead className="border-b border-border text-muted">
                    <tr>
                      <th className="py-2 pr-3">{t("common.createdAt")}</th>
                      <th className="py-2 pr-3">{t("common.status")}</th>
                      <th className="py-2 pr-3">{t("inv.onHandStock")}</th>
                      <th className="py-2 pr-3">{t("inv.avgUnitCost")}</th>
                      <th className="py-2 pr-3">{t("common.notes")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {(txQuery.data?.data ?? []).map((tx) => (
                      <tr key={tx.id}>
                        <td className="py-2 pr-3 text-muted">
                          {tx.transactionDate ? formatDateTime(tx.transactionDate, locale) : "—"}
                        </td>
                        <td className="py-2 pr-3">
                          <StatusBadge
                            value={tx.direction >= 0 ? "APPROVED" : "PENDING"}
                            label={t(inventoryTxTypeLabelKey(tx.transactionType))}
                          />
                        </td>
                        <td className="py-2 pr-3 font-bold text-foreground">
                          {tx.direction >= 0 ? "+" : "-"}
                          {tx.quantity} {tx.unitCode ?? ""} ({tx.beforeQty} {"->"} {tx.afterQty})
                        </td>
                        <td className="py-2 pr-3">
                          {tx.totalCost !== null ? formatUsd(tx.totalCost) : "—"}
                        </td>
                        <td className="py-2 pr-3 text-muted">{tx.notes ?? tx.referenceNumber ?? "—"}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>
        </div>
      )}

      <ConfirmDialog
        open={confirmConvId !== null}
        onClose={() => setConfirmConvId(null)}
        onConfirm={() => confirmConvId !== null && removeConversionMutation.mutate(confirmConvId)}
        title={t("common.delete")}
        description={t("common.confirmDelete")}
        confirmLabel={t("common.delete")}
        cancelLabel={t("common.cancel")}
        loading={removeConversionMutation.isPending}
      />
    </AdminShell>
  );
}

function StatBox({ label, value }: { label: string; value: string }) {
  return (
    <div className="rounded-[var(--radius)] border border-border bg-card p-4">
      <p className="text-xs font-semibold text-muted">{label}</p>
      <p className="mt-1.5 font-[family-name:var(--font-display)] text-lg font-bold text-foreground">
        {value}
      </p>
    </div>
  );
}
