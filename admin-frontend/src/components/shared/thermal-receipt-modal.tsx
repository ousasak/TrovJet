"use client";

import { Printer } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { StatusBadge } from "@/components/ui/state-views";
import { useLanguage } from "@/components/providers/language-provider";
import { paymentMethodLabelKey, paymentStatusLabelKey, splitBillStatusLabelKey } from "@/lib/labels";
import { cn, formatDateTime, formatKhr, formatUsd } from "@/lib/utils";
import type { AdminOrder, DiningSessionBill, SplitBillRecord } from "@/types";

export function ThermalReceiptModal({
  open,
  onClose,
  bill,
  splitBill,
  order,
  mode = "final",
  exchangeRate = 4100,
}: {
  open: boolean;
  onClose: () => void;
  bill?: DiningSessionBill | null;
  splitBill?: SplitBillRecord | null;
  order?: AdminOrder | null;
  mode?: "preliminary" | "final" | "split" | "order";
  exchangeRate?: number;
}) {
  const { t, locale } = useLanguage();
  const [paperWidth, setPaperWidth] = useState<"80mm" | "58mm">("80mm");

  function handlePrint() {
    if (typeof document === "undefined" || typeof window === "undefined") return;
    document.body.classList.add("printing-thermal");
    document.documentElement.style.setProperty("--thermal-width", paperWidth);

    const cleanup = () => {
      document.body.classList.remove("printing-thermal");
      window.removeEventListener("afterprint", cleanup);
    };
    window.addEventListener("afterprint", cleanup);
    window.print();
    setTimeout(cleanup, 1000);
  }

  const title =
    mode === "preliminary"
      ? t("print.preliminaryTitle")
      : mode === "split"
        ? t("print.splitBillTitle")
        : t("print.finalReceiptTitle");

  return (
    <Modal open={open} onClose={onClose} title={title} size="md">
      <div className="space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-sm bg-background px-3 py-2 text-xs print:hidden">
          <span className="font-semibold text-muted">{t("print.paperSize")}</span>
          <div className="inline-flex rounded-md border border-border bg-card p-0.5">
            {(["80mm", "58mm"] as const).map((size) => (
              <button
                key={size}
                type="button"
                onClick={() => setPaperWidth(size)}
                className={cn(
                  "cursor-pointer rounded-sm px-2.5 py-1 font-semibold transition-colors",
                  paperWidth === size ? "bg-primary text-white" : "text-muted hover:text-foreground"
                )}
              >
                {size === "80mm" ? t("print.paper80mm") : t("print.paper58mm")}
              </button>
            ))}
          </div>
        </div>

        <div
          className={cn(
            "thermal-print-area mx-auto rounded-sm border border-dashed border-border bg-white p-4 font-mono text-xs text-[#0b1020]",
            paperWidth === "58mm" ? "max-w-[260px]" : "max-w-[340px]"
          )}
        >
          {bill && !splitBill && (
            <div className="space-y-3">
              <div className="border-b border-dashed border-border pb-2.5 text-center">
                <p className="text-sm font-bold">{bill.restaurant.name}</p>
                {bill.restaurant.address && <p className="text-[11px] text-muted">{bill.restaurant.address}</p>}
                {bill.restaurant.phone && <p className="text-[11px] text-muted">{bill.restaurant.phone}</p>}
                <p className="mt-1.5 font-bold uppercase tracking-wide">
                  {mode === "preliminary" ? t("print.preliminaryTitle") : t("print.finalReceiptTitle")}
                </p>
                <p className="mt-1">
                  {t("tables.tableNumber")}: <span className="font-bold">{bill.tableLabel || bill.tableNumber}</span> ·{" "}
                  {bill.guestCount} {t("tables.guestsUnit")}
                </p>
                <p className="text-muted">{bill.sessionNumber}</p>
                {bill.waiterName && <p className="text-muted">{bill.waiterName}</p>}
                <p className="text-muted">{formatDateTime(bill.closedAt ?? bill.startedAt, locale)}</p>
              </div>

              <div className="space-y-1.5 border-b border-dashed border-border pb-2.5">
                {bill.orders.map((ord) => (
                  <div key={ord.id} className="space-y-1">
                    <p className="text-[10px] font-bold text-muted">
                      {ord.orderNumber} ({t("sessions.round")} {ord.orderRound})
                    </p>
                    {ord.items
                      .filter((i) => !i.isCancelled)
                      .map((item) => (
                        <div key={item.id}>
                          <div className="flex justify-between gap-2">
                            <span>
                              {item.quantity}× {item.foodName}
                            </span>
                            <span className="shrink-0 font-semibold">{formatUsd(item.lineTotal)}</span>
                          </div>
                          {(item.selections.length > 0 || item.addons.length > 0 || item.note) && (
                            <p className="pl-2 text-[10px] text-muted">
                              {[
                                ...item.selections.map((s) => s.choiceName),
                                ...item.addons.map((a) => `+${a.name}`),
                                item.note,
                              ]
                                .filter(Boolean)
                                .join(" · ")}
                            </p>
                          )}
                        </div>
                      ))}
                  </div>
                ))}
              </div>

              <div className="space-y-1 border-b border-dashed border-border pb-2.5">
                <div className="flex justify-between">
                  <span>{t("orders.subtotal")}</span>
                  <span>{formatUsd(bill.financials.subtotal)}</span>
                </div>
                {bill.financials.discount > 0 && (
                  <div className="flex justify-between">
                    <span>{t("orders.discount")}</span>
                    <span>−{formatUsd(bill.financials.discount)}</span>
                  </div>
                )}
                <div className="flex justify-between border-t border-border pt-1 text-sm font-bold">
                  <span>{t("orders.colTotal")}</span>
                  <span>{formatUsd(bill.financials.total)}</span>
                </div>
                <div className="flex justify-between text-[11px] text-muted">
                  <span>KHR</span>
                  <span>{formatKhr(bill.financials.total, bill.exchangeRate)}</span>
                </div>
                <div className="flex justify-between">
                  <span>{t("orders.paidAmount")}</span>
                  <span>{formatUsd(bill.financials.paidAmount)}</span>
                </div>
                <div className="flex justify-between font-bold">
                  <span>{t("waiter.remainingBalance")}</span>
                  <span>{formatUsd(bill.financials.outstandingBalance)}</span>
                </div>
              </div>

              {bill.payments.length > 0 && (
                <div className="space-y-1 border-b border-dashed border-border pb-2 text-[11px]">
                  {bill.payments.map((p) => (
                    <div key={p.id} className="flex justify-between">
                      <span>
                        {t(paymentMethodLabelKey(p.paymentMethod))} · {p.paymentNumber}
                      </span>
                      <span>{formatUsd(p.amount)}</span>
                    </div>
                  ))}
                </div>
              )}

              <p className="text-center text-[11px] text-muted">{t("print.thankYou")}</p>
            </div>
          )}

          {splitBill && (
            <div className="space-y-3">
              <div className="border-b border-dashed border-border pb-2.5 text-center">
                {bill?.restaurant.name && <p className="text-sm font-bold">{bill.restaurant.name}</p>}
                <p className="mt-1 font-bold">{t("print.splitBillTitle")}</p>
                <p className="font-bold">
                  {splitBill.billNumber} · {splitBill.label}
                </p>
                {splitBill.tableNumber && (
                  <p>
                    {t("tables.tableNumber")}: {splitBill.tableNumber} · {splitBill.sessionNumber}
                  </p>
                )}
                <div className="mt-1">
                  <StatusBadge
                    value={splitBill.status}
                    label={t(splitBillStatusLabelKey(splitBill.status))}
                  />
                </div>
              </div>

              {splitBill.items && splitBill.items.length > 0 && (
                <div className="space-y-1 border-b border-dashed border-border pb-2.5">
                  {splitBill.items.map((item) => (
                    <div key={item.id} className="flex justify-between gap-2">
                      <span>
                        {item.quantity}× {item.foodName ?? `#${item.orderItemId}`}
                      </span>
                      <span className="font-semibold">{formatUsd(item.netAmount)}</span>
                    </div>
                  ))}
                </div>
              )}

              <div className="space-y-1 border-b border-dashed border-border pb-2.5">
                <div className="flex justify-between">
                  <span>{t("orders.subtotal")}</span>
                  <span>{formatUsd(splitBill.subtotal)}</span>
                </div>
                {splitBill.discount > 0 && (
                  <div className="flex justify-between">
                    <span>{t("orders.discount")}</span>
                    <span>−{formatUsd(splitBill.discount)}</span>
                  </div>
                )}
                <div className="flex justify-between border-t border-border pt-1 text-sm font-bold">
                  <span>{t("orders.colTotal")}</span>
                  <span>{formatUsd(splitBill.totalAmount)}</span>
                </div>
                {bill && (
                  <div className="flex justify-between text-[11px] text-muted">
                    <span>KHR</span>
                    <span>{formatKhr(splitBill.totalAmount, bill.exchangeRate)}</span>
                  </div>
                )}
                <div className="flex justify-between">
                  <span>{t("orders.paidAmount")}</span>
                  <span>{formatUsd(splitBill.paidAmount)}</span>
                </div>
                <div className="flex justify-between font-bold">
                  <span>{t("waiter.remainingBalance")}</span>
                  <span>{formatUsd(splitBill.remainingBalance)}</span>
                </div>
              </div>

              <p className="text-center text-[11px] text-muted">{t("print.thankYou")}</p>
            </div>
          )}

          {order && !bill && !splitBill && (
            <div className="space-y-3">
              <div className="border-b border-dashed border-border pb-2.5 text-center">
                <p className="text-sm font-bold">{order.restaurantName}</p>
                <div className="mt-1 inline-block rounded-xs border border-border px-2 py-0.5 text-[11px] font-bold">
                  {t("pos.queueNumber")}: #{order.number.slice(-4)}
                </div>
                <p className="mt-1 text-muted">{order.number}</p>
                {order.tableNumber && (
                  <p className="font-bold">
                    {t("tables.tableNumber")}: {order.tableNumber}
                  </p>
                )}
                {order.customerName && <p>{order.customerName}</p>}
                <p className="text-muted">{formatDateTime(order.createdAt, locale)}</p>
                <div className="mt-1">
                  <StatusBadge
                    value={order.paymentStatus}
                    label={`${t(paymentMethodLabelKey(order.paymentMethod))} · ${t(paymentStatusLabelKey(order.paymentStatus))}`}
                  />
                </div>
              </div>
              <div className="space-y-1.5 border-b border-dashed border-border pb-2.5">
                {order.lines
                  .filter((l) => !l.isCancelled)
                  .map((line) => (
                    <div key={line.key}>
                      <div className="flex justify-between gap-2">
                        <span>
                          {line.quantity}× {line.name}
                        </span>
                        <span className="shrink-0 font-semibold">{formatUsd(line.lineTotal)}</span>
                      </div>
                      {(line.selections.length > 0 || line.addons.length > 0 || line.note) && (
                        <p className="pl-2 text-[10px] text-muted">
                          {[
                            ...line.selections.map((s) => s.choiceName),
                            ...line.addons.map((a) => `+${a.name}`),
                            line.note,
                          ]
                            .filter(Boolean)
                            .join(" · ")}
                        </p>
                      )}
                    </div>
                  ))}
              </div>
              <div className="space-y-1 border-b border-dashed border-border pb-2.5">
                <div className="flex justify-between">
                  <span>{t("orders.subtotal")}</span>
                  <span>{formatUsd(order.summary.subtotal)}</span>
                </div>
                {order.summary.discount > 0 && (
                  <div className="flex justify-between">
                    <span>{t("orders.discount")}</span>
                    <span>−{formatUsd(order.summary.discount)}</span>
                  </div>
                )}
                {order.summary.deliveryFee > 0 && (
                  <div className="flex justify-between">
                    <span>{t("orders.deliveryFee")}</span>
                    <span>{formatUsd(order.summary.deliveryFee)}</span>
                  </div>
                )}
                {order.summary.serviceFee > 0 && (
                  <div className="flex justify-between">
                    <span>{t("orders.serviceFee")}</span>
                    <span>{formatUsd(order.summary.serviceFee)}</span>
                  </div>
                )}
                <div className="flex justify-between border-t border-border pt-1 text-sm font-bold">
                  <span>{t("orders.colTotal")}</span>
                  <span>{formatUsd(order.summary.total)}</span>
                </div>
                <div className="flex justify-between text-[11px] text-muted">
                  <span>KHR</span>
                  <span>{formatKhr(order.summary.total, exchangeRate)}</span>
                </div>
                {order.paidAmount !== null && order.paidAmount > 0 && (
                  <div className="flex justify-between pt-0.5">
                    <span>{t("orders.paidAmount")}</span>
                    <span>{formatUsd(order.paidAmount)}</span>
                  </div>
                )}
                {order.changeAmount !== null && order.changeAmount > 0 && (
                  <div className="flex justify-between font-bold">
                    <span>{t("orders.changeAmount")}</span>
                    <span>
                      {formatUsd(order.changeAmount)} ({formatKhr(order.changeAmount, exchangeRate)})
                    </span>
                  </div>
                )}
              </div>
              <p className="text-center text-[11px] text-muted">{t("print.thankYou")}</p>
            </div>
          )}
        </div>

        <div className="flex justify-end gap-2 print:hidden">
          <Button type="button" variant="outline" onClick={onClose}>
            {t("common.close")}
          </Button>
          <Button type="button" onClick={handlePrint}>
            <Printer className="h-4 w-4" aria-hidden />
            {t("common.print")}
          </Button>
        </div>
      </div>
    </Modal>
  );
}
