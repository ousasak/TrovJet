"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { AlertTriangle, CheckCircle2, ShieldCheck, XCircle } from "lucide-react";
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
import { paymentMethodLabelKey, paymentStatusLabelKey } from "@/lib/labels";
import { formatDateTime, formatKhr, formatUsd } from "@/lib/utils";
import type { OrderPaymentRecord, PaginationMeta, PaymentMethod, PaymentTransactionStatus } from "@/types";

type PaymentListMeta = PaginationMeta & {
  summary?: {
    collectedUsd: number;
    pendingUsd: number;
    failedUsd: number;
    refundedUsd: number;
    pendingCount: number;
  };
};

export default function PaymentsPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();
  const isManagerOrAdmin =
    session.user?.role === "admin" || session.user?.role === "restaurant_owner";

  const [methodFilter, setMethodFilter] = useState<"" | PaymentMethod>("");
  const [statusFilter, setStatusFilter] = useState<"" | PaymentTransactionStatus>("");
  const [dateFrom, setDateFrom] = useState("");
  const [dateTo, setDateTo] = useState("");
  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");
  const [page, setPage] = useState(1);

  const [selectedPayment, setSelectedPayment] = useState<OrderPaymentRecord | null>(null);
  const [verifyTarget, setVerifyTarget] = useState<OrderPaymentRecord | null>(null);
  const [verifyRef, setVerifyRef] = useState("");
  const [verifyNote, setVerifyNote] = useState("");
  const [rejectTarget, setRejectTarget] = useState<OrderPaymentRecord | null>(null);
  const [rejectReason, setRejectReason] = useState("");

  const paymentsQuery = useQuery({
    queryKey: [
      "admin-payments",
      { method: methodFilter, status: statusFilter, dateFrom, dateTo, q: searchQuery, page },
    ],
    queryFn: async () => {
      const params = new URLSearchParams();
      params.set("page", String(page));
      params.set("per_page", "20");
      if (methodFilter) params.set("payment_method", methodFilter);
      if (statusFilter) params.set("status", statusFilter);
      if (dateFrom) params.set("date_from", dateFrom);
      if (dateTo) params.set("date_to", dateTo);
      if (searchQuery) params.set("q", searchQuery);
      return api.get<OrderPaymentRecord[]>(`/admin/payments?${params.toString()}`);
    },
    enabled: Boolean(session.authenticated),
  });

  const verifyMutation = useMutation({
    mutationFn: async ({
      paymentId,
      paymentReference,
      note,
    }: {
      paymentId: number;
      paymentReference: string;
      note: string;
    }) => {
      return api.post<OrderPaymentRecord>(`/admin/payments/${paymentId}/verify`, {
        payment_reference: paymentReference.trim() || undefined,
        note: note.trim() || undefined,
      });
    },
    onSuccess: async () => {
      setVerifyTarget(null);
      setVerifyRef("");
      setVerifyNote("");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-payments"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
  });

  const rejectMutation = useMutation({
    mutationFn: async ({ paymentId, reason }: { paymentId: number; reason: string }) => {
      return api.post<OrderPaymentRecord>(`/admin/payments/${paymentId}/reject`, {
        reason: reason.trim(),
      });
    },
    onSuccess: async () => {
      setRejectTarget(null);
      setRejectReason("");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-payments"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
      ]);
    },
  });

  const checkStatusMutation = useMutation({
    mutationFn: async (paymentId: number) => {
      return api.post<{ payment: OrderPaymentRecord; providerCheck: { verified: boolean; configured: boolean; reason?: string | null } }>(
        `/admin/payments/${paymentId}/check-status`
      );
    },
    onSuccess: async (res) => {
      setSelectedPayment(res.data.payment);
      await queryClient.invalidateQueries({ queryKey: ["admin-payments"] });
    },
  });

  const hasActiveFilters = Boolean(
    methodFilter || statusFilter || dateFrom || dateTo || searchInput.trim() || searchQuery
  );

  function resetFilters() {
    setMethodFilter("");
    setStatusFilter("");
    setDateFrom("");
    setDateTo("");
    setSearchInput("");
    setSearchQuery("");
    setPage(1);
  }

  const payments = paymentsQuery.data?.data ?? [];
  const meta = paymentsQuery.data?.meta as PaymentListMeta | undefined;
  const summary = meta?.summary;

  return (
    <AdminShell title={t("payments.title")} subtitle={t("payments.subtitle")}>
      <div className="space-y-5">
        {summary && (
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div className="rounded-[var(--radius)] border border-border bg-card p-4">
              <p className="text-xs font-semibold text-muted">{t("payments.collectedTotal")}</p>
              <p className="mt-1 text-2xl font-extrabold text-success">{formatUsd(summary.collectedUsd)}</p>
              <p className="text-xs text-muted">{formatKhr(summary.collectedUsd)}</p>
            </div>
            <div className="rounded-[var(--radius)] border border-border bg-card p-4">
              <p className="text-xs font-semibold text-muted">{t("payments.pendingTotal")}</p>
              <p className="mt-1 text-2xl font-extrabold text-warning">{formatUsd(summary.pendingUsd)}</p>
              <p className="text-xs text-muted">{summary.pendingCount}</p>
            </div>
            <div className="rounded-[var(--radius)] border border-border bg-card p-4">
              <p className="text-xs font-semibold text-muted">{t("payments.failedTotal")}</p>
              <p className="mt-1 text-2xl font-extrabold text-error">{formatUsd(summary.failedUsd)}</p>
            </div>
            <div className="rounded-[var(--radius)] border border-border bg-card p-4">
              <p className="text-xs font-semibold text-muted">{t("payments.refundedTotal")}</p>
              <p className="mt-1 text-2xl font-extrabold text-foreground">{formatUsd(summary.refundedUsd)}</p>
            </div>
          </div>
        )}

        {/* Filter Bar */}
        <FilterBar
          actions={
            <RefreshButton
              onRefresh={() => paymentsQuery.refetch()}
              isFetching={paymentsQuery.isFetching}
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
            placeholder={t("payments.searchPlaceholder")}
          />

          <FilterSelect
            label={t("common.status")}
            value={statusFilter}
            onChange={(val) => {
              setStatusFilter(val as "" | PaymentTransactionStatus);
              setPage(1);
            }}
            options={(["PENDING", "PROCESSING", "PAID", "FAILED", "PARTIALLY_REFUNDED", "REFUNDED"] as PaymentTransactionStatus[]).map(
              (s) => ({
                value: s,
                label: t(paymentStatusLabelKey(s)),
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

        {(verifyMutation.isError || rejectMutation.isError || checkStatusMutation.isError) && (
          <div role="alert" className="rounded-sm border border-error/25 bg-error/10 px-4 py-3 text-xs font-semibold text-error">
            {(verifyMutation.error instanceof Error && verifyMutation.error.message) ||
              (rejectMutation.error instanceof Error && rejectMutation.error.message) ||
              (checkStatusMutation.error instanceof Error && checkStatusMutation.error.message) ||
              t("common.errorTitle")}
          </div>
        )}

        {checkStatusMutation.isSuccess && checkStatusMutation.data?.data.providerCheck.reason && (
          <div role="status" className="rounded-sm border border-warning/30 bg-warning/10 px-4 py-3 text-xs font-semibold text-warning">
            {checkStatusMutation.data.data.providerCheck.reason}
          </div>
        )}

        {paymentsQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : paymentsQuery.isError ? (
          <ErrorState message={paymentsQuery.error?.message} onRetry={() => void paymentsQuery.refetch()} />
        ) : payments.length === 0 ? (
          <EmptyState title={t("payments.empty")} />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[920px] text-left text-sm">
                  <thead className="border-b border-border bg-background/70 text-xs font-semibold uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3">{t("payments.colNumber")}</th>
                      <th className="px-4 py-3">{t("payments.colOrder")}</th>
                      <th className="px-4 py-3">{t("payments.colMethod")}</th>
                      <th className="px-4 py-3">{t("payments.colAmount")}</th>
                      <th className="px-4 py-3">{t("payments.colShift")}</th>
                      <th className="px-4 py-3">{t("common.status")}</th>
                      <th className="px-4 py-3 text-right">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {payments.map((p) => {
                      const isPending = p.status === "PENDING" || p.status === "PROCESSING";
                      return (
                        <tr key={p.id} className="hover:bg-background/40">
                          <td className="px-4 py-3">
                            <p className="font-mono text-xs font-bold text-foreground">{p.paymentNumber}</p>
                            <p className="text-[11px] text-muted">{formatDateTime(p.createdAt, locale)}</p>
                          </td>
                          <td className="px-4 py-3">
                            <p className="font-bold text-foreground">{p.orderNumber ?? `#${p.orderId}`}</p>
                            {p.providerTransactionId && (
                              <p className="font-mono text-[11px] text-muted">{p.providerTransactionId}</p>
                            )}
                          </td>
                          <td className="px-4 py-3 text-xs">
                            <p className="font-semibold text-foreground">{t(paymentMethodLabelKey(p.paymentMethod))}</p>
                            <p className="text-muted">{p.provider}</p>
                          </td>
                          <td className="px-4 py-3">
                            <p className="font-bold text-foreground">
                              {p.currency === "KHR" && p.amountKhr !== null
                                ? `${p.amountKhr.toLocaleString("en-US")} ៛`
                                : formatUsd(p.amount)}
                            </p>
                            <p className="text-[11px] text-muted">
                              {p.currency === "KHR" ? formatUsd(p.amount) : formatKhr(p.amount, p.exchangeRate)}
                            </p>
                          </td>
                          <td className="px-4 py-3 text-xs text-muted">
                            <p>{p.cashierName ?? "—"}</p>
                            <p className="font-mono text-[11px]">{p.shiftNumber ?? "—"}</p>
                          </td>
                          <td className="px-4 py-3">
                            <div className="flex flex-col items-start gap-1">
                              <StatusBadge value={p.status} label={t(paymentStatusLabelKey(p.status))} />
                              {p.hasDiscrepancy && (
                                <span className="inline-flex items-center gap-1 text-[11px] font-bold text-error">
                                  <AlertTriangle className="h-3 w-3" aria-hidden />
                                  {t("payments.discrepancy")}
                                </span>
                              )}
                            </div>
                          </td>
                          <td className="px-4 py-3">
                            <div className="flex items-center justify-end gap-1.5">
                              {isPending && p.paymentMethod !== "cash" && (
                                <Button
                                  type="button"
                                  size="sm"
                                  variant="outline"
                                  disabled={checkStatusMutation.isPending}
                                  onClick={() => checkStatusMutation.mutate(p.id)}
                                >
                                  {t("payments.checkProvider")}
                                </Button>
                              )}

                              {isPending && isManagerOrAdmin && (
                                <>
                                  <Button
                                    type="button"
                                    size="sm"
                                    variant="success"
                                    onClick={() => {
                                      setVerifyTarget(p);
                                      setVerifyRef(p.providerTransactionId ?? p.paymentReference ?? "");
                                      setVerifyNote("");
                                    }}
                                  >
                                    <ShieldCheck className="h-3.5 w-3.5" aria-hidden />
                                    {t("payments.verify")}
                                  </Button>
                                  <Button
                                    type="button"
                                    size="sm"
                                    variant="destructive"
                                    onClick={() => {
                                      setRejectTarget(p);
                                      setRejectReason("");
                                    }}
                                  >
                                    <XCircle className="h-3.5 w-3.5" aria-hidden />
                                    {t("payments.reject")}
                                  </Button>
                                </>
                              )}

                              <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setSelectedPayment(p)}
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

      {/* Payment Detail & History Modal */}
      <Modal
        open={Boolean(selectedPayment)}
        onClose={() => setSelectedPayment(null)}
        title={selectedPayment ? `${selectedPayment.paymentNumber} · ${selectedPayment.orderNumber ?? ""}` : ""}
        size="lg"
      >
        {selectedPayment && (
          <div className="space-y-4 text-xs">
            <div className="grid gap-3 rounded-sm border border-border bg-background p-3 sm:grid-cols-2">
              <div>
                <p className="text-muted">{t("payments.colMethod")}</p>
                <p className="font-bold text-foreground">
                  {t(paymentMethodLabelKey(selectedPayment.paymentMethod))} ({selectedPayment.provider})
                </p>
              </div>
              <div>
                <p className="text-muted">{t("payments.colAmount")}</p>
                <p className="font-bold text-foreground">
                  {formatUsd(selectedPayment.amount)} ({selectedPayment.currency})
                </p>
              </div>
              <div>
                <p className="text-muted">{t("payments.providerRef")}</p>
                <p className="font-mono font-bold text-foreground">
                  {selectedPayment.providerTransactionId ?? selectedPayment.paymentReference ?? "—"}
                </p>
              </div>
              <div>
                <p className="text-muted">{t("common.status")}</p>
                <StatusBadge
                  value={selectedPayment.status}
                  label={t(paymentStatusLabelKey(selectedPayment.status))}
                />
              </div>
            </div>

            {selectedPayment.qrPayload && (
              <div className="rounded-sm border border-border bg-background p-3">
                <p className="font-bold text-muted">KHQR EMVCo Payload</p>
                <p className="mt-1 break-all font-mono text-[11px] text-foreground">
                  {selectedPayment.qrPayload}
                </p>
              </div>
            )}

            <div>
              <p className="mb-2 font-bold text-foreground">{t("payments.history")}</p>
              <ul className="space-y-2">
                {(selectedPayment.events ?? []).map((ev) => (
                  <li
                    key={ev.id}
                    className="flex items-start justify-between gap-2 rounded-sm border border-border bg-background p-2.5"
                  >
                    <div>
                      <p className="font-bold text-foreground">
                        {ev.eventType} ({ev.previousStatus ? `${ev.previousStatus} → ` : ""}{ev.newStatus})
                      </p>
                      {ev.note && <p className="text-muted">{ev.note}</p>}
                      {ev.actorName && <p className="text-[11px] text-muted">{ev.actorName}</p>}
                    </div>
                    <span className="shrink-0 text-muted">{formatDateTime(ev.occurredAt, locale)}</span>
                  </li>
                ))}
              </ul>
            </div>
          </div>
        )}
      </Modal>

      {/* Verify Modal */}
      <Modal
        open={Boolean(verifyTarget)}
        onClose={() => setVerifyTarget(null)}
        title={verifyTarget ? `${t("payments.verify")} · ${verifyTarget.paymentNumber}` : ""}
        size="md"
      >
        {verifyTarget && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              verifyMutation.mutate({
                paymentId: verifyTarget.id,
                paymentReference: verifyRef,
                note: verifyNote,
              });
            }}
            className="space-y-4 text-xs"
          >
            <div className="rounded-sm bg-background p-3 font-semibold">
              {verifyTarget.orderNumber} · {formatUsd(verifyTarget.amount)} ({verifyTarget.currency})
            </div>

            <label className="block">
              <span className="font-semibold text-foreground">{t("payments.providerRef")}</span>
              <input
                value={verifyRef}
                onChange={(e) => setVerifyRef(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 font-mono text-sm outline-none focus:border-primary"
              />
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("payments.note")}</span>
              <input
                value={verifyNote}
                onChange={(e) => setVerifyNote(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setVerifyTarget(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" variant="success" disabled={verifyMutation.isPending}>
                <CheckCircle2 className="h-4 w-4" aria-hidden />
                {t("payments.verify")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Reject Modal */}
      <Modal
        open={Boolean(rejectTarget)}
        onClose={() => setRejectTarget(null)}
        title={rejectTarget ? `${t("payments.reject")} · ${rejectTarget.paymentNumber}` : ""}
        size="md"
      >
        {rejectTarget && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              rejectMutation.mutate({ paymentId: rejectTarget.id, reason: rejectReason });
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
                {t("payments.reject")}
              </Button>
            </div>
          </form>
        )}
      </Modal>
    </AdminShell>
  );
}
