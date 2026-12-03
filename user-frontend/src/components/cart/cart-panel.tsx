"use client";

import { useQuery } from "@tanstack/react-query";
import { Minus, Plus, RefreshCw, Trash2 } from "lucide-react";
import Link from "next/link";
import { FoodPhoto } from "@/components/ui/food-photo";
import { changeQuantity, removeLine } from "@/lib/cart";
import { fetchRestaurant } from "@/services/catalog";
import { resolveFoodImage } from "@/lib/food-images";
import { useT } from "@/hooks";
import { useMoney } from "@/hooks";
import { calculateEstimatedSummary, lineTotal } from "@/lib/pricing";
import { useStore } from "@/hooks";
import { cartStore } from "@/stores/preferences-store";
import type { CartLine, PriceSummary } from "@/types";

export function CartLineRow({ line }: { line: CartLine }) {
  const t = useT();
  const money = useMoney();
  const details = [
    ...line.selections.map((selection) => selection.choiceName),
    ...line.addons.map((addon) => `+ ${addon.name}`),
  ].join(", ");

  return (
    <li className="flex gap-3 py-4">
      <FoodPhoto
        name={line.name}
        imageUrl={line.imageUrl ?? resolveFoodImage({ name: line.name, imageUrl: line.imageUrl })}
        emoji={line.emoji}
        className="h-14 w-14 shrink-0 rounded-xl ring-1 ring-border"
        imgClassName="p-1"
      />
      <div className="min-w-0 flex-1">
        <div className="flex justify-between gap-2">
          <p className="font-semibold leading-snug">{line.name}</p>
          <p className="shrink-0 text-sm font-semibold">{money(lineTotal(line))}</p>
        </div>
        {details && <p className="mt-0.5 text-xs text-muted">{details}</p>}
        {line.note && <p className="mt-0.5 text-xs italic text-muted">“{line.note}”</p>}
        <div className="mt-2 flex items-center gap-1">
          <button
            type="button"
            onClick={() => (line.quantity === 1 ? removeLine(line.key) : changeQuantity(line.key, -1))}
            aria-label={line.quantity === 1 ? t("delete") : t("decreaseQty")}
            className="grid h-9 w-9 place-items-center rounded-full border border-border text-primary hover:border-primary"
          >
            {line.quantity === 1 ? <Trash2 className="h-4 w-4" aria-hidden /> : <Minus className="h-4 w-4" aria-hidden />}
          </button>
          <span className="w-8 text-center text-sm font-bold">{line.quantity}</span>
          <button
            type="button"
            onClick={() => changeQuantity(line.key, 1)}
            aria-label={t("increaseQty")}
            className="grid h-9 w-9 place-items-center rounded-full border border-border text-primary hover:border-primary"
          >
            <Plus className="h-4 w-4" aria-hidden />
          </button>
        </div>
      </div>
    </li>
  );
}

export function SummaryRows({ summary }: { summary: PriceSummary }) {
  const t = useT();
  const money = useMoney();
  const promoDiscount = summary.promotionDiscount ?? 0;
  const tierDiscount = summary.tierDiscount ?? 0;
  const loyaltyDiscount = summary.loyaltyDiscount ?? 0;
  const hasBreakdown = promoDiscount > 0 || tierDiscount > 0 || loyaltyDiscount > 0;
  const otherDiscount = Math.max(0, Math.round((summary.discount - promoDiscount - tierDiscount - loyaltyDiscount) * 100) / 100);

  return (
    <dl className="space-y-2 text-sm">
      <div className="flex justify-between">
        <dt className="text-muted">{t("subtotal")}</dt>
        <dd>{money(summary.subtotal)}</dd>
      </div>
      {summary.discount > 0 && (
        <>
          <div className="flex justify-between text-success">
            <dt>{t("discount")}</dt>
            <dd>−{money(summary.discount)}</dd>
          </div>
          {hasBreakdown && (
            <div className="space-y-1 pl-3 text-xs text-muted">
              {promoDiscount > 0 && (
                <div className="flex justify-between">
                  <dt>{t("promotionDiscountLabel")}</dt>
                  <dd>−{money(promoDiscount)}</dd>
                </div>
              )}
              {tierDiscount > 0 && (
                <div className="flex justify-between">
                  <dt>{t("tierDiscountLabel")}</dt>
                  <dd>−{money(tierDiscount)}</dd>
                </div>
              )}
              {loyaltyDiscount > 0 && (
                <div className="flex justify-between">
                  <dt>{t("loyaltyDiscountLabel")}</dt>
                  <dd>−{money(loyaltyDiscount)}</dd>
                </div>
              )}
              {otherDiscount > 0 && (
                <div className="flex justify-between">
                  <dt>{t("couponDiscountLabel")}</dt>
                  <dd>−{money(otherDiscount)}</dd>
                </div>
              )}
            </div>
          )}
        </>
      )}
      <div className="flex justify-between">
        <dt className="text-muted">{t("deliveryFee")}</dt>
        <dd>{summary.deliveryFee === 0 ? t("free") : money(summary.deliveryFee)}</dd>
      </div>
      <div className="flex justify-between">
        <dt className="text-muted">{t("serviceFee")}</dt>
        <dd>{money(summary.serviceFee)}</dd>
      </div>
      <div className="flex justify-between border-t border-border pt-3 text-base font-bold">
        <dt>{t("total")}</dt>
        <dd>{money(summary.total)}</dd>
      </div>
    </dl>
  );
}

