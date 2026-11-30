"use client";

import { createPersistentStore } from "@/lib/store";
import type { Address, Cart, Currency, Locale, Order, Profile } from "@/types";

export const preferencesStore = createPersistentStore<{ locale: Locale; currency: Currency }>(
  "trovjet:preferences",
  { locale: "en", currency: "USD" }
);

export const cartStore = createPersistentStore<Cart>("trovjet:cart", {
  restaurantSlug: null,
  lines: [],
});

export const favoritesStore = createPersistentStore<{ restaurants: string[]; foods: string[] }>(
  "trovjet:favorites",
  { restaurants: [], foods: [] }
);

export const addressesStore = createPersistentStore<Address[]>("trovjet:addresses", []);

export const ordersStore = createPersistentStore<Order[]>("trovjet:orders", []);

export const recentlyViewedStore = createPersistentStore<string[]>("trovjet:recent", []);

export const profileStore = createPersistentStore<Profile>("trovjet:profile", {
  name: "",
  phone: "",
  email: "",
});

export function toggleFavorite(type: "restaurants" | "foods", id: string) {
  favoritesStore.set((previous) => {
    const list = previous[type];
    return {
      ...previous,
      [type]: list.includes(id) ? list.filter((item) => item !== id) : [id, ...list],
    };
  });
}

export function markRecentlyViewed(slug: string) {
  recentlyViewedStore.set((previous) =>
    [slug, ...previous.filter((item) => item !== slug)].slice(0, 8)
  );
}
