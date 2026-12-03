"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { CreditCard, Plus, Printer, RotateCcw, Split, Trash2 } from "lucide-react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { Suspense, useMemo, useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { ThermalReceiptModal } from "@/components/shared/thermal-receipt-modal";
import { TablesSubnav } from "@/components/shared/tables-subnav";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton, StatusBadge } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import {
  paymentMethodLabelKey,
  sessionStatusLabelKey,
  splitBillStatusLabelKey,
  splitBillTypeLabelKey,
} from "@/lib/labels";
import { cn, formatKhr, formatUsd } from "@/lib/utils";
import type {
  CashShiftRecord,
  DiningSessionBill,
  DiningSessionRecord,
  PaymentMethod,
  SplitBillRecord,
  SplitBillType,
} from "@/types";

type CustomSplitDraft = {
  id: string;
  label: string;
  guestName: string;
  amount: string;
};

type ItemGroupDraft = {
  id: string;
  label: string;
  guestName: string;
  allocations: Record<number, number>;
};

function SplitBillsPageContent() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const searchParams = useSearchParams();
  const queryClient = useQueryClient();
  const enabled = Boolean(session.authenticated);

  const initialSessionId = searchParams.get("sessionId");
  const [manualSessionId, setManualSessionId] = useState<number | null>(null);

  // Split builder state
  const [splitType, setSplitType] = useState<SplitBillType>("EQUAL");
  const [splitCount, setSplitCount] = useState("2");
  const [guestNames, setGuestNames] = useState<string[]>(["Guest 1", "Guest 2"]);
  const [customDrafts, setCustomDrafts] = useState<CustomSplitDraft[]>([
    { id: "c1", label: "Split #1", guestName: "Guest 1", amount: "" },
    { id: "c2", label: "Split #2", guestName: "Guest 2", amount: "" },
  ]);
  const [autoRemainder, setAutoRemainder] = useState(true);
  const [itemGroups, setItemGroups] = useState<ItemGroupDraft[]>([
    { id: "g1", label: "Bill #1", guestName: "Guest 1", allocations: {} },
    { id: "g2", label: "Bill #2", guestName: "Guest 2", allocations: {} },
  ]);

  // Pay modal state
  const [payTarget, setPayTarget] = useState<SplitBillRecord | null>(null);
  const [payMethod, setPayMethod] = useState<PaymentMethod>("cash");
  const [payCurrency, setPayCurrency] = useState<"USD" | "KHR">("USD");
  const [payAmount, setPayAmount] = useState("");
  const [payTendered, setPayTendered] = useState("");
  const [payNote, setPayNote] = useState("");

  // Print state
  const [printSplit, setPrintSplit] = useState<SplitBillRecord | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);

  const sessionsQuery = useQuery({
    queryKey: ["admin-dining-sessions", "split-bills-selector"],
    queryFn: async () => {
      const res = await api.get<DiningSessionRecord[]>("/admin/table-sessions?per_page=50");
      return res.data;
    },
    enabled,
    refetchInterval: 5_000,
  });

  const activeSessions = useMemo(
    () =>
      (sessionsQuery.data ?? []).filter((s) =>
        ["OPEN", "BILL_REQUESTED", "PAYMENT_PENDING", "CLOSED"].includes(s.status)
      ),
    [sessionsQuery.data]
  );

  const selectedSessionId = useMemo(() => {
    if (manualSessionId) return manualSessionId;
    if (initialSessionId) return Number(initialSessionId);
    if (activeSessions.length === 0) return null;
    const openFirst = activeSessions.find((s) =>
      ["OPEN", "BILL_REQUESTED", "PAYMENT_PENDING"].includes(s.status)
    );
    return (openFirst ?? activeSessions[0]).id;
  }, [manualSessionId, initialSessionId, activeSessions]);

  const billQuery = useQuery({
    queryKey: ["admin-dining-session-bill", selectedSessionId],
    queryFn: async () => {
      const res = await api.get<DiningSessionBill>(`/admin/table-sessions/${selectedSessionId}/bill`);
      return res.data;
    },
    enabled: enabled && Boolean(selectedSessionId),
    refetchInterval: 5_000,
  });

  const shiftQuery = useQuery({
    queryKey: ["cashier-current-shift"],
    queryFn: async () => {
      const res = await api.get<{ activeShift: CashShiftRecord | null }>(
        "/admin/cashier/shifts/current"
      );
      return res.data.activeShift;
    },
    enabled,
  });

  const bill = billQuery.data ?? null;
  const activeShift = shiftQuery.data ?? null;
  const splitBills = bill?.splitBills ?? [];
  const activeOrders = useMemo(() => bill?.orders ?? [], [bill?.orders]);

  const billItemsPool = useMemo(() => {
    return activeOrders.flatMap((ord) =>
      ord.items
        .filter((it) => !it.isCancelled)
        .map((it) => ({
          ...it,
          orderNumber: ord.orderNumber,
          orderRound: ord.orderRound,
        }))
    );
  }, [activeOrders]);

  const customAllocatedTotal = useMemo(
    () =>
      customDrafts.reduce((sum, d) => {
        const val = Number(d.amount || 0);
        return sum + (Number.isFinite(val) ? val : 0);
      }, 0),
    [customDrafts]
  );

  function allocatedQtyForItem(itemId: number): number {
    return itemGroups.reduce((sum, grp) => sum + (grp.allocations[itemId] ?? 0), 0);
  }

  function handleGuestCountChange(nextVal: string) {
    setSplitCount(nextVal);
    const n = Math.min(20, Math.max(2, Number(nextVal) || 2));
    setGuestNames((prev) =>
      Array.from({ length: n }, (_, idx) => prev[idx] ?? `Guest ${idx + 1}`)
    );
  }

  async function invalidateAll() {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ["admin-dining-session-bill"] }),
      queryClient.invalidateQueries({ queryKey: ["admin-dining-sessions"] }),
      queryClient.invalidateQueries({ queryKey: ["admin-tables-board"] }),
      queryClient.invalidateQueries({ queryKey: ["waiter-overview"] }),
      queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
      queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
    ]);
  }

  const createSplitMutation = useMutation({
    mutationFn: async () => {
      if (!selectedSessionId) throw new Error(t("splitBills.selectSession"));

      if (splitType === "EQUAL") {
        return api.post<SplitBillRecord[]>(
          `/admin/table-sessions/${selectedSessionId}/split-bills`,
          {
            split_type: "EQUAL",
            split_count: Math.min(20, Math.max(2, Number(splitCount) || 2)),
          }
        );
      }

      if (splitType === "BY_GUEST") {
        return api.post<SplitBillRecord[]>(
          `/admin/table-sessions/${selectedSessionId}/split-bills`,
          {
            split_type: "BY_GUEST",
            guests: guestNames.map((name, idx) => ({
              name: name.trim() || `Guest ${idx + 1}`,
            })),
          }
        );
      }

      if (splitType === "CUSTOM_AMOUNT") {
        return api.post<SplitBillRecord[]>(
          `/admin/table-sessions/${selectedSessionId}/split-bills`,
          {
            split_type: "CUSTOM_AMOUNT",
            bills: customDrafts.map((draft, idx) => ({
              label: draft.label.trim() || `Split #${idx + 1}`,
              guest_name: draft.guestName.trim() || draft.label.trim() || `Guest ${idx + 1}`,
              amount: Number(draft.amount || 0),
            })),
          }
        );
      }

      // BY_ITEMS
      const billsPayload = itemGroups
        .map((grp, idx) => ({
          label: grp.label.trim() || `Bill #${idx + 1}`,
          guest_name: grp.guestName.trim() || grp.label.trim() || `Guest ${idx + 1}`,
          items: Object.entries(grp.allocations)
            .filter(([, qty]) => qty > 0)
            .map(([itemId, qty]) => ({
              order_item_id: Number(itemId),
              quantity: qty,
            })),
        }))
        .filter((b) => b.items.length > 0);

      return api.post<SplitBillRecord[]>(
        `/admin/table-sessions/${selectedSessionId}/split-bills`,
        {
          split_type: "BY_ITEMS",
          auto_remainder: autoRemainder,
          bills: billsPayload,
        }
      );
    },
    onSuccess: async () => {
      setActionError(null);
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const resetSplitMutation = useMutation({
    mutationFn: async () => {
      if (!selectedSessionId) return;
      return api.post(`/admin/table-sessions/${selectedSessionId}/split-bills/reset`, {});
    },
    onSuccess: async () => {
      setActionError(null);
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const payMutation = useMutation({
    mutationFn: async () => {
      if (!payTarget) return;
      const numericAmount = Number(payAmount || 0);
      const numericTendered =
        payMethod === "cash" && payTendered.trim() !== "" ? Number(payTendered) : undefined;
      return api.post(`/admin/split-bills/${payTarget.id}/pay`, {
        payment_method: payMethod,
        currency: payCurrency,
        amount: numericAmount > 0 ? numericAmount : undefined,
        tendered_amount: numericTendered,
        cash_shift_id: activeShift?.id,
        idempotency_key: `split-${payTarget.id}-${Date.now()}`,
        note: payNote.trim() || undefined,
      });
    },
    onSuccess: async () => {
      setActionError(null);
      setPayTarget(null);
      setPayNote("");
      await invalidateAll();
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const paymentMethods = bill?.restaurant.paymentMethods?.length
    ? bill.restaurant.paymentMethods
    : (["cash", "khqr", "aba", "acleda", "wing"] as PaymentMethod[]);

  const hasPaidOrProcessingSplits = splitBills.some((sb) =>
    ["PAID", "PARTIALLY_PAID", "PROCESSING"].includes(sb.status)
  );
  const canCreateOrReset =
    bill &&
    ["OPEN", "BILL_REQUESTED", "PAYMENT_PENDING"].includes(bill.status) &&
    bill.financials.outstandingBalance > 0 &&
    !hasPaidOrProcessingSplits;

  function openPayModal(sb: SplitBillRecord) {
    setPayTarget(sb);
    setPayMethod(paymentMethods[0] ?? "cash");
    setPayCurrency("USD");
    setPayAmount(sb.remainingBalance.toFixed(2));
    setPayTendered(sb.remainingBalance.toFixed(2));
    setPayNote("");
    setActionError(null);
  }

  return (
    <AdminShell title={t("splitBills.title")} subtitle={t("splitBills.subtitle")}>
      <div className="space-y-4">
        <TablesSubnav
          syncMode="polling"
          onRefresh={() => void Promise.all([sessionsQuery.refetch(), billQuery.refetch()])}
          isFetching={billQuery.isFetching || sessionsQuery.isFetching}
        />

        {/* Session Selector */}
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius)] border border-border bg-card p-4">
          <label className="flex flex-wrap items-center gap-3 text-xs">
            <span className="font-bold text-foreground">{t("splitBills.selectSession")}</span>
            <select
              value={selectedSessionId ?? ""}
              onChange={(e) => {
                setManualSessionId(e.target.value ? Number(e.target.value) : null);
                setActionError(null);
              }}
              className="h-9 min-w-[280px] rounded-sm border border-border bg-background px-3 text-xs font-semibold outline-none focus:border-primary"
            >
              <option value="">{t("splitBills.selectSession")}</option>
              {activeSessions.map((s) => (
                <option key={s.id} value={s.id}>
                  {s.tableLabel || s.primaryTableNumber || `#${s.primaryTableId}`} · {s.sessionNumber} ·{" "}
                  {t(sessionStatusLabelKey(s.status))} ({formatUsd(s.financials.outstandingBalance)})
                </option>
              ))}
            </select>
          </label>

          {bill && (
            <Link
              href={`/tables/sessions?sessionId=${bill.sessionId}`}
              className="text-xs font-semibold text-primary hover:underline"
            >
              {t("tables.sessions")} · {bill.sessionNumber}
            </Link>
          )}
        </div>

        {actionError && (
          <div
            role="alert"
            className="rounded-sm border border-error/25 bg-error/10 px-4 py-3 text-xs font-semibold text-error"
          >
            {actionError}
          </div>
        )}

        {sessionsQuery.isLoading || (selectedSessionId && billQuery.isLoading) ? (
          <LoadingSkeleton rows={4} />
        ) : sessionsQuery.isError ? (
          <ErrorState
            message={sessionsQuery.error?.message}
            onRetry={() => void sessionsQuery.refetch()}
          />
        ) : !selectedSessionId || !bill ? (
          <EmptyState title={t("sessions.empty")} />
        ) : (
          <div className="grid gap-4 lg:grid-cols-12">
            {/* Left: Bill Overview + Split Builder */}
            <div className="space-y-4 lg:col-span-5">
              {/* Session Totals */}
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <div className="mb-3 flex items-center justify-between border-b border-border pb-2.5">
                  <div>
                    <p className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                      {bill.tableLabel || bill.tableNumber}
                    </p>
                    <p className="font-mono text-xs text-muted">{bill.sessionNumber}</p>
                  </div>
                  <StatusBadge value={bill.status} label={t(sessionStatusLabelKey(bill.status))} />
                </div>

                <div className="grid grid-cols-3 gap-2 text-xs">
                  <div className="rounded-sm bg-background p-2.5">
                    <p className="text-[11px] text-muted">{t("splitBills.originalTotal")}</p>
                    <p className="mt-0.5 text-sm font-extrabold text-foreground">
                      {formatUsd(bill.financials.total)}
                    </p>
                  </div>
                  <div className="rounded-sm bg-background p-2.5">
                    <p className="text-[11px] text-muted">{t("orders.paidAmount")}</p>
                    <p className="mt-0.5 text-sm font-extrabold text-success">
                      {formatUsd(bill.financials.paidAmount)}
                    </p>
                  </div>
                  <div className="rounded-sm bg-background p-2.5">
                    <p className="text-[11px] text-muted">{t("splitBills.unpaidBalance")}</p>
                    <p className="mt-0.5 text-sm font-extrabold text-primary">
                      {formatUsd(bill.financials.outstandingBalance)}
                    </p>
                    <p className="text-[10px] text-muted">
                      {formatKhr(bill.financials.outstandingBalance, bill.exchangeRate)}
                    </p>
                  </div>
                </div>
              </div>

              {/* Split Builder */}
              <div className="space-y-4 rounded-[var(--radius)] border border-border bg-card p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <h2 className="flex items-center gap-2 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                    <Split className="h-4 w-4 text-primary" aria-hidden />
                    {t("sessions.splitBill")}
                  </h2>
                  {splitBills.length > 0 && canCreateOrReset && (
                    <Button
                      type="button"
                      size="sm"
                      variant="outline"
                      disabled={resetSplitMutation.isPending}
                      onClick={() => resetSplitMutation.mutate()}
                    >
                      <RotateCcw className="h-3.5 w-3.5" aria-hidden />
                      {t("splitBills.resetSplits")}
                    </Button>
                  )}
                </div>

                {/* Type Selector */}
                <div className="grid grid-cols-2 gap-1.5">
                  {(["EQUAL", "BY_ITEMS", "CUSTOM_AMOUNT", "BY_GUEST"] as SplitBillType[]).map(
                    (typeOpt) => (
                      <button
                        key={typeOpt}
                        type="button"
                        onClick={() => setSplitType(typeOpt)}
                        className={cn(
                          "cursor-pointer rounded-sm border px-3 py-2 text-xs font-semibold transition-colors",
                          splitType === typeOpt
                            ? "border-primary bg-primary text-white"
                            : "border-border bg-background text-muted hover:text-foreground"
                        )}
                      >
                        {t(splitBillTypeLabelKey(typeOpt))}
                      </button>
                    )
                  )}
                </div>

                {splitType === "EQUAL" && (
                  <label className="block text-xs">
                    <span className="font-semibold text-foreground">
                      {t("splitBills.splitCount")}
                    </span>
                    <input
                      type="number"
                      min={2}
                      max={20}
                      value={splitCount}
                      onChange={(e) => setSplitCount(e.target.value)}
                      className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                    />
                  </label>
                )}

                {splitType === "BY_GUEST" && (
                  <div className="space-y-3 text-xs">
                    <label className="block">
                      <span className="font-semibold text-foreground">
                        {t("splitBills.splitCount")}
                      </span>
                      <input
                        type="number"
                        min={2}
                        max={20}
                        value={splitCount}
                        onChange={(e) => handleGuestCountChange(e.target.value)}
                        className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                      />
                    </label>
                    <div className="grid gap-2 sm:grid-cols-2">
                      {guestNames.map((gName, idx) => (
                        <input
                          key={idx}
                          value={gName}
                          onChange={(e) =>
                            setGuestNames((prev) =>
                              prev.map((item, i) => (i === idx ? e.target.value : item))
                            )
                          }
                          className="h-9 rounded-sm border border-border bg-background px-3 text-xs outline-none focus:border-primary"
                        />
                      ))}
                    </div>
                  </div>
                )}

                {splitType === "CUSTOM_AMOUNT" && (
                  <div className="space-y-2.5 text-xs">
                    <div className="space-y-2">
                      {customDrafts.map((draft, idx) => (
                        <div key={draft.id} className="grid grid-cols-12 items-center gap-2">
                          <input
                            value={draft.label}
                            onChange={(e) =>
                              setCustomDrafts((prev) =>
                                prev.map((d) => (d.id === draft.id ? { ...d, label: e.target.value } : d))
                              )
                            }
                            className="col-span-5 h-9 rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
                          />
                          <input
                            type="number"
                            step="0.01"
                            min="0.01"
                            placeholder="0.00"
                            value={draft.amount}
                            onChange={(e) =>
                              setCustomDrafts((prev) =>
                                prev.map((d) =>
                                  d.id === draft.id ? { ...d, amount: e.target.value } : d
                                )
                              )
                            }
                            className="col-span-5 h-9 rounded-sm border border-border bg-background px-2.5 outline-none focus:border-primary"
                          />
                          {customDrafts.length > 2 && (
                            <Button
                              type="button"
                              size="sm"
                              variant="outline"
                              onClick={() =>
                                setCustomDrafts((prev) => prev.filter((_, i) => i !== idx))
                              }
                              className="col-span-2"
                            >
                              <Trash2 className="h-3.5 w-3.5" aria-hidden />
                            </Button>
                          )}
                        </div>
                      ))}
                    </div>

                    <div className="flex items-center justify-between rounded-sm bg-background px-3 py-2">
                      <span className="text-muted">{t("splitBills.allocatedTotal")}</span>
                      <span
                        className={cn(
                          "font-bold",
                          Math.abs(customAllocatedTotal - bill.financials.outstandingBalance) < 0.01
                            ? "text-success"
                            : "text-warning"
                        )}
                      >
                        {formatUsd(customAllocatedTotal)} / {formatUsd(bill.financials.outstandingBalance)}
                      </span>
                    </div>

                    <Button
                      type="button"
                      size="sm"
                      variant="outline"
                      onClick={() =>
                        setCustomDrafts((prev) => [
                          ...prev,
                          {
                            id: `c${Date.now()}`,
                            label: `Split #${prev.length + 1}`,
                            guestName: `Guest ${prev.length + 1}`,
                            amount: "",
                          },
                        ])
                      }
                    >
                      <Plus className="h-3.5 w-3.5" aria-hidden />
                      {t("splitBills.addGroup")}
                    </Button>
                  </div>
                )}

                {splitType === "BY_ITEMS" && (
                  <div className="space-y-3 text-xs">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <label className="flex cursor-pointer items-center gap-2 font-medium text-foreground">
                        <input
                          type="checkbox"
                          checked={autoRemainder}
                          onChange={(e) => setAutoRemainder(e.target.checked)}
                          className="h-4 w-4 accent-[var(--primary)]"
                        />
                        <span>{t("splitBills.autoRemainder")}</span>
                      </label>

                      <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() =>
                          setItemGroups((prev) => [
                            ...prev,
                            {
                              id: `g${Date.now()}`,
                              label: `Bill #${prev.length + 1}`,
                              guestName: `Guest ${prev.length + 1}`,
                              allocations: {},
                            },
                          ])
                        }
                      >
                        <Plus className="h-3.5 w-3.5" aria-hidden />
                        {t("splitBills.addGroup")}
                      </Button>
                    </div>

                    <div className="max-h-80 space-y-2.5 overflow-y-auto pr-1">
                      {itemGroups.map((grp, grpIdx) => (
                        <div
                          key={grp.id}
                          className="space-y-2 rounded-sm border border-border bg-background p-3"
                        >
                          <div className="flex items-center justify-between gap-2">
                            <input
                              value={grp.label}
                              onChange={(e) =>
                                setItemGroups((prev) =>
                                  prev.map((g) =>
                                    g.id === grp.id ? { ...g, label: e.target.value } : g
                                  )
                                )
                              }
                              aria-label={t("splitBills.billGroup")}
                              className="h-8 flex-1 rounded-sm border border-border bg-card px-2.5 font-bold outline-none focus:border-primary"
                            />
                            {itemGroups.length > 1 && (
                              <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                  setItemGroups((prev) => prev.filter((_, i) => i !== grpIdx))
                                }
                              >
                                <Trash2 className="h-3.5 w-3.5" aria-hidden />
                              </Button>
                            )}
                          </div>

                          <div className="space-y-1.5">
                            {billItemsPool.map((item) => {
                              const currentQty = grp.allocations[item.id] ?? 0;
                              const usedElsewhere = allocatedQtyForItem(item.id) - currentQty;
                              const maxAllowed = Math.max(0, item.quantity - usedElsewhere);

                              return (
                                <div
                                  key={`${grp.id}-${item.id}`}
                                  className="flex items-center justify-between gap-2 text-[11px]"
                                >
                                  <span className="truncate font-medium text-foreground">
                                    {item.foodName} ({item.quantity}× · {formatUsd(item.netTotal)})
                                  </span>
                                  <input
                                    type="number"
                                    min={0}
                                    max={maxAllowed}
                                    value={currentQty}
                                    onChange={(e) => {
                                      const v = Math.min(
                                        maxAllowed,
                                        Math.max(0, Math.floor(Number(e.target.value) || 0))
                                      );
                                      setItemGroups((prev) =>
                                        prev.map((g) =>
                                          g.id === grp.id
                                            ? {
                                                ...g,
                                                allocations: { ...g.allocations, [item.id]: v },
                                              }
                                            : g
                                        )
                                      );
                                    }}
                                    className="h-7 w-16 rounded-sm border border-border bg-card px-2 text-center font-bold outline-none focus:border-primary"
                                  />
                                </div>
                              );
                            })}
                          </div>
                        </div>
                      ))}
                    </div>
                  </div>
                )}

                <Button
                  type="button"
                  disabled={!canCreateOrReset || createSplitMutation.isPending}
                  onClick={() => createSplitMutation.mutate()}
                  className="w-full"
                >
                  <Split className="h-4 w-4" aria-hidden />
                  {createSplitMutation.isPending ? t("common.saving") : t("splitBills.createSplits")}
                </Button>
              </div>
            </div>

            {/* Right: Generated Split Bills List */}
            <div className="space-y-3 lg:col-span-7">
              {splitBills.length === 0 ? (
                <EmptyState title={t("splitBills.empty")} />
              ) : (
                <div className="grid gap-3 sm:grid-cols-2">
                  {splitBills.map((sb) => (
                    <article
                      key={sb.id}
                      className="flex flex-col justify-between rounded-[var(--radius)] border border-border bg-card p-4 shadow-xs"
                    >
                      <div className="space-y-2.5">
                        <div className="flex items-start justify-between gap-2 border-b border-border pb-2.5">
                          <div>
                            <p className="font-mono text-xs font-bold text-primary">
                              {sb.billNumber}
                            </p>
                            <h3 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                              {sb.label}
                            </h3>
                            {sb.guestName && sb.guestName !== sb.label && (
                              <p className="text-xs text-muted">{sb.guestName}</p>
                            )}
                          </div>

                          <div className="flex flex-col items-end gap-1">
                            <StatusBadge
                              value={sb.status}
                              label={t(splitBillStatusLabelKey(sb.status))}
                            />
                            <span className="rounded-full border border-border bg-background px-2 py-0.5 text-[10px] font-semibold text-muted">
                              {t(splitBillTypeLabelKey(sb.splitType))}
                            </span>
                          </div>
                        </div>

                        {sb.items && sb.items.length > 0 && (
                          <ul className="space-y-1 rounded-sm bg-background p-2.5 text-xs">
                            {sb.items.map((it) => (
                              <li key={it.id} className="flex justify-between gap-2">
                                <span className="truncate">
                                  {it.quantity}× {it.foodName ?? `#${it.orderItemId}`}
                                </span>
                                <span className="font-semibold">{formatUsd(it.netAmount)}</span>
                              </li>
                            ))}
                          </ul>
                        )}

                        <div className="space-y-1 text-xs">
                          <div className="flex justify-between text-muted">
                            <span>{t("orders.subtotal")}</span>
                            <span>{formatUsd(sb.subtotal)}</span>
                          </div>
                          {sb.discount > 0 && (
                            <div className="flex justify-between text-success">
                              <span>{t("orders.discount")}</span>
                              <span>−{formatUsd(sb.discount)}</span>
                            </div>
                          )}
                          <div className="flex justify-between font-bold text-foreground">
                            <span>{t("orders.colTotal")}</span>
                            <span>{formatUsd(sb.totalAmount)}</span>
                          </div>
                          <div className="flex justify-between text-muted">
                            <span>{t("orders.paidAmount")}</span>
                            <span>{formatUsd(sb.paidAmount)}</span>
                          </div>
                          <div className="flex justify-between border-t border-border pt-1 font-bold text-primary">
                            <span>{t("waiter.remainingBalance")}</span>
                            <span>{formatUsd(sb.remainingBalance)}</span>
                          </div>
                        </div>
                      </div>

                      <div className="mt-3 flex flex-wrap gap-2 border-t border-border pt-3">
                        <Button
                          type="button"
                          size="sm"
                          variant="outline"
                          onClick={() => setPrintSplit(sb)}
                        >
                          <Printer className="h-3.5 w-3.5" aria-hidden />
                          {t("splitBills.printShare")}
                        </Button>
                        {sb.remainingBalance > 0 && sb.status !== "VOIDED" && (
                          <Button type="button" size="sm" onClick={() => openPayModal(sb)}>
                            <CreditCard className="h-3.5 w-3.5" aria-hidden />
                            {t("splitBills.payShare")}
                          </Button>
                        )}
                      </div>
                    </article>
                  ))}
                </div>
              )}
            </div>
          </div>
        )}
      </div>

      {/* Pay Split Bill Modal */}
      <Modal
        open={Boolean(payTarget)}
        onClose={() => setPayTarget(null)}
        title={payTarget ? `${t("splitBills.payShare")} · ${payTarget.billNumber}` : ""}
        size="md"
      >
        {payTarget && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              payMutation.mutate();
            }}
            className="space-y-4 text-xs"
          >
            <div className="rounded-sm bg-background p-3">
              <div className="flex justify-between font-bold text-foreground">
                <span>{payTarget.label}</span>
                <span>{formatUsd(payTarget.remainingBalance)}</span>
              </div>
              {bill && (
                <p className="mt-1 text-right text-[11px] text-muted">
                  {formatKhr(payTarget.remainingBalance, bill.exchangeRate)}
                </p>
              )}
            </div>

            <div>
              <span className="mb-1.5 block font-semibold text-foreground">
                {t("payments.colMethod")}
              </span>
              <div className="flex flex-wrap gap-1.5">
                {paymentMethods.map((method) => (
                  <button
                    key={method}
                    type="button"
                    onClick={() => setPayMethod(method)}
                    className={cn(
                      "cursor-pointer rounded-sm border px-3 py-1.5 font-semibold transition-colors",
                      payMethod === method
                        ? "border-primary bg-primary text-white"
                        : "border-border bg-background text-muted hover:text-foreground"
                    )}
                  >
                    {t(paymentMethodLabelKey(method))}
                  </button>
                ))}
              </div>
            </div>

            <div className="grid grid-cols-2 gap-3">
              <label className="block">
                <span className="font-semibold text-foreground">{t("payments.currency")}</span>
                <select
                  value={payCurrency}
                  onChange={(e) => {
                    const next = e.target.value as "USD" | "KHR";
                    setPayCurrency(next);
                    if (next === "KHR" && bill) {
                      const khrVal = String(
                        Math.round((payTarget.remainingBalance * bill.exchangeRate) / 100) * 100
                      );
                      setPayAmount(khrVal);
                      setPayTendered(khrVal);
                    } else {
                      setPayAmount(payTarget.remainingBalance.toFixed(2));
                      setPayTendered(payTarget.remainingBalance.toFixed(2));
                    }
                  }}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                >
                  <option value="USD">USD</option>
                  <option value="KHR">KHR</option>
                </select>
              </label>

              <label className="block">
                <span className="font-semibold text-foreground">{t("payments.colAmount")}</span>
                <input
                  type="number"
                  step={payCurrency === "KHR" ? "100" : "0.01"}
                  min="0.01"
                  required
                  value={payAmount}
                  onChange={(e) => setPayAmount(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                />
              </label>
            </div>

            {payMethod === "cash" && (
              <label className="block">
                <span className="font-semibold text-foreground">{t("payments.tendered")}</span>
                <input
                  type="number"
                  step={payCurrency === "KHR" ? "100" : "0.01"}
                  min="0"
                  value={payTendered}
                  onChange={(e) => setPayTendered(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                />
              </label>
            )}

            <label className="block">
              <span className="font-semibold text-foreground">{t("payments.note")}</span>
              <input
                value={payNote}
                onChange={(e) => setPayNote(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <div className="flex justify-end gap-2 pt-2">
              <Button type="button" variant="outline" onClick={() => setPayTarget(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" disabled={payMutation.isPending}>
                {payMutation.isPending ? t("common.saving") : t("splitBills.payShare")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      <ThermalReceiptModal
        open={Boolean(printSplit)}
        onClose={() => setPrintSplit(null)}
        splitBill={printSplit}
        bill={bill}
        mode="split"
      />
    </AdminShell>
  );
}

export default function SplitBillsPage() {
  const { t } = useLanguage();
  return (
    <Suspense
      fallback={
        <AdminShell title={t("splitBills.title")} subtitle={t("splitBills.subtitle")}>
          <LoadingSkeleton rows={4} />
        </AdminShell>
      }
    >
      <SplitBillsPageContent />
    </Suspense>
  );
}
