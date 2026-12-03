"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, Plus, Send, X } from "lucide-react";
import { useState } from "react";
import { FilterBar, FilterResetButton, FilterSelect } from "@/components/shared/filter-bar";
import { InventorySubnav } from "@/components/shared/inventory-subnav";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { ImageUploadField } from "@/components/ui/image-upload";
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
import { approvalStatusLabelKey, wasteCategoryLabelKey } from "@/lib/labels";
import { formatUsd } from "@/lib/utils";
import type {
  Ingredient,
  InventoryWaste,
  MeasurementUnit,
  WasteCategory,
} from "@/types";

const WASTE_CATEGORIES: WasteCategory[] = [
  "SPOILAGE",
  "EXPIRED",
  "DAMAGED",
  "OVERPRODUCTION",
  "PREP_LOSS",
  "OTHER",
];

export default function InventoryWastePage() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [statusFilter, setStatusFilter] = useState("");
  const [modalOpen, setModalOpen] = useState(false);

  const [ingredientId, setIngredientId] = useState("");
  const [unitId, setUnitId] = useState("");
  const [quantity, setQuantity] = useState("");
  const [wasteCategory, setWasteCategory] = useState<WasteCategory>("SPOILAGE");
  const [reason, setReason] = useState("");
  const [notes, setNotes] = useState("");
  const [attachmentUrl, setAttachmentUrl] = useState("");
  const [submitNow, setSubmitNow] = useState(true);

  const enabled = Boolean(session.authenticated);

  const wasteQuery = useQuery({
    queryKey: ["inventory-waste", page, statusFilter],
    queryFn: async () => {
      const qs = new URLSearchParams({ page: String(page), per_page: "20" });
      if (statusFilter) qs.set("status", statusFilter);
      return api.get<InventoryWaste[]>(`/admin/inventory/waste?${qs.toString()}`);
    },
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
      api.post("/admin/inventory/waste", {
        ingredient_id: Number(ingredientId),
        unit_id: unitId ? Number(unitId) : undefined,
        quantity: Number(quantity),
        waste_category: wasteCategory,
        reason: reason.trim(),
        notes: notes.trim() || undefined,
        attachment_url: attachmentUrl.trim() || undefined,
        submit: submitNow,
      }),
    onSuccess: async () => {
      setModalOpen(false);
      setQuantity("");
      setReason("");
      setNotes("");
      setAttachmentUrl("");
      await queryClient.invalidateQueries({ queryKey: ["inventory-waste"] });
      await queryClient.invalidateQueries({ queryKey: ["inventory-dashboard"] });
    },
  });

  const actionMutation = useMutation({
    mutationFn: async ({ id, action, rejectReason }: { id: number; action: "submit" | "approve" | "reject"; rejectReason?: string }) =>
      api.post(`/admin/inventory/waste/${id}/${action}`, rejectReason ? { reason: rejectReason } : undefined),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["inventory-waste"] });
      await queryClient.invalidateQueries({ queryKey: ["admin-ingredients"] });
      await queryClient.invalidateQueries({ queryKey: ["inventory-dashboard"] });
    },
  });

  const items = wasteQuery.data?.data ?? [];
  const meta = wasteQuery.data?.meta;

  return (
    <AdminShell title={t("waste.title")} subtitle={t("waste.subtitle")}>
      <InventorySubnav />

      <div className="space-y-4">
        <FilterBar
          actions={
            <Button size="sm" onClick={() => setModalOpen(true)}>
              <Plus className="h-4 w-4" aria-hidden />
              {t("waste.reportWaste")}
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
              { value: "REJECTED", label: t("po.statusRejected") },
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

        {wasteQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : wasteQuery.isError ? (
          <ErrorState
            message={wasteQuery.error instanceof Error ? wasteQuery.error.message : t("common.errorTitle")}
            onRetry={() => wasteQuery.refetch()}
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
                      <th className="px-4 py-3 font-semibold">{t("nav.ingredients")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.category")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.onHandStock")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.wasteCost")}</th>
                      <th className="px-4 py-3 font-semibold">{t("common.reason")}</th>
                      <th className="px-4 py-3 font-semibold">{t("common.status")}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {items.map((w) => (
                      <tr key={w.id} className="hover:bg-background/40">
                        <td className="px-4 py-3 text-muted">
                          <p className="font-mono font-bold text-foreground">{w.wasteNumber}</p>
                          {w.wasteDate ?? "—"}
                        </td>
                        <td className="px-4 py-3 font-bold text-foreground">{w.ingredientName}</td>
                        <td className="px-4 py-3 text-muted">{t(wasteCategoryLabelKey(w.wasteCategory))}</td>
                        <td className="px-4 py-3 font-semibold">
                          {w.quantity} {w.unitCode ?? w.baseUnitCode ?? ""}
                        </td>
                        <td className="px-4 py-3 font-bold text-error">{formatUsd(w.totalCost)}</td>
                        <td className="max-w-xs truncate px-4 py-3 text-muted">{w.reason}</td>
                        <td className="px-4 py-3">
                          <StatusBadge value={w.status} label={t(approvalStatusLabelKey(w.status))} />
                        </td>
                        <td className="px-4 py-3 text-right">
                          <div className="inline-flex gap-1.5">
                            {w.status === "DRAFT" && (
                              <Button
                                size="sm"
                                variant="outline"
                                onClick={() => actionMutation.mutate({ id: w.id, action: "submit" })}
                              >
                                <Send className="h-3.5 w-3.5" aria-hidden />
                                {t("common.submit")}
                              </Button>
                            )}
                            {w.status === "SUBMITTED" && (
                              <>
                                <Button
                                  size="sm"
                                  variant="success"
                                  onClick={() => actionMutation.mutate({ id: w.id, action: "approve" })}
                                >
                                  <Check className="h-3.5 w-3.5" aria-hidden />
                                  {t("common.approve")}
                                </Button>
                                <Button
                                  size="sm"
                                  variant="outline"
                                  onClick={() =>
                                    actionMutation.mutate({
                                      id: w.id,
                                      action: "reject",
                                      rejectReason: t("common.reject"),
                                    })
                                  }
                                >
                                  <X className="h-3.5 w-3.5 text-error" aria-hidden />
                                </Button>
                              </>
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

      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title={t("waste.reportWaste")} size="md">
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
          <div className="grid grid-cols-2 gap-3">
            <label className="block">
              <span className="font-semibold">{t("inv.onHandStock")}</span>
              <input
                required
                type="number"
                step="0.0001"
                min="0.0001"
                value={quantity}
                onChange={(e) => setQuantity(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold">{t("inv.baseUnit")}</span>
              <select
                value={unitId}
                onChange={(e) => setUnitId(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              >
                {(unitsQuery.data ?? []).map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.name} ({u.code})
                  </option>
                ))}
              </select>
            </label>
          </div>
          <label className="block">
            <span className="font-semibold">{t("inv.category")}</span>
            <select
              value={wasteCategory}
              onChange={(e) => setWasteCategory(e.target.value as WasteCategory)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            >
              {WASTE_CATEGORIES.map((c) => (
                <option key={c} value={c}>
                  {t(wasteCategoryLabelKey(c))}
                </option>
              ))}
            </select>
          </label>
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
          <ImageUploadField
            label={t("common.uploadImage")}
            value={attachmentUrl}
            onChange={setAttachmentUrl}
            folder="waste"
          />
          <label className="inline-flex cursor-pointer items-center gap-2 font-medium text-foreground">
            <input
              type="checkbox"
              checked={submitNow}
              onChange={(e) => setSubmitNow(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("common.submit")}</span>
          </label>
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
