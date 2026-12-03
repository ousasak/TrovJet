import { api } from "@/services/client";
import type { ActivePromotionsPayload, ComboMeal, Fulfilment } from "@/types";

export async function fetchActivePromotions(restaurantSlug?: string): Promise<ActivePromotionsPayload> {
  const query = restaurantSlug ? `?restaurant_slug=${encodeURIComponent(restaurantSlug)}` : "";
  const response = await api.get<ActivePromotionsPayload>(`/promotions/active${query}`, {
    skipAuthClear: true,
  });
  return response.data;
}

export async function fetchActiveCombos(restaurantSlug?: string): Promise<ComboMeal[]> {
  const query = restaurantSlug ? `?restaurant_slug=${encodeURIComponent(restaurantSlug)}` : "";
  const response = await api.get<ComboMeal[]>(`/combos${query}`, { skipAuthClear: true });
  return response.data;
}

export function isPromoApplicable(promo: { applicableFulfilments?: string[] }, fulfilment: Fulfilment): boolean {
  const list = promo.applicableFulfilments ?? [];
  return list.length === 0 || list.includes(fulfilment);
}
