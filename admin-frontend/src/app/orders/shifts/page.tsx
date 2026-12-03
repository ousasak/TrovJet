"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowDownCircle, ArrowUpCircle, CheckCircle2, Lock, Plus, RotateCcw, Wallet } from "lucide-react";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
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
import { movementTypeLabelKey, paymentMethodLabelKey, shiftStatusLabelKey } from "@/lib/labels";
import { cn, formatDateTime, formatUsd } from "@/lib/utils";
import type { CashMovementType, CashRegisterOption, CashShiftRecord } from "@/types";

function formatKhrDirect(amount: number): string {
  return `${Math.round(Number(amount || 0)).toLocaleString("en-US")} ៛`;
}

export default function CashierShiftsPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();
  const enabled = Boolean(session.authenticated);
  const isManagerOrAdmin =
    session.user?.role === "admin" || session.user?.role === "restaurant_owner";

  const [page, setPage] = useState(1);
  const [selectedRegisterId, setSelectedRegisterId] = useState<string>("");
  const [openingUsd, setOpeningUsd] = useState("50.00");
  const [openingKhr, setOpeningKhr] = useState("200000");
  const [openingNotes, setOpeningNotes] = useState("");

  const [movementModalOpen, setMovementModalOpen] = useState(false);
  const [movementType, setMovementType] = useState<CashMovementType>("CASH_IN");
  const [movementCurrency, setMovementCurrency] = useState<"USD" | "KHR">("USD");
  const [movementAmount, setMovementAmount] = useState("");
  const [movementReason, setMovementReason] = useState("");
  const [movementRef, setMovementRef] = useState("");

  const [closeModalOpen, setCloseModalOpen] = useState(false);
  const [countedUsd, setCountedUsd] = useState("");
  const [countedKhr, setCountedKhr] = useState("");
  const [closingNotes, setClosingNotes] = useState("");

  const [reportShift, setReportShift] = useState<CashShiftRecord | null>(null);
  const [reopenTarget, setReopenTarget] = useState<CashShiftRecord | null>(null);
  const [reopenReason, setReopenReason] = useState("");

  const currentQuery = useQuery({
    queryKey: ["cashier-current-shift"],
    queryFn: async () => {
      const res = await api.get<{
        activeShift: CashShiftRecord | null;
        registers: CashRegisterOption[];
      }>("/admin/cashier/shifts/current");
      return res.data;
    },
    enabled,
  });

  const shiftsQuery = useQuery({
    queryKey: ["cashier-shifts-list", { page }],
    queryFn: async () => {
      return api.get<CashShiftRecord[]>(`/admin/cashier/shifts?page=${page}&per_page=15`);
    },
    enabled,
  });

  const openShiftMutation = useMutation({
    mutationFn: async () => {
      return api.post<CashShiftRecord>("/admin/cashier/shifts/open", {
        cash_register_id: selectedRegisterId ? Number(selectedRegisterId) : undefined,
        opening_float_usd: Number(openingUsd || 0),
        opening_float_khr: Number(openingKhr || 0),
        opening_notes: openingNotes.trim() || undefined,
      });
    },
    onSuccess: async () => {
      setOpeningNotes("");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-shifts-list"] }),
      ]);
    },
  });

  const movementMutation = useMutation({
    mutationFn: async (shiftId: number) => {
      return api.post(`/admin/cashier/shifts/${shiftId}/movements`, {
        type: movementType,
        currency: movementCurrency,
        amount: Number(movementAmount),
        reason: movementReason.trim(),
        reference: movementRef.trim() || undefined,
      });
    },
    onSuccess: async () => {
      setMovementModalOpen(false);
      setMovementAmount("");
      setMovementReason("");
      setMovementRef("");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-shifts-list"] }),
      ]);
    },
  });

  const closeShiftMutation = useMutation({
    mutationFn: async (shiftId: number) => {
      return api.post<CashShiftRecord>(`/admin/cashier/shifts/${shiftId}/close`, {
        counted_cash_usd: Number(countedUsd || 0),
        counted_cash_khr: Number(countedKhr || 0),
        closing_notes: closingNotes.trim() || undefined,
      });
    },
    onSuccess: async (res) => {
      setCloseModalOpen(false);
      setClosingNotes("");
      setReportShift(res.data);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-shifts-list"] }),
      ]);
    },
  });

  const reviewMutation = useMutation({
    mutationFn: async (shiftId: number) => {
      return api.post<CashShiftRecord>(`/admin/cashier/shifts/${shiftId}/review`, {
        review_notes: "Reviewed in console",
      });
    },
    onSuccess: async (res) => {
      setReportShift(res.data);
      await queryClient.invalidateQueries({ queryKey: ["cashier-shifts-list"] });
    },
  });

  const reopenMutation = useMutation({
    mutationFn: async ({ shiftId, reason }: { shiftId: number; reason: string }) => {
      return api.post<CashShiftRecord>(`/admin/cashier/shifts/${shiftId}/reopen`, {
        reason: reason.trim(),
      });
    },
    onSuccess: async () => {
      setReopenTarget(null);
      setReopenReason("");
      setReportShift(null);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-shifts-list"] }),
      ]);
    },
  });

  const activeShift = currentQuery.data?.activeShift ?? null;
  const registers = currentQuery.data?.registers ?? [];
  const shifts = shiftsQuery.data?.data ?? [];
  const meta = shiftsQuery.data?.meta;

  const previewVarUsd =
    activeShift && countedUsd !== ""
      ? Math.round((Number(countedUsd) - activeShift.metrics.expectedCashUsd) * 100) / 100
      : null;
  const previewVarKhr =
    activeShift && countedKhr !== ""
      ? Math.round(Number(countedKhr) - activeShift.metrics.expectedCashKhr)
      : null;

  return (
    <AdminShell title={t("shifts.title")} subtitle={t("shifts.subtitle")}>
      <div className="space-y-6">
        {(openShiftMutation.isError || movementMutation.isError || closeShiftMutation.isError || reopenMutation.isError) && (
          <div role="alert" className="rounded-sm border border-error/25 bg-error/10 px-4 py-3 text-xs font-semibold text-error">
            {(openShiftMutation.error instanceof Error && openShiftMutation.error.message) ||
              (movementMutation.error instanceof Error && movementMutation.error.message) ||
              (closeShiftMutation.error instanceof Error && closeShiftMutation.error.message) ||
              (reopenMutation.error instanceof Error && reopenMutation.error.message) ||
              t("common.errorTitle")}
          </div>
        )}

        {/* Active Shift Panel or Open Shift Form */}
        {currentQuery.isLoading ? (
          <LoadingSkeleton rows={3} />
        ) : currentQuery.isError ? (
          <ErrorState message={currentQuery.error?.message} onRetry={() => void currentQuery.refetch()} />
        ) : activeShift ? (
          <section className="space-y-4 rounded-[var(--radius)] border border-primary/25 bg-card p-5">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4">
              <div>
                <div className="flex items-center gap-2">
                  <Wallet className="h-5 w-5 text-primary" aria-hidden />
                  <h2 className="font-[family-name:var(--font-display)] text-lg font-bold text-foreground">
                    {t("shifts.activeShift")} · {activeShift.shiftNumber}
                  </h2>
                  <StatusBadge value={activeShift.status} label={t(shiftStatusLabelKey(activeShift.status))} />
                </div>
                <p className="mt-1 text-xs text-muted">
                  {activeShift.cashier?.name} · {activeShift.register?.name ?? "—"} ·{" "}
                  {t("shifts.duration")}: {activeShift.metrics.shiftDurationMinutes} {t("shifts.minutes")}
                </p>
              </div>

              <div className="flex flex-wrap gap-2">
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() => {
                    setMovementType("CASH_IN");
                    setMovementModalOpen(true);
                  }}
                >
                  <Plus className="h-3.5 w-3.5" aria-hidden />
                  {t("shifts.recordMovement")}
                </Button>
                <Button
                  type="button"
                  size="sm"
                  variant="destructive"
                  onClick={() => {
                    setCountedUsd(activeShift.metrics.expectedCashUsd.toFixed(2));
                    setCountedKhr(String(activeShift.metrics.expectedCashKhr));
                    setCloseModalOpen(true);
                  }}
                >
                  <Lock className="h-3.5 w-3.5" aria-hidden />
                  {t("shifts.closeShift")}
                </Button>
              </div>
            </div>

            {/* Dual-Currency Cash Reconciliation Summary */}
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <div className="rounded-sm border border-border bg-background p-3">
                <p className="text-[11px] font-semibold text-muted">{t("shifts.openingFloatUsd")}</p>
                <p className="mt-1 text-lg font-bold text-foreground">{formatUsd(activeShift.metrics.openingFloatUsd)}</p>
                <p className="text-xs text-muted">{formatKhrDirect(activeShift.metrics.openingFloatKhr)}</p>
              </div>
              <div className="rounded-sm border border-border bg-background p-3">
                <p className="text-[11px] font-semibold text-muted">{t("shifts.cashSales")}</p>
                <p className="mt-1 text-lg font-bold text-success">{formatUsd(activeShift.metrics.cashSalesUsd)}</p>
                <p className="text-xs text-muted">{formatKhrDirect(activeShift.metrics.cashSalesKhr)}</p>
              </div>
              <div className="rounded-sm border border-border bg-background p-3">
                <p className="text-[11px] font-semibold text-muted">{t("shifts.cashIn")} / {t("shifts.cashOut")}</p>
                <p className="mt-1 text-sm font-bold text-foreground">
                  +{formatUsd(activeShift.metrics.cashInUsd)} / −{formatUsd(activeShift.metrics.cashOutUsd + activeShift.metrics.cashRefundsUsd)}
                </p>
                <p className="text-xs text-muted">
                  +{formatKhrDirect(activeShift.metrics.cashInKhr)} / −{formatKhrDirect(activeShift.metrics.cashOutKhr + activeShift.metrics.cashRefundsKhr)}
                </p>
              </div>
              <div className="rounded-sm border border-primary/30 bg-primary-soft p-3">
                <p className="text-[11px] font-bold text-primary">{t("shifts.expectedCash")}</p>
                <p className="mt-1 text-xl font-extrabold text-primary">{formatUsd(activeShift.metrics.expectedCashUsd)}</p>
                <p className="text-xs font-semibold text-primary">{formatKhrDirect(activeShift.metrics.expectedCashKhr)}</p>
              </div>
            </div>

            <div className="grid gap-3 sm:grid-cols-2">
              <div className="rounded-sm border border-border bg-background p-3 text-xs">
                <p className="font-bold text-foreground">{t("shifts.digitalCollected")}: {formatUsd(activeShift.metrics.digitalCollectedUsd)}</p>
                <div className="mt-1.5 flex flex-wrap gap-2 text-muted">
                  {activeShift.metrics.digitalPayments.map((d) => (
                    <span key={d.method} className="rounded-sm bg-card px-2 py-0.5 font-semibold text-foreground border border-border">
                      {t(paymentMethodLabelKey(d.method))}: {formatUsd(d.amountUsd)} ({d.count})
                    </span>
                  ))}
                </div>
              </div>
              <div className="rounded-sm border border-warning/30 bg-warning/10 p-3 text-xs">
                <p className="font-bold text-warning">
                  {t("shifts.digitalPending")}: {formatUsd(activeShift.metrics.pendingDigitalAmountUsd)} ({activeShift.metrics.pendingDigitalCount})
                </p>
                <p className="mt-1 text-muted">
                  {t("dashboard.totalOrders")}: {activeShift.metrics.orderCount} ·{" "}
                  {t("orders.statusCancelled")}: {activeShift.metrics.cancelledOrdersCount} ·{" "}
                  {t("nav.refunds")}: {activeShift.metrics.refundCount}
                </p>
              </div>
            </div>

            {(activeShift.movements ?? []).length > 0 && (
              <div className="space-y-2">
                <p className="text-xs font-bold uppercase text-muted">{t("shifts.recordMovement")}</p>
                <div className="grid gap-2 sm:grid-cols-2">
                  {(activeShift.movements ?? []).map((m) => (
                    <div
                      key={m.id}
                      className="flex items-center justify-between rounded-sm border border-border bg-background px-3 py-2 text-xs"
                    >
                      <div className="flex items-center gap-2">
                        {m.type === "CASH_IN" || m.type === "CASH_SALE" || m.type === "CASH_DEPOSIT" ? (
                          <ArrowDownCircle className="h-4 w-4 text-success" aria-hidden />
                        ) : (
                          <ArrowUpCircle className="h-4 w-4 text-error" aria-hidden />
                        )}
                        <div>
                          <p className="font-bold text-foreground">{t(movementTypeLabelKey(m.type))}</p>
                          <p className="text-[11px] text-muted">{m.reason}</p>
                        </div>
                      </div>
                      <span className="font-bold text-foreground">
                        {m.currency === "KHR" ? formatKhrDirect(m.amount) : formatUsd(m.amount)}
                      </span>
                    </div>
                  ))}
                </div>
              </div>
            )}
          </section>
        ) : (
          <section className="rounded-[var(--radius)] border border-border bg-card p-5">
            <h2 className="font-[family-name:var(--font-display)] text-lg font-bold text-foreground">
              {t("shifts.openShift")}
            </h2>
            <p className="mt-1 text-xs text-muted">{t("shifts.noActiveShift")}</p>

            <form
              onSubmit={(e) => {
                e.preventDefault();
                openShiftMutation.mutate();
              }}
              className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
            >
              <label className="block text-xs">
                <span className="font-semibold text-foreground">{t("shifts.register")}</span>
                <select
                  value={selectedRegisterId}
                  onChange={(e) => setSelectedRegisterId(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                >
                  <option value="">{registers[0]?.name ?? "Main Counter"}</option>
                  {registers.map((r) => (
                    <option key={r.id} value={r.id}>
                      {r.name} ({r.code})
                    </option>
                  ))}
                </select>
              </label>

              <label className="block text-xs">
                <span className="font-semibold text-foreground">{t("shifts.openingFloatUsd")}</span>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={openingUsd}
                  onChange={(e) => setOpeningUsd(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                />
              </label>

              <label className="block text-xs">
                <span className="font-semibold text-foreground">{t("shifts.openingFloatKhr")}</span>
                <input
                  type="number"
                  step="100"
                  min="0"
                  value={openingKhr}
                  onChange={(e) => setOpeningKhr(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                />
              </label>

              <label className="block text-xs">
                <span className="font-semibold text-foreground">{t("shifts.openingNotes")}</span>
                <input
                  value={openingNotes}
                  onChange={(e) => setOpeningNotes(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                />
              </label>

              <div className="sm:col-span-2 lg:col-span-4 flex justify-end">
                <Button type="submit" disabled={openShiftMutation.isPending}>
                  <Wallet className="h-4 w-4" aria-hidden />
                  {t("shifts.openShift")}
                </Button>
              </div>
            </form>
          </section>
        )}

        {/* Shift History Table */}
        <section className="space-y-3">
          <div className="flex items-center justify-between">
            <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
              {t("shifts.history")}
            </h2>
            <RefreshButton
              onRefresh={() => shiftsQuery.refetch()}
              isFetching={shiftsQuery.isFetching}
            />
          </div>

          {shiftsQuery.isLoading ? (
            <LoadingSkeleton rows={4} />
          ) : shiftsQuery.isError ? (
            <ErrorState message={shiftsQuery.error?.message} onRetry={() => void shiftsQuery.refetch()} />
          ) : shifts.length === 0 ? (
            <EmptyState title={t("shifts.empty")} />
          ) : (
            <>
              <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
                <div className="overflow-x-auto">
                  <table className="w-full min-w-[860px] text-left text-sm">
                    <thead className="border-b border-border bg-background/70 text-xs font-semibold uppercase text-muted">
                      <tr>
                        <th className="px-4 py-3">{t("shifts.activeShift")}</th>
                        <th className="px-4 py-3">{t("activity.colActor")}</th>
                        <th className="px-4 py-3">{t("shifts.expectedCash")}</th>
                        <th className="px-4 py-3">{t("shifts.countedCashUsd")}</th>
                        <th className="px-4 py-3">{t("shifts.variance")}</th>
                        <th className="px-4 py-3">{t("common.status")}</th>
                        <th className="px-4 py-3 text-right">{t("common.actions")}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {shifts.map((s) => (
                        <tr key={s.id} className="hover:bg-background/40">
                          <td className="px-4 py-3">
                            <p className="font-mono text-xs font-bold text-foreground">{s.shiftNumber}</p>
                            <p className="text-[11px] text-muted">{formatDateTime(s.openedAt, locale)}</p>
                          </td>
                          <td className="px-4 py-3 text-xs">
                            <p className="font-semibold text-foreground">{s.cashier?.name ?? "—"}</p>
                            <p className="text-muted">{s.register?.name ?? "—"}</p>
                          </td>
                          <td className="px-4 py-3 text-xs">
                            <p className="font-bold text-foreground">{formatUsd(s.expectedCashUsd)}</p>
                            <p className="text-muted">{formatKhrDirect(s.expectedCashKhr)}</p>
                          </td>
                          <td className="px-4 py-3 text-xs">
                            {s.countedCashUsd !== null ? (
                              <>
                                <p className="font-bold text-foreground">{formatUsd(s.countedCashUsd)}</p>
                                <p className="text-muted">{formatKhrDirect(s.countedCashKhr ?? 0)}</p>
                              </>
                            ) : (
                              "—"
                            )}
                          </td>
                          <td className="px-4 py-3 text-xs font-bold">
                            {s.varianceUsd !== null ? (
                              <span
                                className={cn(
                                  s.varianceUsd < 0
                                    ? "text-error"
                                    : s.varianceUsd > 0
                                      ? "text-warning"
                                      : "text-success"
                                )}
                              >
                                {s.varianceUsd === 0
                                  ? t("shifts.balanced")
                                  : `${s.varianceUsd > 0 ? "+" : ""}${formatUsd(s.varianceUsd)}`}
                              </span>
                            ) : (
                              "—"
                            )}
                          </td>
                          <td className="px-4 py-3">
                            <StatusBadge value={s.status} label={t(shiftStatusLabelKey(s.status))} />
                          </td>
                          <td className="px-4 py-3 text-right">
                            <Button
                              type="button"
                              size="sm"
                              variant="outline"
                              onClick={async () => {
                                const detail = await api.get<CashShiftRecord>(`/admin/cashier/shifts/${s.id}`);
                                setReportShift(detail.data);
                              }}
                            >
                              {t("orders.viewDetails")}
                            </Button>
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
        </section>
      </div>

      {/* Record Cash Movement Modal */}
      <Modal
        open={movementModalOpen && Boolean(activeShift)}
        onClose={() => setMovementModalOpen(false)}
        title={t("shifts.recordMovement")}
        size="md"
      >
        {activeShift && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              movementMutation.mutate(activeShift.id);
            }}
            className="space-y-4 text-xs"
          >
            <div className="grid grid-cols-2 gap-2">
              <label className="block">
                <span className="font-semibold text-foreground">{t("common.status")}</span>
                <select
                  value={movementType}
                  onChange={(e) => setMovementType(e.target.value as CashMovementType)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                >
                  <option value="CASH_IN">{t("shifts.cashIn")}</option>
                  <option value="CASH_DEPOSIT">Cash Deposit</option>
                  {isManagerOrAdmin && (
                    <>
                      <option value="CASH_OUT">{t("shifts.cashOut")}</option>
                      <option value="CASH_WITHDRAWAL">Cash Withdrawal</option>
                    </>
                  )}
                </select>
              </label>

              <label className="block">
                <span className="font-semibold text-foreground">{t("payments.currency")}</span>
                <select
                  value={movementCurrency}
                  onChange={(e) => setMovementCurrency(e.target.value as "USD" | "KHR")}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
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
                step={movementCurrency === "KHR" ? "100" : "0.01"}
                min="0.01"
                value={movementAmount}
                onChange={(e) => setMovementAmount(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("shifts.movementReason")}</span>
              <input
                required
                value={movementReason}
                onChange={(e) => setMovementReason(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("shifts.movementReference")}</span>
              <input
                value={movementRef}
                onChange={(e) => setMovementRef(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setMovementModalOpen(false)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" disabled={movementMutation.isPending}>
                {t("common.save")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Close Shift Modal */}
      <Modal
        open={closeModalOpen && Boolean(activeShift)}
        onClose={() => setCloseModalOpen(false)}
        title={activeShift ? `${t("shifts.closeShift")} · ${activeShift.shiftNumber}` : ""}
        size="md"
      >
        {activeShift && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              closeShiftMutation.mutate(activeShift.id);
            }}
            className="space-y-4 text-xs"
          >
            <div className="rounded-sm bg-background p-3 space-y-1">
              <div className="flex justify-between font-bold text-foreground">
                <span>{t("shifts.expectedCash")} (USD)</span>
                <span>{formatUsd(activeShift.metrics.expectedCashUsd)}</span>
              </div>
              <div className="flex justify-between font-bold text-foreground">
                <span>{t("shifts.expectedCash")} (KHR)</span>
                <span>{formatKhrDirect(activeShift.metrics.expectedCashKhr)}</span>
              </div>
            </div>

            <div className="grid grid-cols-2 gap-3">
              <label className="block">
                <span className="font-semibold text-foreground">{t("shifts.countedCashUsd")}</span>
                <input
                  required
                  type="number"
                  step="0.01"
                  min="0"
                  value={countedUsd}
                  onChange={(e) => setCountedUsd(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                />
              </label>
              <label className="block">
                <span className="font-semibold text-foreground">{t("shifts.countedCashKhr")}</span>
                <input
                  type="number"
                  step="100"
                  min="0"
                  value={countedKhr}
                  onChange={(e) => setCountedKhr(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                />
              </label>
            </div>

            {previewVarUsd !== null && (
              <div className="rounded-sm border border-border bg-background p-3 font-bold">
                <span>{t("shifts.variance")}: </span>
                <span className={cn(previewVarUsd < 0 ? "text-error" : previewVarUsd > 0 ? "text-warning" : "text-success")}>
                  {previewVarUsd === 0 ? t("shifts.balanced") : `${previewVarUsd > 0 ? "+" : ""}${formatUsd(previewVarUsd)}`}
                </span>
                {previewVarKhr !== null && (
                  <span className="ml-3 text-muted">
                    ({previewVarKhr > 0 ? "+" : ""}{formatKhrDirect(previewVarKhr)})
                  </span>
                )}
              </div>
            )}

            <label className="block">
              <span className="font-semibold text-foreground">{t("shifts.closingNotes")}</span>
              <input
                value={closingNotes}
                onChange={(e) => setClosingNotes(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setCloseModalOpen(false)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" variant="destructive" disabled={closeShiftMutation.isPending}>
                {t("shifts.closeShift")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Shift Closing Report Modal */}
      <Modal
        open={Boolean(reportShift)}
        onClose={() => setReportShift(null)}
        title={reportShift ? `${reportShift.shiftNumber} · ${reportShift.cashier?.name ?? ""}` : ""}
        size="lg"
      >
        {reportShift && (
          <div className="space-y-4 text-xs">
            <div className="grid gap-3 rounded-sm border border-border bg-background p-3 sm:grid-cols-3">
              <div>
                <p className="text-muted">{t("shifts.expectedCash")}</p>
                <p className="font-bold text-foreground">{formatUsd(reportShift.expectedCashUsd)}</p>
                <p className="text-muted">{formatKhrDirect(reportShift.expectedCashKhr)}</p>
              </div>
              <div>
                <p className="text-muted">{t("shifts.countedCashUsd")}</p>
                <p className="font-bold text-foreground">
                  {reportShift.countedCashUsd !== null ? formatUsd(reportShift.countedCashUsd) : "—"}
                </p>
                <p className="text-muted">
                  {reportShift.countedCashKhr !== null ? formatKhrDirect(reportShift.countedCashKhr) : "—"}
                </p>
              </div>
              <div>
                <p className="text-muted">{t("shifts.variance")}</p>
                <p
                  className={cn(
                    "font-bold",
                    (reportShift.varianceUsd ?? 0) < 0 ? "text-error" : "text-success"
                  )}
                >
                  {reportShift.varianceUsd !== null ? formatUsd(reportShift.varianceUsd) : "—"}
                </p>
                <p className="text-muted">
                  {reportShift.varianceKhr !== null ? formatKhrDirect(reportShift.varianceKhr) : "—"}
                </p>
              </div>
            </div>

            {reportShift.closingNotes && (
              <p className="rounded-sm border border-border bg-background p-3 text-foreground">
                {reportShift.closingNotes}
              </p>
            )}

            {isManagerOrAdmin && reportShift.status === "CLOSED" && (
              <div className="flex flex-wrap justify-end gap-2 border-t border-border pt-3">
                {!reportShift.reviewedAt && (
                  <Button
                    type="button"
                    size="sm"
                    variant="success"
                    disabled={reviewMutation.isPending}
                    onClick={() => reviewMutation.mutate(reportShift.id)}
                  >
                    <CheckCircle2 className="h-3.5 w-3.5" aria-hidden />
                    {t("shifts.reviewShift")}
                  </Button>
                )}
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() => {
                    setReopenTarget(reportShift);
                    setReopenReason("");
                  }}
                >
                  <RotateCcw className="h-3.5 w-3.5" aria-hidden />
                  {t("shifts.reopenShift")}
                </Button>
              </div>
            )}
          </div>
        )}
      </Modal>

      {/* Reopen Shift Modal */}
      <Modal
        open={Boolean(reopenTarget)}
        onClose={() => setReopenTarget(null)}
        title={t("shifts.reopenShift")}
        size="md"
      >
        {reopenTarget && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              reopenMutation.mutate({ shiftId: reopenTarget.id, reason: reopenReason });
            }}
            className="space-y-4 text-xs"
          >
            <label className="block">
              <span className="font-semibold text-foreground">{t("shifts.movementReason")}</span>
              <input
                required
                value={reopenReason}
                onChange={(e) => setReopenReason(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setReopenTarget(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" variant="destructive" disabled={reopenMutation.isPending}>
                {t("shifts.reopenShift")}
              </Button>
            </div>
          </form>
        )}
      </Modal>
    </AdminShell>
  );
}
