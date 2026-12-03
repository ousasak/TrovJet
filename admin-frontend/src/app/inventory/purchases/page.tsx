"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, Eye, PackageCheck, Plus, Send, Trash2, X } from "lucide-react";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { FilterBar, FilterResetButton, FilterSelect } from "@/components/shared/filter-bar";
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
import { poStatusLabelKey } from "@/lib/labels";
import { formatUsd } from "@/lib/utils";
import type {
  Ingredient,
  InventoryLocation,
  MeasurementUnit,
  PurchaseOrder,
  Supplier,
} from "@/types";

export default function PurchaseOrdersPage() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [statusFilter, setStatusFilter] = useState("");
  const [createOpen, setCreateOpen] = useState(false);

  const [supplierId, setSupplierId] = useState("");
  const [locationId, setLocationId] = useState("");
  const [orderDate, setOrderDate] = useState(new Date().toISOString().slice(0, 10));
  const [expectedDate, setExpectedDate] = useState("");
  const [discountAmount, setDiscountAmount] = useState("0");
  const [additionalCharges, setAdditionalCharges] = useState("0");
  const [notes, setNotes] = useState("");
  const [submitNow, setSubmitNow] = useState(true);
  const [poLines, setPoLines] = useState<
    Array<{ ingredientId: string; unitId: string; qty: string; unitCost: string }>
  >([{ ingredientId: "", unitId: "", qty: "1", unitCost: "0" }]);

  const [detailId, setDetailId] = useState<number | null>(null);
  const [receivePo, setReceivePo] = useState<PurchaseOrder | null>(null);
  const [invoiceNumber, setInvoiceNumber] = useState("");
  const [receiveNotes, setReceiveNotes] = useState("");
  const [receiveDraft, setReceiveDraft] = useState<
    Record<number, { received: string; damaged: string; actualCost: string; batch: string; expiry: string }>
  >({});

  const enabled = Boolean(session.authenticated);

  const poQuery = useQuery({
    queryKey: ["purchase-orders", page, statusFilter],
    queryFn: async () => {
      const qs = new URLSearchParams({ page: String(page), per_page: "20" });
      if (statusFilter) qs.set("status", statusFilter);
      return api.get<PurchaseOrder[]>(`/admin/purchase-orders?${qs.toString()}`);
    },
    enabled,
  });

  const detailQuery = useQuery({
    queryKey: ["purchase-order-detail", detailId],
    queryFn: async () => (await api.get<PurchaseOrder>(`/admin/purchase-orders/${detailId}`)).data,
    enabled: Boolean(session.authenticated && detailId),
  });

  const suppliersQuery = useQuery({
    queryKey: ["suppliers-dropdown"],
    queryFn: async () => (await api.get<Supplier[]>("/admin/suppliers?per_page=100")).data,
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

  const createPoMutation = useMutation({
    mutationFn: async () =>
      api.post<PurchaseOrder>("/admin/purchase-orders", {
        supplier_id: Number(supplierId),
        inventory_location_id: locationId ? Number(locationId) : undefined,
        order_date: orderDate || undefined,
        expected_date: expectedDate || undefined,
        discount_amount: Number(discountAmount || 0),
        additional_charges: Number(additionalCharges || 0),
        notes: notes.trim() || undefined,
        submit_immediately: submitNow,
        items: poLines.map((l) => ({
          ingredient_id: Number(l.ingredientId),
          purchase_unit_id: l.unitId ? Number(l.unitId) : undefined,
          ordered_qty: Number(l.qty),
          unit_cost: Number(l.unitCost),
        })),
      }),
    onSuccess: async () => {
      setCreateOpen(false);
      setPoLines([{ ingredientId: "", unitId: "", qty: "1", unitCost: "0" }]);
      setNotes("");
      await queryClient.invalidateQueries({ queryKey: ["purchase-orders"] });
      await queryClient.invalidateQueries({ queryKey: ["inventory-dashboard"] });
    },
  });

  const poActionMutation = useMutation({
    mutationFn: async ({
      id,
      action,
      reason,
    }: {
      id: number;
      action: "submit" | "approve" | "reject" | "cancel" | "close";
      reason?: string;
    }) => api.post(`/admin/purchase-orders/${id}/${action}`, reason ? { reason } : undefined),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["purchase-orders"] });
      await queryClient.invalidateQueries({ queryKey: ["purchase-order-detail", detailId] });
      await queryClient.invalidateQueries({ queryKey: ["inventory-dashboard"] });
    },
  });

  const receiveMutation = useMutation({
    mutationFn: async () => {
      if (!receivePo) return null;
      const items = (receivePo.items ?? [])
        .map((it) => {
          const draft = receiveDraft[it.id];
          if (!draft) return null;
          return {
            purchase_order_item_id: it.id,
            received_qty: Number(draft.received || 0),
            damaged_qty: Number(draft.damaged || 0),
            actual_unit_cost: draft.actualCost ? Number(draft.actualCost) : it.unitCost,
            batch_number: draft.batch.trim() || undefined,
            expiry_date: draft.expiry || undefined,
          };
        })
        .filter(Boolean);

      return api.post(`/admin/purchase-orders/${receivePo.id}/receive`, {
        idempotency_key: `grn-${receivePo.id}-${Date.now()}`,
        supplier_invoice_number: invoiceNumber.trim() || undefined,
        notes: receiveNotes.trim() || undefined,
        items,
      });
    },
    onSuccess: async () => {
      setReceivePo(null);
      setInvoiceNumber("");
      setReceiveNotes("");
      await queryClient.invalidateQueries({ queryKey: ["purchase-orders"] });
      await queryClient.invalidateQueries({ queryKey: ["purchase-order-detail", detailId] });
      await queryClient.invalidateQueries({ queryKey: ["admin-ingredients"] });
      await queryClient.invalidateQueries({ queryKey: ["inventory-dashboard"] });
    },
  });

  async function openReceiveModal(poSummary: PurchaseOrder) {
    const full = (await api.get<PurchaseOrder>(`/admin/purchase-orders/${poSummary.id}`)).data;
    const init: typeof receiveDraft = {};
    (full.items ?? []).forEach((it) => {
      init[it.id] = {
        received: String(Math.max(0, it.remainingQty)),
        damaged: "0",
        actualCost: String(it.unitCost),
        batch: "",
        expiry: "",
      };
    });
    setReceiveDraft(init);
    receiveMutation.reset();
    setReceivePo(full);
  }

  const ingredients = ingredientsQuery.data ?? [];
  const units = unitsQuery.data ?? [];
  const draftSubtotal = poLines.reduce(
    (sum, l) => sum + Number(l.qty || 0) * Number(l.unitCost || 0),
    0
  );
  const draftTotal = Math.max(
    0,
    draftSubtotal - Number(discountAmount || 0) + Number(additionalCharges || 0)
  );

  const items = poQuery.data?.data ?? [];
  const meta = poQuery.data?.meta;

  return (
    <AdminShell title={t("po.title")} subtitle={t("po.subtitle")}>
      <div className="space-y-4">
        <FilterBar
          actions={
            <Button
              size="sm"
              onClick={() => {
                if (suppliersQuery.data?.[0]) setSupplierId(String(suppliersQuery.data[0].id));
                if (locationsQuery.data?.[0]) setLocationId(String(locationsQuery.data[0].id));
                createPoMutation.reset();
                setCreateOpen(true);
              }}
            >
              <Plus className="h-4 w-4" aria-hidden />
              {t("po.createPo")}
            </Button>
          }
        >
          <FilterSelect
            label={t("common.status")}
            value={statusFilter}
            onChange={(val) => {
              setStatusFilter(val);
              setPage(1);
            }}
            options={[
              { value: "DRAFT", label: t("po.statusDraft") },
              { value: "SUBMITTED", label: t("po.statusSubmitted") },
              { value: "APPROVED", label: t("po.statusApproved") },
              { value: "PARTIALLY_RECEIVED", label: t("po.statusPartial") },
              { value: "RECEIVED", label: t("po.statusReceived") },
            ]}
          />

          <FilterResetButton
            visible={Boolean(statusFilter)}
            onReset={() => {
              setStatusFilter("");
              setPage(1);
            }}
          />
        </FilterBar>

        {poQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : poQuery.isError ? (
          <ErrorState
            message={poQuery.error instanceof Error ? poQuery.error.message : t("common.errorTitle")}
            onRetry={() => poQuery.refetch()}
          />
        ) : items.length === 0 ? (
          <EmptyState title={t("common.emptyTitle")} />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[900px] text-left text-xs">
                  <thead className="border-b border-border bg-background/60 uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3 font-semibold">{t("po.orderDate")}</th>
                      <th className="px-4 py-3 font-semibold">{t("po.supplier")}</th>
                      <th className="px-4 py-3 font-semibold">{t("po.location")}</th>
                      <th className="px-4 py-3 font-semibold">{t("orders.colTotal")}</th>
                      <th className="px-4 py-3 font-semibold">{t("common.status")}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {items.map((po) => (
                      <tr key={po.id} className="hover:bg-background/40">
                        <td className="px-4 py-3">
                          <p className="font-mono font-bold text-foreground">{po.poNumber}</p>
                          <p className="text-[11px] text-muted">{po.orderDate}</p>
                        </td>
                        <td className="px-4 py-3 font-semibold text-foreground">{po.supplier?.name ?? "—"}</td>
                        <td className="px-4 py-3 text-muted">{po.locationName ?? "—"}</td>
                        <td className="px-4 py-3 font-bold text-foreground">{formatUsd(po.totalAmount)}</td>
                        <td className="px-4 py-3">
                          <StatusBadge value={po.status} label={t(poStatusLabelKey(po.status))} />
                        </td>
                        <td className="px-4 py-3 text-right">
                          <div className="inline-flex flex-wrap gap-1.5">
                            <Button size="sm" variant="outline" onClick={() => setDetailId(po.id)}>
                              <Eye className="h-3.5 w-3.5" aria-hidden />
                            </Button>
                            {po.status === "DRAFT" && (
                              <Button
                                size="sm"
                                variant="outline"
                                onClick={() => poActionMutation.mutate({ id: po.id, action: "submit" })}
                              >
                                <Send className="h-3.5 w-3.5" aria-hidden />
                                {t("common.submit")}
                              </Button>
                            )}
                            {po.status === "SUBMITTED" && (
                              <>
                                <Button
                                  size="sm"
                                  variant="success"
                                  onClick={() => poActionMutation.mutate({ id: po.id, action: "approve" })}
                                >
                                  <Check className="h-3.5 w-3.5" aria-hidden />
                                  {t("common.approve")}
                                </Button>
                                <Button
                                  size="sm"
                                  variant="outline"
                                  onClick={() =>
                                    poActionMutation.mutate({
                                      id: po.id,
                                      action: "reject",
                                      reason: t("common.reject"),
                                    })
                                  }
                                >
                                  <X className="h-3.5 w-3.5 text-error" aria-hidden />
                                </Button>
                              </>
                            )}
                            {(po.status === "APPROVED" || po.status === "PARTIALLY_RECEIVED") && (
                              <Button size="sm" onClick={() => openReceiveModal(po)}>
                                <PackageCheck className="h-3.5 w-3.5" aria-hidden />
                                {t("po.receiveGoods")}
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

      {/* Create PO Modal */}
      <Modal open={createOpen} onClose={() => setCreateOpen(false)} title={t("po.createPo")} size="lg">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            createPoMutation.mutate();
          }}
          className="space-y-3 text-xs"
        >
          <div className="grid gap-3 sm:grid-cols-2">
            <label className="block">
              <span className="font-semibold">{t("po.supplier")}</span>
              <select
                required
                value={supplierId}
                onChange={(e) => setSupplierId(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              >
                <option value="">—</option>
                {(suppliersQuery.data ?? []).map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.name}
                  </option>
                ))}
              </select>
            </label>
            <label className="block">
              <span className="font-semibold">{t("po.location")}</span>
              <select
                value={locationId}
                onChange={(e) => setLocationId(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              >
                {(locationsQuery.data ?? []).map((l) => (
                  <option key={l.id} value={l.id}>
                    {l.name}
                  </option>
                ))}
              </select>
            </label>
            <label className="block">
              <span className="font-semibold">{t("po.orderDate")}</span>
              <input
                type="date"
                value={orderDate}
                onChange={(e) => setOrderDate(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold">{t("po.expectedDate")}</span>
              <input
                type="date"
                value={expectedDate}
                onChange={(e) => setExpectedDate(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
          </div>

          <div className="space-y-2 rounded-sm border border-border bg-background/50 p-3">
            <div className="flex items-center justify-between">
              <span className="font-bold">{t("nav.ingredients")}</span>
              <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() =>
                  setPoLines((prev) => [...prev, { ingredientId: "", unitId: "", qty: "1", unitCost: "0" }])
                }
              >
                <Plus className="h-3.5 w-3.5" aria-hidden />
                {t("common.add")}
              </Button>
            </div>
            {poLines.map((line, idx) => (
              <div key={idx} className="grid grid-cols-12 items-center gap-2">
                <select
                  required
                  value={line.ingredientId}
                  onChange={(e) => {
                    const id = e.target.value;
                    const found = ingredients.find((x) => x.id === Number(id));
                    setPoLines((prev) =>
                      prev.map((row, i) =>
                        i === idx
                          ? {
                              ...row,
                              ingredientId: id,
                              unitId: found ? String(found.purchaseUnitId ?? found.baseUnitId) : row.unitId,
                              unitCost:
                                found?.lastPurchaseCost != null
                                  ? String(found.lastPurchaseCost)
                                  : found?.averageUnitCost != null
                                    ? String(found.averageUnitCost)
                                    : row.unitCost,
                            }
                          : row
                      )
                    );
                  }}
                  className="col-span-5 h-9 rounded-sm border border-border bg-card px-2 outline-none"
                >
                  <option value="">—</option>
                  {ingredients.map((ing) => (
                    <option key={ing.id} value={ing.id}>
                      {ing.name} ({ing.sku})
                    </option>
                  ))}
                </select>
                <select
                  value={line.unitId}
                  onChange={(e) =>
                    setPoLines((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, unitId: e.target.value } : row))
                    )
                  }
                  className="col-span-2 h-9 rounded-sm border border-border bg-card px-1.5 outline-none"
                >
                  {units.map((u) => (
                    <option key={u.id} value={u.id}>
                      {u.code}
                    </option>
                  ))}
                </select>
                <input
                  required
                  type="number"
                  step="0.01"
                  min="0.01"
                  placeholder={t("po.orderedQty")}
                  value={line.qty}
                  onChange={(e) =>
                    setPoLines((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, qty: e.target.value } : row))
                    )
                  }
                  className="col-span-2 h-9 rounded-sm border border-border bg-card px-2 outline-none"
                />
                <input
                  required
                  type="number"
                  step="0.0001"
                  min="0"
                  placeholder={t("po.unitCost")}
                  value={line.unitCost}
                  onChange={(e) =>
                    setPoLines((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, unitCost: e.target.value } : row))
                    )
                  }
                  className="col-span-2 h-9 rounded-sm border border-border bg-card px-2 outline-none"
                />
                <button
                  type="button"
                  disabled={poLines.length <= 1}
                  onClick={() => setPoLines((prev) => prev.filter((_, i) => i !== idx))}
                  className="col-span-1 grid h-9 place-items-center text-error disabled:opacity-30"
                >
                  <Trash2 className="h-3.5 w-3.5" aria-hidden />
                </button>
              </div>
            ))}
          </div>

          <div className="grid grid-cols-3 gap-3">
            <label className="block">
              <span className="font-semibold">{t("po.discount")}</span>
              <input
                type="number"
                step="0.01"
                min="0"
                value={discountAmount}
                onChange={(e) => setDiscountAmount(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
              />
            </label>
            <label className="block">
              <span className="font-semibold">{t("po.charges")}</span>
              <input
                type="number"
                step="0.01"
                min="0"
                value={additionalCharges}
                onChange={(e) => setAdditionalCharges(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
              />
            </label>
            <div className="rounded-sm bg-background p-2.5 text-right">
              <span className="block text-[11px] text-muted">{t("orders.colTotal")}</span>
              <span className="text-base font-bold text-primary">{formatUsd(draftTotal)}</span>
            </div>
          </div>

          <label className="block">
            <span className="font-semibold">{t("common.notes")}</span>
            <input
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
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

          {createPoMutation.isError && (
            <p role="alert" className="text-error">
              {createPoMutation.error instanceof Error ? createPoMutation.error.message : t("common.errorTitle")}
            </p>
          )}
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={createPoMutation.isPending}>
              {t("common.save")}
            </Button>
          </div>
        </form>
      </Modal>

      {/* PO Detail Modal */}
      <Modal
        open={Boolean(detailId)}
        onClose={() => setDetailId(null)}
        title={detailQuery.data ? `${detailQuery.data.poNumber}` : t("po.title")}
        size="lg"
      >
        {detailQuery.isLoading || !detailQuery.data ? (
          <LoadingSkeleton rows={4} />
        ) : (
          <div className="space-y-4 text-xs">
            <div className="grid grid-cols-3 gap-3 rounded-sm bg-background p-3">
              <div>
                <span className="text-muted">{t("po.supplier")}</span>
                <p className="font-bold">{detailQuery.data.supplier?.name}</p>
              </div>
              <div>
                <span className="text-muted">{t("common.status")}</span>
                <div className="mt-0.5">
                  <StatusBadge
                    value={detailQuery.data.status}
                    label={t(poStatusLabelKey(detailQuery.data.status))}
                  />
                </div>
              </div>
              <div>
                <span className="text-muted">{t("orders.colTotal")}</span>
                <p className="font-bold text-primary">{formatUsd(detailQuery.data.totalAmount)}</p>
              </div>
            </div>

            <table className="w-full text-left">
              <thead className="border-b border-border text-muted">
                <tr>
                  <th className="py-2">{t("nav.ingredients")}</th>
                  <th className="py-2">{t("po.orderedQty")}</th>
                  <th className="py-2">{t("po.receivedQty")}</th>
                  <th className="py-2">{t("po.unitCost")}</th>
                  <th className="py-2 text-right">{t("orders.colTotal")}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {(detailQuery.data.items ?? []).map((it) => (
                  <tr key={it.id}>
                    <td className="py-2 font-semibold">{it.ingredientName}</td>
                    <td className="py-2">
                      {it.orderedQty} {it.purchaseUnitCode}
                    </td>
                    <td className="py-2">
                      {it.receivedQty} / {it.orderedQty}
                    </td>
                    <td className="py-2">{formatUsd(it.unitCost)}</td>
                    <td className="py-2 text-right font-bold">{formatUsd(it.lineTotal)}</td>
                  </tr>
                ))}
              </tbody>
            </table>

            {(detailQuery.data.receipts ?? []).length > 0 && (
              <div>
                <h4 className="mb-1.5 font-bold">{t("po.receiveGoods")}</h4>
                <div className="space-y-1.5">
                  {(detailQuery.data.receipts ?? []).map((grn) => (
                    <div
                      key={grn.id}
                      className="flex items-center justify-between rounded-sm border border-border bg-background/60 px-3 py-2"
                    >
                      <span className="font-mono font-bold">{grn.receiptNumber}</span>
                      <span>{grn.supplierInvoiceNumber ?? "—"}</span>
                      <span className="font-bold text-primary">{formatUsd(grn.totalCost)}</span>
                    </div>
                  ))}
                </div>
              </div>
            )}
          </div>
        )}
      </Modal>

      {/* Receive Goods Modal */}
      <Modal
        open={Boolean(receivePo)}
        onClose={() => setReceivePo(null)}
        title={receivePo ? `${t("po.receiveGoods")} · ${receivePo.poNumber}` : t("po.receiveGoods")}
        size="lg"
      >
        {receivePo && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              receiveMutation.mutate();
            }}
            className="space-y-4 text-xs"
          >
            <div className="grid grid-cols-2 gap-3">
              <label className="block">
                <span className="font-semibold">{t("po.invoiceNumber")}</span>
                <input
                  value={invoiceNumber}
                  onChange={(e) => setInvoiceNumber(e.target.value)}
                  className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
                />
              </label>
              <label className="block">
                <span className="font-semibold">{t("common.notes")}</span>
                <input
                  value={receiveNotes}
                  onChange={(e) => setReceiveNotes(e.target.value)}
                  className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
                />
              </label>
            </div>

            <div className="space-y-2.5">
              {(receivePo.items ?? []).map((it) => {
                const draft = receiveDraft[it.id] ?? {
                  received: "0",
                  damaged: "0",
                  actualCost: String(it.unitCost),
                  batch: "",
                  expiry: "",
                };
                return (
                  <div key={it.id} className="rounded-sm border border-border bg-background/60 p-3">
                    <div className="mb-2 flex justify-between font-bold text-foreground">
                      <span>{it.ingredientName}</span>
                      <span className="text-muted">
                        {t("po.remainingQty")}: {it.remainingQty} {it.purchaseUnitCode}
                      </span>
                    </div>
                    <div className="grid grid-cols-5 gap-2">
                      <label className="block">
                        <span className="text-[11px] text-muted">{t("po.receivedQty")}</span>
                        <input
                          type="number"
                          step="0.0001"
                          min="0"
                          value={draft.received}
                          onChange={(e) =>
                            setReceiveDraft((prev) => ({
                              ...prev,
                              [it.id]: { ...draft, received: e.target.value },
                            }))
                          }
                          className="mt-0.5 h-8 w-full rounded-sm border border-border bg-card px-2"
                        />
                      </label>
                      <label className="block">
                        <span className="text-[11px] text-muted">{t("po.damagedQty")}</span>
                        <input
                          type="number"
                          step="0.0001"
                          min="0"
                          value={draft.damaged}
                          onChange={(e) =>
                            setReceiveDraft((prev) => ({
                              ...prev,
                              [it.id]: { ...draft, damaged: e.target.value },
                            }))
                          }
                          className="mt-0.5 h-8 w-full rounded-sm border border-border bg-card px-2"
                        />
                      </label>
                      <label className="block">
                        <span className="text-[11px] text-muted">{t("po.unitCost")}</span>
                        <input
                          type="number"
                          step="0.0001"
                          min="0"
                          value={draft.actualCost}
                          onChange={(e) =>
                            setReceiveDraft((prev) => ({
                              ...prev,
                              [it.id]: { ...draft, actualCost: e.target.value },
                            }))
                          }
                          className="mt-0.5 h-8 w-full rounded-sm border border-border bg-card px-2"
                        />
                      </label>
                      <label className="block">
                        <span className="text-[11px] text-muted">{t("po.batchNumber")}</span>
                        <input
                          value={draft.batch}
                          onChange={(e) =>
                            setReceiveDraft((prev) => ({
                              ...prev,
                              [it.id]: { ...draft, batch: e.target.value },
                            }))
                          }
                          className="mt-0.5 h-8 w-full rounded-sm border border-border bg-card px-2"
                        />
                      </label>
                      <label className="block">
                        <span className="text-[11px] text-muted">{t("po.expiryDate")}</span>
                        <input
                          type="date"
                          value={draft.expiry}
                          onChange={(e) =>
                            setReceiveDraft((prev) => ({
                              ...prev,
                              [it.id]: { ...draft, expiry: e.target.value },
                            }))
                          }
                          className="mt-0.5 h-8 w-full rounded-sm border border-border bg-card px-1.5"
                        />
                      </label>
                    </div>
                  </div>
                );
              })}
            </div>

            {receiveMutation.isError && (
              <p role="alert" className="text-error">
                {receiveMutation.error instanceof Error ? receiveMutation.error.message : t("common.errorTitle")}
              </p>
            )}
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setReceivePo(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" disabled={receiveMutation.isPending}>
                {t("po.receiveGoods")}
              </Button>
            </div>
          </form>
        )}
      </Modal>
    </AdminShell>
  );
}
