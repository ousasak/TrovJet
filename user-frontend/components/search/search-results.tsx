"use client";

import { useQuery } from "@tanstack/react-query";
import { RefreshCw } from "lucide-react";
import { useRouter } from "next/navigation";
import { RestaurantCard } from "@/components/restaurant/restaurant-card";
import { FoodCard } from "@/components/restaurant/food-card";
import { EmptyState } from "@/components/ui/empty-state";
import { fetchFoods, fetchRestaurants } from "@/lib/catalog-api";
import { useT } from "@/lib/i18n";

export function SearchHeader({ query }: { query: string }) {
  const t = useT();
  return (
    <h1 className="mb-8 font-display text-3xl font-bold">
      {query ? (
        <>
          {t("searchResultsFor")} <span className="text-primary">“{query}”</span>
        </>
      ) : (
        t("searchTitle")
      )}
    </h1>
  );
}

export function SearchResults({ query }: { query: string }) {
  const t = useT();
  const router = useRouter();
  const trimmed = query.trim();

  const restaurantsQuery = useQuery({
    queryKey: ["search-restaurants", trimmed],
    queryFn: () => fetchRestaurants({ q: trimmed, perPage: 30 }),
    enabled: Boolean(trimmed),
    staleTime: 20_000,
  });

  const foodsQuery = useQuery({
    queryKey: ["search-foods", trimmed],
    queryFn: () => fetchFoods({ q: trimmed, perPage: 30 }),
    enabled: Boolean(trimmed),
    staleTime: 20_000,
  });

  if (!trimmed) {
    return (
      <EmptyState
        emoji="🔎"
        title={t("searchPromptTitle")}
        text={t("searchPromptText")}
      />
    );
  }

  if (restaurantsQuery.isLoading || foodsQuery.isLoading) {
    return <p className="text-sm text-muted">{t("loadingData")}</p>;
  }

  if (restaurantsQuery.isError || foodsQuery.isError) {
    return (
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-error/30 bg-red-50 p-4 text-sm text-error">
        <span>{t("apiLoadError")}</span>
        <button
          type="button"
          onClick={() => {
            void restaurantsQuery.refetch();
            void foodsQuery.refetch();
          }}
          className="inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-1.5 font-semibold text-error ring-1 ring-error/30"
        >
          <RefreshCw className="h-3.5 w-3.5" aria-hidden /> {t("retry")}
        </button>
      </div>
    );
  }

  const restaurants = restaurantsQuery.data?.data ?? [];
  const foods = foodsQuery.data?.data ?? [];

  if (!restaurants.length && !foods.length) {
    return (
      <EmptyState
        emoji="🍽️"
        title={t("noSearchResultsTitle", { query: trimmed })}
        text={t("noSearchResultsText")}
        actionLabel={t("browse")}
        actionHref="/restaurants"
      />
    );
  }

  return (
    <div className="space-y-12">
      {restaurants.length > 0 && (
        <section>
          <h2 className="font-display text-xl font-bold">
            {t("restaurantsAndShopsHeading")} ({restaurants.length})
          </h2>
          <div className="mt-4 grid gap-x-5 gap-y-8 sm:grid-cols-2 lg:grid-cols-3">
            {restaurants.map((restaurant) => (
              <RestaurantCard key={restaurant.slug} restaurant={restaurant} />
            ))}
          </div>
        </section>
      )}
      {foods.length > 0 && (
        <section>
          <h2 className="font-display text-xl font-bold">
            {t("dishesHeading")} ({foods.length})
          </h2>
          <div className="mt-4 grid gap-4 md:grid-cols-2">
            {foods.map((food) => (
              <div key={food.id}>
                {food.restaurantName && (
                  <p className="mb-1 text-xs font-semibold text-muted">{food.restaurantName}</p>
                )}
                <FoodCard food={food} onSelect={() => router.push(`/foods/${food.id}`)} />
              </div>
            ))}
          </div>
        </section>
      )}
    </div>
  );
}
