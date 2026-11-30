"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Banknote, Bike, Check, CreditCard, Footprints, Info, MapPin, QrCode, RefreshCw, Tag, X } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { AddressForm } from "@/components/address/address-form";
import { AuthRequiredCard } from "@/components/auth/auth-required-card";
import { CartLineRow, SummaryRows } from "@/components/cart/cart-panel";
import { useCustomerAuth } from "@/components/providers";
import { EmptyState } from "@/components/ui/empty-state";
import { createAddress, fetchAddresses, formatAddress } from "@/lib/addresses";
import { ApiClientError } from "@/lib/api";
import { clearCart } from "@/lib/cart";
import { fetchRestaurant } from "@/lib/catalog-api";
import { useT, type TranslationKey } from "@/lib/i18n";
import { useMoney } from "@/lib/money";
import { placeCustomerOrder } from "@/lib/orders";
import { calculateEstimatedSummary, previewCustomerOrder, validateCouponCode } from "@/lib/pricing";
import { useStore } from "@/lib/store";
import { cartStore } from "@/lib/stores";
import { cn } from "@/lib/utils";
import type { CouponValidationResult, Fulfilment, PaymentMethod } from "@/types";

const PAYMENT_META: Record<
  PaymentMethod,
  { labelKey: TranslationKey; descKey: TranslationKey; icon: typeof Banknote }
> = {
  cash: { labelKey: "paymentCashLabel", descKey: "paymentCashDesc", icon: Banknote },
  khqr: { labelKey: "paymentKhqrLabel", descKey: "paymentKhqrDesc", icon: QrCode },
  aba: { labelKey: "paymentAbaLabel", descKey: "paymentAbaDesc", icon: CreditCard },
  acleda: { labelKey: "paymentAcledaLabel", descKey: "paymentAcledaDesc", icon: CreditCard },
  wing: { labelKey: "paymentWingLabel", descKey: "paymentWingDesc", icon: CreditCard },
};

function Step({ index, title, children }: { index: number; title: string; children: React.ReactNode }) {
  return (
    <section className="rounded-3xl border border-border bg-card p-5 sm:p-6" aria-labelledby={`step-${index}`}>
      <h2 id={`step-${index}`} className="flex items-center gap-3 font-display text-lg font-bold">
        <span className="grid h-8 w-8 place-items-center rounded-full bg-primary text-sm text-white">{index}</span>
        {title}
      </h2>
      <div className="mt-4">{children}</div>
    </section>
  );
}

export function CheckoutHeading() {
  const t = useT();
  return <h1 className="mb-6 font-display text-3xl font-bold">{t("checkoutTitle")}</h1>;
}

