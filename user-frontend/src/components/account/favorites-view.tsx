"use client";

import { useQueries } from "@tanstack/react-query";
import { Heart } from "lucide-react";
import Link from "next/link";
import { RestaurantCard } from "@/components/restaurant/restaurant-card";
import { EmptyState } from "@/components/ui/empty-state";
import { fetchFood, fetchRestaurant, type RestaurantDetailPayload } from "@/services/catalog";
import { resolveFoodImage } from "@/lib/food-images";
import { useT } from "@/hooks";
import { useMoney } from "@/hooks";
import { useStore } from "@/hooks";
import { favoritesStore, toggleFavorite } from "@/stores/preferences-store";
import type { FoodItem } from "@/types";

export function FavoritesHeading() {
  const t = useT();
  return <h1 className="mb-6 font-display text-3xl font-bold">{t("favoritesTitle")}</h1>;
}

export function FavoritesView() {
  const t = useT();
  const money = useMoney();
  const favorites = useStore(favoritesStore);

  const restaurantQueries = useQueries({
    queries: favorites.restaurants.map((slug) => ({
      queryKey: ["restaurant-detail", slug],
      queryFn: () => fetchRestaurant(slug).then((res) => res.data),
      staleTime: 60_000,
      retry: false,
    })),
  });

  const foodQueries = useQueries({
    queries: favorites.foods.map((id) => ({
      queryKey: ["food-detail", id],
      queryFn: () => fetchFood(id).then((res) => res.data),
      staleTime: 60_000,
      retry: false,
    })),
  });

  const restaurants = restaurantQueries
    .map((q) => q.data)
    .filter((item): item is RestaurantDetailPayload => Boolean(item));

  const foods = foodQueries
    .map((q) => q.data)
    .filter((item): item is FoodItem => Boolean(item));

  const isLoading =
    (favorites.restaurants.length > 0 && restaurantQueries.some((q) => q.isLoading)) ||
    (favorites.foods.length > 0 && foodQueries.some((q) => q.isLoading));

  if (isLoading && !restaurants.length && !foods.length) {
    return <p className="text-sm text-muted">{t("loadingData")}</p>;
  }

  if (!restaurants.length && !foods.length) {
    return (
      <EmptyState
        emoji="💙"
        title={t("noFavoritesTitle")}
        text={t("noFavoritesText")}
        actionLabel={t("exploreRestaurants")}
        actionHref="/"
      />
    );
  }

  return (
    <div className="space-y-12">
      {restaurants.length > 0 && (
        <section>
          <h2 className="font-display text-xl font-bold">{t("restaurantsAndShopsHeading")}</h2>
          <div className="mt-4 grid gap-x-5 gap-y-8 sm:grid-cols-2 lg:grid-cols-3">
            {restaurants.map((restaurant) => (
              <RestaurantCard key={restaurant.slug} restaurant={restaurant} />
            ))}
          </div>
        </section>
      )}
      {foods.length > 0 && (
        <section>
          <h2 className="font-display text-xl font-bold">{t("dishesHeading")}</h2>
          <ul className="mt-4 grid gap-3 md:grid-cols-2">
            {foods.map((food) => (
              <li key={food.id} className="flex items-center gap-4 rounded-2xl border border-border bg-card p-4">
                <span className="grid h-14 w-14 shrink-0 overflow-hidden rounded-xl bg-white ring-1 ring-border" aria-hidden>
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img
                    src={resolveFoodImage(food)}
                    alt=""
                    className="h-full w-full object-contain p-1"
                  />
                </span>
                <Link href={`/foods/${food.id}`} className="min-w-0 flex-1 hover:text-primary">
                  <p className="font-semibold">{food.name}</p>
                  <p className="text-sm text-muted">
                    {food.restaurantName ? `${food.restaurantName} · ` : ""}
                    {money(food.discountPrice ?? food.price)}
                  </p>
                </Link>
                <button
                  type="button"
                  onClick={() => toggleFavorite("foods", food.id)}
                  aria-label={t("removeFromFavorites", { name: food.name })}
                  className="grid h-10 w-10 place-items-center rounded-full hover:bg-primary-soft"
                >
                  <Heart className="h-5 w-5 fill-primary text-primary" aria-hidden />
                </button>
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}
