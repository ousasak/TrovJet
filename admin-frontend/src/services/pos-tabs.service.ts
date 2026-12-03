import { api } from "@/services/client";
import type { CheckoutConfirmPayload } from "@/app/pos/_components/pos-checkout-modal";
import type { DiningSessionBill } from "@/types";

export async function settleTableSessionTab({
  sessionId,
  outstandingBalance,
  activeShiftId,
  checkout,
}: {
  sessionId: number;
  outstandingBalance: number;
  activeShiftId?: number;
  checkout: CheckoutConfirmPayload;
}): Promise<DiningSessionBill> {
  const due = Math.max(0.01, outstandingBalance);

  if (outstandingBalance > 0) {
    if (checkout.paymentMethod === "cash") {
      // PosCheckoutModal normalizes both USD and KHR inputs into paidAmountUsd.
      await api.post(`/admin/table-sessions/${sessionId}/payments`, {
        payment_method: "cash",
        currency: "USD",
        amount: due,
        tendered_amount: Math.max(due, checkout.paidAmountUsd ?? due),
        cash_shift_id: activeShiftId,
        idempotency_key: `pos-tab-pay-${sessionId}-${Date.now()}`,
      });
    } else if (checkout.confirmDigitalPaid) {
      const preBillRes = await api.get<DiningSessionBill>(`/admin/table-sessions/${sessionId}/bill`);
      const unpaidOrders = preBillRes.data.orders.filter(
        (ord) => ord.status !== "CANCELLED" && ord.paymentStatus !== "PAID"
      );

      for (const ord of unpaidOrders) {
        await api.patch(`/pos/orders/${ord.orderNumber}/payment`, {
          payment_method: checkout.paymentMethod,
          payment_status: "PAID",
          paid_amount: ord.total,
          payment_reference: checkout.digitalReference || undefined,
        });
      }
    }
  }

  await api.post(`/admin/table-sessions/${sessionId}/close`, {});
  const billRes = await api.get<DiningSessionBill>(`/admin/table-sessions/${sessionId}/bill`);
  return billRes.data;
}
