"use client";

import { useMutation, useQueryClient } from "@tanstack/react-query";
import { Clock, Plus, Printer, Sparkles, Users, Wallet } from "lucide-react";
import { useState } from "react";
import { useLanguage } from "@/components/providers/language-provider";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, StatusBadge } from "@/components/ui/state-views";
import { tableStatusLabelKey } from "@/lib/labels";
import { formatUsd } from "@/lib/utils";
import { api } from "@/services/client";
import { settleTableSessionTab } from "@/services/pos-tabs.service";
import type { DiningSessionBill, DiningTableRecord, PaymentMethod } from "@/types";
import { PosCheckoutModal, type CheckoutConfirmPayload } from "./pos-checkout-modal";

export function PosOpenTabsModal({
  open,
  onClose,
  tables,
  shopName,
  exchangeRate,
  paymentMethods,
  activeShiftId,
  onSelectTableForOrder,
  onPrintPreBill,
  onPrintFinalBill,
}: {
  open: boolean;
  onClose: () => void;
  tables: DiningTableRecord[];
  shopName: string;
  exchangeRate: number;
  paymentMethods: PaymentMethod[];
  activeShiftId?: number;
  onSelectTableForOrder: (tableId: number) => void;
  onPrintPreBill: (bill: DiningSessionBill) => void;
  onPrintFinalBill: (bill: DiningSessionBill) => void;
}) {
  const { t } = useLanguage();
  const queryClient = useQueryClient();

  const [settlingTable, setSettlingTable] = useState<DiningTableRecord | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [busyBillId, setBusyBillId] = useState<number | null>(null);

  const activeTables = tables.filter((tbl) => tbl.currentSession !== null);
  const cleaningTables = tables.filter((tbl) => tbl.status === "WAITING_FOR_CLEANING");

  const cleanTableMutation = useMutation({
    mutationFn: async (tableId: number) => api.post(`/admin/tables/${tableId}/clean`, {}),
    onSuccess: async () => {
      setActionError(null);
      await queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] });
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : t("common.errorTitle"));
    },
  });

  async function loadBill(sessionId: number, mode: "pre" | "final") {
    setBusyBillId(sessionId);
    setActionError(null);
    try {
      const res = await api.get<DiningSessionBill>(`/admin/table-sessions/${sessionId}/bill`);
      if (mode === "pre") {
        onPrintPreBill(res.data);
      } else {
        onPrintFinalBill(res.data);
      }
    } catch (err) {
      setActionError(err instanceof Error ? err.message : t("common.errorTitle"));
    } finally {
      setBusyBillId(null);
    }
  }

  const settleMutation = useMutation({
    mutationFn: async (payload: CheckoutConfirmPayload) => {
      const sess = settlingTable?.currentSession;
      if (!sess) throw new Error("No active session");
      return settleTableSessionTab({
        sessionId: sess.id,
        outstandingBalance: sess.outstandingBalance,
        activeShiftId,
        checkout: payload,
      });
    },
    onSuccess: async (bill) => {
      setSettlingTable(null);
      setActionError(null);
      onClose();
      onPrintFinalBill(bill);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-dining-sessions"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : t("common.errorTitle"));
    },
  });

  return (
    <>
      <Modal open={open} onClose={onClose} title={t("pos.openTabs")} size="lg">
        <div className="space-y-3 text-xs">
          {actionError && (
            <div role="alert" className="rounded-sm border border-error/30 bg-error/10 px-3 py-2 text-error">
              {actionError}
            </div>
          )}

          {activeTables.length === 0 ? (
            <EmptyState title={t("pos.openTabsEmpty")} />
          ) : (
            <div className="grid gap-3 sm:grid-cols-2">
              {activeTables.map((tbl) => {
                const sess = tbl.currentSession!;
                return (
                  <div
                    key={tbl.id}
                    className="flex flex-col justify-between gap-3 rounded-sm border border-border bg-background/70 p-3.5"
                  >
                    <div>
                      <div className="flex items-center justify-between gap-2">
                        <span className="text-sm font-bold text-foreground">
                          {tbl.tableNumber} · {sess.sessionNumber}
                        </span>
                        <StatusBadge
                          value={tbl.status}
                          label={t(tableStatusLabelKey(tbl.status))}
                        />
                      </div>

                      <div className="mt-1.5 flex flex-wrap items-center gap-3 text-[11px] text-muted">
                        <span className="flex items-center gap-1">
                          <Users className="h-3 w-3" aria-hidden />
                          {sess.guestCount}
                        </span>
                        <span className="flex items-center gap-1">
                          <Clock className="h-3 w-3" aria-hidden />
                          {sess.elapsedMinutes} {t("sessions.minutes")}
                        </span>
                        <span>
                          {sess.ordersCount} {t("sessions.ordersCount")}
                        </span>
                      </div>

                      <div className="mt-2 flex items-baseline justify-between rounded-sm bg-card px-2.5 py-1.5">
                        <span className="text-[11px] text-muted">{t("waiter.remainingBalance")}</span>
                        <span className="text-sm font-extrabold text-primary">
                          {formatUsd(sess.outstandingBalance)}
                        </span>
                      </div>
                    </div>

                    <div className="flex flex-wrap gap-1.5">
                      <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => {
                          onSelectTableForOrder(tbl.id);
                          onClose();
                        }}
                      >
                        <Plus className="h-3.5 w-3.5" aria-hidden />
                        {t("sessions.addOrder")}
                      </Button>

                      <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={busyBillId === sess.id}
                        onClick={() => void loadBill(sess.id, "pre")}
                      >
                        <Printer className="h-3.5 w-3.5" aria-hidden />
                        {t("common.print")}
                      </Button>

                      <Button
                        type="button"
                        size="sm"
                        onClick={() => {
                          setActionError(null);
                          setSettlingTable(tbl);
                        }}
                      >
                        <Wallet className="h-3.5 w-3.5" aria-hidden />
                        {t("pos.chargeBtn")}
                      </Button>
                    </div>
                  </div>
                );
              })}
            </div>
          )}

          {cleaningTables.length > 0 && (
            <div className="space-y-2 border-t border-border pt-3">
              <p className="font-semibold text-foreground">{t("pos.tablesCleaningTitle")}</p>
              <div className="flex flex-wrap gap-2">
                {cleaningTables.map((tbl) => (
                  <Button
                    key={tbl.id}
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={cleanTableMutation.isPending}
                    onClick={() => cleanTableMutation.mutate(tbl.id)}
                  >
                    <Sparkles className="h-3.5 w-3.5 text-warning" aria-hidden />
                    <span>
                      {tbl.tableNumber} · {t("tables.markCleaned")}
                    </span>
                  </Button>
                ))}
              </div>
            </div>
          )}
        </div>
      </Modal>

      {settlingTable?.currentSession && (
        <PosCheckoutModal
          open={Boolean(settlingTable)}
          onClose={() => setSettlingTable(null)}
          shopName={shopName}
          totalUsd={Math.max(0, settlingTable.currentSession.outstandingBalance)}
          exchangeRate={exchangeRate}
          paymentMethods={paymentMethods}
          referenceNo={settlingTable.currentSession.sessionNumber}
          hasActiveShift={Boolean(activeShiftId)}
          showCompleteNowToggle={false}
          defaultCompleteNow
          loading={settleMutation.isPending}
          errorMessage={actionError}
          onConfirm={(payload) => settleMutation.mutate(payload)}
        />
      )}
    </>
  );
}
