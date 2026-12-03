import { resolveFoodImage } from "@/lib/food-images";
import { api, ApiClientError } from "@/services/client";
import type { RestaurantDetailPayload } from "@/services/catalog-server";
import type { FoodItem, Restaurant, StorefrontBootstrap } from "@/types";

export type FoodCard = FoodItem & { restaurantName?: string };
export type { RestaurantDetailPayload };

export type CatalogMeta = {
  current_page: number;
  per_page: number;
  total: number;
  total_pages: number;
};

export async function fetchBootstrap() {
  return api.get<StorefrontBootstrap>("/storefront/bootstrap", { skipAuthClear: true });
}

export async function fetchFoods(params: {
  page?: number;
  perPage?: number;
  popular?: boolean;
  restaurantSlug?: string;
  q?: string;
  available?: boolean;
  category?: string;
  categoryId?: number;
} = {}) {
  const query = new URLSearchParams();
  if (params.page) query.set("page", String(params.page));
  if (params.perPage) query.set("per_page", String(params.perPage));
  if (params.popular) query.set("popular", "true");
  if (params.restaurantSlug) query.set("restaurant_slug", params.restaurantSlug);
  if (params.q) query.set("q", params.q);
  if (params.available !== undefined) query.set("available", String(params.available));
  if (params.category) query.set("category", params.category);
  if (params.categoryId) query.set("category_id", String(params.categoryId));
  const suffix = query.toString() ? `?${query}` : "";
  return api.get<FoodCard[]>(`/foods${suffix}`, { skipAuthClear: true });
}

export async function fetchFood(id: string) {
  return api.get<FoodItem>(`/foods/${encodeURIComponent(id)}`, { skipAuthClear: true });
}

export async function fetchRestaurants(params: {
  page?: number;
  perPage?: number;
  kind?: "restaurant" | "shop";
  q?: string;
  tag?: string;
} = {}) {
  const query = new URLSearchParams();
  if (params.page) query.set("page", String(params.page));
  if (params.perPage) query.set("per_page", String(params.perPage));
  if (params.kind) query.set("kind", params.kind);
  if (params.q) query.set("q", params.q);
  if (params.tag) query.set("tag", params.tag);
  const suffix = query.toString() ? `?${query}` : "";
  return api.get<(Restaurant & { foodsCount?: number })[]>(`/restaurants${suffix}`, {
    skipAuthClear: true,
  });
}

export async function fetchRestaurant(slug: string) {
  return api.get<RestaurantDetailPayload>(`/restaurants/${encodeURIComponent(slug)}`, {
    skipAuthClear: true,
  });
}

export function isNotFoundError(error: unknown): boolean {
  return error instanceof ApiClientError && error.status === 404;
}

export function foodImageSrc(
  imageUrl?: string | null,
  fallback?: { name?: string; category?: string; description?: string; imageUrl?: string | null }
) {
  const resolved = fallback ? resolveFoodImage({ ...fallback, imageUrl }) : imageUrl;
  return resolved ?? null;
}
