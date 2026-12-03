"use client";

import { useQuery } from "@tanstack/react-query";
import { Award, Clock, Compass, Layers, RefreshCw, Smartphone, Sparkles } from "lucide-react";
import Link from "next/link";
import { useMemo, useState } from "react";
import { DealCard } from "@/components/marketplace/deal-card";
import { FilterLayout } from "@/components/marketplace/filter-layout";
import { applyFilters } from "@/components/marketplace/filtering";
import { defaultFilters, type FilterState } from "@/components/marketplace/filters-panel";
import { HomeHero } from "@/components/marketplace/home-hero";
import { Rail } from "@/components/marketplace/rail";
import { useStorefrontBootstrap } from "@/components/providers/providers";
import { RestaurantCard } from "@/components/restaurant/restaurant-card";
import { EmptyState } from "@/components/ui/empty-state";
import { fetchFoods, fetchRestaurants } from "@/services/catalog";
import { resolveCategoryIcon, resolveFoodImage } from "@/lib/food-images";
import { useLocale, useT } from "@/hooks";
import { useMoney } from "@/hooks";
import { fetchActiveCombos, fetchActivePromotions } from "@/services/promotions";
import { useStore } from "@/hooks";
import { recentlyViewedStore } from "@/stores/preferences-store";
import { cn } from "@/lib/utils";
import type { Restaurant } from "@/types";

type MarketplaceProps = {
  mode: "delivery" | "pickup";
  initialTags?: string[];
  heading?: string;
  useLocalizedHeading?: "allRestaurants";
};

