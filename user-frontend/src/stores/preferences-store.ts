"use client";

import { createPersistentStore } from "@/lib/store";
import type { Cart, Currency, Locale } from "@/types";

export const preferencesStore = createPersistentStore<{ locale: Locale; currency: Currency }>(
  "trovjet:preferences",
  { locale: "km", currency: "USD" }
);

export const cartStore = createPersistentStore<Cart>("trovjet:cart", {
  restaurantSlug: null,
  lines: [],
});

export const favoritesStore = createPersistentStore<{ restaurants: string[]; foods: string[] }>(
  "trovjet:favorites",
  { restaurants: [], foods: [] }
);

export const recentlyViewedStore = createPersistentStore<string[]>("trovjet:recent", []);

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