export function CartPanel({ compact = false }: { compact?: boolean }) {
  const t = useT();
  const money = useMoney();
  const cart = useStore(cartStore);

  const restaurantQuery = useQuery({
    queryKey: ["restaurant-detail", cart.restaurantSlug ?? ""],
    queryFn: () => fetchRestaurant(cart.restaurantSlug!).then((res) => res.data),
    enabled: Boolean(cart.restaurantSlug) && cart.lines.length > 0,
    staleTime: 30_000,
  });

  if (!cart.lines.length) {
    return (
      <div className="flex flex-col items-center px-4 py-10 text-center">
        <span className="text-5xl" aria-hidden>
          🛍️
        </span>
        <p className="mt-3 font-display font-bold">{t("emptyCart")}</p>
        <p className="mt-1 text-sm text-muted">{t("emptyCartText")}</p>
      </div>
    );
  }

  const restaurant = restaurantQuery.data;
  const summary = calculateEstimatedSummary(cart.lines, restaurant, "delivery");
  const isOpenNow = restaurant ? (restaurant.currentlyOpen ?? restaurant.isOpen) : true;
  const belowMinimum = Boolean(restaurant && summary.subtotal < restaurant.minimumOrder);

  return (
    <div>
      {restaurant ? (
        <p className="text-sm text-muted">
          {t("fromStore")}{" "}
          <Link href={`/restaurants/${restaurant.slug}`} className="font-semibold text-primary hover:underline">
            {restaurant.name}
          </Link>
        </p>
      ) : restaurantQuery.isError ? (
        <div className="flex items-center justify-between gap-2 rounded-xl bg-red-50 px-3 py-2 text-xs text-error">
          <span>{t("apiLoadError")}</span>
          <button
            type="button"
            onClick={() => void restaurantQuery.refetch()}
            className="inline-flex items-center gap-1 font-semibold underline"
          >
            <RefreshCw className="h-3 w-3" aria-hidden /> {t("retry")}
          </button>
        </div>
      ) : (
        <p className="text-xs text-muted">{t("loadingData")}</p>
      )}

      <ul className={compact ? "max-h-[45vh] divide-y divide-border overflow-y-auto" : "divide-y divide-border"}>
        {cart.lines.map((line) => (
          <CartLineRow key={line.key} line={line} />
        ))}
      </ul>

      <div className="mt-2 border-t border-border pt-4">
        <SummaryRows summary={summary} />
      </div>

      {!isOpenNow && restaurant && (
        <p className="mt-3 rounded-xl bg-red-50 p-3 text-sm text-error">
          {t("closedBanner", { hours: restaurant.openingHours })}
        </p>
      )}

      {belowMinimum && restaurant && (
        <p className="mt-3 rounded-xl bg-amber-50 p-3 text-sm text-warning">
          {t("minimumOrderAddMore", {
            min: money(restaurant.minimumOrder),
            remaining: money(restaurant.minimumOrder - summary.subtotal),
          })}
        </p>
      )}

      <Link
        href="/checkout"
        aria-disabled={belowMinimum || !isOpenNow}
        onClick={(event) => (belowMinimum || !isOpenNow) && event.preventDefault()}
        className={`mt-4 flex h-12 w-full items-center justify-center rounded-full font-semibold ${
          belowMinimum || !isOpenNow
            ? "cursor-not-allowed bg-border text-muted"
            : "bg-primary text-white hover:bg-primary-dark"
        }`}
      >
        {t("checkout")}
      </Link>
    </div>
  );
}