export function Marketplace({ mode, initialTags = [], heading, useLocalizedHeading }: MarketplaceProps) {
  const t = useT();
  const locale = useLocale();
  const money = useMoney();
  const { bootstrap } = useStorefrontBootstrap();
  const recentSlugs = useStore(recentlyViewedStore);
  const [filters, setFilters] = useState<FilterState>({
    ...defaultFilters,
    sort: mode === "pickup" ? "distance" : "relevance",
    tags: initialTags,
  });

  const cuisines = useMemo(() => bootstrap?.cuisines ?? [], [bootstrap]);
  const deals = useMemo(() => bootstrap?.deals ?? [], [bootstrap]);

  const restaurantsQuery = useQuery({
    queryKey: ["marketplace-restaurants"],
    queryFn: () => fetchRestaurants({ kind: "restaurant", perPage: 60 }),
    staleTime: 30_000,
  });

  const popularFoodsQuery = useQuery({
    queryKey: ["marketplace-popular-foods"],
    queryFn: () => fetchFoods({ popular: true, perPage: 16 }),
    staleTime: 30_000,
  });

  const allFoodsQuery = useQuery({
    queryKey: ["marketplace-preview-foods"],
    queryFn: () => fetchFoods({ page: 1, perPage: 24 }),
    staleTime: 30_000,
  });

  const promotionsQuery = useQuery({
    queryKey: ["storefront-active-promotions"],
    queryFn: () => fetchActivePromotions(),
    staleTime: 30_000,
  });

  const combosQuery = useQuery({
    queryKey: ["storefront-active-combos"],
    queryFn: () => fetchActiveCombos(),
    staleTime: 30_000,
  });

  const activePromotions = promotionsQuery.data?.promotions ?? [];
  const activeCombos = combosQuery.data ?? [];

  const apiRestaurants = restaurantsQuery.data?.data;
  const apiDishes = popularFoodsQuery.data?.data ?? [];
  const productPreview = allFoodsQuery.data?.data ?? [];
  const productsTotal = allFoodsQuery.data?.meta?.total ?? productPreview.length;

  const food = useMemo(
    () => (apiRestaurants ?? []).filter((restaurant) => restaurant.kind === "restaurant"),
    [apiRestaurants]
  );
  const results = useMemo(() => applyFilters(food, filters), [food, filters]);
  const popular = useMemo(
    () => [...food].sort((a, b) => b.reviewCount - a.reviewCount).slice(0, 8),
    [food]
  );
  const nearest = useMemo(
    () => [...food].sort((a, b) => a.distanceKm - b.distanceKm).slice(0, 8),
    [food]
  );
  const recent = recentSlugs
    .map((slug) => food.find((restaurant) => restaurant.slug === slug))
    .filter((restaurant): restaurant is Restaurant => Boolean(restaurant));
  const filtersActive =
    JSON.stringify({ ...filters, sort: "x" }) !==
    JSON.stringify({ ...defaultFilters, sort: "x", tags: [] });

  const resolvedHeading = useLocalizedHeading ? t(useLocalizedHeading) : heading;

  const toggleCuisine = (slug: string) =>
    setFilters((previous) => ({
      ...previous,
      tags: previous.tags.includes(slug)
        ? previous.tags.filter((tag) => tag !== slug)
        : [...previous.tags, slug],
    }));

  return (
    <>
      {!resolvedHeading && mode === "delivery" && <HomeHero dishCount={productsTotal} />}

      <FilterLayout
        filters={filters}
        onChange={setFilters}
        categories={cuisines}
        categoryTitle="cuisines"
        resultCount={results.length}
      >
        {resolvedHeading && <h1 className="mt-2 font-display text-3xl font-bold">{resolvedHeading}</h1>}

        {!resolvedHeading && mode === "pickup" && (
          <section className="mt-2 flex flex-col gap-4 overflow-hidden rounded-3xl border border-border bg-card p-6 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <h1 className="font-display text-2xl font-bold">{t("pickupBannerTitle")}</h1>
              <p className="mt-1 text-sm text-muted">{t("pickupBannerSubtitle")}</p>
            </div>
            <span className="inline-flex items-center gap-2 rounded-full bg-primary-soft px-4 py-2 text-sm font-semibold text-primary">
              <Compass className="h-4 w-4" aria-hidden /> {t("sortedByDistance")}
            </span>
          </section>
        )}

        {cuisines.length > 0 && (
          <Rail title={t("favouriteCuisines")}>
            {cuisines.map((cuisine) => {
              const active = filters.tags.includes(cuisine.slug);
              const iconSrc = resolveCategoryIcon(cuisine.slug, cuisine.imageUrl);
              return (
                <button
                  key={cuisine.slug}
                  type="button"
                  onClick={() => toggleCuisine(cuisine.slug)}
                  aria-pressed={active}
                  className="group flex w-24 shrink-0 snap-start flex-col items-center gap-2"
                >
                  <span
                    className={cn(
                      "relative grid h-20 w-20 place-items-center rounded-2xl bg-white transition",
                      active ? "ring-2 ring-primary" : "ring-1 ring-border group-hover:ring-primary"
                    )}
                  >
                    <span className="absolute inset-0 overflow-hidden rounded-2xl">
                      {iconSrc ? (
                        // eslint-disable-next-line @next/next/no-img-element
                        <img src={iconSrc} alt="" className="h-full w-full object-contain p-1.5" />
                      ) : (
                        <span className="grid h-full w-full place-items-center text-4xl" aria-hidden>
                          {cuisine.emoji}
                        </span>
                      )}
                    </span>
                  </span>
                  <span className={cn("text-center text-sm font-semibold", active ? "text-primary" : "text-foreground")}>
                    {locale === "km" ? cuisine.nameKm : cuisine.name}
                  </span>
                </button>
              );
            })}
          </Rail>
        )}

        {!filtersActive && (
          <>
            {(activePromotions.length > 0 || promotionsQuery.data?.loyaltyEnabled) && (
              <section className="mt-8 rounded-3xl border border-border bg-card p-5 sm:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <h2 className="flex items-center gap-2 font-display text-xl font-bold">
                      <Sparkles className="h-5 w-5 text-primary" aria-hidden />
                      {t("promotionsBannerHeading")}
                    </h2>
                    <p className="mt-0.5 text-xs text-muted">{t("promotionsBannerSub")}</p>
                  </div>
                  {promotionsQuery.data?.loyaltyEnabled && (
                    <Link
                      href="/profile/loyalty"
                      className="inline-flex items-center gap-1.5 rounded-full bg-primary-soft px-4 py-2 text-xs font-bold text-primary hover:bg-primary hover:text-white"
                    >
                      <Award className="h-4 w-4" aria-hidden />
                      {t("loyaltyNav")}
                    </Link>
                  )}
                </div>

                {activePromotions.length > 0 && (
                  <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {activePromotions.map((promo) => {
                      const title = locale === "km" && promo.nameKm ? promo.nameKm : promo.name;
                      const desc =
                        locale === "km" && promo.descriptionKm ? promo.descriptionKm : promo.description;
                      const discountUnit = promo.discountUnit.toUpperCase();
                      const promoType = promo.type.toUpperCase();
                      const discountLabel =
                        discountUnit === "FREE_DELIVERY" || promoType === "FREE_DELIVERY"
                          ? t("freeDeliveryBadge")
                          : discountUnit === "PERCENTAGE"
                            ? `−${promo.discountValue}%`
                            : `−${money(promo.discountValue)}`;

                      return (
                        <div
                          key={promo.id}
                          className="flex flex-col justify-between rounded-2xl border border-border bg-background p-4"
                        >
                          <div>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                              <span className="rounded-full bg-primary-soft px-2.5 py-0.5 text-xs font-bold text-primary">
                                {discountLabel}
                              </span>
                              {promo.isHappyHour && (
                                <span className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
                                  <Clock className="h-3 w-3" aria-hidden />
                                  {t("happyHourBadge")}
                                </span>
                              )}
                            </div>
                            <h3 className="mt-2 font-display font-bold">{title}</h3>
                            {desc && <p className="mt-1 line-clamp-2 text-xs text-muted">{desc}</p>}
                          </div>
                          <p className="mt-3 text-xs font-semibold text-primary">
                            {promo.code
                              ? t("promoCodeLabel", { code: promo.code })
                              : t("promoAutoApply")}
                          </p>
                        </div>
                      );
                    })}
                  </div>
                )}
              </section>
            )}

            {activeCombos.length > 0 && (
              <section className="mt-10">
                <div className="mb-4 flex items-end justify-between gap-4">
                  <div>
                    <h2 className="flex items-center gap-2 font-display text-2xl font-bold">
                      <Layers className="h-5 w-5 text-primary" aria-hidden />
                      {t("comboMealsTitle")}
                    </h2>
                    <p className="text-sm text-muted">{t("comboMealsSubtitle")}</p>
                  </div>
                </div>
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                  {activeCombos.map((combo) => {
                    const src = resolveFoodImage({ name: combo.name, imageUrl: combo.imageUrl });
                    const componentList = combo.components
                      .map((c) => `${c.quantity > 1 ? `${c.quantity}× ` : ""}${c.componentFoodName ?? ""}`.trim())
                      .filter(Boolean)
                      .join(" + ");

                    return (
                      <Link
                        key={combo.id}
                        href={`/foods/${combo.slug}`}
                        className="group flex gap-3 rounded-2xl border border-border bg-card p-3 hover:border-primary"
                      >
                        <div className="h-24 w-24 shrink-0 overflow-hidden rounded-xl bg-white ring-1 ring-border">
                          {/* eslint-disable-next-line @next/next/no-img-element */}
                          <img src={src} alt={combo.name} className="h-full w-full object-contain p-1" />
                        </div>
                        <div className="min-w-0 flex-1">
                          <div className="flex items-center justify-between gap-2">
                            <span className="rounded-full bg-primary-soft px-2 py-0.5 text-[11px] font-bold text-primary">
                              {t("comboBadge")}
                            </span>
                            <span className="text-[11px] text-muted">
                              {t("comboIncludesItems", { count: combo.components.length })}
                            </span>
                          </div>
                          <h3 className="mt-1 line-clamp-1 font-display font-bold group-hover:text-primary">
                            {combo.name}
                          </h3>
                          {componentList && (
                            <p className="mt-0.5 line-clamp-2 text-xs text-muted">{componentList}</p>
                          )}
                          <div className="mt-2 flex items-baseline gap-2">
                            <span className="font-display font-bold text-primary">
                              {money(combo.effectivePrice)}
                            </span>
                            {combo.discountPrice !== null && combo.discountPrice < combo.price && (
                              <span className="text-xs text-muted line-through">
                                {money(combo.price)}
                              </span>
                            )}
                          </div>
                        </div>
                      </Link>
                    );
                  })}
                </div>
              </section>
            )}

            {deals.length > 0 && (
              <Rail title={t("dailyDeals")}>
                {deals.map((deal) => (
                  <DealCard key={deal.id} deal={deal} />
                ))}
              </Rail>
            )}

            <section className="mt-10">
              <div className="mb-4 flex items-end justify-between gap-4">
                <div>
                  <h2 className="font-display text-2xl font-bold">{t("allDishesBannerTitle")}</h2>
                  <p className="text-sm text-muted">
                    {allFoodsQuery.isLoading
                      ? t("loadingData")
                      : t("allDishesBannerSubtitle", { count: productsTotal })}
                  </p>
                </div>
                <Link href="/products" className="text-sm font-semibold text-primary hover:underline">
                  {t("viewAllArrow")}
                </Link>
              </div>
              {allFoodsQuery.isError ? (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-error/30 bg-red-50 p-4 text-sm text-error">
                  <span>{t("apiLoadError")}</span>
                  <button
                    type="button"
                    onClick={() => void allFoodsQuery.refetch()}
                    className="inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-1.5 font-semibold text-error ring-1 ring-error/30 hover:bg-red-100"
                  >
                    <RefreshCw className="h-3.5 w-3.5" aria-hidden /> {t("retry")}
                  </button>
                </div>
              ) : allFoodsQuery.isLoading ? (
                <p className="rounded-2xl border border-dashed border-border bg-card p-6 text-sm text-muted">
                  {t("loadingProducts")}
                </p>
              ) : (
                <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6">
                  {productPreview.map((item) => {
                    const src = resolveFoodImage(item);
                    return (
                      <Link
                        key={item.id}
                        href={`/foods/${item.id}`}
                        className="group rounded-2xl border border-border bg-card p-2 hover:border-primary"
                      >
                        <div className="aspect-square overflow-hidden rounded-xl bg-white">
                          {/* eslint-disable-next-line @next/next/no-img-element */}
                          <img src={src} alt={item.name} className="h-full w-full object-contain p-1" />
                        </div>
                        <p className="mt-2 line-clamp-2 text-sm font-semibold group-hover:text-primary">{item.name}</p>
                        <p className="line-clamp-1 text-xs text-muted">{item.restaurantName}</p>
                        <p className="text-sm font-bold">{money(item.discountPrice ?? item.price)}</p>
                      </Link>
                    );
                  })}
                </div>
              )}
            </section>

            {food.length > 0 && (
              <Rail title={mode === "pickup" ? t("nearYou") : t("popularRestaurants")}>
                {(mode === "pickup" ? nearest : popular).map((restaurant) => (
                  <RestaurantCard
                    key={restaurant.slug}
                    restaurant={restaurant}
                    mode={mode}
                    className="w-72 shrink-0 snap-start"
                  />
                ))}
              </Rail>
            )}

            {recent.length > 0 && (
              <Rail title={t("recentlyViewed")}>
                {recent.map((restaurant) => (
                  <RestaurantCard
                    key={restaurant.slug}
                    restaurant={restaurant}
                    mode={mode}
                    className="w-64 shrink-0 snap-start"
                  />
                ))}
              </Rail>
            )}

            {apiDishes.length > 0 && (
              <Rail title={t("popularDishes")}>
                {apiDishes.map((item) => {
                  const src = resolveFoodImage(item);
                  return (
                    <Link key={item.id} href={`/foods/${item.id}`} className="group w-40 shrink-0 snap-start sm:w-44">
                      <div className="aspect-square overflow-hidden rounded-2xl bg-white ring-1 ring-border transition group-hover:ring-primary">
                        {/* eslint-disable-next-line @next/next/no-img-element */}
                        <img src={src} alt={item.name} className="h-full w-full object-contain p-1" />
                      </div>
                      <p className="mt-2 line-clamp-1 text-sm font-semibold group-hover:text-primary">{item.name}</p>
                      <p className="line-clamp-1 text-xs text-muted">{item.restaurantName}</p>
                      <p className="text-sm font-bold">{money(item.discountPrice ?? item.price)}</p>
                    </Link>
                  );
                })}
              </Rail>
            )}

            <section className="mt-10 flex flex-col items-start gap-5 rounded-3xl bg-primary-soft p-6 sm:flex-row sm:items-center sm:p-8">
              <span className="grid h-20 w-20 shrink-0 place-items-center rounded-2xl bg-primary text-white">
                <Smartphone className="h-10 w-10" aria-hidden />
              </span>
              <div>
                <h2 className="font-display text-2xl font-bold text-primary">{t("appTitle")}</h2>
                <p className="mt-1 max-w-xl text-sm text-muted">{t("appText")}</p>
              </div>
            </section>
          </>
        )}

        <section className="mt-10" aria-labelledby="all-restaurants">
          <div className="mb-4 flex items-end justify-between gap-4">
            <h2 id="all-restaurants" className="font-display text-2xl font-bold tracking-tight sm:text-[1.7rem]">
              {t("allRestaurants")}
            </h2>
            <p className="text-sm text-muted" aria-live="polite">
              {results.length} {t("restaurantsFound")}
            </p>
          </div>
          {restaurantsQuery.isError ? (
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-error/30 bg-red-50 p-4 text-sm text-error">
              <span>{t("apiLoadError")}</span>
              <button
                type="button"
                onClick={() => void restaurantsQuery.refetch()}
                className="inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-1.5 font-semibold text-error ring-1 ring-error/30 hover:bg-red-100"
              >
                <RefreshCw className="h-3.5 w-3.5" aria-hidden /> {t("retry")}
              </button>
            </div>
          ) : restaurantsQuery.isLoading ? (
            <p className="text-sm text-muted">{t("loadingRestaurants")}</p>
          ) : results.length ? (
            <div className="grid gap-x-5 gap-y-8 sm:grid-cols-2 xl:grid-cols-3">
              {results.map((restaurant) => (
                <RestaurantCard key={restaurant.slug} restaurant={restaurant} mode={mode} />
              ))}
            </div>
          ) : (
            <EmptyState emoji="🍽️" title={t("noResults")}>
              <button
                type="button"
                onClick={() => setFilters({ ...defaultFilters, sort: filters.sort })}
                className="mt-6 h-11 rounded-full bg-primary px-6 text-sm font-semibold text-white"
              >
                {t("resetFilters")}
              </button>
            </EmptyState>
          )}
        </section>
      </FilterLayout>
    </>
  );
}
