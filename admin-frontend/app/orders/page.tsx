"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ChevronDown, ChevronUp, Printer, RefreshCw, Search } from "lucide-react";
import { Fragment, useState, type FormEvent } from "react";
import { AdminShell } from "@/components/layout/admin-shell";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  PaginationControls,
  StatusBadge,
} from "@/components/ui/state-views";
import { api } from "@/lib/api";
import { useAuthSession } from "@/lib/auth";
import { useLanguage, type TranslationKey } from "@/lib/i18n";
import {
  orderStatusLabelKey,
  paymentMethodLabelKey,
  paymentStatusLabelKey,
} from "@/lib/labels";
import { cn, formatDateTime, formatUsd } from "@/lib/utils";
import type { AdminOrder, OrderStatus, PaymentStatus } from "@/types";

const CHANNEL_TABS: Array<{ value: "" | "storefront" | "pos"; labelKey: TranslationKey }> = [
  { value: "", labelKey: "orders.channelAll" },
  { value: "storefront", labelKey: "orders.channelStorefront" },
  { value: "pos", labelKey: "orders.channelPos" },
];

const ORDER_STATUSES: Array<{ value: "" | OrderStatus; labelKey: TranslationKey }> = [
  { value: "", labelKey: "common.all" },
  { value: "PENDING", labelKey: "orders.statusPending" },
  { value: "CONFIRMED", labelKey: "orders.statusConfirmed" },
  { value: "PREPARING", labelKey: "orders.statusPreparing" },
  { value: "READY", labelKey: "orders.statusReady" },
  { value: "OUT_FOR_DELIVERY", labelKey: "orders.statusOutForDelivery" },
  { value: "DELIVERED", labelKey: "orders.statusDelivered" },
  { value: "CANCELLED", labelKey: "orders.statusCancelled" },
];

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

