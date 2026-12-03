import type { MetadataRoute } from "next";
import { appConfig } from "@/lib/config";
import { API_BASE_URL } from "@/lib/env";
import type { FoodItem, Restaurant, StorefrontBootstrap } from "@/types";

export const dynamic = "force-dynamic";

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const base = appConfig.siteUrl.replace(/\/$/, "");
  const staticPaths = [
    "",
    "/pickup",
    "/shops",
    "/restaurants",
    "/products",
    "/partner",
    "/info/about",
    "/info/help",
    "/info/terms",
    "/info/privacy",
  ];

  const entries: MetadataRoute.Sitemap = staticPaths.map((path) => ({
    url: `${base}${path}`,
    changeFrequency: "daily",
    priority: path === "" ? 1 : 0.7,
  }));

  try {
    const [bootstrapRes, restaurantsRes, foodsRes] = await Promise.all([
      fetch(`${API_BASE_URL}/storefront/bootstrap`, { headers: { Accept: "application/json" }, cache: "no-store" }),
      fetch(`${API_BASE_URL}/restaurants?per_page=60`, { headers: { Accept: "application/json" }, cache: "no-store" }),
      fetch(`${API_BASE_URL}/foods?per_page=100`, { headers: { Accept: "application/json" }, cache: "no-store" }),
    ]);

    if (bootstrapRes.ok) {
      const payload = (await bootstrapRes.json()) as { data?: StorefrontBootstrap };
      for (const cuisine of payload.data?.cuisines ?? []) {
        entries.push({ url: `${base}/categories/${cuisine.slug}`, changeFrequency: "weekly", priority: 0.6 });
      }
    }

    if (restaurantsRes.ok) {
      const payload = (await restaurantsRes.json()) as { data?: Restaurant[] };
      for (const restaurant of payload.data ?? []) {
        entries.push({ url: `${base}/restaurants/${restaurant.slug}`, changeFrequency: "daily", priority: 0.8 });
      }
    }

    if (foodsRes.ok) {
      const payload = (await foodsRes.json()) as { data?: FoodItem[] };
      for (const food of payload.data ?? []) {
        entries.push({ url: `${base}/foods/${food.id}`, changeFrequency: "weekly", priority: 0.5 });
      }
    }
  } catch {
    // Keep base static routes if backend is temporarily unreachable during build/crawl.
  }

  return entries;
}
