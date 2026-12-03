"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ChevronDown, ChevronUp, Printer } from "lucide-react";
import { Fragment, useState } from "react";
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
import {
  kitchenStatusLabelKey,
  orderStatusLabelKey,
  paymentMethodLabelKey,
  paymentStatusLabelKey,
} from "@/lib/labels";
import { cn, formatDateTime, formatUsd } from "@/lib/utils";
import type { AdminOrder, OrderLine, OrderStatus, PaymentMethod, PaymentStatus } from "@/types";

const SELECTABLE_STATUSES: OrderStatus[] = [
  "PENDING",
  "CONFIRMED",
  "PREPARING",
  "READY",
  "OUT_FOR_DELIVERY",
  "DELIVERED",
  "CANCELLED",
];

function formatAddress(addr: Record<string, unknown> | null): string {
  if (!addr) return "—";
  const parts = [
    addr.houseNumber,
    addr.street,
    addr.commune,
    addr.district,
    addr.city,
  ]
    .filter((p) => typeof p === "string" && p.trim().length > 0)
    .map(String);
  return parts.length ? parts.join(", ") : "—";
}

export function OrdersManager() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();
  const isManagerOrAdmin =
    session.user?.role === "admin" || session.user?.role === "restaurant_owner";

  const [channelFilter, setChannelFilter] = useState<"" | "storefront" | "pos">("");
  const [statusFilter, setStatusFilter] = useState<"" | OrderStatus>("");
  const [dateFrom, setDateFrom] = useState("");
  const [dateTo, setDateTo] = useState("");
  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");
  const [page, setPage] = useState(1);
  const [autoRefresh, setAutoRefresh] = useState(true);
  const [expandedOrder, setExpandedOrder] = useState<string | null>(null);
  const [receiptOrder, setReceiptOrder] = useState<AdminOrder | null>(null);
  const [verifyingOrder, setVerifyingOrder] = useState<AdminOrder | null>(null);
  const [verifyAmount, setVerifyAmount] = useState("");
  const [verifyReference, setVerifyReference] = useState("");

  const [cancellingOrder, setCancellingOrder] = useState<AdminOrder | null>(null);
  const [cancelOrderReason, setCancelOrderReason] = useState("");

  const [cancellingItem, setCancellingItem] = useState<{ order: AdminOrder; line: OrderLine } | null>(null);
  const [cancelItemReason, setCancelItemReason] = useState("");

  const [payingOrder, setPayingOrder] = useState<AdminOrder | null>(null);
  const [payMethod, setPayMethod] = useState<PaymentMethod>("cash");
  const [payCurrency, setPayCurrency] = useState<"USD" | "KHR">("USD");
  const [payAmount, setPayAmount] = useState("");
  const [payTendered, setPayTendered] = useState("");

  const [refundingOrder, setRefundingOrder] = useState<AdminOrder | null>(null);
  const [refundType, setRefundType] = useState<"FULL" | "PARTIAL">("PARTIAL");
  const [refundAmount, setRefundAmount] = useState("");
  const [refundReason, setRefundReason] = useState("");

  const ordersQuery = useQuery({
    queryKey: [
      "admin-orders",
      { channel: channelFilter, status: statusFilter, dateFrom, dateTo, q: searchQuery, page },
    ],
    queryFn: async () => {
      const params = new URLSearchParams();
      params.set("page", String(page));
      params.set("per_page", "15");
      if (channelFilter) params.set("channel", channelFilter);
      if (statusFilter) params.set("status", statusFilter);
      if (dateFrom) params.set("date_from", dateFrom);
      if (dateTo) params.set("date_to", dateTo);
      if (searchQuery) params.set("q", searchQuery);
      return api.get<AdminOrder[]>(`/pos/orders?${params.toString()}`);
    },
    enabled: Boolean(session.authenticated),
    refetchInterval: autoRefresh ? 15_000 : false,
  });

  const updateStatusMutation = useMutation({
    mutationFn: async ({
      orderNumber,
      status,
      note,
    }: {
      orderNumber: string;
      status: OrderStatus;
      note?: string;
    }) => {
      return api.patch<AdminOrder>(`/pos/orders/${orderNumber}/status`, {
        status,
        note,
      });
    },
    onSuccess: async () => {
      setCancellingOrder(null);
      setCancelOrderReason("");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
        queryClient.invalidateQueries({ queryKey: ["kds-board"] }),
      ]);
    },
  });

  const cancelItemMutation = useMutation({
    mutationFn: async ({
      orderNumber,
      itemId,
      reason,
    }: {
      orderNumber: string;
      itemId: number;
      reason: string;
    }) => {
      return api.post<AdminOrder>(`/admin/orders/${orderNumber}/items/${itemId}/cancel`, {
        reason,
      });
    },
    onSuccess: async () => {
      setCancellingItem(null);
      setCancelItemReason("");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["kds-board"] }),
      ]);
    },
  });

  const recordPaymentMutation = useMutation({
    mutationFn: async () => {
      if (!payingOrder) throw new Error("No order selected");
      return api.post(`/admin/orders/${payingOrder.number}/payments`, {
        payment_method: payMethod,
        currency: payCurrency,
        amount: payAmount ? Number(payAmount) : undefined,
        tendered_amount: payMethod === "cash" && payTendered ? Number(payTendered) : undefined,
      });
    },
    onSuccess: async () => {
      setPayingOrder(null);
      setPayAmount("");
      setPayTendered("");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-payments"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
      ]);
    },
  });

  const requestRefundMutation = useMutation({
    mutationFn: async () => {
      if (!refundingOrder) throw new Error("No order selected");
      return api.post(`/admin/orders/${refundingOrder.number}/refund-requests`, {
        refund_type: refundType,
        amount: refundType === "PARTIAL" && refundAmount ? Number(refundAmount) : undefined,
        reason: refundReason.trim(),
      });
    },
    onSuccess: async () => {
      setRefundingOrder(null);
      setRefundAmount("");
      setRefundReason("");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-refunds"] }),
      ]);
    },
  });

  const updatePaymentMutation = useMutation({
    mutationFn: async ({
      orderNumber,
      pendingPaymentId,
      paymentStatus,
      paidAmount,
      paymentReference,
    }: {
      orderNumber: string;
      pendingPaymentId?: number;
      paymentStatus: PaymentStatus;
      paidAmount?: number;
      paymentReference?: string;
    }) => {
      if (pendingPaymentId && isManagerOrAdmin) {
        return api.post<unknown>(`/admin/payments/${pendingPaymentId}/verify`, {
          verified_amount: paidAmount,
          provider_reference: paymentReference,
        });
      }
      return api.patch<AdminOrder>(`/pos/orders/${orderNumber}/payment`, {
        payment_status: paymentStatus,
        paid_amount: paidAmount,
        payment_reference: paymentReference,
      });
    },
    onSuccess: async () => {
      setVerifyingOrder(null);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-payments"] }),
        queryClient.invalidateQueries({ queryKey: ["cashier-current-shift"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
  });

  const hasActiveFilters = Boolean(
    channelFilter || statusFilter || dateFrom || dateTo || searchInput.trim() || searchQuery
  );

  function resetFilters() {
    setChannelFilter("");
    setStatusFilter("");
    setDateFrom("");
    setDateTo("");
    setSearchInput("");
    setSearchQuery("");
    setPage(1);
  }

  const orders = ordersQuery.data?.data ?? [];
  const meta = ordersQuery.data?.meta;

  return (
    <AdminShell title={t("orders.title")} subtitle={t("orders.subtitle")}>
      <div className="space-y-5">
        <FilterBar
          actions={
            <>
              <label className="flex cursor-pointer items-center gap-2 text-xs font-semibold text-muted">
                <input
                  type="checkbox"
                  checked={autoRefresh}
                  onChange={(e) => setAutoRefresh(e.target.checked)}
                  className="h-4 w-4 accent-[var(--primary)]"
                />
                <span>{t("orders.autoRefresh")}</span>
              </label>

              <RefreshButton
                onRefresh={() => ordersQuery.refetch()}
                isFetching={ordersQuery.isFetching}
              />
            </>
          }
        >
          <FilterSearch
            value={searchInput}
            onChange={setSearchInput}
            onSearch={(q) => {
              setSearchQuery(q);
              setPage(1);
            }}
            placeholder={t("orders.searchPlaceholder")}
          />

          <FilterSelect
            label={t("orders.colChannel")}
            value={channelFilter}
            onChange={(val) => {
              setChannelFilter(val as "" | "storefront" | "pos");
              setPage(1);
            }}
            options={[
              { value: "storefront", label: t("orders.channelStorefront") },
              { value: "pos", label: t("orders.channelPos") },
            ]}
          />

          <FilterSelect
            label={t("common.status")}
            value={statusFilter}
            onChange={(val) => {
              setStatusFilter(val as "" | OrderStatus);
              setPage(1);
            }}
            options={SELECTABLE_STATUSES.map((st) => ({
              value: st,
              label: t(orderStatusLabelKey(st)),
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

        {(updateStatusMutation.isError ||
          updatePaymentMutation.isError ||
          cancelItemMutation.isError ||
          recordPaymentMutation.isError ||
          requestRefundMutation.isError) && (
          <div
            role="alert"
            className="rounded-sm border border-error/25 bg-error/10 px-4 py-3 text-sm font-medium text-error"
          >
            {(updateStatusMutation.error instanceof Error && updateStatusMutation.error.message) ||
              (updatePaymentMutation.error instanceof Error && updatePaymentMutation.error.message) ||
              (cancelItemMutation.error instanceof Error && cancelItemMutation.error.message) ||
              (recordPaymentMutation.error instanceof Error && recordPaymentMutation.error.message) ||
              (requestRefundMutation.error instanceof Error && requestRefundMutation.error.message) ||
              t("common.errorTitle")}
          </div>
        )}

        {ordersQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : ordersQuery.isError ? (
          <ErrorState
            message={ordersQuery.error?.message}
            onRetry={() => void ordersQuery.refetch()}
          />
        ) : orders.length === 0 ? (
          <EmptyState
            title={t("orders.empty")}
            actionLabel={t("common.refresh")}
            onAction={() => {
              setChannelFilter("");
              setStatusFilter("");
              setDateFrom("");
              setDateTo("");
              setSearchInput("");
              setSearchQuery("");
              setPage(1);
            }}
          />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[920px] text-left text-sm">
                  <thead className="border-b border-border bg-background/70 text-xs font-semibold uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3">{t("orders.colNumber")}</th>
                      <th className="px-4 py-3">{t("orders.colCustomer")}</th>
                      <th className="px-4 py-3">{t("orders.colChannel")}</th>
                      <th className="px-4 py-3">{t("orders.colFulfilment")}</th>
                      <th className="px-4 py-3">{t("orders.colTotal")}</th>
                      <th className="px-4 py-3">{t("orders.colPayment")}</th>
                      <th className="px-4 py-3">{t("common.status")}</th>
                      <th className="px-4 py-3 text-right">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {orders.map((order) => {
                      const isExpanded = expandedOrder === order.id;

                      return (
                        <Fragment key={order.id}>
                          <tr className="hover:bg-background/40">
                            <td className="px-4 py-3.5">
                              <p className="font-bold text-foreground">{order.number}</p>
                              <p className="text-xs text-muted">
                                {formatDateTime(order.createdAt, locale)}
                              </p>
                            </td>
                            <td className="px-4 py-3.5">
                              <p className="font-medium text-foreground">
                                {order.customerName ?? t("pos.walkInDefault")}
                              </p>
                              <p className="text-xs text-muted">
                                {order.customerPhone ?? `${order.lines.length} ${t("orders.itemsLabel")}`}
                              </p>
                            </td>
                            <td className="px-4 py-3.5 text-xs font-medium text-muted">
                              {order.channel === "pos"
                                ? t("orders.channelPos")
                                : t("orders.channelStorefront")}
                            </td>
                            <td className="px-4 py-3.5 text-xs font-medium text-foreground">
                              <div className="flex flex-col items-start gap-0.5">
                                <span>
                                  {order.fulfilment === "dine_in"
                                    ? t("orders.dineIn")
                                    : order.fulfilment === "pickup"
                                      ? t("orders.pickup")
                                      : t("orders.delivery")}
                                </span>
                                {order.tableNumber && (
                                  <span className="rounded-sm bg-primary-soft px-1.5 py-0.5 text-[10px] font-bold text-primary">
                                    {order.tableNumber}
                                    {order.orderRound ? ` · #${order.orderRound}` : ""}
                                  </span>
                                )}
                              </div>
                            </td>
                            <td className="px-4 py-3.5 font-bold text-foreground">
                              {formatUsd(order.summary.total)}
                            </td>
                            <td className="px-4 py-3.5">
                              <div className="flex flex-col items-start gap-1">
                                <StatusBadge
                                  value={order.paymentStatus}
                                  label={t(paymentStatusLabelKey(order.paymentStatus))}
                                />
                                <span className="text-[11px] text-muted">
                                  {t(paymentMethodLabelKey(order.paymentMethod))}
                                </span>
                              </div>
                            </td>
                            <td className="px-4 py-3.5">
                              <div className="flex flex-col items-start gap-1">
                                <StatusBadge
                                  value={order.status}
                                  label={t(orderStatusLabelKey(order.status))}
                                />
                                {order.kitchenStatus && (
                                  <span className="text-[11px] font-semibold text-primary">
                                    KDS: {t(kitchenStatusLabelKey(order.kitchenStatus))}
                                  </span>
                                )}
                              </div>
                            </td>
                            <td className="px-4 py-3.5">
                              <div className="flex items-center justify-end gap-1.5">
                                <select
                                  aria-label={t("orders.updateStatus")}
                                  value={order.status}
                                  disabled={
                                    updateStatusMutation.isPending ||
                                    order.status === "DELIVERED" ||
                                    order.status === "CANCELLED"
                                  }
                                  onChange={(e) => {
                                    const nextStatus = e.target.value as OrderStatus;
                                    if (nextStatus === "CANCELLED") {
                                      setCancellingOrder(order);
                                      setCancelOrderReason("");
                                      return;
                                    }
                                    updateStatusMutation.mutate({
                                      orderNumber: order.number,
                                      status: nextStatus,
                                    });
                                  }}
                                  className="h-8 rounded-sm border border-border bg-background px-2 text-xs font-semibold text-foreground outline-none focus:border-primary disabled:opacity-50"
                                >
                                  {SELECTABLE_STATUSES.map((statusValue) => (
                                    <option key={statusValue} value={statusValue}>
                                      {t(orderStatusLabelKey(statusValue))}
                                    </option>
                                  ))}
                                </select>

                                <Button
                                  size="sm"
                                  variant="outline"
                                  onClick={() => setReceiptOrder(order)}
                                  aria-label={t("orders.printReceipt")}
                                >
                                  <Printer className="h-3.5 w-3.5" aria-hidden />
                                </Button>

                                <Button
                                  size="sm"
                                  variant="outline"
                                  onClick={() =>
                                    setExpandedOrder(isExpanded ? null : order.id)
                                  }
                                >
                                  {isExpanded ? (
                                    <ChevronUp className="h-3.5 w-3.5" aria-hidden />
                                  ) : (
                                    <ChevronDown className="h-3.5 w-3.5" aria-hidden />
                                  )}
                                  {isExpanded
                                    ? t("orders.hideDetails")
                                    : t("orders.viewDetails")}
                                </Button>
                              </div>
                            </td>
                          </tr>

                          {isExpanded && (
                            <tr className="bg-background/50">
                              <td colSpan={8} className="px-4 py-4">
                                <div className="grid gap-4 md:grid-cols-2">
                                  <div className="space-y-3">
                                    <p className="text-xs font-bold uppercase text-muted">
                                      {t("orders.colItems")}
                                    </p>
                                    <ul className="space-y-2 text-xs">
                                      {order.lines.map((line) => (
                                        <li
                                          key={line.key}
                                          className={cn(
                                            "rounded-md border border-border bg-card px-3 py-2",
                                            line.isCancelled && "opacity-60"
                                          )}
                                        >
                                          <div className="flex items-center justify-between gap-2 font-semibold">
                                            <span className={cn(line.isCancelled && "line-through")}>
                                              {line.quantity}× {line.name}
                                            </span>
                                            <div className="flex items-center gap-2">
                                              <span>{formatUsd(line.lineTotal)}</span>
                                              {!line.isCancelled &&
                                                line.id &&
                                                order.status !== "DELIVERED" &&
                                                order.status !== "CANCELLED" && (
                                                  <button
                                                    type="button"
                                                    onClick={() => {
                                                      setCancellingItem({ order, line });
                                                      setCancelItemReason("");
                                                    }}
                                                    className="cursor-pointer text-[11px] font-semibold text-error hover:underline"
                                                  >
                                                    {t("orders.cancelItem")}
                                                  </button>
                                                )}
                                              {line.isCancelled && (
                                                <span className="text-[11px] font-bold text-error">
                                                  {t("orders.itemCancelled")}
                                                </span>
                                              )}
                                            </div>
                                          </div>
                                          {(line.selections.length > 0 || line.addons.length > 0 || line.note) && (
                                            <p className="mt-1 text-[11px] text-muted">
                                              {[
                                                ...line.selections.map((s) => s.choiceName),
                                                ...line.addons.map((a) => `+ ${a.name}`),
                                                line.note,
                                              ]
                                                .filter(Boolean)
                                                .join(" · ")}
                                            </p>
                                          )}
                                          {line.cancellationReason && (
                                            <p className="mt-1 text-[11px] text-error">
                                              {line.cancellationReason}
                                            </p>
                                          )}
                                        </li>
                                      ))}
                                    </ul>

                                    <div className="space-y-1 rounded-md border border-border bg-card p-3 text-xs">
                                      <div className="flex justify-between text-muted">
                                        <span>{t("orders.subtotal")}</span>
                                        <span>{formatUsd(order.summary.subtotal)}</span>
                                      </div>
                                      {order.summary.discount > 0 && (
                                        <div className="flex justify-between text-success">
                                          <span>
                                            {t("orders.discount")}
                                            {order.couponCode ? ` (${order.couponCode})` : ""}
                                          </span>
                                          <span>−{formatUsd(order.summary.discount)}</span>
                                        </div>
                                      )}
                                      {order.summary.deliveryFee > 0 && (
                                        <div className="flex justify-between text-muted">
                                          <span>{t("orders.deliveryFee")}</span>
                                          <span>{formatUsd(order.summary.deliveryFee)}</span>
                                        </div>
                                      )}
                                      {order.summary.serviceFee > 0 && (
                                        <div className="flex justify-between text-muted">
                                          <span>{t("orders.serviceFee")}</span>
                                          <span>{formatUsd(order.summary.serviceFee)}</span>
                                        </div>
                                      )}
                                      <div className="flex justify-between border-t border-border pt-1.5 font-bold text-foreground">
                                        <span>{t("orders.colTotal")}</span>
                                        <span>{formatUsd(order.summary.total)}</span>
                                      </div>
                                    </div>
                                  </div>

                                  <div className="space-y-2.5 text-xs">
                                    {order.paymentStatus !== "PAID" && order.paymentStatus !== "REFUNDED" && (
                                      <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-card p-3">
                                        <div>
                                          <span className="font-bold text-muted">
                                            {t("orders.colPayment")}
                                          </span>
                                          <p className="mt-0.5 text-[11px] text-warning">
                                            {t("orders.awaitingVerification")} · {t("orders.outstanding")}:{" "}
                                            {formatUsd(order.outstandingBalance ?? order.summary.total)}
                                          </p>
                                        </div>
                                        <div className="flex flex-wrap gap-1.5">
                                          {order.status !== "CANCELLED" && (
                                            <>
                                              <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => {
                                                  setPayingOrder(order);
                                                  setPayMethod("cash");
                                                  setPayCurrency("USD");
                                                  setPayAmount(String(order.outstandingBalance ?? order.summary.total));
                                                  setPayTendered(String(order.outstandingBalance ?? order.summary.total));
                                                }}
                                              >
                                                {t("orders.recordPayment")}
                                              </Button>
                                              {(order.paymentMethod === "cash" || isManagerOrAdmin) && (
                                                <Button
                                                  size="sm"
                                                  variant="success"
                                                  disabled={updatePaymentMutation.isPending}
                                                  onClick={() => {
                                                    setVerifyingOrder(order);
                                                    setVerifyAmount(order.summary.total.toFixed(2));
                                                    setVerifyReference(order.paymentReference ?? "");
                                                  }}
                                                >
                                                  {t("orders.verifyPayment")}
                                                </Button>
                                              )}
                                            </>
                                          )}
                                        </div>
                                      </div>
                                    )}

                                    {(order.paymentStatus === "PAID" ||
                                      order.paymentStatus === "PARTIALLY_PAID" ||
                                      order.paymentStatus === "PARTIALLY_REFUNDED") && (
                                      <div className="flex items-center justify-between gap-2 rounded-md border border-border bg-card p-3">
                                        <div>
                                          <span className="font-bold text-foreground">{t("nav.refunds")}</span>
                                          {order.refundedAmount ? (
                                            <p className="text-[11px] text-muted">
                                              {t("dashboard.refundedAmount")}: {formatUsd(order.refundedAmount)}
                                            </p>
                                          ) : null}
                                        </div>
                                        <Button
                                          size="sm"
                                          variant="outline"
                                          onClick={() => {
                                            setRefundingOrder(order);
                                            setRefundType("PARTIAL");
                                            setRefundAmount("");
                                            setRefundReason("");
                                          }}
                                        >
                                          {t("orders.requestRefund")}
                                        </Button>
                                      </div>
                                    )}

                                    {(order.payments ?? []).length > 0 && (
                                      <div className="rounded-md border border-border bg-card p-3">
                                        <p className="font-bold text-muted">{t("nav.payments")}</p>
                                        <ul className="mt-1.5 space-y-1">
                                          {(order.payments ?? []).map((p) => (
                                            <li key={p.id} className="flex items-center justify-between text-[11px]">
                                              <span className="font-mono">
                                                {p.paymentNumber} · {t(paymentMethodLabelKey(p.method))}
                                              </span>
                                              <span className="flex items-center gap-1.5 font-semibold">
                                                {formatUsd(p.amount)}
                                                <StatusBadge value={p.status} label={t(paymentStatusLabelKey(p.status))} />
                                              </span>
                                            </li>
                                          ))}
                                        </ul>
                                      </div>
                                    )}

                                    {order.paymentReference && (
                                      <div className="rounded-md border border-border bg-card p-3">
                                        <p className="font-bold text-muted">{t("orders.paymentRef")}</p>
                                        <p className="mt-1 font-mono text-foreground">{order.paymentReference}</p>
                                      </div>
                                    )}

                                    {order.address && (
                                      <div className="rounded-md border border-border bg-card p-3">
                                        <p className="font-bold text-muted">
                                          {t("orders.address")}
                                        </p>
                                        <p className="mt-1 text-foreground">
                                          {formatAddress(order.address)}
                                        </p>
                                      </div>
                                    )}

                                    {order.specialInstructions && (
                                      <div className="rounded-md border border-border bg-card p-3">
                                        <p className="font-bold text-muted">
                                          {t("orders.instructions")}
                                        </p>
                                        <p className="mt-1 text-foreground">
                                          {order.specialInstructions}
                                        </p>
                                      </div>
                                    )}

                                    <div className="rounded-md border border-border bg-card p-3">
                                      <p className="font-bold text-muted">
                                        {t("common.status")}
                                      </p>
                                      <ul className="mt-1.5 space-y-1">
                                        {order.timeline.map((step, index) => (
                                          <li
                                            key={`${order.id}-${index}`}
                                            className="flex items-center justify-between text-muted"
                                          >
                                            <span className="font-medium text-foreground">
                                              {t(orderStatusLabelKey(step.status))}
                                            </span>
                                            <span>{formatDateTime(step.at, locale)}</span>
                                          </li>
                                        ))}
                                      </ul>
                                    </div>
                                  </div>
                                </div>
                              </td>
                            </tr>
                          )}
                        </Fragment>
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

      {/* Verify Payment Modal */}
      <Modal
        open={Boolean(verifyingOrder)}
        onClose={() => setVerifyingOrder(null)}
        title={verifyingOrder ? `${t("orders.verifyPayment")} · ${verifyingOrder.number}` : ""}
        size="md"
      >
        {verifyingOrder && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              const pendingPayment = verifyingOrder.payments?.find(
                (p) => p.status === "PENDING" || p.status === "PROCESSING",
              );
              updatePaymentMutation.mutate({
                orderNumber: verifyingOrder.number,
                pendingPaymentId: pendingPayment?.id,
                paymentStatus: "PAID",
                paidAmount: verifyAmount ? Number(verifyAmount) : verifyingOrder.summary.total,
                paymentReference: verifyReference.trim() || undefined,
              });
            }}
            className="space-y-4 text-xs"
          >
            <div className="rounded-sm bg-background p-3">
              <div className="flex justify-between font-semibold text-foreground">
                <span>{t("orders.colTotal")}</span>
                <span>{formatUsd(verifyingOrder.summary.total)}</span>
              </div>
              <p className="mt-1 text-muted">
                {t(paymentMethodLabelKey(verifyingOrder.paymentMethod))}
              </p>
            </div>

            <label className="block">
              <span className="font-semibold text-foreground">{t("orders.verifiedAmount")}</span>
              <input
                required
                type="number"
                step="0.01"
                min="0"
                value={verifyAmount}
                onChange={(e) => setVerifyAmount(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("orders.paymentRef")}</span>
              <input
                value={verifyReference}
                onChange={(e) => setVerifyReference(e.target.value)}
                placeholder="KHQR / ABA Ref..."
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 font-mono text-sm outline-none focus:border-primary"
              />
            </label>

            {updatePaymentMutation.isError && (
              <p role="alert" className="font-medium text-error">
                {updatePaymentMutation.error instanceof Error
                  ? updatePaymentMutation.error.message
                  : t("common.errorTitle")}
              </p>
            )}

            <div className="flex justify-end gap-2 pt-2">
              <Button type="button" variant="outline" onClick={() => setVerifyingOrder(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" variant="success" disabled={updatePaymentMutation.isPending}>
                {updatePaymentMutation.isPending ? t("common.saving") : t("orders.markPaid")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Printable Receipt Modal */}
      <Modal
        open={Boolean(receiptOrder)}
        onClose={() => setReceiptOrder(null)}
        title={receiptOrder ? `${receiptOrder.restaurantName} · ${receiptOrder.number}` : ""}
        size="md"
      >
        {receiptOrder && (
          <div className="space-y-4 font-mono text-xs">
            <div className="border-b border-dashed border-border pb-3 text-center">
              <p className="text-base font-bold">{receiptOrder.restaurantName}</p>
              <p className="mt-0.5 text-muted">{receiptOrder.number}</p>
              <p className="text-muted">{formatDateTime(receiptOrder.createdAt, locale)}</p>
            </div>

            <div className="space-y-1 text-muted">
              <p>
                {t("orders.colCustomer")}:{" "}
                <span className="font-semibold text-foreground">
                  {receiptOrder.customerName ?? t("pos.walkInDefault")}
                </span>
              </p>
              {receiptOrder.tableNumber && (
                <p>
                  {t("tables.tableNumber")}:{" "}
                  <span className="font-semibold text-foreground">
                    {receiptOrder.tableNumber}
                    {receiptOrder.sessionNumber ? ` (${receiptOrder.sessionNumber})` : ""}
                  </span>
                </p>
              )}
              {receiptOrder.customerPhone && (
                <p>
                  {t("settings.phone")}: {receiptOrder.customerPhone}
                </p>
              )}
              <p>
                {t("orders.colPayment")}: {t(paymentMethodLabelKey(receiptOrder.paymentMethod))} (
                {t(paymentStatusLabelKey(receiptOrder.paymentStatus))})
              </p>
            </div>

            <div className="space-y-1.5 border-y border-dashed border-border py-3">
              {receiptOrder.lines.map((line) => (
                <div key={line.key} className="flex justify-between gap-2">
                  <span>
                    {line.quantity}× {line.name}
                  </span>
                  <span className="font-semibold">{formatUsd(line.lineTotal)}</span>
                </div>
              ))}
            </div>

            <div className="space-y-1">
              <div className="flex justify-between">
                <span>{t("orders.subtotal")}</span>
                <span>{formatUsd(receiptOrder.summary.subtotal)}</span>
              </div>
              {receiptOrder.summary.discount > 0 && (
                <div className="flex justify-between">
                  <span>{t("orders.discount")}</span>
                  <span>−{formatUsd(receiptOrder.summary.discount)}</span>
                </div>
              )}
              {receiptOrder.summary.deliveryFee > 0 && (
                <div className="flex justify-between">
                  <span>{t("orders.deliveryFee")}</span>
                  <span>{formatUsd(receiptOrder.summary.deliveryFee)}</span>
                </div>
              )}
              {receiptOrder.summary.serviceFee > 0 && (
                <div className="flex justify-between">
                  <span>{t("orders.serviceFee")}</span>
                  <span>{formatUsd(receiptOrder.summary.serviceFee)}</span>
                </div>
              )}
              <div className="flex justify-between border-t border-border pt-2 text-sm font-bold">
                <span>{t("orders.colTotal")}</span>
                <span>{formatUsd(receiptOrder.summary.total)}</span>
              </div>
              {receiptOrder.paidAmount !== null && (
                <div className="flex justify-between text-muted">
                  <span>{t("orders.paidAmount")}</span>
                  <span>{formatUsd(receiptOrder.paidAmount)}</span>
                </div>
              )}
              {receiptOrder.changeAmount !== null && receiptOrder.changeAmount > 0 && (
                <div className="flex justify-between text-muted">
                  <span>{t("orders.changeAmount")}</span>
                  <span>{formatUsd(receiptOrder.changeAmount)}</span>
                </div>
              )}
            </div>

            <div className="flex justify-end gap-2 pt-2 print:hidden">
              <Button variant="outline" onClick={() => setReceiptOrder(null)}>
                {t("common.close")}
              </Button>
              <Button onClick={() => window.print()}>
                <Printer className="h-4 w-4" aria-hidden />
                {t("common.print")}
              </Button>
            </div>
          </div>
        )}
      </Modal>

      {/* Cancel Order With Reason Modal */}
      <Modal
        open={Boolean(cancellingOrder)}
        onClose={() => setCancellingOrder(null)}
        title={cancellingOrder ? `${t("orders.cancelOrder")} · ${cancellingOrder.number}` : ""}
        size="md"
      >
        {cancellingOrder && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              updateStatusMutation.mutate({
                orderNumber: cancellingOrder.number,
                status: "CANCELLED",
                note: cancelOrderReason.trim(),
              });
            }}
            className="space-y-4 text-xs"
          >
            <label className="block">
              <span className="font-semibold text-foreground">{t("orders.cancelReason")}</span>
              <input
                required
                value={cancelOrderReason}
                onChange={(e) => setCancelOrderReason(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setCancellingOrder(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" variant="destructive" disabled={updateStatusMutation.isPending}>
                {t("orders.cancelOrder")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Cancel Individual Item Modal */}
      <Modal
        open={Boolean(cancellingItem)}
        onClose={() => setCancellingItem(null)}
        title={cancellingItem ? `${t("orders.cancelItem")} · ${cancellingItem.line.name}` : ""}
        size="md"
      >
        {cancellingItem && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              if (!cancellingItem.line.id) return;
              cancelItemMutation.mutate({
                orderNumber: cancellingItem.order.number,
                itemId: cancellingItem.line.id,
                reason: cancelItemReason.trim(),
              });
            }}
            className="space-y-4 text-xs"
          >
            <label className="block">
              <span className="font-semibold text-foreground">{t("orders.cancelReason")}</span>
              <input
                required
                value={cancelItemReason}
                onChange={(e) => setCancelItemReason(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setCancellingItem(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" variant="destructive" disabled={cancelItemMutation.isPending}>
                {t("orders.cancelItem")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Record Partial / Split Payment Modal */}
      <Modal
        open={Boolean(payingOrder)}
        onClose={() => setPayingOrder(null)}
        title={payingOrder ? `${t("orders.recordPayment")} · ${payingOrder.number}` : ""}
        size="md"
      >
        {payingOrder && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              recordPaymentMutation.mutate();
            }}
            className="space-y-4 text-xs"
          >
            <div className="rounded-sm bg-background p-3 font-semibold">
              {t("orders.outstanding")}: {formatUsd(payingOrder.outstandingBalance ?? payingOrder.summary.total)}
            </div>

            <div className="grid grid-cols-2 gap-3">
              <label className="block">
                <span className="font-semibold text-foreground">{t("payments.colMethod")}</span>
                <select
                  value={payMethod}
                  onChange={(e) => setPayMethod(e.target.value as PaymentMethod)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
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
                step={payCurrency === "KHR" ? "100" : "0.01"}
                min="0.01"
                value={payAmount}
                onChange={(e) => setPayAmount(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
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
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                />
              </label>
            )}

            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setPayingOrder(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" disabled={recordPaymentMutation.isPending}>
                {t("payments.addPayment")}
              </Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Request Refund Modal */}
      <Modal
        open={Boolean(refundingOrder)}
        onClose={() => setRefundingOrder(null)}
        title={refundingOrder ? `${t("orders.requestRefund")} · ${refundingOrder.number}` : ""}
        size="md"
      >
        {refundingOrder && (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              requestRefundMutation.mutate();
            }}
            className="space-y-4 text-xs"
          >
            <label className="block">
              <span className="font-semibold text-foreground">{t("common.status")}</span>
              <select
                value={refundType}
                onChange={(e) => setRefundType(e.target.value as "FULL" | "PARTIAL")}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              >
                <option value="PARTIAL">{t("refunds.typePartial")}</option>
                <option value="FULL">{t("refunds.typeFull")}</option>
              </select>
            </label>

            {refundType === "PARTIAL" && (
              <label className="block">
                <span className="font-semibold text-foreground">{t("refunds.amount")} (USD)</span>
                <input
                  required
                  type="number"
                  step="0.01"
                  min="0.01"
                  max={refundingOrder.summary.total}
                  value={refundAmount}
                  onChange={(e) => setRefundAmount(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
                />
              </label>
            )}

            <label className="block">
              <span className="font-semibold text-foreground">{t("refunds.reason")}</span>
              <input
                required
                value={refundReason}
                onChange={(e) => setRefundReason(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setRefundingOrder(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" variant="destructive" disabled={requestRefundMutation.isPending}>
                {t("orders.requestRefund")}
              </Button>
            </div>
          </form>
        )}
      </Modal>
    </AdminShell>
  );
}
