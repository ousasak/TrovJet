"use client";

import { useMutation, useQueryClient } from "@tanstack/react-query";
import { useState, type FormEvent } from "react";
import { useLanguage } from "@/components/providers/language-provider";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { formatKhr, formatUsd } from "@/lib/utils";
import { api } from "@/services/client";
import type { CashShiftRecord } from "@/types";
import { khrToUsd, roundUsd, type CashRegisterSummary } from "./pos-types";

export function QuickOpenShiftModal({
  open,
  onClose,
  registers,
  onOpened,
}: {
  open: boolean;
  onClose: () => void;
  registers: CashRegisterSummary[];
  onOpened?: () => void;
}) {
  const { t } = useLanguage();
  const queryClient = useQueryClient();

  const [registerId, setRegisterId] = useState("");
  const [openingUsd, setOpeningUsd] = useState("100");
  const [openingKhr, setOpeningKhr] = useState("0");
  const [openingNotes, setOpeningNotes] = useState("");

  const effectiveRegisterId = registerId || (registers[0] ? String(registers[0].id) : "");

  const openMutation = useMutation({
    mutationFn: async () =>
      api.post<CashShiftRecord>("/admin/cashier/shifts/open", {
        cash_register_id: effectiveRegisterId ? Number(effectiveRegisterId) : undefined,
        opening_float_usd: Number(openingUsd || 0),
        opening_float_khr: Number(openingKhr || 0),
        opening_notes: openingNotes.trim() || undefined,
      }),
    onSuccess: async () => {
      setOpeningNotes("");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-shifts-list"] }),
      ]);
      onClose();
      onOpened?.();
    },
  });

  function handleSubmit(e: FormEvent) {
    e.preventDefault();
    openMutation.mutate();
  }

  return (
    <Modal open={open} onClose={onClose} title={t("shifts.openShift")} size="md">
      <form onSubmit={handleSubmit} className="space-y-3 text-xs">
        {registers.length > 0 && (
          <label className="block">
            <span className="mb-1 block font-semibold text-muted">{t("shifts.register")}</span>
            <select
              value={effectiveRegisterId}
              onChange={(e) => setRegisterId(e.target.value)}
              className="h-9 w-full rounded-sm border border-border bg-background px-3 font-semibold outline-none focus:border-primary"
            >
              {registers.map((r) => (
                <option key={r.id} value={r.id}>
                  {r.name} ({r.code})
                </option>
              ))}
            </select>
          </label>
        )}

        <div className="grid grid-cols-2 gap-3">
          <label className="block">
            <span className="mb-1 block font-semibold text-muted">
              {t("shifts.openingFloatUsd")}
            </span>
            <input
              type="number"
              min="0"
              step="0.01"
              value={openingUsd}
              onChange={(e) => setOpeningUsd(e.target.value)}
              className="h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>

          <label className="block">
            <span className="mb-1 block font-semibold text-muted">
              {t("shifts.openingFloatKhr")}
            </span>
            <input
              type="number"
              min="0"
              step="100"
              value={openingKhr}
              onChange={(e) => setOpeningKhr(e.target.value)}
              className="h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
        </div>

        <label className="block">
          <span className="mb-1 block font-semibold text-muted">{t("shifts.openingNotes")}</span>
          <input
            value={openingNotes}
            onChange={(e) => setOpeningNotes(e.target.value)}
            className="h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
          />
        </label>

        {openMutation.isError && (
          <p role="alert" className="text-xs font-medium text-error">
            {openMutation.error instanceof Error ? openMutation.error.message : t("common.errorTitle")}
          </p>
        )}

        <div className="flex justify-end gap-2 pt-2">
          <Button type="button" variant="outline" onClick={onClose}>
            {t("common.cancel")}
          </Button>
          <Button type="submit" disabled={openMutation.isPending}>
            {openMutation.isPending ? t("common.saving") : t("shifts.openShift")}
          </Button>
        </div>
      </form>
    </Modal>
  );
}

