"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { fetchFoods, type FoodCard } from "@/lib/catalog-api";
import { resolveFoodImage } from "@/lib/food-images";
import { useT } from "@/lib/i18n";
import { useMoney } from "@/lib/money";

type CatalogFetchState = {
  resolvedKey: string;
  foods: FoodCard[];
  total: number;
  totalPages: number;
  error: string | null;
};

export function ProductsCatalog() {
  const t = useT();
  const money = useMoney();
  const [page, setPage] = useState(1);
  const [q, setQ] = useState("");
  const [query, setQuery] = useState("");
  const [reloadTick, setReloadTick] = useState(0);
  const currentKey = `${page}|${query}|${reloadTick}`;
  const [state, setState] = useState<CatalogFetchState>({
    resolvedKey: "",
    foods: [],
    total: 0,
    totalPages: 1,
    error: null,
  });

  useEffect(() => {
    let cancelled = false;
    const targetKey = `${page}|${query}|${reloadTick}`;

    fetchFoods({ page, perPage: 30, q: query || undefined })
      .then((response) => {
        if (cancelled) return;
        setState({
          resolvedKey: targetKey,
          foods: response.data,
          total: response.meta?.total ?? response.data.length,
          totalPages: response.meta?.total_pages ?? 1,
          error: null,
        });
      })
      .catch((err: Error) => {
        if (!cancelled) {
          setState((prev) => ({
            ...prev,
            resolvedKey: targetKey,
            error: err.message || t("apiLoadError"),
          }));
        }
      });

    return () => {
      cancelled = true;
    };
  }, [page, query, reloadTick, t]);

  const loading = state.resolvedKey !== currentKey;
  const error = loading ? null : state.error;
  const { foods, total, totalPages } = state;

  return (
    <div className="space-y-6">
      <form
        className="flex flex-col gap-3 sm:flex-row"
        onSubmit={(event) => {
          event.preventDefault();
          setPage(1);
          setQuery(q.trim());
        }}
      >
        <input
          value={q}
          onChange={(event) => setQ(event.target.value)}
          placeholder={t("searchDishesPlaceholder")}
          className="h-12 flex-1 rounded-full border border-border bg-card px-5 text-sm outline-none focus:border-primary"
        />
        <button type="submit" className="h-12 rounded-full bg-primary px-6 font-semibold text-white hover:bg-primary-dark">
          {t("searchButton")}
        </button>
      </form>

      <p className="text-sm text-muted" aria-live="polite">
        {loading ? t("loadingData") : t("productsCount", { count: total })}
      </p>

      {error && (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-error/30 bg-red-50 p-4 text-sm text-error">
          <span>{error}</span>
          <button
            type="button"
            onClick={() => setReloadTick((value) => value + 1)}
            className="rounded-full bg-white px-4 py-1.5 font-semibold text-error ring-1 ring-error/30"
          >
            {t("retry")}
          </button>
        </div>
      )}

      <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5">
        {foods.map((food) => {
          return (
            <Link
              key={food.id}
              href={`/foods/${food.id}`}
              className="group rounded-2xl border border-border bg-card p-2 hover:border-primary hover:shadow-md"
            >
              <div className="aspect-square overflow-hidden rounded-xl bg-white">
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={resolveFoodImage(food)} alt={food.name} className="h-full w-full object-contain p-1" />
              </div>
              <p className="mt-2 line-clamp-2 text-sm font-semibold group-hover:text-primary">{food.name}</p>
              <p className="line-clamp-1 text-xs text-muted">{food.restaurantName}</p>
              <p className="mt-1 text-sm font-bold">{money(food.discountPrice ?? food.price)}</p>
            </Link>
          );
        })}
      </div>

      {totalPages > 1 && (
        <div className="flex items-center justify-center gap-3 pt-2">
          <button
            type="button"
            disabled={page <= 1 || loading}
            onClick={() => setPage((value) => Math.max(1, value - 1))}
            className="h-10 rounded-full border border-border px-4 text-sm font-semibold disabled:opacity-40"
          >
            {t("previous")}
          </button>
          <span className="text-sm text-muted">
            {t("pageOf", { page, total: totalPages })}
          </span>
          <button
            type="button"
            disabled={page >= totalPages || loading}
            onClick={() => setPage((value) => Math.min(totalPages, value + 1))}
            className="h-10 rounded-full border border-border px-4 text-sm font-semibold disabled:opacity-40"
          >
            {t("next")}
          </button>
        </div>
      )}
    </div>
  );
}
