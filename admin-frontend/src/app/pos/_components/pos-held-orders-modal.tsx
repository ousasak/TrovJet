"use client";

import { Clock, Play, Trash2 } from "lucide-react";
import { useLanguage } from "@/components/providers/language-provider";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState } from "@/components/ui/state-views";
import { formatDateTime, formatUsd } from "@/lib/utils";
import type { HeldPosOrder } from "./pos-types";

export function PosHeldOrdersModal({
  open,
  onClose,
  heldOrders,
  onResume,
  onDelete,
}: {
  open: boolean;
  onClose: () => void;
  heldOrders: HeldPosOrder[];
  onResume: (order: HeldPosOrder) => void;
  onDelete: (id: string) => void;
}) {
  const { t, locale } = useLanguage();

  return (
    <Modal open={open} onClose={onClose} title={t("pos.heldOrders")} size="lg">
      {heldOrders.length === 0 ? (
        <EmptyState title={t("pos.heldOrdersEmpty")} />
      ) : (
        <div className="space-y-2.5 text-xs">
          {heldOrders.map((held) => {
            const itemsCount = held.cart.reduce((sum, l) => sum + l.quantity, 0);
            const subtotal = held.cart.reduce((sum, l) => sum + l.unitPrice * l.quantity, 0);
            return (
              <div
                key={held.id}
                className="flex flex-wrap items-center justify-between gap-3 rounded-sm border border-border bg-background/70 p-3"
              >
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-bold text-foreground">
                      {held.customerName.trim() || t("pos.walkInDefault")}
                    </span>
                    <span className="rounded-full bg-primary-soft px-2 py-0.5 text-[10px] font-bold text-primary">
                      {itemsCount} {t("orders.itemsLabel")} · {formatUsd(subtotal)}
                    </span>
                  </div>
                  <p className="mt-1 flex items-center gap-1 text-[11px] text-muted">
                    <Clock className="h-3 w-3" aria-hidden />
                    {formatDateTime(held.createdAt, locale)}
                    {held.notes ? ` · ${held.notes}` : ""}
                  </p>
                </div>

                <div className="flex items-center gap-1.5">
                  <Button
                    type="button"
                    size="sm"
                    onClick={() => {
                      onResume(held);
                      onClose();
                    }}
                  >
                    <Play className="h-3.5 w-3.5" aria-hidden />
                    {t("pos.resumeOrder")}
                  </Button>
                  <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => onDelete(held.id)}
                    aria-label={t("common.delete")}
                  >
                    <Trash2 className="h-3.5 w-3.5 text-error" aria-hidden />
                  </Button>
                </div>
              </div>
            );
          })}
        </div>
      )}
    </Modal>
  );
}
