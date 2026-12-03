"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowRight, Check, PackageCheck, Plus, Send, Truck, X } from "lucide-react";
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
import { stockTransferStatusLabelKey } from "@/lib/labels";
import { formatDateTime } from "@/lib/utils";
import type {
  Ingredient,
  InventoryLocation,
  MeasurementUnit,
  StockTransfer,
} from "@/types";

export default function StockTransfersPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [createOpen, setCreateOpen] = useState(false);
  const [fromLocId, setFromLocId] = useState("");
  const [toLocId, setToLocId] = useState("");
  const [notes, setNotes] = useState("");
  const [submitNow, setSubmitNow] = useState(true);
  const [lines, setLines] = useState<Array<{ ingredientId: string; unitId: string; qty: string }>>([
    { ingredientId: "", unitId: "", qty: "1" },
  ]);

  const enabled = Boolean(session.authenticated);

  const transfersQuery = useQuery({
    queryKey: ["stock-transfers", page],
    queryFn: async () =>
      api.get<StockTransfer[]>(`/admin/inventory/transfers?page=${page}&per_page=20`),
    enabled,
  });

  const locationsQuery = useQuery({
    queryKey: ["inventory-locations"],
    queryFn: async () => (await api.get<InventoryLocation[]>("/admin/ingredients/locations")).data,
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
      api.post("/admin/inventory/transfers", {
        from_location_id: Number(fromLocId),
        to_location_id: Number(toLocId),
        notes: notes.trim() || undefined,
        submit_immediately: submitNow,
        items: lines.map((l) => ({
          from_ingredient_id: Number(l.ingredientId),
          unit_id: Number(l.unitId),
          requested_qty: Number(l.qty),
        })),
      }),
    onSuccess: async () => {
      setCreateOpen(false);
      setNotes("");
      setLines([{ ingredientId: "", unitId: "", qty: "1" }]);
      await queryClient.invalidateQueries({ queryKey: ["stock-transfers"] });
    },
  });

  const actionMutation = useMutation({
    mutationFn: async ({
      id,
      action,
    }: {
      id: number;
      action: "submit" | "approve" | "dispatch" | "receive" | "cancel";
    }) => api.post(`/admin/inventory/transfers/${id}/${action}`),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["stock-transfers"] });
      await queryClient.invalidateQueries({ queryKey: ["admin-ingredients"] });
      await queryClient.invalidateQueries({ queryKey: ["inventory-dashboard"] });
    },
  });

  const items = transfersQuery.data?.data ?? [];
  const meta = transfersQuery.data?.meta;
  const locations = locationsQuery.data ?? [];
  const ingredients = ingredientsQuery.data ?? [];
  const units = unitsQuery.data ?? [];

  return (
    <AdminShell title={t("transfer.title")} subtitle={t("transfer.subtitle")}>
      <InventorySubnav />

      <div className="space-y-4">
        <div className="flex justify-end">
          <Button
            size="sm"
            onClick={() => {
              if (locations[0]) setFromLocId(String(locations[0].id));
              if (locations[1]) setToLocId(String(locations[1].id));
              createMutation.reset();
              setCreateOpen(true);
            }}
          >
            <Plus className="h-4 w-4" aria-hidden />
            {t("transfer.create")}
          </Button>
        </div>

        {transfersQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : transfersQuery.isError ? (
          <ErrorState
            message={
              transfersQuery.error instanceof Error ? transfersQuery.error.message : t("common.errorTitle")
            }
            onRetry={() => transfersQuery.refetch()}
          />
        ) : items.length === 0 ? (
          <EmptyState title={t("common.emptyTitle")} />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[860px] text-left text-xs">
                  <thead className="border-b border-border bg-background/60 uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3 font-semibold">{t("common.createdAt")}</th>
                      <th className="px-4 py-3 font-semibold">{t("transfer.fromLocation")}</th>
                      <th className="px-4 py-3 font-semibold">{t("transfer.toLocation")}</th>
                      <th className="px-4 py-3 font-semibold">{t("nav.ingredients")}</th>
                      <th className="px-4 py-3 font-semibold">{t("common.status")}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {items.map((tr) => (
                      <tr key={tr.id} className="hover:bg-background/40">
                        <td className="px-4 py-3 text-muted">
                          <p className="font-mono font-bold text-foreground">{tr.transferNumber}</p>
                          {tr.createdAt ? formatDateTime(tr.createdAt, locale) : "—"}
                        </td>
                        <td className="px-4 py-3 font-semibold text-foreground">
                          {tr.fromLocationName ?? tr.fromRestaurantName}
                        </td>
                        <td className="px-4 py-3 font-semibold text-foreground">
                          <span className="inline-flex items-center gap-1">
                            <ArrowRight className="h-3 w-3 text-muted" aria-hidden />
                            {tr.toLocationName ?? tr.toRestaurantName}
                          </span>
                        </td>
                        <td className="px-4 py-3 text-muted">
                          {(tr.items ?? [])
                            .map((i) => `${i.fromIngredientName ?? ""} (${i.requestedQty} ${i.unitCode ?? ""})`)
                            .join(", ")}
                        </td>
                        <td className="px-4 py-3">
                          <StatusBadge
                            value={tr.status}
                            label={t(stockTransferStatusLabelKey(tr.status))}
                          />
                        </td>
                        <td className="px-4 py-3 text-right">
                          <div className="inline-flex flex-wrap gap-1.5">
                            {tr.status === "DRAFT" && (
                              <Button
                                size="sm"
                                variant="outline"
                                onClick={() => actionMutation.mutate({ id: tr.id, action: "submit" })}
                              >
                                <Send className="h-3.5 w-3.5" aria-hidden />
                                {t("common.submit")}
                              </Button>
                            )}
                            {tr.status === "SUBMITTED" && (
                              <Button
                                size="sm"
                                variant="success"
                                onClick={() => actionMutation.mutate({ id: tr.id, action: "approve" })}
                              >
                                <Check className="h-3.5 w-3.5" aria-hidden />
                                {t("common.approve")}
                              </Button>
                            )}
                            {tr.status === "APPROVED" && (
                              <Button
                                size="sm"
                                variant="outline"
                                onClick={() => actionMutation.mutate({ id: tr.id, action: "dispatch" })}
                              >
                                <Truck className="h-3.5 w-3.5" aria-hidden />
                                {t("common.dispatch")}
                              </Button>
                            )}
                            {tr.status === "DISPATCHED" && (
                              <Button
                                size="sm"
                                variant="success"
                                onClick={() => actionMutation.mutate({ id: tr.id, action: "receive" })}
                              >
                                <PackageCheck className="h-3.5 w-3.5" aria-hidden />
                                {t("common.receive")}
                              </Button>
                            )}
                            {(tr.status === "DRAFT" || tr.status === "SUBMITTED" || tr.status === "APPROVED") && (
                              <Button
                                size="sm"
                                variant="outline"
                                onClick={() => actionMutation.mutate({ id: tr.id, action: "cancel" })}
                              >
                                <X className="h-3.5 w-3.5 text-error" aria-hidden />
                              </Button>
                            )}
                          </div>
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

      <Modal open={createOpen} onClose={() => setCreateOpen(false)} title={t("transfer.create")} size="lg">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            createMutation.mutate();
          }}
          className="space-y-3 text-xs"
        >
          <div className="grid grid-cols-2 gap-3">
            <label className="block">
              <span className="font-semibold">{t("transfer.fromLocation")}</span>
              <select
                required
                value={fromLocId}
                onChange={(e) => setFromLocId(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              >
                <option value="">—</option>
                {locations.map((l) => (
                  <option key={l.id} value={l.id}>
                    {l.name} ({l.code})
                  </option>
                ))}
              </select>
            </label>
            <label className="block">
              <span className="font-semibold">{t("transfer.toLocation")}</span>
              <select
                required
                value={toLocId}
                onChange={(e) => setToLocId(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              >
                <option value="">—</option>
                {locations.map((l) => (
                  <option key={l.id} value={l.id}>
                    {l.name} ({l.code})
                  </option>
                ))}
              </select>
            </label>
          </div>

          <div className="space-y-2 rounded-sm border border-border bg-background/50 p-3">
            <div className="flex items-center justify-between">
              <span className="font-bold">{t("nav.ingredients")}</span>
              <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => setLines((prev) => [...prev, { ingredientId: "", unitId: "", qty: "1" }])}
              >
                <Plus className="h-3.5 w-3.5" aria-hidden />
                {t("common.add")}
              </Button>
            </div>
            {lines.map((line, idx) => (
              <div key={idx} className="grid grid-cols-12 gap-2">
                <select
                  required
                  value={line.ingredientId}
                  onChange={(e) => {
                    const ingId = e.target.value;
                    const found = ingredients.find((x) => x.id === Number(ingId));
                    setLines((prev) =>
                      prev.map((row, i) =>
                        i === idx
                          ? {
                              ...row,
                              ingredientId: ingId,
                              unitId: found ? String(found.baseUnitId) : row.unitId,
                            }
                          : row
                      )
                    );
                  }}
                  className="col-span-6 h-9 rounded-sm border border-border bg-card px-2.5 outline-none"
                >
                  <option value="">—</option>
                  {ingredients.map((ing) => (
                    <option key={ing.id} value={ing.id}>
                      {ing.name} ({ing.availableStock} {ing.baseUnit?.code})
                    </option>
                  ))}
                </select>
                <input
                  required
                  type="number"
                  step="0.0001"
                  min="0.0001"
                  value={line.qty}
                  onChange={(e) =>
                    setLines((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, qty: e.target.value } : row))
                    )
                  }
                  className="col-span-3 h-9 rounded-sm border border-border bg-card px-2.5 outline-none"
                />
                <select
                  required
                  value={line.unitId}
                  onChange={(e) =>
                    setLines((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, unitId: e.target.value } : row))
                    )
                  }
                  className="col-span-3 h-9 rounded-sm border border-border bg-card px-2 outline-none"
                >
                  {units.map((u) => (
                    <option key={u.id} value={u.id}>
                      {u.code}
                    </option>
                  ))}
                </select>
              </div>
            ))}
          </div>

          <label className="block">
            <span className="font-semibold">{t("common.notes")}</span>
            <input
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          <label className="inline-flex cursor-pointer items-center gap-2 font-medium">
            <input
              type="checkbox"
              checked={submitNow}
              onChange={(e) => setSubmitNow(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("common.submit")}</span>
          </label>
          {createMutation.isError && (
            <p role="alert" className="text-error">
              {createMutation.error instanceof Error ? createMutation.error.message : t("common.errorTitle")}
            </p>
          )}
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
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
