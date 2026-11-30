import { api, type PaginationMeta } from "@/lib/api";
import { addLine } from "@/lib/cart";
import type { CartLine, Fulfilment, Order, OrderStatus, PaymentMethod } from "@/types";

export const statusFlow: OrderStatus[] = [
  "PENDING",
  "CONFIRMED",
  "PREPARING",
  "READY",
  "OUT_FOR_DELIVERY",
  "DELIVERED",
];

export function flowFor(order: Order): OrderStatus[] {
  return order.fulfilment === "pickup"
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

export async function placeCustomerOrder(input: {
  restaurantSlug: string;
  idempotencyKey: string;
  fulfilment: Fulfilment;
  paymentMethod: PaymentMethod;
  couponCode?: string | null;
  addressId?: string | null;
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
