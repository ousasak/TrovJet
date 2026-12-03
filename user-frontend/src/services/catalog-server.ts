import { API_BASE_URL } from "@/lib/env";
import type { Coupon, FoodItem, MenuCategoryItem, Restaurant, StorefrontBootstrap } from "@/types";

export type RestaurantDetailPayload = Restaurant & {
  foods: FoodItem[];
  menuCategories: string[];
  categories?: MenuCategoryItem[];
  coupons?: Coupon[];
  foodsCount?: number;
};

/** Server-component helper: returns null on 404 or when backend is unreachable during build/SSR. */
export async function fetchRestaurantServer(slug: string): Promise<RestaurantDetailPayload | null> {
  try {
    const response = await fetch(
      `${API_BASE_URL}/restaurants/${encodeURIComponent(slug)}`,
      { headers: { Accept: "application/json" }, cache: "no-store" }
    );
    if (!response.ok) return null;
    const payload = (await response.json()) as { success?: boolean; data?: RestaurantDetailPayload };
    return payload?.success && payload.data ? payload.data : null;
  } catch {
    return null;
  }
}

export async function fetchFoodServer(id: string): Promise<FoodItem | null> {
  try {
    const response = await fetch(
      `${API_BASE_URL}/foods/${encodeURIComponent(id)}`,
      { headers: { Accept: "application/json" }, cache: "no-store" }
    );
    if (!response.ok) return null;
    const payload = (await response.json()) as { success?: boolean; data?: FoodItem };
    return payload?.success && payload.data ? payload.data : null;
  } catch {
    return null;
  }
}

export async function fetchBootstrapServer(): Promise<StorefrontBootstrap | null> {
  try {
    const response = await fetch(`${API_BASE_URL}/storefront/bootstrap`, {
      headers: { Accept: "application/json" },
      cache: "no-store",
    });
    if (!response.ok) return null;
    const payload = (await response.json()) as { success?: boolean; data?: StorefrontBootstrap };
    return payload?.success && payload.data ? payload.data : null;
  } catch {
    return null;
  }
}