export default function OrdersPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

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
    enabled: Boolean(session.token),
    refetchInterval: autoRefresh ? 15_000 : false,
  });

  const updateStatusMutation = useMutation({
    mutationFn: async ({
      orderNumber,
      status,
    }: {
      orderNumber: string;
      status: OrderStatus;
    }) => {
      return api.patch<AdminOrder>(`/pos/orders/${orderNumber}/status`, {
        status,
      });
    },
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
  });

  const updatePaymentMutation = useMutation({
    mutationFn: async ({
      orderNumber,
      paymentStatus,
      paidAmount,
      paymentReference,
    }: {
      orderNumber: string;
      paymentStatus: PaymentStatus;
      paidAmount?: number;
      paymentReference?: string;
    }) => {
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
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
  });

  function handleSearch(event: FormEvent) {
    event.preventDefault();
    setPage(1);
    setSearchQuery(searchInput.trim());
  }

  const orders = ordersQuery.data?.data ?? [];
  const meta = ordersQuery.data?.meta;

  return (
    <AdminShell title={t("orders.title")} subtitle={t("orders.subtitle")}>
      <div className="space-y-5">
        <div className="flex flex-col gap-3 rounded-[var(--radius)] border border-border bg-card p-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="flex flex-wrap gap-1.5">
              {CHANNEL_TABS.map((tab) => (
                <button
                  key={tab.value || "all-channels"}
                  type="button"
                  onClick={() => {
                    setChannelFilter(tab.value);
                    setPage(1);
                  }}
                  className={cn(
                    "cursor-pointer rounded-full px-3.5 py-1.5 text-xs font-semibold transition-colors",
                    channelFilter === tab.value
                      ? "bg-primary text-white"
                      : "bg-background text-muted hover:text-foreground"
                  )}
                >
                  {t(tab.labelKey)}
                </button>
              ))}
            </div>

            <div className="flex flex-wrap items-center gap-3">
              <label className="flex cursor-pointer items-center gap-2 text-xs font-semibold text-muted">
                <input
                  type="checkbox"
                  checked={autoRefresh}
                  onChange={(e) => setAutoRefresh(e.target.checked)}
                  className="h-4 w-4 accent-[var(--primary)]"
                />
                <span>{t("orders.autoRefresh")}</span>
              </label>

              <Button
                variant="outline"
                size="sm"
                onClick={() => void ordersQuery.refetch()}
              >
                <RefreshCw className="h-3.5 w-3.5" aria-hidden />
                {t("common.refresh")}
              </Button>
            </div>
          </div>

          <div className="flex flex-wrap gap-1.5">
            {ORDER_STATUSES.map((tab) => (
              <button
                key={tab.value || "all"}
                type="button"
                onClick={() => {
                  setStatusFilter(tab.value);
                  setPage(1);
                }}
                className={cn(
                  "cursor-pointer rounded-full px-3 py-1.5 text-xs font-semibold transition-colors",
                  statusFilter === tab.value
                    ? "bg-primary text-white"
                    : "bg-background text-muted hover:text-foreground"
                )}
              >
                {t(tab.labelKey)}
              </button>
            ))}
          </div>

          <form onSubmit={handleSearch} className="flex flex-wrap items-end gap-2.5">
            <div className="relative min-w-[220px] flex-1">
              <Search
                className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-muted"
                aria-hidden
              />
              <input
                type="search"
                value={searchInput}
                onChange={(e) => setSearchInput(e.target.value)}
                placeholder={t("orders.searchPlaceholder")}
                className="h-10 w-full rounded-xl border border-border bg-background pl-9 pr-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </div>

            <label className="block">
              <span className="mb-1 block text-[11px] font-semibold text-muted">
                {t("orders.dateFrom")}
              </span>
              <input
                type="date"
                value={dateFrom}
                onChange={(e) => {
                  setDateFrom(e.target.value);
                  setPage(1);
                }}
                className="h-10 rounded-xl border border-border bg-background px-3 text-xs font-medium outline-none focus:border-primary"
              />
            </label>

            <label className="block">
              <span className="mb-1 block text-[11px] font-semibold text-muted">
                {t("orders.dateTo")}
              </span>
              <input
                type="date"
                value={dateTo}
                onChange={(e) => {
                  setDateTo(e.target.value);
                  setPage(1);
                }}
                className="h-10 rounded-xl border border-border bg-background px-3 text-xs font-medium outline-none focus:border-primary"
              />
            </label>

            <Button type="submit">{t("common.search")}</Button>
          </form>
        </div>

        {(updateStatusMutation.isError || updatePaymentMutation.isError) && (
          <div
            role="alert"
            className="rounded-xl border border-error/25 bg-error/10 px-4 py-3 text-sm font-medium text-error"
          >
            {updateStatusMutation.error instanceof Error
              ? updateStatusMutation.error.message
              : updatePaymentMutation.error instanceof Error
                ? updatePaymentMutation.error.message
                : t("common.errorTitle")}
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
                              {order.fulfilment === "pickup"
                                ? t("orders.pickup")
                                : t("orders.delivery")}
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
                              <StatusBadge
                                value={order.status}
                                label={t(orderStatusLabelKey(order.status))}
                              />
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
                                  onChange={(e) =>
                                    updateStatusMutation.mutate({
                                      orderNumber: order.number,
                                      status: e.target.value as OrderStatus,
                                    })
                                  }
                                  className="h-8 rounded-lg border border-border bg-background px-2 text-xs font-semibold text-foreground outline-none focus:border-primary disabled:opacity-50"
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
                                          className="rounded-lg border border-border bg-card px-3 py-2"
                                        >
                                          <div className="flex items-center justify-between font-semibold">
                                            <span>
                                              {line.quantity}× {line.name}
                                            </span>
                                            <span>{formatUsd(line.lineTotal)}</span>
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
                                        </li>
                                      ))}
                                    </ul>

                                    <div className="space-y-1 rounded-lg border border-border bg-card p-3 text-xs">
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
                                      <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-card p-3">
                                        <div>
                                          <span className="font-bold text-muted">
                                            {t("orders.colPayment")}
                                          </span>
                                          <p className="mt-0.5 text-[11px] text-warning">
                                            {t("orders.awaitingVerification")} · {t("orders.outstanding")}:{" "}
                                            {formatUsd(order.outstandingBalance ?? order.summary.total)}
                                          </p>
                                        </div>
                                        {order.status !== "CANCELLED" && (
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
                                      </div>
                                    )}

                                    {order.paymentReference && (
                                      <div className="rounded-lg border border-border bg-card p-3">
                                        <p className="font-bold text-muted">{t("orders.paymentRef")}</p>
                                        <p className="mt-1 font-mono text-foreground">{order.paymentReference}</p>
                                      </div>
                                    )}

                                    {order.address && (
                                      <div className="rounded-lg border border-border bg-card p-3">
                                        <p className="font-bold text-muted">
                                          {t("orders.address")}
                                        </p>
                                        <p className="mt-1 text-foreground">
                                          {formatAddress(order.address)}
                                        </p>
                                      </div>
                                    )}

                                    {order.specialInstructions && (
                                      <div className="rounded-lg border border-border bg-card p-3">
                                        <p className="font-bold text-muted">
                                          {t("orders.instructions")}
                                        </p>
                                        <p className="mt-1 text-foreground">
                                          {order.specialInstructions}
                                        </p>
                                      </div>
                                    )}

                                    <div className="rounded-lg border border-border bg-card p-3">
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
              updatePaymentMutation.mutate({
                orderNumber: verifyingOrder.number,
                paymentStatus: "PAID",
                paidAmount: verifyAmount ? Number(verifyAmount) : verifyingOrder.summary.total,
                paymentReference: verifyReference.trim() || undefined,
              });
            }}
            className="space-y-4 text-xs"
          >
            <div className="rounded-xl bg-background p-3">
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
                className="mt-1 h-10 w-full rounded-xl border border-border bg-background px-3 text-sm outline-none focus:border-primary"
              />
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("orders.paymentRef")}</span>
              <input
                value={verifyReference}
                onChange={(e) => setVerifyReference(e.target.value)}
                placeholder="KHQR / ABA Ref..."
                className="mt-1 h-10 w-full rounded-xl border border-border bg-background px-3 font-mono text-sm outline-none focus:border-primary"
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
    </AdminShell>
  );
}
