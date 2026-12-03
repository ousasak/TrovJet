import type { Fulfilment } from "../types/api.ts";
import type { CartLine } from "../types/cart.ts";
import type { Restaurant } from "../types/catalog.ts";
import type { CouponValidationResult, PriceSummary } from "../types/orders.ts";
import { appConfig } from "./config.ts";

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
    serviceFeeCents =
      subtotalCents > 0
        ? cents(restaurant.serviceFee ?? appConfig.serviceFeeRate * dollars(subtotalCents))
        : 0;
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
