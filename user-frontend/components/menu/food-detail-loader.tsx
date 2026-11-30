"use client";

import { useQuery } from "@tanstack/react-query";
import { RefreshCw } from "lucide-react";
import { FoodDetail } from "@/components/menu/food-detail";
import { EmptyState } from "@/components/ui/empty-state";
import { fetchFood, fetchRestaurant, isNotFoundError, type RestaurantDetailPayload } from "@/lib/catalog-api";
import { useT } from "@/lib/i18n";
import type { FoodItem } from "@/types";

export function FoodDetailLoader({
  id,
  initialFood,
}: {
  id: string;
  initialFood?: FoodItem | null;
}) {
  const t = useT();

  const foodQuery = useQuery({
    queryKey: ["food-detail", id],
    queryFn: () => fetchFood(id).then((res) => res.data),
    initialData: initialFood ?? undefined,
    staleTime: 30_000,
    retry: (count, error) => !isNotFoundError(error) && count < 1,
  });

  const food = foodQuery.data;

  const restaurantQuery = useQuery({
    queryKey: ["restaurant-detail", food?.restaurantSlug ?? ""],
    queryFn: () => fetchRestaurant(food!.restaurantSlug).then((res) => res.data),
    enabled: Boolean(food?.restaurantSlug),
    staleTime: 30_000,
    retry: (count, error) => !isNotFoundError(error) && count < 1,
  });

  if (foodQuery.isLoading || (food && restaurantQuery.isLoading && !restaurantQuery.data)) {
    return (
      <div className="mx-auto max-w-5xl px-4 py-12 sm:px-6">
        <div className="h-72 animate-pulse rounded-3xl bg-border/60" />
        <p className="mt-4 text-center text-sm text-muted">{t("loadingData")}</p>
      </div>
    );
  }

  if (foodQuery.isError || restaurantQuery.isError) {
    const error = foodQuery.error ?? restaurantQuery.error;
    if (isNotFoundError(error)) {
      return (
        <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6">
          <EmptyState
            emoji="🍲"
            title={t("noItemsFound")}
            text={t("restaurantNotFoundText")}
            actionLabel={t("browse")}
            actionHref="/"
          />
        </div>
      );
    }

    return (
      <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        <EmptyState emoji="⚠️" title={t("apiLoadError")} text={error instanceof Error ? error.message : ""}>
          <button
            type="button"
            onClick={() => {
              void foodQuery.refetch();
              if (food?.restaurantSlug) void restaurantQuery.refetch();
            }}
            className="mt-6 inline-flex h-11 items-center gap-2 rounded-full bg-primary px-6 text-sm font-semibold text-white"
          >
            <RefreshCw className="h-4 w-4" aria-hidden /> {t("retry")}
          </button>
        </EmptyState>
      </div>
    );
  }

  const restaurant: RestaurantDetailPayload | undefined = restaurantQuery.data;
  if (!food || !restaurant) return null;

  const relatedFoods = restaurant.foods.filter((item) => item.id !== food.id).slice(0, 6);
  return <FoodDetail food={food} restaurant={restaurant} relatedFoods={relatedFoods} />;
}
