"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, Eye, Plus, Send, X } from "lucide-react";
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
import { stockCountStatusLabelKey } from "@/lib/labels";
import { formatUsd } from "@/lib/utils";
import type { InventoryLocation, StockCount } from "@/types";

export default function StockCountsPage() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [createOpen, setCreateOpen] = useState(false);
  const [title, setTitle] = useState("");
  const [locationId, setLocationId] = useState("");
  const [notes, setNotes] = useState("");

  const [activeId, setActiveId] = useState<number | null>(null);
  const [draftCounts, setDraftCounts] = useState<Record<number, string>>({});

  const enabled = Boolean(session.authenticated);

  const countsQuery = useQuery({
    queryKey: ["stock-counts", page],
    queryFn: async () =>
      api.get<StockCount[]>(`/admin/inventory/stock-counts?page=${page}&per_page=20`),
    enabled,
  });

  const locationsQuery = useQuery({
    queryKey: ["inventory-locations"],
    queryFn: async () => (await api.get<InventoryLocation[]>("/admin/ingredients/locations")).data,
    enabled,
  });

  const detailQuery = useQuery({
    queryKey: ["stock-count-detail", activeId],
    queryFn: async () => {
      const data = (await api.get<StockCount>(`/admin/inventory/stock-counts/${activeId}`)).data;
      const init: Record<number, string> = {};
      (data.items ?? []).forEach((it) => {
        init[it.id] = it.countedQty !== null ? String(it.countedQty) : String(it.systemQty);
      });
      setDraftCounts(init);
      return data;
    },
    enabled: Boolean(session.authenticated && activeId),
  });

  const createMutation = useMutation({
    mutationFn: async () =>
      api.post<StockCount>("/admin/inventory/stock-counts", {
        title: title.trim() || undefined,
        inventory_location_id: locationId ? Number(locationId) : undefined,
        notes: notes.trim() || undefined,
      }),
    onSuccess: async (res) => {
      setCreateOpen(false);
      setTitle("");
      setNotes("");
      setActiveId(res.data.id);
      await queryClient.invalidateQueries({ queryKey: ["stock-counts"] });
    },
  });

  const saveItemsMutation = useMutation({
    mutationFn: async () => {
      const payload = (detailQuery.data?.items ?? []).map((it) => ({
        id: it.id,
        counted_qty: Number(draftCounts[it.id] ?? it.systemQty),
      }));
      return api.put(`/admin/inventory/stock-counts/${activeId}/items`, { items: payload });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["stock-count-detail", activeId] });
      await queryClient.invalidateQueries({ queryKey: ["stock-counts"] });
    },
  });

  const transitionMutation = useMutation({
    mutationFn: async ({
      id,
      action,
    }: {
      id: number;
      action: "submit" | "approve" | "reject";
    }) =>
      api.post(
        `/admin/inventory/stock-counts/${id}/${action}`,
        action === "approve"
          ? { apply_immediately: true }
          : action === "reject"
            ? { reason: t("common.reject") }
            : undefined
      ),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["stock-count-detail", activeId] });
      await queryClient.invalidateQueries({ queryKey: ["stock-counts"] });
      await queryClient.invalidateQueries({ queryKey: ["admin-ingredients"] });
      await queryClient.invalidateQueries({ queryKey: ["inventory-dashboard"] });
    },
  });

  const items = countsQuery.data?.data ?? [];
  const meta = countsQuery.data?.meta;
  const activeDetail = detailQuery.data;
  const editable = activeDetail?.status === "DRAFT" || activeDetail?.status === "IN_PROGRESS";

  return (
    <AdminShell title={t("count.title")} subtitle={t("count.subtitle")}>
      <InventorySubnav />

      <div className="space-y-4">
        <div className="flex justify-end">
          <Button size="sm" onClick={() => setCreateOpen(true)}>
            <Plus className="h-4 w-4" aria-hidden />
            {t("count.createSession")}
          </Button>
        </div>

        {countsQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : countsQuery.isError ? (
          <ErrorState
            message={countsQuery.error instanceof Error ? countsQuery.error.message : t("common.errorTitle")}
            onRetry={() => countsQuery.refetch()}
          />
        ) : items.length === 0 ? (
          <EmptyState title={t("common.emptyTitle")} />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <table className="w-full text-left text-xs">
                <thead className="border-b border-border bg-background/60 uppercase text-muted">
                  <tr>
                    <th className="px-4 py-3 font-semibold">{t("count.sessionTitle")}</th>
                    <th className="px-4 py-3 font-semibold">{t("inv.storageLocation")}</th>
                    <th className="px-4 py-3 font-semibold">{t("count.varianceQty")}</th>
                    <th className="px-4 py-3 font-semibold">{t("common.status")}</th>
                    <th className="px-4 py-3 text-right font-semibold">{t("common.actions")}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {items.map((cnt) => (
                    <tr key={cnt.id} className="hover:bg-background/40">
                      <td className="px-4 py-3">
                        <p className="font-bold text-foreground">{cnt.title}</p>
                        <p className="font-mono text-[11px] text-muted">
                          {cnt.countNumber} · {cnt.countDate}
                        </p>
                      </td>
                      <td className="px-4 py-3 text-muted">{cnt.locationName ?? "—"}</td>
                      <td className="px-4 py-3 font-bold text-foreground">
                        {formatUsd(cnt.totalVarianceCost)}
                      </td>
                      <td className="px-4 py-3">
                        <StatusBadge value={cnt.status} label={t(stockCountStatusLabelKey(cnt.status))} />
                      </td>
                      <td className="px-4 py-3 text-right">
                        <Button size="sm" variant="outline" onClick={() => setActiveId(cnt.id)}>
                          <Eye className="h-3.5 w-3.5" aria-hidden />
                          {t("common.viewDetails")}
                        </Button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <PaginationControls meta={meta} onPageChange={setPage} />
          </>
        )}
      </div>

      {/* Create Session Modal */}
      <Modal open={createOpen} onClose={() => setCreateOpen(false)} title={t("count.createSession")} size="md">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            createMutation.mutate();
          }}
          className="space-y-3 text-xs"
        >
          <label className="block">
            <span className="font-semibold">{t("count.sessionTitle")}</span>
            <input
              value={title}
              onChange={(e) => setTitle(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          <label className="block">
            <span className="font-semibold">{t("inv.storageLocation")}</span>
            <select
              value={locationId}
              onChange={(e) => setLocationId(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            >
              {(locationsQuery.data ?? []).map((loc) => (
                <option key={loc.id} value={loc.id}>
                  {loc.name}
                </option>
              ))}
            </select>
          </label>
          <label className="block">
            <span className="font-semibold">{t("common.notes")}</span>
            <input
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={createMutation.isPending}>
              {t("common.create")}
            </Button>
          </div>
        </form>
      </Modal>

      {/* Active Stock Count Worksheet Modal */}
      <Modal
        open={Boolean(activeId)}
        onClose={() => setActiveId(null)}
        title={activeDetail ? `${activeDetail.countNumber} · ${activeDetail.title}` : t("count.title")}
        size="lg"
      >
        {detailQuery.isLoading || !activeDetail ? (
          <LoadingSkeleton rows={5} />
        ) : (
          <div className="space-y-4 text-xs">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <StatusBadge
                value={activeDetail.status}
                label={t(stockCountStatusLabelKey(activeDetail.status))}
              />
              <div className="flex flex-wrap gap-2">
                {editable && (
                  <>
                    <Button
                      size="sm"
                      variant="outline"
                      disabled={saveItemsMutation.isPending}
                      onClick={() => saveItemsMutation.mutate()}
                    >
                      {t("common.save")}
                    </Button>
                    <Button
                      size="sm"
                      onClick={async () => {
                        await saveItemsMutation.mutateAsync();
                        transitionMutation.mutate({ id: activeDetail.id, action: "submit" });
                      }}
                    >
                      <Send className="h-3.5 w-3.5" aria-hidden />
                      {t("common.submit")}
                    </Button>
                  </>
                )}
                {activeDetail.status === "SUBMITTED" && (
                  <>
                    <Button
                      size="sm"
                      variant="success"
                      disabled={transitionMutation.isPending}
                      onClick={() => transitionMutation.mutate({ id: activeDetail.id, action: "approve" })}
                    >
                      <Check className="h-3.5 w-3.5" aria-hidden />
                      {t("common.apply")}
                    </Button>
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => transitionMutation.mutate({ id: activeDetail.id, action: "reject" })}
                    >
                      <X className="h-3.5 w-3.5 text-error" aria-hidden />
                      {t("common.reject")}
                    </Button>
                  </>
                )}
              </div>
            </div>

            <div className="max-h-96 overflow-y-auto rounded-sm border border-border">
              <table className="w-full text-left">
                <thead className="sticky top-0 border-b border-border bg-card text-muted">
                  <tr>
                    <th className="px-3 py-2">{t("nav.ingredients")}</th>
                    <th className="px-3 py-2">{t("count.systemQty")}</th>
                    <th className="px-3 py-2">{t("count.countedQty")}</th>
                    <th className="px-3 py-2">{t("count.varianceQty")}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {(activeDetail.items ?? []).map((it) => {
                    const entered = Number(draftCounts[it.id] ?? it.countedQty ?? it.systemQty);
                    const liveVariance = editable ? entered - it.systemQty : it.varianceQty;
                    return (
                      <tr key={it.id}>
                        <td className="px-3 py-2 font-semibold text-foreground">
                          {it.ingredientName}
                          <span className="ml-1 font-mono text-[10px] text-muted">{it.baseUnitCode}</span>
                        </td>
                        <td className="px-3 py-2">{it.systemQty}</td>
                        <td className="px-3 py-2">
                          {editable ? (
                            <input
                              type="number"
                              step="0.0001"
                              min="0"
                              value={draftCounts[it.id] ?? ""}
                              onChange={(e) =>
                                setDraftCounts((prev) => ({ ...prev, [it.id]: e.target.value }))
                              }
                              className="h-8 w-24 rounded-sm border border-border bg-background px-2 outline-none focus:border-primary"
                            />
                          ) : (
                            <span>{it.countedQty ?? "—"}</span>
                          )}
                        </td>
                        <td className="px-3 py-2 font-bold">
                          <span className={liveVariance < 0 ? "text-error" : liveVariance > 0 ? "text-success" : "text-muted"}>
                            {liveVariance > 0 ? `+${liveVariance.toFixed(3)}` : liveVariance.toFixed(3)}
                          </span>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </div>
        )}
      </Modal>
    </AdminShell>
  );
}