export function QuickCloseShiftModal({
  open,
  onClose,
  shift,
  exchangeRate,
}: {
  open: boolean;
  onClose: () => void;
  shift: CashShiftRecord | null;
  exchangeRate: number;
}) {
  const { t } = useLanguage();
  const queryClient = useQueryClient();

  const [countedUsd, setCountedUsd] = useState("");
  const [countedKhr, setCountedKhr] = useState("0");
  const [closingNotes, setClosingNotes] = useState("");

  const expectedUsd = shift?.metrics.expectedCashUsd ?? 0;
  const countedUsdNum = countedUsd.trim() === "" ? 0 : Number(countedUsd);
  const countedKhrNum = countedKhr.trim() === "" ? 0 : Number(countedKhr);
  const countedTotalUsd = roundUsd(
    (Number.isNaN(countedUsdNum) ? 0 : countedUsdNum) +
      (Number.isNaN(countedKhrNum) ? 0 : khrToUsd(countedKhrNum, exchangeRate))
  );
  const hasCountInput = countedUsd.trim() !== "" || countedKhrNum > 0;
  const varianceUsd = hasCountInput ? roundUsd(countedTotalUsd - expectedUsd) : 0;

  const closeMutation = useMutation({
    mutationFn: async () => {
      if (!shift) throw new Error("No active shift");
      return api.post<CashShiftRecord>(`/admin/cashier/shifts/${shift.id}/close`, {
        counted_cash_usd: Number(countedUsd || 0),
        counted_cash_khr: Number(countedKhr || 0),
        closing_notes: closingNotes.trim() || undefined,
      });
    },
    onSuccess: async () => {
      setCountedUsd("");
      setCountedKhr("0");
      setClosingNotes("");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-shifts-list"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
      onClose();
    },
  });

  function handleSubmit(e: FormEvent) {
    e.preventDefault();
    closeMutation.mutate();
  }

  return (
    <Modal open={open} onClose={onClose} title={t("shifts.closeShift")} size="md">
      {shift && (
        <form onSubmit={handleSubmit} className="space-y-3 text-xs">
          <div className="rounded-sm border border-border bg-background/70 p-3">
            <div className="flex justify-between">
              <span className="text-muted">{t("shifts.expectedCash")}</span>
              <span className="font-bold text-primary">
                {formatUsd(expectedUsd)} · {formatKhr(expectedUsd, exchangeRate)}
              </span>
            </div>
            <div className="mt-1 flex justify-between text-[11px] text-muted">
              <span>{t("shifts.cashSales")}</span>
              <span>{formatUsd(shift.metrics.cashSalesUsd)}</span>
            </div>
            <div className="mt-0.5 flex justify-between text-[11px] text-muted">
              <span>{t("shifts.digitalCollected")}</span>
              <span>{formatUsd(shift.metrics.digitalCollectedUsd)}</span>
            </div>
          </div>

          <div className="space-y-2">
            <div className="flex items-center justify-between">
              <span className="font-semibold text-foreground">{t("shifts.countedCashUsd")}</span>
              <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => {
                  setCountedUsd(expectedUsd.toFixed(2));
                  setCountedKhr("0");
                }}
              >
                {t("pos.fillExpected")} ({formatUsd(expectedUsd)})
              </Button>
            </div>

            <div className="grid grid-cols-2 gap-3">
              <label className="block">
                <span className="mb-1 block font-semibold text-muted">
                  {t("shifts.countedCashUsd")}
                </span>
                <input
                  type="number"
                  required
                  min="0"
                  step="0.01"
                  value={countedUsd}
                  onChange={(e) => setCountedUsd(e.target.value)}
                  placeholder={expectedUsd.toFixed(2)}
                  className="h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
                />
              </label>

              <label className="block">
                <span className="mb-1 block font-semibold text-muted">
                  {t("shifts.countedCashKhr")}
                </span>
                <input
                  type="number"
                  min="0"
                  step="100"
                  value={countedKhr}
                  onChange={(e) => setCountedKhr(e.target.value)}
                  className="h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
                />
              </label>
            </div>

            {hasCountInput && (
              <div className="flex items-center justify-between rounded-sm border border-border bg-background/70 px-3 py-1.5 text-[11px]">
                <span className="text-muted">{t("shifts.variance")}</span>
                <span
                  className={`font-bold ${
                    Math.abs(varianceUsd) < 0.01
                      ? "text-success"
                      : varianceUsd > 0
                        ? "text-primary"
                        : "text-error"
                  }`}
                >
                  {varianceUsd > 0 ? "+" : ""}
                  {formatUsd(varianceUsd)} · {formatKhr(varianceUsd, exchangeRate)}
                </span>
              </div>
            )}
          </div>

          <label className="block">
            <span className="mb-1 block font-semibold text-muted">{t("shifts.closingNotes")}</span>
            <input
              value={closingNotes}
              onChange={(e) => setClosingNotes(e.target.value)}
              className="h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>

          {closeMutation.isError && (
            <p role="alert" className="text-xs font-medium text-error">
              {closeMutation.error instanceof Error
                ? closeMutation.error.message
                : t("common.errorTitle")}
            </p>
          )}

          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={onClose}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" variant="destructive" disabled={closeMutation.isPending}>
              {closeMutation.isPending ? t("common.saving") : t("shifts.closeShift")}
            </Button>
          </div>
        </form>
      )}
    </Modal>
  );
}
