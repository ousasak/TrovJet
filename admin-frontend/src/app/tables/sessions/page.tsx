"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  ArrowRightLeft,
  CheckCircle2,
  CreditCard,
  GitMerge,
  Plus,
  Printer,
  Receipt,
  RotateCcw,
  Split,
  XCircle,
} from "lucide-react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { Suspense, useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { FilterSearch, FilterSelect } from "@/components/shared/filter-bar";
import { ThermalReceiptModal } from "@/components/shared/thermal-receipt-modal";
import { TablesSubnav } from "@/components/shared/tables-subnav";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton, StatusBadge } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import {
  kitchenStatusLabelKey,
  orderStatusLabelKey,
  paymentMethodLabelKey,
  paymentStatusLabelKey,
  sessionStatusLabelKey,
  tableStatusLabelKey,
} from "@/lib/labels";
import { cn, formatDateTime, formatUsd } from "@/lib/utils";
import type {
  CashShiftRecord,
  DiningSessionBill,
  DiningSessionRecord,
  DiningSessionStatus,
  PaymentMethod,
  TablesBoardResponse,
} from "@/types";

function SessionsPageContent() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const searchParams = useSearchParams();
  const queryClient = useQueryClient();
  const enabled = Boolean(session.authenticated);

  const initialSessionId = searchParams.get("sessionId");

  const [manualStatusFilter, setManualStatusFilter] = useState<"" | DiningSessionStatus | null>(null);
  const [searchQuery, setSearchQuery] = useState("");
  const [manualSessionId, setManualSessionId] = useState<number | null>(null);

  const statusFilter =
    manualStatusFilter !== null ? manualStatusFilter : initialSessionId ? "" : "OPEN";
  const selectedSessionId =
    manualSessionId ?? (initialSessionId ? Number(initialSessionId) : null);

  // Modals
  const [transferModalOpen, setTransferModalOpen] = useState(false);
  const [transferToTableId, setTransferToTableId] = useState("");
  const [transferReason, setTransferReason] = useState("");

  const [mergeModalOpen, setMergeModalOpen] = useState(false);
  const [mergeSecondaryIds, setMergeSecondaryIds] = useState<number[]>([]);
  const [mergeReason, setMergeReason] = useState("");

  const [payModalOpen, setPayModalOpen] = useState(false);
  const [payMethod, setPayMethod] = useState<PaymentMethod>("cash");
  const [payCurrency, setPayCurrency] = useState<"USD" | "KHR">("USD");
  const [payAmount, setPayAmount] = useState("");
  const [payTendered, setPayTendered] = useState("");

  const [closeModalOpen, setCloseModalOpen] = useState(false);
  const [closeOverrideReason, setCloseOverrideReason] = useState("");

  const [printMode, setPrintMode] = useState<"preliminary" | "final" | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);

  const sessionsQuery = useQuery({
    queryKey: ["admin-dining-sessions", { statusFilter, searchQuery }],
    queryFn: async () => {
      const params = new URLSearchParams();
      if (statusFilter) params.set("status", statusFilter);
      if (searchQuery.trim()) params.set("q", searchQuery.trim());
      params.set("per_page", "40");
      const res = await api.get<DiningSessionRecord[]>(`/admin/table-sessions?${params.toString()}`);
      return res.data;
    },
    enabled,
    refetchInterval: 5_000,
  });

  const detailQuery = useQuery({
    queryKey: ["admin-dining-session-detail", selectedSessionId],
    queryFn: async () => {
      const res = await api.get<DiningSessionRecord>(`/admin/table-sessions/${selectedSessionId}`);
      return res.data;
    },
    enabled: enabled && selectedSessionId !== null,
    refetchInterval: 5_000,
  });

  const billQuery = useQuery({
    queryKey: ["admin-dining-session-bill", selectedSessionId],
    queryFn: async () => {
      const res = await api.get<DiningSessionBill>(`/admin/table-sessions/${selectedSessionId}/bill`);
      return res.data;
    },
    enabled: enabled && selectedSessionId !== null && printMode !== null,
  });

  const tablesQuery = useQuery({
    queryKey: ["admin-tables-board", "sessions-picker"],
    queryFn: async () => {
      const res = await api.get<TablesBoardResponse>("/admin/tables");
      return res.data;
    },
    enabled,
  });

  const shiftQuery = useQuery({
    queryKey: ["cashier-current-shift"],
    queryFn: async () => {
      const res = await api.get<{ activeShift: CashShiftRecord | null }>("/admin/cashier/shifts/current");
      return res.data.activeShift;
    },
    enabled,
  });

  async function refreshAll() {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ["admin-dining-sessions"] }),
      queryClient.invalidateQueries({ queryKey: ["admin-dining-session-detail"] }),
      queryClient.invalidateQueries({ queryKey: ["admin-dining-session-bill"] }),
      queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] }),
      queryClient.invalidateQueries({ queryKey: ["kds-board"] }),
      queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
    ]);
  }

  const requestBillMutation = useMutation({
    mutationFn: async (id: number) => api.post(`/admin/table-sessions/${id}/request-bill`, {}),
    onSuccess: async () => {
      setActionError(null);
      await refreshAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const reopenTabMutation = useMutation({
    mutationFn: async (id: number) => api.post(`/admin/table-sessions/${id}/reopen-tab`, {}),
    onSuccess: async () => {
      setActionError(null);
      await refreshAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const transferMutation = useMutation({
    mutationFn: async () => {
      if (!detail) throw new Error("No session");
      return api.post(`/admin/table-sessions/${detail.id}/transfer`, {
        to_table_id: Number(transferToTableId),
        reason: transferReason.trim(),
      });
    },
    onSuccess: async () => {
      setTransferModalOpen(false);
      setTransferReason("");
      setActionError(null);
      await refreshAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const mergeMutation = useMutation({
    mutationFn: async () => {
      if (!detail) throw new Error("No session");
      return api.post(`/admin/table-sessions/${detail.id}/merge`, {
        secondary_table_ids: mergeSecondaryIds,
        reason: mergeReason.trim(),
      });
    },
    onSuccess: async () => {
      setMergeModalOpen(false);
      setMergeSecondaryIds([]);
      setMergeReason("");
      setActionError(null);
      await refreshAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const paySessionMutation = useMutation({
    mutationFn: async () => {
      if (!detail) throw new Error("No session");
      return api.post(`/admin/table-sessions/${detail.id}/payments`, {
        payment_method: payMethod,
        currency: payCurrency,
        amount: payAmount ? Number(payAmount) : undefined,
        tendered_amount: payMethod === "cash" && payTendered ? Number(payTendered) : undefined,
        cash_shift_id: shiftQuery.data?.id,
        idempotency_key: `sess-pay-${detail.id}-${Date.now()}`,
      });
    },
    onSuccess: async () => {
      setPayModalOpen(false);
      setPayAmount("");
      setPayTendered("");
      setActionError(null);
      await refreshAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const closeSessionMutation = useMutation({
    mutationFn: async () => {
      if (!detail) throw new Error("No session");
      return api.post(`/admin/table-sessions/${detail.id}/close`, {
        override_reason: closeOverrideReason.trim() || undefined,
      });
    },
    onSuccess: async () => {
      setCloseModalOpen(false);
      setCloseOverrideReason("");
      setActionError(null);
      await refreshAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const sessions = sessionsQuery.data ?? [];
  const detail = detailQuery.data;
  const allTables = tablesQuery.data?.tables ?? [];
  const availableTransferTables = allTables.filter(
    (tbl) => tbl.isActive && tbl.status === "AVAILABLE" && tbl.id !== detail?.primaryTableId
  );
  const mergeCandidateTables = allTables.filter(
    (tbl) =>
      tbl.isActive &&
      tbl.id !== detail?.primaryTableId &&
      !detail?.tableNumbers.includes(tbl.tableNumber) &&
      ["AVAILABLE", "OCCUPIED", "BILL_REQUESTED"].includes(tbl.status)
  );

  const isSessionActive = detail
    ? ["OPEN", "BILL_REQUESTED", "PAYMENT_PENDING"].includes(detail.status)
    : false;

  return (
    <AdminShell title={t("sessions.title")} subtitle={t("sessions.subtitle")}>
      <div className="space-y-5">
        <TablesSubnav
          syncMode={tablesQuery.data?.sync.mode}
          onRefresh={() => void refreshAll()}
          isFetching={sessionsQuery.isFetching || detailQuery.isFetching}
        />

        {actionError && (
          <div className="rounded-sm border border-error/30 bg-error/10 px-4 py-3 text-xs font-semibold text-error">
            {actionError}
          </div>
        )}

        <div className="grid gap-5 lg:grid-cols-[360px_1fr]">
          {/* Sessions List */}
          <aside className="space-y-3 rounded-[var(--radius)] border border-border bg-card p-4">
            <div className="space-y-2">
              <FilterSearch
                value={searchQuery}
                onChange={setSearchQuery}
                placeholder={t("tables.searchPlaceholder")}
                className="sm:max-w-none"
              />

              <FilterSelect
                label={t("common.status")}
                value={statusFilter}
                onChange={(val) => setManualStatusFilter(val as "" | DiningSessionStatus)}
                options={(["OPEN", "BILL_REQUESTED", "PAYMENT_PENDING", "CLOSED", "MERGED"] as const).map(
                  (st) => ({
                    value: st,
                    label: t(sessionStatusLabelKey(st)),
                  })
                )}
                className="w-full"
              />
            </div>

            {sessionsQuery.isLoading ? (
              <LoadingSkeleton rows={4} />
            ) : sessionsQuery.isError ? (
              <ErrorState message={sessionsQuery.error?.message} onRetry={() => void sessionsQuery.refetch()} />
            ) : sessions.length === 0 ? (
              <EmptyState title={t("sessions.empty")} />
            ) : (
              <div className="max-h-[65vh] space-y-2 overflow-y-auto pr-1">
                {sessions.map((s) => (
                  <button
                    key={s.id}
                    type="button"
                    onClick={() => setManualSessionId(s.id)}
                    className={cn(
                      "w-full cursor-pointer rounded-sm border p-3 text-left text-xs transition-colors",
                      selectedSessionId === s.id
                        ? "border-primary bg-primary-soft/60"
                        : "border-border bg-background hover:border-primary/40"
                    )}
                  >
                    <div className="flex items-center justify-between gap-2">
                      <span className="font-bold text-foreground">
                        {s.tableLabel || s.primaryTableNumber} · {s.sessionNumber}
                      </span>
                      <StatusBadge value={s.status} label={t(sessionStatusLabelKey(s.status))} />
                    </div>
                    <div className="mt-1.5 flex items-center justify-between text-muted">
                      <span>
                        {s.guestCount} {t("tables.guestsUnit")} · {s.ordersCount} {t("sessions.ordersCount")}
                      </span>
                      <span className="font-bold text-foreground">{formatUsd(s.financials.total)}</span>
                    </div>
                    {s.financials.outstandingBalance > 0 && (
                      <p className="mt-1 text-[11px] font-semibold text-warning">
                        {t("waiter.remainingBalance")}: {formatUsd(s.financials.outstandingBalance)}
                      </p>
                    )}
                  </button>
                ))}
              </div>
            )}
          </aside>

          {/* Session Detail */}
          <section className="rounded-[var(--radius)] border border-border bg-card p-5">
            {selectedSessionId === null ? (
              <EmptyState title={t("splitBills.selectSession")} />
            ) : detailQuery.isLoading ? (
              <LoadingSkeleton rows={5} />
            ) : detailQuery.isError || !detail ? (
              <ErrorState message={detailQuery.error?.message} onRetry={() => void detailQuery.refetch()} />
            ) : (
              <div className="space-y-5">
                {/* Header */}
                <div className="flex flex-wrap items-start justify-between gap-3 border-b border-border pb-4">
                  <div>
                    <div className="flex flex-wrap items-center gap-2">
                      <h2 className="font-[family-name:var(--font-display)] text-xl font-bold text-foreground">
                        {detail.tableLabel || detail.primaryTableNumber}
                      </h2>
                      <span className="font-mono text-xs text-muted">{detail.sessionNumber}</span>
                      <StatusBadge value={detail.status} label={t(sessionStatusLabelKey(detail.status))} />
                    </div>
                    <p className="mt-1 text-xs text-muted">
                      {detail.guestCount} {t("tables.guestsUnit")} · {detail.elapsedMinutes} {t("sessions.minutes")}
                      {detail.waiterName ? ` · ${detail.waiterName}` : ""}
                      {detail.customerName ? ` · ${detail.customerName}` : ""}
                    </p>
                  </div>

                  {/* Action Buttons */}
                  <div className="flex flex-wrap items-center gap-2">
                    {isSessionActive && (
                      <>
                        <Link href={`/tables/waiter?sessionId=${detail.id}`}>
                          <Button type="button" size="sm">
                            <Plus className="h-3.5 w-3.5" aria-hidden />
                            {t("sessions.addOrder")}
                          </Button>
                        </Link>
                        {detail.status === "OPEN" && (
                          <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => requestBillMutation.mutate(detail.id)}
                          >
                            <Receipt className="h-3.5 w-3.5" aria-hidden />
                            {t("sessions.requestBill")}
                          </Button>
                        )}
                        {detail.status === "BILL_REQUESTED" && (
                          <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => reopenTabMutation.mutate(detail.id)}
                          >
                            <RotateCcw className="h-3.5 w-3.5" aria-hidden />
                            {t("sessions.reopenTab")}
                          </Button>
                        )}
                        <Button
                          type="button"
                          size="sm"
                          variant="outline"
                          onClick={() => {
                            setTransferToTableId(String(availableTransferTables[0]?.id ?? ""));
                            setTransferModalOpen(true);
                          }}
                        >
                          <ArrowRightLeft className="h-3.5 w-3.5" aria-hidden />
                          {t("sessions.transferTable")}
                        </Button>
                        <Button
                          type="button"
                          size="sm"
                          variant="outline"
                          onClick={() => setMergeModalOpen(true)}
                        >
                          <GitMerge className="h-3.5 w-3.5" aria-hidden />
                          {t("sessions.mergeTables")}
                        </Button>
                        <Link href={`/tables/split-bills?sessionId=${detail.id}`}>
                          <Button type="button" size="sm" variant="outline">
                            <Split className="h-3.5 w-3.5" aria-hidden />
                            {t("sessions.splitBill")}
                          </Button>
                        </Link>
                        {detail.financials.outstandingBalance > 0 && (
                          <Button
                            type="button"
                            size="sm"
                            onClick={() => {
                              setPayAmount(detail.financials.outstandingBalance.toFixed(2));
                              setPayTendered(detail.financials.outstandingBalance.toFixed(2));
                              setPayModalOpen(true);
                            }}
                          >
                            <CreditCard className="h-3.5 w-3.5" aria-hidden />
                            {t("sessions.paySession")}
                          </Button>
                        )}
                        <Button
                          type="button"
                          size="sm"
                          variant="outline"
                          onClick={() => setCloseModalOpen(true)}
                        >
                          <CheckCircle2 className="h-3.5 w-3.5 text-success" aria-hidden />
                          {t("sessions.closeSession")}
                        </Button>
                      </>
                    )}
                    <Button
                      type="button"
                      size="sm"
                      variant="outline"
                      onClick={() =>
                        setPrintMode(detail.status === "CLOSED" ? "final" : "preliminary")
                      }
                    >
                      <Printer className="h-3.5 w-3.5" aria-hidden />
                      {detail.status === "CLOSED"
                        ? t("sessions.finalReceipt")
                        : t("sessions.preliminaryBill")}
                    </Button>
                  </div>
                </div>

                {/* Financials Summary */}
                <div className="grid gap-3 sm:grid-cols-4">
                  <div className="rounded-sm bg-background p-3 text-xs">
                    <span className="text-muted">{t("orders.subtotal")}</span>
                    <p className="mt-0.5 text-base font-bold text-foreground">
                      {formatUsd(detail.financials.subtotal)}
                    </p>
                  </div>
                  <div className="rounded-sm bg-background p-3 text-xs">
                    <span className="text-muted">{t("orders.colTotal")}</span>
                    <p className="mt-0.5 text-base font-bold text-foreground">
                      {formatUsd(detail.financials.total)}
                    </p>
                  </div>
                  <div className="rounded-sm bg-background p-3 text-xs">
                    <span className="text-muted">{t("orders.paidAmount")}</span>
                    <p className="mt-0.5 text-base font-bold text-success">
                      {formatUsd(detail.financials.paidAmount)}
                    </p>
                  </div>
                  <div className="rounded-sm bg-background p-3 text-xs">
                    <span className="text-muted">{t("waiter.remainingBalance")}</span>
                    <p className="mt-0.5 text-base font-bold text-warning">
                      {formatUsd(detail.financials.outstandingBalance)}
                    </p>
                  </div>
                </div>

                {/* Orders by Round */}
                <div className="space-y-3">
                  <h3 className="text-sm font-bold text-foreground">
                    {t("nav.orders")} ({detail.orders?.length ?? 0})
                  </h3>
                  {(detail.orders ?? []).length === 0 ? (
                    <p className="text-xs text-muted">{t("common.emptyTitle")}</p>
                  ) : (
                    <div className="space-y-3">
                      {(detail.orders ?? []).map((ord) => (
                        <div key={ord.id} className="rounded-sm border border-border bg-background p-3 text-xs">
                          <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-center gap-2">
                              <span className="font-bold text-foreground">
                                {ord.number} · {t("sessions.round")} {ord.orderRound ?? 1}
                              </span>
                              <StatusBadge value={ord.status} label={t(orderStatusLabelKey(ord.status))} />
                              {ord.kitchenStatus && (
                                <StatusBadge
                                  value={ord.kitchenStatus}
                                  label={t(kitchenStatusLabelKey(ord.kitchenStatus))}
                                />
                              )}
                              <StatusBadge
                                value={ord.paymentStatus}
                                label={t(paymentStatusLabelKey(ord.paymentStatus))}
                              />
                            </div>
                            <span className="font-bold text-foreground">{formatUsd(ord.summary.total)}</span>
                          </div>
                          <ul className="mt-2 space-y-1 border-t border-border/70 pt-2">
                            {ord.lines.map((line) => (
                              <li
                                key={line.key}
                                className={cn(
                                  "flex justify-between gap-2",
                                  line.isCancelled && "text-muted line-through"
                                )}
                              >
                                <span>
                                  {line.quantity}× {line.name}
                                  {line.note ? ` (${line.note})` : ""}
                                </span>
                                <span className="font-semibold">{formatUsd(line.lineTotal)}</span>
                              </li>
                            ))}
                          </ul>
                        </div>
                      ))}
                    </div>
                  )}
                </div>

                {/* Payment Ledger */}
                {(detail.payments ?? []).length > 0 && (
                  <div className="space-y-2">
                    <h3 className="text-sm font-bold text-foreground">{t("nav.payments")}</h3>
                    <div className="space-y-1.5 text-xs">
                      {(detail.payments ?? []).map((p) => (
                        <div
                          key={p.id}
                          className="flex flex-wrap items-center justify-between gap-2 rounded-sm border border-border bg-background px-3 py-2"
                        >
                          <div>
                            <span className="font-mono font-bold text-foreground">{p.paymentNumber}</span> ·{" "}
                            <span>{t(paymentMethodLabelKey(p.paymentMethod))}</span> ·{" "}
                            <span className="text-muted">{formatDateTime(p.createdAt, locale)}</span>
                          </div>
                          <div className="flex items-center gap-2">
                            <StatusBadge value={p.status} label={t(paymentStatusLabelKey(p.status))} />
                            <span className="font-bold">{formatUsd(p.amount)}</span>
                          </div>
                        </div>
                      ))}
                    </div>
                  </div>
                )}
              </div>
            )}
          </section>
        </div>
      </div>

      {/* Transfer Modal */}
      <Modal
        open={transferModalOpen}
        onClose={() => setTransferModalOpen(false)}
        title={t("sessions.transferTable")}
        size="md"
      >
        <form
          onSubmit={(e) => {
            e.preventDefault();
            transferMutation.mutate();
          }}
          className="space-y-4 text-xs"
        >
          <label className="block">
            <span className="font-semibold text-foreground">{t("sessions.destinationTable")}</span>
            <select
              required
              value={transferToTableId}
              onChange={(e) => setTransferToTableId(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
            >
              <option value="">—</option>
              {availableTransferTables.map((tbl) => (
                <option key={tbl.id} value={tbl.id}>
                  {tbl.tableNumber} ({tbl.floorName} · {tbl.capacity} {t("tables.guestsUnit")})
                </option>
              ))}
            </select>
          </label>
          <label className="block">
            <span className="font-semibold text-foreground">{t("sessions.transferReason")}</span>
            <input
              required
              value={transferReason}
              onChange={(e) => setTransferReason(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
            />
          </label>
          <div className="flex justify-end gap-2">
            <Button type="button" variant="outline" onClick={() => setTransferModalOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={transferMutation.isPending}>
              {t("sessions.transferTable")}
            </Button>
          </div>
        </form>
      </Modal>

      {/* Merge Modal */}
      <Modal
        open={mergeModalOpen}
        onClose={() => setMergeModalOpen(false)}
        title={t("sessions.mergeTables")}
        size="md"
      >
        <form
          onSubmit={(e) => {
            e.preventDefault();
            mergeMutation.mutate();
          }}
          className="space-y-4 text-xs"
        >
          <div className="space-y-2">
            <span className="font-semibold text-foreground">{t("sessions.secondaryTables")}</span>
            <div className="grid max-h-48 grid-cols-2 gap-2 overflow-y-auto">
              {mergeCandidateTables.map((tbl) => {
                const checked = mergeSecondaryIds.includes(tbl.id);
                return (
                  <label
                    key={tbl.id}
                    className={cn(
                      "flex cursor-pointer items-center justify-between rounded-sm border p-2.5",
                      checked ? "border-primary bg-primary-soft" : "border-border bg-background"
                    )}
                  >
                    <span className="flex items-center gap-2 font-semibold">
                      <input
                        type="checkbox"
                        checked={checked}
                        onChange={(e) =>
                          setMergeSecondaryIds((prev) =>
                            e.target.checked ? [...prev, tbl.id] : prev.filter((id) => id !== tbl.id)
                          )
                        }
                        className="h-4 w-4 accent-[var(--primary)]"
                      />
                      {tbl.tableNumber}
                    </span>
                    <StatusBadge value={tbl.status} label={t(tableStatusLabelKey(tbl.status))} />
                  </label>
                );
              })}
            </div>
          </div>
          <label className="block">
            <span className="font-semibold text-foreground">{t("sessions.mergeReason")}</span>
            <input
              required
              value={mergeReason}
              onChange={(e) => setMergeReason(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
            />
          </label>
          <div className="flex justify-end gap-2">
            <Button type="button" variant="outline" onClick={() => setMergeModalOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button
              type="submit"
              disabled={mergeSecondaryIds.length === 0 || mergeMutation.isPending}
            >
              {t("sessions.mergeConfirm")}
            </Button>
          </div>
        </form>
      </Modal>

      {/* Collect Payment Modal */}
      <Modal
        open={payModalOpen}
        onClose={() => setPayModalOpen(false)}
        title={detail ? `${t("sessions.paySession")} · ${detail.tableLabel}` : ""}
        size="md"
      >
        {detail && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              paySessionMutation.mutate();
            }}
            className="space-y-4 text-xs"
          >
            <div className="rounded-sm bg-background p-3 font-semibold">
              {t("waiter.remainingBalance")}: {formatUsd(detail.financials.outstandingBalance)}
            </div>
            <div className="grid grid-cols-2 gap-3">
              <label className="block">
                <span className="font-semibold text-foreground">{t("payments.colMethod")}</span>
                <select
                  value={payMethod}
                  onChange={(e) => setPayMethod(e.target.value as PaymentMethod)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
                >
                  {(["cash", "khqr", "aba", "acleda", "wing"] as PaymentMethod[]).map((m) => (
                    <option key={m} value={m}>
                      {t(paymentMethodLabelKey(m))}
                    </option>
                  ))}
                </select>
              </label>
              <label className="block">
                <span className="font-semibold text-foreground">{t("payments.currency")}</span>
                <select
                  value={payCurrency}
                  onChange={(e) => setPayCurrency(e.target.value as "USD" | "KHR")}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
                >
                  <option value="USD">USD</option>
                  <option value="KHR">KHR</option>
                </select>
              </label>
            </div>
            <label className="block">
              <span className="font-semibold text-foreground">{t("payments.colAmount")}</span>
              <input
                required
                type="number"
                step={payCurrency === "KHR" ? "100" : "0.01"}
                min="0.01"
                value={payAmount}
                onChange={(e) => setPayAmount(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
              />
            </label>
            {payMethod === "cash" && (
              <label className="block">
                <span className="font-semibold text-foreground">{t("payments.tendered")}</span>
                <input
                  required
                  type="number"
                  step={payCurrency === "KHR" ? "100" : "0.01"}
                  min="0"
                  value={payTendered}
                  onChange={(e) => setPayTendered(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
                />
              </label>
            )}
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setPayModalOpen(false)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" disabled={paySessionMutation.isPending}>
                {t("payments.addPayment")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Close Session Modal */}
      <Modal
        open={closeModalOpen}
        onClose={() => setCloseModalOpen(false)}
        title={t("sessions.closeSession")}
        size="md"
      >
        {detail && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              closeSessionMutation.mutate();
            }}
            className="space-y-4 text-xs"
          >
            <p className="text-foreground">
              {detail.tableLabel} · {t("waiter.remainingBalance")}:{" "}
              <span className="font-bold">{formatUsd(detail.financials.outstandingBalance)}</span>
            </p>
            {detail.financials.outstandingBalance > 0 && (
              <label className="block">
                <span className="font-semibold text-warning">{t("sessions.overrideCloseReason")}</span>
                <input
                  required
                  value={closeOverrideReason}
                  onChange={(e) => setCloseOverrideReason(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
                />
              </label>
            )}
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setCloseModalOpen(false)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" variant="destructive" disabled={closeSessionMutation.isPending}>
                <XCircle className="h-3.5 w-3.5" aria-hidden />
                {t("sessions.closeSession")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      <ThermalReceiptModal
        open={printMode !== null}
        onClose={() => setPrintMode(null)}
        bill={billQuery.data ?? null}
        mode={printMode ?? "preliminary"}
      />
    </AdminShell>
  );
}

export default function SessionsPage() {
  return (
    <Suspense fallback={<LoadingSkeleton rows={4} />}>
      <SessionsPageContent />
    </Suspense>
  );
}
