"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus } from "lucide-react";
import { useState } from "react";
import { InventorySubnav } from "@/components/shared/inventory-subnav";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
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
import { formatDateTime, formatUsd } from "@/lib/utils";
import type { Ingredient, InventoryAdjustment, MeasurementUnit } from "@/types";

export default function InventoryAdjustmentsPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [modalOpen, setModalOpen] = useState(false);
  const [ingredientId, setIngredientId] = useState("");
  const [unitId, setUnitId] = useState("");
  const [adjustmentType, setAdjustmentType] = useState<"IN" | "OUT">("IN");
  const [adjustedQty, setAdjustedQty] = useState("");
  const [unitCost, setUnitCost] = useState("");
  const [reason, setReason] = useState("");
  const [notes, setNotes] = useState("");

  const enabled = Boolean(session.authenticated);

  const listQuery = useQuery({
    queryKey: ["inventory-adjustments", page],
    queryFn: async () =>
      api.get<InventoryAdjustment[]>(
        `/admin/inventory/adjustments?page=${page}&per_page=20`
      ),
    enabled,
  });

  const ingredientsQuery = useQuery({
    queryKey: ["ingredients-mini"],
    queryFn: async () => (await api.get<Ingredient[]>("/admin/ingredients?per_page=100")).data,
    enabled,
  });

  const unitsQuery = useQuery({
    queryKey: ["measurement-units"],
    queryFn: async () => (await api.get<MeasurementUnit[]>("/admin/units?active_only=1")).data,
    enabled,
  });

  const createMutation = useMutation({
    mutationFn: async () =>
      api.post("/admin/inventory/adjustments", {
        ingredient_id: Number(ingredientId),
        unit_id: unitId ? Number(unitId) : undefined,
        adjustment_type: adjustmentType,
        adjusted_qty: Number(adjustedQty),
        unit_cost: unitCost ? Number(unitCost) : undefined,
        reason: reason.trim(),
        notes: notes.trim() || undefined,
      }),
    onSuccess: async () => {
      setModalOpen(false);
      setAdjustedQty("");
      setUnitCost("");
      setReason("");
      setNotes("");
      await queryClient.invalidateQueries({ queryKey: ["inventory-adjustments"] });
      await queryClient.invalidateQueries({ queryKey: ["admin-ingredients"] });
      await queryClient.invalidateQueries({ queryKey: ["inventory-dashboard"] });
    },
  });

  const items = listQuery.data?.data ?? [];
  const meta = listQuery.data?.meta;

  return (
    <AdminShell title={t("adj.title")} subtitle={t("adj.subtitle")}>
      <InventorySubnav />

      <div className="space-y-4">
        <div className="flex justify-end">
          <Button size="sm" onClick={() => setModalOpen(true)}>
            <Plus className="h-4 w-4" aria-hidden />
            {t("adj.createAdjustment")}
          </Button>
        </div>

        {listQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : listQuery.isError ? (
          <ErrorState
            message={listQuery.error instanceof Error ? listQuery.error.message : t("common.errorTitle")}
            onRetry={() => listQuery.refetch()}
          />
        ) : items.length === 0 ? (
          <EmptyState title={t("common.emptyTitle")} />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[820px] text-left text-xs">
                  <thead className="border-b border-border bg-background/60 uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3 font-semibold">{t("common.createdAt")}</th>
                      <th className="px-4 py-3 font-semibold">{t("nav.ingredients")}</th>
                      <th className="px-4 py-3 font-semibold">{t("common.status")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.onHandStock")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.avgUnitCost")}</th>
                      <th className="px-4 py-3 font-semibold">{t("common.reason")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {items.map((adj) => (
                      <tr key={adj.id} className="hover:bg-background/40">
                        <td className="px-4 py-3 text-muted">
                          <p className="font-mono font-bold text-foreground">{adj.adjustmentNumber}</p>
                          {adj.createdAt ? formatDateTime(adj.createdAt, locale) : "—"}
                        </td>
                        <td className="px-4 py-3 font-bold text-foreground">{adj.ingredientName}</td>
                        <td className="px-4 py-3">
                          <StatusBadge
                            value={adj.adjustmentType === "IN" ? "APPROVED" : "PENDING"}
                            label={adj.adjustmentType === "IN" ? t("adj.typeIn") : t("adj.typeOut")}
                          />
                        </td>
                        <td className="px-4 py-3 font-semibold text-foreground">
                          {adj.adjustmentType === "IN" ? "+" : "-"}
                          {adj.adjustedQty} {adj.unitCode ?? adj.baseUnitCode ?? ""}
                          <span className="ml-1 font-normal text-muted">
                            ({adj.beforeQty} {"->"} {adj.afterQty})
                          </span>
                        </td>
                        <td className="px-4 py-3">
                          {adj.totalCostImpact !== null ? formatUsd(adj.totalCostImpact) : "—"}
                        </td>
                        <td className="px-4 py-3 text-muted">{adj.reason}</td>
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

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={t("adj.createAdjustment")}
        size="md"
      >
        <form
          onSubmit={(e) => {
            e.preventDefault();
            createMutation.mutate();
          }}
          className="space-y-3 text-xs"
        >
          <label className="block">
            <span className="font-semibold">{t("nav.ingredients")}</span>
            <select
              required
              value={ingredientId}
              onChange={(e) => {
                setIngredientId(e.target.value);
                const found = (ingredientsQuery.data ?? []).find((x) => x.id === Number(e.target.value));
                if (found) setUnitId(String(found.baseUnitId));
              }}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            >
              <option value="">—</option>
              {(ingredientsQuery.data ?? []).map((ing) => (
                <option key={ing.id} value={ing.id}>
                  {ing.name} ({ing.currentStock} {ing.baseUnit?.code})
                </option>
              ))}
            </select>
          </label>
          <div className="grid grid-cols-3 gap-2">
            <label className="block">
              <span className="font-semibold">{t("common.status")}</span>
              <select
                value={adjustmentType}
                onChange={(e) => setAdjustmentType(e.target.value as "IN" | "OUT")}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
              >
                <option value="IN">{t("adj.typeIn")}</option>
                <option value="OUT">{t("adj.typeOut")}</option>
              </select>
            </label>
            <label className="block">
              <span className="font-semibold">{t("inv.onHandStock")}</span>
              <input
                required
                type="number"
                step="0.0001"
                min="0.0001"
                value={adjustedQty}
                onChange={(e) => setAdjustedQty(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold">{t("inv.baseUnit")}</span>
              <select
                value={unitId}
                onChange={(e) => setUnitId(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
              >
                {(unitsQuery.data ?? []).map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.code}
                  </option>
                ))}
              </select>
            </label>
          </div>
          {adjustmentType === "IN" && (
            <label className="block">
              <span className="font-semibold">{t("po.unitCost")}</span>
              <input
                type="number"
                step="0.0001"
                min="0"
                value={unitCost}
                onChange={(e) => setUnitCost(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
          )}
          <label className="block">
            <span className="font-semibold">{t("common.reason")}</span>
            <input
              required
              value={reason}
              onChange={(e) => setReason(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          <label className="block">
            <span className="font-semibold">{t("common.notes")}</span>
            <input
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          {createMutation.isError && (
            <p role="alert" className="text-error">
              {createMutation.error instanceof Error ? createMutation.error.message : t("common.errorTitle")}
            </p>
          )}
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={createMutation.isPending}>
              {t("common.save")}
            </Button>
          </div>
        </form>
      </Modal>
    </AdminShell>
  );
}
