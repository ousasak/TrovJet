import { api } from "@/lib/api";
import { appConfig } from "@/lib/config";
import type {
  CartLine,
  Coupon,
  CouponValidationResult,
  Fulfilment,
  OrderPreview,
  PriceSummary,
  Restaurant,
} from "@/types";

export type { Coupon };

const cents = (value: number) => Math.round(value * 100);
const dollars = (value: number) => value / 100;

export function lineTotal(line: CartLine & { lineTotal?: number }) {
  if (typeof line.lineTotal === "number") return line.lineTotal;
  return dollars(cents(line.unitPrice) * line.quantity);
}

export function cartSubtotal(lines: CartLine[]) {
  return dollars(lines.reduce((sum, line) => sum + cents(line.unitPrice) * line.quantity, 0));
}

export function calculateEstimatedSummary(
  lines: CartLine[],
  restaurant: Restaurant | undefined,
  fulfilment: Fulfilment,
  coupon?: CouponValidationResult
): PriceSummary {
  const subtotalCents = cents(cartSubtotal(lines));
  let deliveryFeeCents = 0;
  let serviceFeeCents = 0;

  if (fulfilment === "delivery" && restaurant) {
    deliveryFeeCents = cents(restaurant.deliveryFee);
    if (
      restaurant.freeDeliveryThreshold != null &&
      dollars(subtotalCents) >= restaurant.freeDeliveryThreshold
    ) {
      deliveryFeeCents = 0;
    }
    serviceFeeCents = subtotalCents > 0 ? cents(restaurant.serviceFee ?? appConfig.serviceFeeRate * dollars(subtotalCents)) : 0;
  }

  let discountCents = 0;
  if (fulfilment === "pickup" && restaurant?.pickupDiscountPercent) {
    discountCents += Math.round((subtotalCents * restaurant.pickupDiscountPercent) / 100);
  }

  if (coupon) {
    discountCents += cents(coupon.estimatedDiscount);
    if (coupon.freeDelivery) {
      deliveryFeeCents = 0;
    }
  }

  discountCents = Math.min(discountCents, subtotalCents);
  const totalCents = Math.max(subtotalCents - discountCents, 0) + deliveryFeeCents + serviceFeeCents;

  return {
    subtotal: dollars(subtotalCents),
    discount: dollars(discountCents),
    deliveryFee: dollars(deliveryFeeCents),
    serviceFee: dollars(serviceFeeCents),
    total: dollars(totalCents),
  };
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
  lines: CartLine[];
}): Promise<OrderPreview> {
  const response = await api.post<OrderPreview>("/customer/orders/preview", {
    restaurant_slug: input.restaurantSlug,
    fulfilment: input.fulfilment,
    payment_method: input.paymentMethod,
    coupon_code: input.couponCode || null,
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
