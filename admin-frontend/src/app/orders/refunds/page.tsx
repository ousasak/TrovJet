"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { CheckCircle2, Play, ShieldCheck, XCircle } from "lucide-react";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import {
  DateRangeFilter,
  FilterBar,
  FilterResetButton,
  FilterSearch,
  FilterSelect,
} from "@/components/shared/filter-bar";
import { RefreshButton } from "@/components/shared/refresh-button";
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
import { paymentMethodLabelKey, refundStatusLabelKey } from "@/lib/labels";
import { formatDateTime, formatUsd } from "@/lib/utils";
import type { PaymentMethod, RefundRequestRecord, RefundRequestStatus } from "@/types";

export default function RefundsPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();
  const isManagerOrAdmin =
    session.user?.role === "admin" || session.user?.role === "restaurant_owner";

  const [statusFilter, setStatusFilter] = useState<"" | RefundRequestStatus>("");
  const [methodFilter, setMethodFilter] = useState<"" | PaymentMethod>("");
  const [dateFrom, setDateFrom] = useState("");
  const [dateTo, setDateTo] = useState("");
  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");
  const [page, setPage] = useState(1);

  const [selectedRefund, setSelectedRefund] = useState<RefundRequestRecord | null>(null);
  const [rejectTarget, setRejectTarget] = useState<RefundRequestRecord | null>(null);
  const [rejectReason, setRejectReason] = useState("");
  const [manualTarget, setManualTarget] = useState<RefundRequestRecord | null>(null);
  const [manualRef, setManualRef] = useState("");

  const refundsQuery = useQuery({
    queryKey: [
      "admin-refunds",
      { status: statusFilter, method: methodFilter, dateFrom, dateTo, q: searchQuery, page },
    ],
    queryFn: async () => {
      const params = new URLSearchParams();
      params.set("page", String(page));
      params.set("per_page", "20");
      if (statusFilter) params.set("status", statusFilter);
      if (methodFilter) params.set("refund_method", methodFilter);
      if (dateFrom) params.set("date_from", dateFrom);
      if (dateTo) params.set("date_to", dateTo);
      if (searchQuery) params.set("q", searchQuery);
      return api.get<RefundRequestRecord[]>(`/admin/refunds?${params.toString()}`);
    },
    enabled: Boolean(session.authenticated),
  });

  const approveMutation = useMutation({
    mutationFn: async (id: number) => api.post<RefundRequestRecord>(`/admin/refunds/${id}/approve`),
    onSuccess: async (res) => {
      setSelectedRefund(res.data);
      await queryClient.invalidateQueries({ queryKey: ["admin-refunds"] });
    },
  });

  const rejectMutation = useMutation({
    mutationFn: async ({ id, reason }: { id: number; reason: string }) =>
      api.post<RefundRequestRecord>(`/admin/refunds/${id}/reject`, { reason }),
    onSuccess: async (res) => {
      setRejectTarget(null);
      setRejectReason("");
      setSelectedRefund(res.data);
      await queryClient.invalidateQueries({ queryKey: ["admin-refunds"] });
    },
  });

  const executeMutation = useMutation({
    mutationFn: async (id: number) => api.post<RefundRequestRecord>(`/admin/refunds/${id}/execute`),
    onSuccess: async (res) => {
      setSelectedRefund(res.data);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-refunds"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-payments"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
      ]);
    },
  });

  const manualCompleteMutation = useMutation({
    mutationFn: async ({ id, ref }: { id: number; ref: string }) =>
      api.post<RefundRequestRecord>(`/admin/refunds/${id}/complete-manual`, {
        provider_refund_id: ref.trim(),
      }),
    onSuccess: async (res) => {
      setManualTarget(null);
      setManualRef("");
      setSelectedRefund(res.data);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-refunds"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-payments"] }),
      ]);
    },
  });

  const hasActiveFilters = Boolean(
    statusFilter || methodFilter || dateFrom || dateTo || searchInput.trim() || searchQuery
  );

  function resetFilters() {
    setStatusFilter("");
    setMethodFilter("");
    setDateFrom("");
    setDateTo("");
    setSearchInput("");
    setSearchQuery("");
    setPage(1);
  }

  const refunds = refundsQuery.data?.data ?? [];
  const meta = refundsQuery.data?.meta;

  return (
    <AdminShell title={t("refunds.title")} subtitle={t("refunds.subtitle")}>
      <div className="space-y-5">
        <FilterBar
          actions={
            <RefreshButton
              onRefresh={() => refundsQuery.refetch()}
              isFetching={refundsQuery.isFetching}
            />
          }
        >
          <FilterSearch
            value={searchInput}
            onChange={setSearchInput}
            onSearch={(q) => {
              setSearchQuery(q);
              setPage(1);
            }}
            placeholder={t("refunds.searchPlaceholder")}
          />

          <FilterSelect
            label={t("common.status")}
            value={statusFilter}
            onChange={(val) => {
              setStatusFilter(val as "" | RefundRequestStatus);
              setPage(1);
            }}
            options={(["PENDING_APPROVAL", "APPROVED", "PROCESSING", "COMPLETED", "REJECTED", "FAILED"] as RefundRequestStatus[]).map(
              (s) => ({
                value: s,
                label: t(refundStatusLabelKey(s)),
              })
            )}
          />

          <FilterSelect
            label={t("payments.colMethod")}
            value={methodFilter}
            onChange={(val) => {
              setMethodFilter(val as "" | PaymentMethod);
              setPage(1);
            }}
            options={(["cash", "khqr", "aba", "acleda", "wing"] as PaymentMethod[]).map((m) => ({
              value: m,
              label: t(paymentMethodLabelKey(m)),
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

        {(approveMutation.isError || rejectMutation.isError || executeMutation.isError || manualCompleteMutation.isError) && (
          <div role="alert" className="rounded-sm border border-error/25 bg-error/10 px-4 py-3 text-xs font-semibold text-error">
            {(approveMutation.error instanceof Error && approveMutation.error.message) ||
              (rejectMutation.error instanceof Error && rejectMutation.error.message) ||
              (executeMutation.error instanceof Error && executeMutation.error.message) ||
              (manualCompleteMutation.error instanceof Error && manualCompleteMutation.error.message) ||
              t("common.errorTitle")}
          </div>
        )}

        {refundsQuery.isLoading ? (
          <LoadingSkeleton rows={4} />
        ) : refundsQuery.isError ? (
          <ErrorState message={refundsQuery.error?.message} onRetry={() => void refundsQuery.refetch()} />
        ) : refunds.length === 0 ? (
          <EmptyState title={t("refunds.empty")} />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[920px] text-left text-sm">
                  <thead className="border-b border-border bg-background/70 text-xs font-semibold uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3">{t("nav.refunds")}</th>
                      <th className="px-4 py-3">{t("payments.colOrder")}</th>
                      <th className="px-4 py-3">{t("refunds.amount")}</th>
                      <th className="px-4 py-3">{t("refunds.reason")}</th>
                      <th className="px-4 py-3">{t("refunds.requestedBy")}</th>
                      <th className="px-4 py-3">{t("common.status")}</th>
                      <th className="px-4 py-3 text-right">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {refunds.map((r) => {
                      const isSelfRequest = session.user?.id === r.requestedByUserId;
                      return (
                        <tr key={r.id} className="hover:bg-background/40">
                          <td className="px-4 py-3">
                            <p className="font-mono text-xs font-bold text-foreground">{r.refundNumber}</p>
                            <p className="text-[11px] text-muted">{formatDateTime(r.createdAt, locale)}</p>
                          </td>
                          <td className="px-4 py-3 text-xs">
                            <p className="font-bold text-foreground">{r.orderNumber ?? `#${r.orderId}`}</p>
                            <p className="text-muted">{t(paymentMethodLabelKey(r.refundMethod))}</p>
                          </td>
                          <td className="px-4 py-3 font-bold text-foreground">{formatUsd(r.amount)}</td>
                          <td className="px-4 py-3 text-xs text-muted">{r.reason}</td>
                          <td className="px-4 py-3 text-xs text-muted">
                            <p>{r.requestedByName ?? "—"}</p>
                            {r.approvedByName && <p className="text-[11px]">✓ {r.approvedByName}</p>}
                          </td>
                          <td className="px-4 py-3">
                            <StatusBadge value={r.status} label={t(refundStatusLabelKey(r.status))} />
                          </td>
                          <td className="px-4 py-3">
                            <div className="flex items-center justify-end gap-1.5">
                              {isManagerOrAdmin && r.status === "PENDING_APPROVAL" && (
                                <>
                                  <Button
                                    type="button"
                                    size="sm"
                                    variant="success"
                                    disabled={isSelfRequest || approveMutation.isPending}
                                    title={isSelfRequest ? t("refunds.selfApproveBlocked") : undefined}
                                    onClick={() => approveMutation.mutate(r.id)}
                                  >
                                    <ShieldCheck className="h-3.5 w-3.5" aria-hidden />
                                    {t("refunds.approve")}
                                  </Button>
                                  <Button
                                    type="button"
                                    size="sm"
                                    variant="destructive"
                                    onClick={() => {
                                      setRejectTarget(r);
                                      setRejectReason("");
                                    }}
                                  >
                                    <XCircle className="h-3.5 w-3.5" aria-hidden />
                                    {t("refunds.reject")}
                                  </Button>
                                </>
                              )}

                              {isManagerOrAdmin && r.status === "APPROVED" && (
                                <Button
                                  type="button"
                                  size="sm"
                                  variant="default"
                                  disabled={executeMutation.isPending}
                                  onClick={() => executeMutation.mutate(r.id)}
                                >
                                  <Play className="h-3.5 w-3.5" aria-hidden />
                                  {t("refunds.execute")}
                                </Button>
                              )}

                              {isManagerOrAdmin && r.status === "PROCESSING" && (
                                <Button
                                  type="button"
                                  size="sm"
                                  variant="success"
                                  onClick={() => {
                                    setManualTarget(r);
                                    setManualRef("");
                                  }}
                                >
                                  <CheckCircle2 className="h-3.5 w-3.5" aria-hidden />
                                  {t("refunds.completeManual")}
                                </Button>
                              )}

                              <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setSelectedRefund(r)}
                              >
                                {t("orders.viewDetails")}
                              </Button>
                            </div>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </div>
            <PaginationControls meta={meta} onPageChange={setPage} />
          </>
        )}
      </div>

      {/* Refund Detail Modal */}
      <Modal
        open={Boolean(selectedRefund)}
        onClose={() => setSelectedRefund(null)}
        title={selectedRefund ? `${selectedRefund.refundNumber} · ${selectedRefund.orderNumber ?? ""}` : ""}
        size="lg"
      >
        {selectedRefund && (
          <div className="space-y-4 text-xs">
            <div className="grid gap-3 rounded-sm border border-border bg-background p-3 sm:grid-cols-2">
              <div>
                <p className="text-muted">{t("refunds.amount")}</p>
                <p className="font-bold text-foreground">{formatUsd(selectedRefund.amount)} ({selectedRefund.refundType})</p>
              </div>
              <div>
                <p className="text-muted">{t("common.status")}</p>
                <StatusBadge value={selectedRefund.status} label={t(refundStatusLabelKey(selectedRefund.status))} />
              </div>
              <div>
                <p className="text-muted">{t("refunds.requestedBy")}</p>
                <p className="font-semibold text-foreground">{selectedRefund.requestedByName ?? "—"}</p>
              </div>
              <div>
                <p className="text-muted">{t("refunds.approvedBy")}</p>
                <p className="font-semibold text-foreground">{selectedRefund.approvedByName ?? "—"}</p>
              </div>
              <div>
                <p className="text-muted">{t("refunds.processedBy")}</p>
                <p className="font-semibold text-foreground">{selectedRefund.processedByName ?? "—"}</p>
              </div>
              <div>
                <p className="text-muted">{t("refunds.reason")}</p>
                <p className="font-semibold text-foreground">{selectedRefund.reason}</p>
              </div>
            </div>

            {(selectedRefund.transactions ?? []).length > 0 && (
              <div>
                <p className="mb-2 font-bold text-foreground">{t("payments.history")}</p>
                <ul className="space-y-2">
                  {(selectedRefund.transactions ?? []).map((tx) => (
                    <li key={tx.id} className="flex items-center justify-between rounded-sm border border-border bg-background p-2.5">
                      <div>
                        <p className="font-bold text-foreground">
                          {t(paymentMethodLabelKey(tx.refundMethod))} · {formatUsd(tx.amount)}
                        </p>
                        {tx.providerRefundId && <p className="font-mono text-muted">{tx.providerRefundId}</p>}
                        {tx.failureReason && <p className="text-error">{tx.failureReason}</p>}
                      </div>
                      <StatusBadge value={tx.status} label={tx.status} />
                    </li>
                  ))}
                </ul>
              </div>
            )}
          </div>
        )}
      </Modal>

      {/* Reject Modal */}
      <Modal
        open={Boolean(rejectTarget)}
        onClose={() => setRejectTarget(null)}
        title={t("refunds.reject")}
        size="md"
      >
        {rejectTarget && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              rejectMutation.mutate({ id: rejectTarget.id, reason: rejectReason });
            }}
            className="space-y-4 text-xs"
          >
            <label className="block">
              <span className="font-semibold text-foreground">{t("payments.rejectReason")}</span>
              <input
                required
                value={rejectReason}
                onChange={(e) => setRejectReason(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setRejectTarget(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" variant="destructive" disabled={rejectMutation.isPending}>
                {t("refunds.reject")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Manual Digital Refund Confirmation Modal */}
      <Modal
        open={Boolean(manualTarget)}
        onClose={() => setManualTarget(null)}
        title={t("refunds.completeManual")}
        size="md"
      >
        {manualTarget && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              manualCompleteMutation.mutate({ id: manualTarget.id, ref: manualRef });
            }}
            className="space-y-4 text-xs"
          >
            <label className="block">
              <span className="font-semibold text-foreground">{t("refunds.providerRef")}</span>
              <input
                required
                value={manualRef}
                onChange={(e) => setManualRef(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 font-mono text-sm outline-none focus:border-primary"
              />
            </label>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setManualTarget(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" variant="success" disabled={manualCompleteMutation.isPending}>
                {t("refunds.completeManual")}
              </Button>
            </div>
          </form>
        )}
      </Modal>
    </AdminShell>
  );
}
