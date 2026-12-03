"use client";

import { Printer, Search } from "lucide-react";
import Link from "next/link";
import { useMemo, useState } from "react";
import { useLanguage } from "@/components/providers/language-provider";
import { Modal } from "@/components/ui/modal";
import { EmptyState, StatusBadge } from "@/components/ui/state-views";
import { orderStatusLabelKey, paymentStatusLabelKey } from "@/lib/labels";
import { formatDateTime, formatUsd } from "@/lib/utils";
import type { AdminOrder } from "@/types";

export function PosRecentOrdersModal({
  open,
  onClose,
  orders,
  onSettleOrder,
  onPrintOrder,
}: {
  open: boolean;
  onClose: () => void;
  orders: AdminOrder[];
  onSettleOrder: (order: AdminOrder) => void;
  onPrintOrder: (order: AdminOrder) => void;
}) {
  const { t, locale } = useLanguage();
  const [search, setSearch] = useState("");

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return orders;
    return orders.filter(
      (o) =>
        o.number.toLowerCase().includes(q) ||
        (o.customerName && o.customerName.toLowerCase().includes(q)) ||
        (o.tableNumber && o.tableNumber.toLowerCase().includes(q))
    );
  }, [orders, search]);

  return (
    <Modal open={open} onClose={onClose} title={t("pos.recentPosOrders")} size="lg">
      <div className="space-y-3 text-xs">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="relative min-w-[200px] flex-1">
            <Search
              className="pointer-events-none absolute left-2.5 top-2.5 h-3.5 w-3.5 text-muted"
              aria-hidden
            />
            <input
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder={t("pos.searchOrdersPlaceholder")}
              className="h-8 w-full rounded-sm border border-border bg-background pl-8 pr-3 text-xs outline-none focus:border-primary"
            />
          </div>
          <Link
            href="/orders"
            onClick={onClose}
            className="text-xs font-semibold text-primary hover:underline"
          >
            {t("dashboard.viewAll")} →
          </Link>
        </div>

        {filtered.length === 0 ? (
          <EmptyState title={t("orders.empty")} />
        ) : (
          <div className="max-h-[60vh] space-y-2 overflow-y-auto pr-0.5">
            {filtered.map((order) => (
              <div
                key={order.id}
                className="flex flex-wrap items-center justify-between gap-3 rounded-sm border border-border bg-background/60 p-3"
              >
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-1.5">
                    <span className="font-bold text-foreground">{order.number}</span>
                    {order.tableNumber && (
                      <span className="rounded-full bg-primary-soft px-2 py-0.5 text-[10px] font-bold text-primary">
                        {order.tableNumber}
                      </span>
                    )}
                    <StatusBadge
                      value={order.status}
                      label={t(orderStatusLabelKey(order.status))}
                    />
                    <StatusBadge
                      value={order.paymentStatus}
                      label={t(paymentStatusLabelKey(order.paymentStatus))}
                    />
                  </div>
                  <p className="mt-1 truncate text-muted">
                    {order.customerName ?? t("pos.walkInDefault")} ·{" "}
                    {formatDateTime(order.createdAt, locale)}
                  </p>
                </div>

                <div className="shrink-0 text-right">
                  <p className="text-sm font-bold text-foreground">
                    {formatUsd(order.summary.total)}
                  </p>
                  <div className="mt-1 flex items-center justify-end gap-2.5">
                    {order.paymentStatus !== "PAID" && order.status !== "CANCELLED" && (
                      <button
                        type="button"
                        onClick={() => {
                          onClose();
                          onSettleOrder(order);
                        }}
                        className="cursor-pointer font-bold text-warning hover:underline"
                      >
                        {t("pos.settleOrder")}
                      </button>
                    )}
                    <button
                      type="button"
                      onClick={() => {
                        onClose();
                        onPrintOrder(order);
                      }}
                      className="inline-flex cursor-pointer items-center gap-1 font-semibold text-primary hover:underline"
                    >
                      <Printer className="h-3 w-3" aria-hidden />
                      {t("common.print")}
                    </button>
                  </div>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </Modal>
  );
}
