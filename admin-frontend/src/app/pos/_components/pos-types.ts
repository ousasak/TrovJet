"use client";

import { createPersistentStore } from "@/lib/store";
import type { AdminFood } from "@/types";

export type PosFulfilment = "pickup" | "delivery" | "dine_in";

export type CartSelection = {
  group_id: string;
  groupName: string;
  choice_id: string;
  choiceName: string;
  priceDelta: number;
};

export type CartLine = {
  key: string;
  food: AdminFood;
  quantity: number;
  selections: CartSelection[];
  addon_ids: string[];
  addonNames: string[];
  unitPrice: number;
  note: string;
};

export type HeldPosOrder = {
  id: string;
  createdAt: string;
  fulfilment: PosFulfilment;
  selectedTableId: string;
  guestCount: string;
  customerName: string;
  customerPhone: string;
  deliveryStreet: string;
  deliveryDistrict: string;
  notes: string;
  appliedCoupon: string | null;
  cart: CartLine[];
};

export type CashRegisterSummary = {
  id: number;
  code: string;
  name: string;
};

export const heldOrdersStore = createPersistentStore<HeldPosOrder[]>(
  "trovjet_pos_held_orders",
  []
);

export function khrToUsd(amountKhr: number, exchangeRate: number): number {
  const rate = exchangeRate > 0 ? exchangeRate : 4100;
  return Math.round((amountKhr / rate) * 100) / 100;
}

export function roundUsd(value: number): number {
  return Math.round(value * 100) / 100;
}
