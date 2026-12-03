import { addLine } from "@/lib/cart";
import { api, type PaginationMeta } from "@/services/client";
import type {
  CartLine,
  CheckedOrderPaymentStatus,
  CouponValidationResult,
  Fulfilment,
  InitiatedOrderPayment,
  Order,
  OrderPreview,
  OrderStatus,
  PaymentMethod,
} from "@/types";

export const statusFlow: OrderStatus[] = [
  "PENDING",
  "CONFIRMED",
  "PREPARING",
  "READY",
  "OUT_FOR_DELIVERY",
  "DELIVERED",
];

export function flowFor(order: Order): OrderStatus[] {
  return order.fulfilment === "pickup" || order.fulfilment === "dine_in"
    ? statusFlow.filter((status) => status !== "OUT_FOR_DELIVERY")
    : statusFlow;
}

export function canCancel(order: Order): boolean {
  return order.status === "PENDING";
}

export function isTerminalStatus(status: OrderStatus): boolean {
  return status === "DELIVERED" || status === "CANCELLED";
}

export async function fetchCustomerOrders(params: {
  page?: number;
  perPage?: number;
  status?: OrderStatus | "ALL";
} = {}): Promise<{ orders: Order[]; meta?: PaginationMeta }> {
  const query = new URLSearchParams();
  if (params.page) query.set("page", String(params.page));
  if (params.perPage) query.set("per_page", String(params.perPage));
  if (params.status && params.status !== "ALL") query.set("status", params.status);
  const suffix = query.toString() ? `?${query}` : "";
  const response = await api.get<Order[]>(`/customer/orders${suffix}`);
  return { orders: response.data, meta: response.meta };
}

export async function fetchCustomerOrder(id: string): Promise<Order> {
  const response = await api.get<Order>(`/customer/orders/${encodeURIComponent(id)}`);
  return response.data;
}

export async function validateCouponCode(input: {
  code: string;
  subtotal: number;
  fulfilment: Fulfilment;
  restaurantSlug?: string;
}): Promise<CouponValidationResult> {
  const query = new URLSearchParams({
    code: input.code.trim().toUpperCase(),
    subtotal: input.subtotal.toFixed(2),
    channel: "storefront",
    fulfilment: input.fulfilment,
  });
  if (input.restaurantSlug) {
    query.set("restaurant_slug", input.restaurantSlug);
  }

  const response = await api.get<CouponValidationResult>(`/coupons/validate?${query.toString()}`, {
    skipAuthClear: true,
  });
  return response.data;
}

export async function previewCustomerOrder(input: {
  restaurantSlug: string;
  fulfilment: Fulfilment;
  paymentMethod: string;
  couponCode?: string | null;
  addressId?: string | null;
  loyaltyRedemptionId?: number | null;
  lines: CartLine[];
}): Promise<OrderPreview> {
  const response = await api.post<OrderPreview>("/customer/orders/preview", {
    restaurant_slug: input.restaurantSlug,
    fulfilment: input.fulfilment,
    payment_method: input.paymentMethod,
    coupon_code: input.couponCode || null,
    address_id: input.fulfilment === "delivery" && input.addressId ? Number(input.addressId) : null,
    loyalty_redemption_id: input.loyaltyRedemptionId ?? null,
    items: input.lines.map((line) => ({
      food_id: line.foodId,
      quantity: line.quantity,
      selections: line.selections.map((s) => ({
        group_id: s.groupId,
        choice_id: s.choiceId,
      })),
      addon_ids: line.addons.map((a) => a.id),
      note: line.note,
    })),
  });

  return response.data;
}

export async function placeCustomerOrder(input: {
  restaurantSlug: string;
  idempotencyKey: string;
  fulfilment: Fulfilment;
  paymentMethod: PaymentMethod;
  couponCode?: string | null;
  addressId?: string | null;
  loyaltyRedemptionId?: number | null;
  specialInstructions?: string;
  lines: CartLine[];
}): Promise<Order> {
  const response = await api.post<Order>("/customer/orders", {
    restaurant_slug: input.restaurantSlug,
    idempotency_key: input.idempotencyKey,
    fulfilment: input.fulfilment,
    payment_method: input.paymentMethod,
    coupon_code: input.couponCode || null,
    address_id: input.fulfilment === "delivery" && input.addressId ? Number(input.addressId) : null,
    loyalty_redemption_id: input.loyaltyRedemptionId ?? null,
    special_instructions: input.specialInstructions?.trim() || "",
    items: input.lines.map((line) => ({
      food_id: line.foodId,
      quantity: line.quantity,
      selections: line.selections.map((s) => ({
        group_id: s.groupId,
        choice_id: s.choiceId,
      })),
      addon_ids: line.addons.map((a) => a.id),
      note: line.note,
    })),
  });
  return response.data;
}

export async function cancelCustomerOrder(id: string, reason?: string): Promise<Order> {
  const response = await api.patch<Order>(`/customer/orders/${encodeURIComponent(id)}/cancel`, {
    reason: reason?.trim() || undefined,
  });
  return response.data;
}

export async function initiateCustomerOrderPayment(
  orderNumber: string,
  paymentMethod: Exclude<PaymentMethod, "cash">,
): Promise<InitiatedOrderPayment> {
  const response = await api.post<InitiatedOrderPayment>(
    `/customer/orders/${encodeURIComponent(orderNumber)}/payments/initiate`,
    {
      payment_method: paymentMethod,
      currency: "USD",
    },
  );
  return response.data;
}

export async function checkCustomerOrderPaymentStatus(
  orderNumber: string,
  paymentId: number,
): Promise<CheckedOrderPaymentStatus> {
  const response = await api.post<CheckedOrderPaymentStatus>(
    `/customer/orders/${encodeURIComponent(orderNumber)}/payments/${paymentId}/check-status`,
    {},
  );
  return response.data;
}

export function reorderLines(order: Order): void {
  order.lines.forEach((line, index) => {
    const cartLine: CartLine = {
      key: line.key,
      foodId: line.foodId,
      name: line.name,
      emoji: line.emoji,
      imageUrl: line.imageUrl,
      unitPrice: line.unitPrice,
      quantity: line.quantity,
      selections: line.selections ?? [],
      addons: line.addons ?? [],
      note: line.note ?? "",
    };
    addLine(order.restaurantSlug, cartLine, index === 0);
  });
}