export function CheckoutView() {
  const t = useT();
  const money = useMoney();
  const router = useRouter();
  const queryClient = useQueryClient();
  const cart = useStore(cartStore);
  const { status: authStatus } = useCustomerAuth();

  const [fulfilmentChoice, setFulfilmentChoice] = useState<Fulfilment>("delivery");
  const [paymentChoice, setPaymentChoice] = useState<PaymentMethod>("cash");
  const [chosenAddressId, setChosenAddressId] = useState<string | null>(null);
  const [addingAddress, setAddingAddress] = useState(false);
  const [addressError, setAddressError] = useState<string | null>(null);
  const [couponInput, setCouponInput] = useState("");
  const [appliedCoupon, setAppliedCoupon] = useState<CouponValidationResult | null>(null);
  const [couponErrorMsg, setCouponErrorMsg] = useState<string | null>(null);
  const [validatingCoupon, setValidatingCoupon] = useState(false);
  const [instructions, setInstructions] = useState("");
  const [placing, setPlacing] = useState(false);
  const [submitError, setSubmitError] = useState<string | null>(null);

  const restaurantQuery = useQuery({
    queryKey: ["restaurant-detail", cart.restaurantSlug ?? ""],
    queryFn: () => fetchRestaurant(cart.restaurantSlug!).then((res) => res.data),
    enabled: Boolean(cart.restaurantSlug) && cart.lines.length > 0,
    staleTime: 20_000,
  });

  const addressesQuery = useQuery({
    queryKey: ["customer-addresses"],
    queryFn: fetchAddresses,
    enabled: authStatus === "authenticated",
    staleTime: 30_000,
  });

  const restaurant = restaurantQuery.data;
  const deliveryAllowed = restaurant ? restaurant.deliveryEnabled !== false : true;
  const pickupAllowed = restaurant ? restaurant.pickupEnabled !== false : true;
  const activeFulfilment: Fulfilment =
    fulfilmentChoice === "delivery" && !deliveryAllowed && pickupAllowed
      ? "pickup"
      : fulfilmentChoice === "pickup" && !pickupAllowed && deliveryAllowed
        ? "delivery"
        : fulfilmentChoice;

  const enabledPayments = useMemo<PaymentMethod[]>(() => {
    const raw = restaurant?.paymentMethods ?? ["cash"];
    return raw.length > 0 ? raw : ["cash"];
  }, [restaurant?.paymentMethods]);

  const activePaymentMethod: PaymentMethod = enabledPayments.includes(paymentChoice)
    ? paymentChoice
    : (enabledPayments[0] ?? "cash");

  const cartSignature = useMemo(
    () =>
      JSON.stringify({
        restaurantSlug: cart.restaurantSlug,
        fulfilment: activeFulfilment,
        payment: activePaymentMethod,
        coupon: appliedCoupon?.code ?? null,
        items: cart.lines.map((l) => ({
          id: l.foodId,
          qty: l.quantity,
          sel: l.selections.map((s) => `${s.groupId}:${s.choiceId}`),
          add: l.addons.map((a) => a.id),
          note: l.note,
        })),
      }),
    [cart.restaurantSlug, cart.lines, activeFulfilment, activePaymentMethod, appliedCoupon?.code]
  );

  const [idempotencyState, setIdempotencyState] = useState<{ sig: string; key: string }>(() => ({
    sig: "",
    key: "",
  }));

  const currentIdempotencyKey =
    idempotencyState.sig === cartSignature && idempotencyState.key
      ? idempotencyState.key
      : `${cart.restaurantSlug ?? "order"}-${activeFulfilment}-${cart.lines.length}`;

  const previewQuery = useQuery({
    queryKey: ["customer-order-preview", cartSignature],
    enabled: authStatus === "authenticated" && Boolean(restaurant) && cart.lines.length > 0,
    staleTime: 0,
    retry: false,
    queryFn: async () => {
      try {
        return await previewCustomerOrder({
          restaurantSlug: restaurant!.slug,
          fulfilment: activeFulfilment,
          paymentMethod: activePaymentMethod,
          couponCode: appliedCoupon?.code ?? null,
          lines: cart.lines,
        });
      } catch (err) {
        if (appliedCoupon && err instanceof ApiClientError && err.status === 422) {
          setAppliedCoupon(null);
          setCouponErrorMsg(err.message);
          return await previewCustomerOrder({
            restaurantSlug: restaurant!.slug,
            fulfilment: activeFulfilment,
            paymentMethod: activePaymentMethod,
            couponCode: null,
            lines: cart.lines,
          });
        }
        throw err;
      }
    },
  });

  if (cart.lines.length === 0 || !cart.restaurantSlug) {
    return (
      <EmptyState
        emoji="🧾"
        title={t("emptyCart")}
        text={t("emptyCartText")}
        actionLabel={t("browse")}
        actionHref="/"
      />
    );
  }

  if (authStatus === "loading" || restaurantQuery.isLoading) {
    return (
      <div className="space-y-4">
        <div className="h-52 animate-pulse rounded-3xl bg-border/60" />
        <p className="text-sm text-muted">{t("loadingData")}</p>
      </div>
    );
  }

  if (authStatus !== "authenticated") {
    return <AuthRequiredCard redirectPath="/checkout" descriptionKey="authRequiredCheckoutText" />;
  }

  if (restaurantQuery.isError || !restaurant) {
    return (
      <EmptyState
        emoji="⚠️"
        title={t("apiLoadError")}
        text={restaurantQuery.error instanceof Error ? restaurantQuery.error.message : t("restaurantNotFoundText")}
      >
        <div className="mt-6 flex flex-wrap justify-center gap-3">
          <button
            type="button"
            onClick={() => void restaurantQuery.refetch()}
            className="inline-flex h-11 items-center gap-2 rounded-full bg-primary px-6 text-sm font-semibold text-white"
          >
            <RefreshCw className="h-4 w-4" aria-hidden /> {t("retry")}
          </button>
          <Link href="/" className="inline-flex h-11 items-center rounded-full border border-border px-6 text-sm font-semibold">
            {t("browse")}
          </Link>
        </div>
      </EmptyState>
    );
  }

  const isOpenNow = restaurant.currentlyOpen ?? restaurant.isOpen;
  const addresses = addressesQuery.data ?? [];
  const addressId =
    chosenAddressId && addresses.some((a) => a.id === chosenAddressId)
      ? chosenAddressId
      : (addresses.find((address) => address.isDefault) ?? addresses[0])?.id ?? null;

  const summary =
    previewQuery.data?.summary ??
    calculateEstimatedSummary(cart.lines, restaurant, activeFulfilment, appliedCoupon ?? undefined);
  const belowMinimum =
    previewQuery.data?.belowMinimumOrder ??
    (activeFulfilment === "delivery" && summary.subtotal < restaurant.minimumOrder);
  const needsAddress = activeFulfilment === "delivery" && !addressId;

  const unavailableInCart = cart.lines.some((line) => {
    const food = restaurant.foods.find((f) => f.id === line.foodId);
    return !food || !food.available;
  });

  async function applyCoupon() {
    if (!couponInput.trim() || !restaurant) return;
    setCouponErrorMsg(null);
    setValidatingCoupon(true);
    try {
      const result = await validateCouponCode({
        code: couponInput,
        subtotal: summary.subtotal,
        fulfilment: activeFulfilment,
        restaurantSlug: restaurant.slug,
      });
      setAppliedCoupon(result);
      setCouponInput(result.code);
    } catch (error) {
      setAppliedCoupon(null);
      setCouponErrorMsg(error instanceof ApiClientError ? error.message : t("apiLoadError"));
    } finally {
      setValidatingCoupon(false);
    }
  }

  function removeCoupon() {
    setAppliedCoupon(null);
    setCouponInput("");
    setCouponErrorMsg(null);
  }

  async function submitOrder() {
    if (!restaurant) return;
    setSubmitError(null);

    if (!isOpenNow) {
      setSubmitError(t("checkoutClosedError", { name: restaurant.name }));
      return;
    }
    if (unavailableInCart) {
      setSubmitError(t("checkoutUnavailableItemsError"));
      return;
    }
    if (belowMinimum) {
      setSubmitError(
        t("minimumOrderAddMore", {
          min: money(restaurant.minimumOrder),
          remaining: money(Math.max(restaurant.minimumOrder - summary.subtotal, 0)),
        })
      );
      return;
    }
    if (needsAddress) {
      setSubmitError(t("checkoutAddressError"));
      return;
    }

    const attemptKey =
      idempotencyState.sig === cartSignature && idempotencyState.key
        ? idempotencyState.key
        : typeof crypto !== "undefined" && "randomUUID" in crypto
          ? crypto.randomUUID()
          : `${currentIdempotencyKey}-${Date.now()}`;

    if (idempotencyState.sig !== cartSignature || !idempotencyState.key) {
      setIdempotencyState({ sig: cartSignature, key: attemptKey });
    }

    setPlacing(true);
    try {
      const created = await placeCustomerOrder({
        restaurantSlug: restaurant.slug,
        idempotencyKey: attemptKey,
        fulfilment: activeFulfilment,
        paymentMethod: activePaymentMethod,
        couponCode: appliedCoupon?.code ?? null,
        addressId: activeFulfilment === "delivery" ? addressId : null,
        specialInstructions: instructions,
        lines: cart.lines,
      });

      await queryClient.invalidateQueries({ queryKey: ["customer-orders"] });
      clearCart();
      router.push(`/orders/${encodeURIComponent(created.number)}?placed=1`);
    } catch (error) {
      setSubmitError(error instanceof ApiClientError ? error.message : t("apiLoadError"));
    } finally {
      setPlacing(false);
    }
  }

  const labelDisplay = (label: "Home" | "Work" | "Other") =>
    label === "Home" ? t("labelHome") : label === "Work" ? t("labelWork") : t("labelOther");

  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_380px]">
      <div className="space-y-5">
        <Step index={1} title={t("stepFulfilment")}>
          <div className="grid gap-3 sm:grid-cols-2">
            {(
              [
                {
                  id: "delivery" as const,
                  enabled: deliveryAllowed,
                  label: t("delivery"),
                  text: deliveryAllowed
                    ? `${restaurant.deliveryMinutes} ${t("min")} · ${
                        restaurant.deliveryFee === 0 ? t("free") : money(restaurant.deliveryFee)
                      }`
                    : t("deliveryUnavailable"),
                  icon: Bike,
                },
                {
                  id: "pickup" as const,
                  enabled: pickupAllowed,
                  label: t("pickup"),
                  text: !pickupAllowed
                    ? t("pickupUnavailable")
                    : restaurant.pickupDiscountPercent
                      ? t("savePercentStore", {
                          percent: restaurant.pickupDiscountPercent,
                          address: restaurant.address,
                        })
                      : restaurant.address,
                  icon: Footprints,
                },
              ] as const
            ).map((option) => (
              <label
                key={option.id}
                className={cn(
                  "flex items-start gap-3 rounded-2xl border p-4",
                  !option.enabled
                    ? "cursor-not-allowed border-border opacity-55"
                    : activeFulfilment === option.id
                      ? "cursor-pointer border-primary bg-primary-soft"
                      : "cursor-pointer border-border hover:border-primary"
                )}
              >
                <input
                  type="radio"
                  name="fulfilment"
                  disabled={!option.enabled}
                  checked={activeFulfilment === option.id}
                  onChange={() => setFulfilmentChoice(option.id)}
                  className="mt-1 h-5 w-5 accent-[var(--primary)]"
                />
                <span>
                  <span className="flex items-center gap-2 font-semibold">
                    <option.icon className="h-4 w-4 text-primary" aria-hidden /> {option.label}
                  </span>
                  <span className="mt-0.5 block text-sm text-muted">{option.text}</span>
                </span>
              </label>
            ))}
          </div>
        </Step>

        {activeFulfilment === "delivery" && (
          <Step index={2} title={t("stepAddress")}>
            {addressesQuery.isLoading ? (
              <p className="text-sm text-muted">{t("loadingData")}</p>
            ) : addingAddress || addresses.length === 0 ? (
              <AddressForm
                submitLabel={t("useThisAddressBtn")}
                errorMessage={addressError}
                onCancel={addresses.length ? () => setAddingAddress(false) : undefined}
                onSubmit={async (values) => {
                  setAddressError(null);
                  try {
                    const saved = await createAddress(values);
                    await queryClient.invalidateQueries({ queryKey: ["customer-addresses"] });
                    setChosenAddressId(saved.id);
                    setAddingAddress(false);
                  } catch (error) {
                    setAddressError(error instanceof ApiClientError ? error.message : t("apiLoadError"));
                  }
                }}
              />
            ) : (
              <div className="space-y-3">
                {addresses.map((item) => (
                  <label
                    key={item.id}
                    className={cn(
                      "flex cursor-pointer items-start gap-3 rounded-2xl border p-4",
                      addressId === item.id ? "border-primary bg-primary-soft" : "border-border hover:border-primary"
                    )}
                  >
                    <input
                      type="radio"
                      name="address"
                      checked={addressId === item.id}
                      onChange={() => setChosenAddressId(item.id)}
                      className="mt-1 h-5 w-5 accent-[var(--primary)]"
                    />
                    <span className="text-sm">
                      <span className="flex items-center gap-2 font-semibold">
                        <MapPin className="h-4 w-4 text-primary" aria-hidden /> {labelDisplay(item.label)}
                        {item.isDefault && (
                          <span className="rounded-full bg-white px-2 py-0.5 text-[11px] text-primary">
                            {t("defaultBadge")}
                          </span>
                        )}
                      </span>
                      <span className="mt-1 block text-muted">{formatAddress(item)}</span>
                      <span className="block text-muted">
                        {item.recipientName} · {item.phone}
                      </span>
                    </span>
                  </label>
                ))}
                <button
                  type="button"
                  onClick={() => {
                    setAddressError(null);
                    setAddingAddress(true);
                  }}
                  className="text-sm font-semibold text-primary hover:underline"
                >
                  {t("addNewAddressOption")}
                </button>
              </div>
            )}
          </Step>
        )}

        <Step index={activeFulfilment === "delivery" ? 3 : 2} title={t("stepItemsFrom", { name: restaurant.name })}>
          <ul className="divide-y divide-border">
            {cart.lines.map((line) => (
              <CartLineRow key={line.key} line={line} />
            ))}
          </ul>
          {unavailableInCart && (
            <p className="mt-3 rounded-xl bg-red-50 p-3 text-sm text-error">
              {t("checkoutUnavailableItemsError")}
            </p>
          )}
          <label className="mt-4 block">
            <span className="text-sm font-semibold">{t("storeNoteLabel")}</span>
            <textarea
              value={instructions}
              onChange={(event) => setInstructions(event.target.value.slice(0, 300))}
              rows={2}
              placeholder={t("storeNotePlaceholder")}
              className="mt-1 w-full rounded-xl border border-border p-3 text-sm outline-none focus:border-primary"
            />
          </label>
        </Step>

        <Step index={activeFulfilment === "delivery" ? 4 : 3} title={t("stepPayment")}>
          <div className="space-y-3">
            {enabledPayments.map((methodId) => {
              const meta = PAYMENT_META[methodId];
              const Icon = meta.icon;
              return (
                <label
                  key={methodId}
                  className={cn(
                    "flex cursor-pointer items-center gap-3 rounded-2xl border p-4",
                    activePaymentMethod === methodId ? "border-primary bg-primary-soft" : "border-border hover:border-primary"
                  )}
                >
                  <input
                    type="radio"
                    name="payment"
                    checked={activePaymentMethod === methodId}
                    onChange={() => setPaymentChoice(methodId)}
                    className="h-5 w-5 accent-[var(--primary)]"
                  />
                  <Icon className="h-5 w-5 text-primary" aria-hidden />
                  <span className="flex-1 text-sm">
                    <span className="block font-semibold">{t(meta.labelKey)}</span>
                    <span className="text-muted">{t(meta.descKey)}</span>
                  </span>
                </label>
              );
            })}
          </div>
          {activePaymentMethod !== "cash" && (
            <p className="mt-3 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-xs text-warning">
              <Info className="mt-0.5 h-4 w-4 shrink-0" aria-hidden />
              <span>{t("digitalPendingNote")}</span>
            </p>
          )}
        </Step>
      </div>

      <aside className="lg:sticky lg:top-28 lg:self-start">
        <div className="rounded-3xl border border-border bg-card p-5 sm:p-6">
          <h2 className="font-display text-lg font-bold">{t("orderSummary")}</h2>

          {restaurant.acceptsVouchers && (
            <div className="mt-4">
              <label htmlFor="coupon" className="text-sm font-semibold">
                {t("voucherCode")}
              </label>
              <div className="mt-1 flex gap-2">
                <div className="relative flex-1">
                  <Tag className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-muted" aria-hidden />
                  <input
                    id="coupon"
                    value={couponInput}
                    disabled={Boolean(appliedCoupon)}
                    onChange={(event) => setCouponInput(event.target.value.toUpperCase())}
                    placeholder={t("voucherPlaceholder")}
                    className="h-10 w-full rounded-full border border-border pl-9 pr-3 text-sm uppercase outline-none focus:border-primary disabled:bg-background"
                  />
                </div>
                {appliedCoupon ? (
                  <button
                    type="button"
                    onClick={removeCoupon}
                    className="inline-flex h-10 items-center gap-1 rounded-full border border-border px-4 text-sm font-semibold text-error hover:border-error"
                  >
                    <X className="h-3.5 w-3.5" aria-hidden /> {t("removeVoucher")}
                  </button>
                ) : (
                  <button
                    type="button"
                    onClick={() => void applyCoupon()}
                    disabled={!couponInput.trim() || validatingCoupon}
                    className="h-10 rounded-full bg-primary px-4 text-sm font-semibold text-white disabled:opacity-50"
                  >
                    {validatingCoupon ? t("validatingVoucher") : t("applyVoucher")}
                  </button>
                )}
              </div>
              {appliedCoupon && (
                <p className="mt-2 flex items-center gap-1 text-xs text-success" role="status">
                  <Check className="h-3.5 w-3.5" aria-hidden />{" "}
                  {t("voucherAppliedSummary", { code: appliedCoupon.code })}
                </p>
              )}
              {couponErrorMsg && (
                <p className="mt-2 text-xs text-error" role="alert">
                  {couponErrorMsg}
                </p>
              )}
            </div>
          )}

          <div className="mt-5 border-t border-border pt-4">
            {previewQuery.isFetching && (
              <p className="mb-2 text-xs text-muted">{t("calculatingTotals")}</p>
            )}
            <SummaryRows summary={summary} />
          </div>

          {!isOpenNow && (
            <p className="mt-4 rounded-xl bg-red-50 p-3 text-sm text-error">
              {t("checkoutClosedError", { name: restaurant.name })}
            </p>
          )}

          {belowMinimum && (
            <p className="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-warning">
              {t("minimumOrderAddMore", {
                min: money(restaurant.minimumOrder),
                remaining: money(Math.max(restaurant.minimumOrder - summary.subtotal, 0)),
              })}
            </p>
          )}

          {submitError && (
            <p className="mt-4 rounded-xl bg-red-50 p-3 text-sm text-error" role="alert">
              {submitError}
            </p>
          )}

          <button
            type="button"
            onClick={() => void submitOrder()}
            disabled={
              placing ||
              previewQuery.isFetching ||
              belowMinimum ||
              needsAddress ||
              unavailableInCart ||
              !isOpenNow
            }
            className="mt-5 h-12 w-full rounded-full bg-primary font-semibold text-white hover:bg-primary-dark disabled:cursor-not-allowed disabled:bg-border disabled:text-muted"
          >
            {placing ? t("placingOrderBtn") : t("placeOrderBtn", { total: money(summary.total) })}
          </button>

          <p className="mt-3 text-center text-xs text-muted">{t("serverPricingNote")}</p>
          <Link href="/cart" className="mt-3 block text-center text-sm font-semibold text-primary hover:underline">
            {t("editCart")}
          </Link>
        </div>
      </aside>
    </div>
  );
}
