import assert from "node:assert/strict";
import test from "node:test";
import { calculateEstimatedSummary, cartSubtotal, lineTotal } from "../src/lib/pricing.ts";
import type { CartLine, Restaurant } from "../src/types/index.ts";

const sampleLines: CartLine[] = [
  {
    key: "f1||",
    foodId: "f1",
    name: "Fish Amok",
    emoji: "🍲",
    unitPrice: 6.5,
    quantity: 2,
    selections: [],
    addons: [],
    note: "",
  },
];

const sampleShop: Restaurant = {
  slug: "trovjet",
  name: "TrovJet",
  kind: "restaurant",
  tags: ["khmer"],
  emoji: "🍲",
  tint: ["#000", "#111"],
  rating: 4.8,
  reviewCount: 10,
  deliveryMinutes: 25,
  deliveryFee: 1.5,
  freeDeliveryThreshold: 20,
  minimumOrder: 5,
  serviceFee: 0.5,
  priceLevel: 2,
  distanceKm: 1.2,
  isOpen: true,
  acceptsVouchers: true,
  freeDeliveryFirstOrder: false,
  pickupDiscountPercent: 10,
  address: "Phnom Penh",
  city: "Phnom Penh",
  description: "Kitchen",
  openingHours: "07:00 - 22:00",
};

test("lineTotal and cartSubtotal compute exact cent totals", () => {
  assert.equal(lineTotal(sampleLines[0]), 13);
  assert.equal(cartSubtotal(sampleLines), 13);
});

test("calculateEstimatedSummary computes delivery and pickup discounts", () => {
  const delivery = calculateEstimatedSummary(sampleLines, sampleShop, "delivery");
  assert.equal(delivery.subtotal, 13);
  assert.equal(delivery.deliveryFee, 1.5);
  assert.equal(delivery.serviceFee, 0.5);
  assert.equal(delivery.total, 15);

  const pickup = calculateEstimatedSummary(sampleLines, sampleShop, "pickup");
  assert.equal(pickup.deliveryFee, 0);
  assert.equal(pickup.discount, 1.3);
  assert.equal(pickup.total, 11.7);
});
