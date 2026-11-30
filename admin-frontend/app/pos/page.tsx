"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  AlertCircle,
  CheckCircle2,
  Clock,
  Minus,
  Plus,
  Printer,
  Search,
  ShoppingBag,
  Tag,
  Trash2,
  X,
} from "lucide-react";
import Link from "next/link";
import { useMemo, useState } from "react";
import { AdminShell } from "@/components/layout/admin-shell";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton, StatusBadge } from "@/components/ui/state-views";
import { API_BASE_URL, api } from "@/lib/api";
import { useAuthSession } from "@/lib/auth";
import { useLanguage } from "@/lib/i18n";
import { orderStatusLabelKey, paymentMethodLabelKey, paymentStatusLabelKey } from "@/lib/labels";
import { cn, formatDateTime, formatKhr, formatUsd, resolveMediaUrl } from "@/lib/utils";
import type {
  AdminFood,
  AdminOrder,
  AdminShop,
  CouponValidationResult,
  PaymentMethod,
  PosQuote,
} from "@/types";

type CartLine = {
  key: string;
  food: AdminFood;
  quantity: number;
  selections: Array<{ group_id: string; groupName: string; choice_id: string; choiceName: string; priceDelta: number }>;
  addon_ids: string[];
  addonNames: string[];
  unitPrice: number;
  note: string;
};

export default function PosPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();
  const enabled = Boolean(session.token);

  const [selectedCategory, setSelectedCategory] = useState<string>("");
  const [searchQuery, setSearchQuery] = useState("");
  const [cart, setCart] = useState<CartLine[]>([]);
  const [fulfilment, setFulfilment] = useState<"pickup" | "delivery">("pickup");
  const [customerName, setCustomerName] = useState("");
  const [customerPhone, setCustomerPhone] = useState("");
  const [deliveryStreet, setDeliveryStreet] = useState("");
  const [deliveryDistrict, setDeliveryDistrict] = useState("Phnom Penh");

  const [couponInput, setCouponInput] = useState("");
  const [appliedCoupon, setAppliedCoupon] = useState<string | null>(null);
  const [couponFeedback, setCouponFeedback] = useState<{ kind: "success" | "error"; message: string } | null>(null);

  const [notes, setNotes] = useState("");
  const [paymentMethod, setPaymentMethod] = useState<PaymentMethod>("cash");
  const [cashReceived, setCashReceived] = useState("");
  const [completeNow, setCompleteNow] = useState(true);
  const [submitGuardError, setSubmitGuardError] = useState<string | null>(null);

  const [customizingFood, setCustomizingFood] = useState<AdminFood | null>(null);
  const [draftSelections, setDraftSelections] = useState<Record<string, string>>({});
  const [draftAddons, setDraftAddons] = useState<string[]>([]);
  const [draftNote, setDraftNote] = useState("");
  const [receiptOrder, setReceiptOrder] = useState<AdminOrder | null>(null);

  const isDigitalMethod = paymentMethod !== "cash";

  const shopQuery = useQuery({
    queryKey: ["public-shop-menu"],
    queryFn: async () => {
      const res = await api.get<AdminShop & { foods: AdminFood[]; menuCategories: string[] }>("/shop");
      return res.data;
    },
    enabled,
  });

  const recentPosQuery = useQuery({
    queryKey: ["pos-recent-orders"],
    queryFn: async () => {
      const res = await api.get<AdminOrder[]>("/pos/orders?channel=pos&per_page=6");
      return res.data;
    },
    enabled,
  });

  const cartPayloadItems = useMemo(
    () =>
      cart.map((line) => ({
        food_id: line.food.id,
        quantity: line.quantity,
        selections: line.selections.map((s) => ({
          group_id: s.group_id,
          choice_id: s.choice_id,
        })),
        addon_ids: line.addon_ids,
        note: line.note || undefined,
      })),
    [cart]
  );

  const deliveryAddressPayload = useMemo(
    () =>
      fulfilment === "delivery"
        ? {
            recipientName: customerName.trim() || t("pos.walkInDefault"),
            phone: customerPhone.trim() || undefined,
            city: "Phnom Penh",
            district: deliveryDistrict.trim() || "Phnom Penh",
            street: deliveryStreet.trim() || "Counter Delivery",
          }
        : undefined,
    [fulfilment, customerName, customerPhone, deliveryDistrict, deliveryStreet, t]
  );

  const quoteQuery = useQuery({
    queryKey: [
      "pos-quote",
      {
        items: cartPayloadItems,
        fulfilment,
        paymentMethod,
        couponCode: appliedCoupon,
        address: deliveryAddressPayload,
      },
    ],
    queryFn: async () => {
      try {
        const res = await api.post<PosQuote>("/pos/orders/preview", {
          fulfilment,
          payment_method: paymentMethod,
          coupon_code: appliedCoupon || undefined,
          address: deliveryAddressPayload,
          items: cartPayloadItems,
        });
        return res.data;
      } catch (err) {
        if (appliedCoupon) {
          const message = err instanceof Error ? err.message : t("common.errorTitle");
          setAppliedCoupon(null);
          setCouponFeedback({ kind: "error", message });
          const fallback = await api.post<PosQuote>("/pos/orders/preview", {
            fulfilment,
            payment_method: paymentMethod,
            address: deliveryAddressPayload,
            items: cartPayloadItems,
          });
          return fallback.data;
        }
        throw err;
      }
    },
    enabled: enabled && cart.length > 0,
    retry: 0,
  });

  const applyCouponMutation = useMutation({
    mutationFn: async (codeToValidate: string) => {
      const subtotalValue =
        Math.round(cart.reduce((sum, line) => sum + line.unitPrice * line.quantity, 0) * 100) / 100;
      const params = new URLSearchParams({
        code: codeToValidate,
        subtotal: String(subtotalValue),
        channel: "pos",
        fulfilment,
      });
      return api.get<CouponValidationResult>(`/coupons/validate?${params.toString()}`);
    },
    onSuccess: (res) => {
      setAppliedCoupon(res.data.code);
      setCouponInput(res.data.code);
      setCouponFeedback({
        kind: "success",
        message: `${t("pos.couponApplied")}: ${res.data.code} (−${formatUsd(res.data.estimatedDiscount)})`,
      });
      setSubmitGuardError(null);
    },
    onError: (err) => {
      setAppliedCoupon(null);
      setCouponFeedback({
        kind: "error",
        message: err instanceof Error ? err.message : t("common.errorTitle"),
      });
    },
  });

  const createSaleMutation = useMutation({
    mutationFn: async () => {
      const idempotencyKey = `pos-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
      const isCash = paymentMethod === "cash";
      const parsedPaid = isCash && cashReceived.trim() !== "" ? Number(cashReceived) : undefined;

      return api.post<AdminOrder>("/pos/orders", {
        idempotency_key: idempotencyKey,
        fulfilment,
        payment_method: paymentMethod,
        customer_name: customerName.trim() || undefined,
        customer_phone: customerPhone.trim() || undefined,
        coupon_code: appliedCoupon || undefined,
        special_instructions: notes.trim() || undefined,
        address: deliveryAddressPayload,
        paid_amount: parsedPaid,
        complete_immediately: isCash ? completeNow && parsedPaid !== undefined : false,
        items: cartPayloadItems,
      });
    },
    onSuccess: async (res) => {
      setReceiptOrder(res.data);
      setCart([]);
      setCustomerName("");
      setCustomerPhone("");
      setDeliveryStreet("");
      setCouponInput("");
      setAppliedCoupon(null);
      setCouponFeedback(null);
      setNotes("");
      setCashReceived("");
      setSubmitGuardError(null);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["pos-recent-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
  });

  const shop = shopQuery.data;
  const foods = shop?.foods ?? [];
  const categories = shop?.menuCategories ?? [];
  const paymentMethods = shop?.paymentMethods?.length
    ? shop.paymentMethods
    : (["cash"] as PaymentMethod[]);
  const khrRate = quoteQuery.data?.exchangeRate ?? shop?.exchangeRate ?? 4100;

  const filteredFoods = foods.filter((f) => {
    if (!f.available) return false;
    if (selectedCategory && f.category !== selectedCategory) return false;
    if (searchQuery.trim()) {
      const q = searchQuery.trim().toLowerCase();
      return (
        f.name.toLowerCase().includes(q) ||
        (f.sku && f.sku.toLowerCase().includes(q))
      );
    }
    return true;
  });

  function openOrAddFood(food: AdminFood) {
    if (food.optionGroups.length === 0 && food.addons.length === 0) {
      appendToCart(food, [], [], "");
      return;
    }

    const defaults: Record<string, string> = {};
    food.optionGroups.forEach((g) => {
      if (g.choices[0]) defaults[g.id] = g.choices[0].id;
    });
    setDraftSelections(defaults);
    setDraftAddons([]);
    setDraftNote("");
    setCustomizingFood(food);
  }

  function appendToCart(
    food: AdminFood,
    selections: CartLine["selections"],
    addonIds: string[],
    note: string
  ) {
    const base = food.discountPrice ?? food.price;
    const optDelta = selections.reduce((sum, s) => sum + s.priceDelta, 0);
    const chosenAddons = food.addons.filter((a) => addonIds.includes(a.id));
    const addonTotal = chosenAddons.reduce((sum, a) => sum + a.price, 0);
    const unitPrice = Math.round((base + optDelta + addonTotal) * 100) / 100;

    const key = JSON.stringify({
      id: food.id,
      sel: selections.map((s) => `${s.group_id}:${s.choice_id}`).sort(),
      add: [...addonIds].sort(),
      note: note.trim(),
    });

    setCart((prev) => {
      const existing = prev.find((l) => l.key === key);
      if (existing) {
        return prev.map((l) =>
          l.key === key ? { ...l, quantity: l.quantity + 1 } : l
        );
      }
      return [
        ...prev,
        {
          key,
          food,
          quantity: 1,
          selections,
          addon_ids: addonIds,
          addonNames: chosenAddons.map((a) => a.name),
          unitPrice,
          note: note.trim(),
        },
      ];
    });
  }

  function confirmCustomization() {
    if (!customizingFood) return;
    const selections: CartLine["selections"] = [];
    for (const group of customizingFood.optionGroups) {
      const choiceId = draftSelections[group.id];
      const choice = group.choices.find((c) => c.id === choiceId);
      if (group.required !== false && !choice) {
        return;
      }
      if (choice) {
        selections.push({
          group_id: group.id,
          groupName: group.name,
          choice_id: choice.id,
          choiceName: choice.name,
          priceDelta: choice.priceDelta,
        });
      }
    }
    appendToCart(customizingFood, selections, draftAddons, draftNote);
    setCustomizingFood(null);
  }

  function adjustQty(key: string, delta: number) {
    setCart((prev) =>
      prev
        .map((line) =>
          line.key === key ? { ...line, quantity: line.quantity + delta } : line
        )
        .filter((line) => line.quantity > 0)
    );
  }

  function removeCoupon() {
    setAppliedCoupon(null);
    setCouponInput("");
    setCouponFeedback(null);
    setSubmitGuardError(null);
  }

  function handleApplyCoupon() {
    const trimmed = couponInput.trim().toUpperCase();
    if (!trimmed) {
      removeCoupon();
      return;
    }
    applyCouponMutation.mutate(trimmed);
  }

  const localSubtotal =
    Math.round(cart.reduce((sum, line) => sum + line.unitPrice * line.quantity, 0) * 100) / 100;
  const quoteSummary = quoteQuery.data?.summary;
  const displaySubtotal = quoteSummary?.subtotal ?? localSubtotal;
  const displayDiscount = quoteSummary?.discount ?? 0;
  const displayDeliveryFee = quoteSummary?.deliveryFee ?? 0;
  const displayServiceFee = quoteSummary?.serviceFee ?? 0;
  const estimatedTotal = quoteSummary?.total ?? localSubtotal;

  const parsedCash = Number(cashReceived || 0);
  const changeDue =
    paymentMethod === "cash" && cashReceived.trim() !== "" && parsedCash >= estimatedTotal
      ? Math.round((parsedCash - estimatedTotal) * 100) / 100
      : 0;

  function handleSubmitOrder() {
    setSubmitGuardError(null);

    if (couponInput.trim() !== "" && couponInput.trim().toUpperCase() !== (appliedCoupon ?? "")) {
      setSubmitGuardError(t("pos.couponUnappliedWarning"));
      return;
    }

    if (paymentMethod === "cash" && completeNow) {
      if (cashReceived.trim() === "" || Number.isNaN(parsedCash) || parsedCash < estimatedTotal) {
        setSubmitGuardError(t("pos.cashRequiredForComplete"));
        return;
      }
    }

    createSaleMutation.mutate();
  }

  const missingRequiredDraft = customizingFood
    ? customizingFood.optionGroups.some(
        (g) => g.required !== false && !g.choices.some((c) => c.id === draftSelections[g.id])
      )
    : false;

  return (
    <AdminShell title={t("pos.title")} subtitle={t("pos.subtitle")}>
      {shopQuery.isLoading ? (
        <LoadingSkeleton rows={5} />
      ) : shopQuery.isError ? (
        <ErrorState
          message={shopQuery.error?.message}
          onRetry={() => void shopQuery.refetch()}
        />
      ) : shop && !shop.posEnabled ? (
        <EmptyState
          title={`${t("pos.disabledTitle")} — ${t("pos.disabledDesc")}`}
        />
      ) : (
        <div className="space-y-6">
          <div className="grid gap-6 lg:grid-cols-[1fr_400px]">
            {/* Product Grid */}
            <div className="space-y-4">
              <div className="flex flex-col gap-3 rounded-[var(--radius)] border border-border bg-card p-4">
                <div className="relative">
                  <Search
                    className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-muted"
                    aria-hidden
                  />
                  <input
                    type="search"
                    value={searchQuery}
                    onChange={(e) => setSearchQuery(e.target.value)}
                    placeholder={t("pos.searchPlaceholder")}
                    className="h-10 w-full rounded-xl border border-border bg-background pl-9 pr-3 text-sm outline-none focus:border-primary focus:bg-card"
                  />
                </div>

                <div className="flex flex-wrap gap-1.5">
                  <button
                    type="button"
                    onClick={() => setSelectedCategory("")}
                    className={cn(
                      "cursor-pointer rounded-full px-3 py-1.5 text-xs font-semibold transition-colors",
                      selectedCategory === ""
                        ? "bg-primary text-white"
                        : "bg-background text-muted hover:text-foreground"
                    )}
                  >
                    {t("common.all")}
                  </button>
                  {categories.map((cat) => (
                    <button
                      key={cat}
                      type="button"
                      onClick={() => setSelectedCategory(cat)}
                      className={cn(
                        "cursor-pointer rounded-full px-3 py-1.5 text-xs font-semibold transition-colors",
                        selectedCategory === cat
                          ? "bg-primary text-white"
                          : "bg-background text-muted hover:text-foreground"
                      )}
                    >
                      {cat}
                    </button>
                  ))}
                </div>
              </div>

              {filteredFoods.length === 0 ? (
                <EmptyState title={t("foods.empty")} />
              ) : (
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                  {filteredFoods.map((food) => {
                    const img = resolveMediaUrl(food.imageUrl, API_BASE_URL);
                    const effectivePrice = food.discountPrice ?? food.price;

                    return (
                      <button
                        key={food.id}
                        type="button"
                        onClick={() => openOrAddFood(food)}
                        className="group flex cursor-pointer items-center gap-3 rounded-[var(--radius)] border border-border bg-card p-3 text-left transition-colors hover:border-primary"
                      >
                        {img ? (
                          // eslint-disable-next-line @next/next/no-img-element
                          <img
                            src={img}
                            alt={food.name}
                            className="h-16 w-16 shrink-0 rounded-xl border border-border object-cover"
                          />
                        ) : (
                          <div className="grid h-16 w-16 shrink-0 place-items-center rounded-xl bg-primary-soft text-2xl">
                            {food.emoji ?? "🍲"}
                          </div>
                        )}
                        <div className="min-w-0 flex-1">
                          <p className="line-clamp-2 text-sm font-bold text-foreground group-hover:text-primary">
                            {food.name}
                          </p>
                          <p className="mt-0.5 text-[11px] text-muted">
                            {food.sku ?? food.category}
                          </p>
                          <div className="mt-1 flex items-baseline gap-1.5">
                            <span className="text-sm font-bold text-primary">
                              {formatUsd(effectivePrice)}
                            </span>
                            {food.discountPrice !== null && (
                              <span className="text-xs text-muted line-through">
                                {formatUsd(food.price)}
                              </span>
                            )}
                          </div>
                        </div>
                      </button>
                    );
                  })}
                </div>
              )}
            </div>

            {/* POS Cart */}
            <aside className="flex flex-col rounded-[var(--radius)] border border-border bg-card p-4 lg:sticky lg:top-20 lg:max-h-[calc(100vh-6rem)]">
              <div className="flex items-center justify-between border-b border-border pb-3">
                <div className="flex items-center gap-2">
                  <ShoppingBag className="h-4 w-4 text-primary" aria-hidden />
                  <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                    {t("pos.cartTitle")}
                  </h2>
                </div>
                {cart.length > 0 && (
                  <button
                    type="button"
                    onClick={() => {
                      setCart([]);
                      removeCoupon();
                    }}
                    className="cursor-pointer text-xs font-semibold text-error hover:underline"
                    aria-label={t("common.delete")}
                  >
                    <Trash2 className="h-3.5 w-3.5" aria-hidden />
                  </button>
                )}
              </div>

              <div className="my-3 flex-1 space-y-2.5 overflow-y-auto">
                {cart.length === 0 ? (
                  <p className="py-8 text-center text-xs text-muted">
                    {t("pos.cartEmpty")}
                  </p>
                ) : (
                  cart.map((line) => (
                    <div
                      key={line.key}
                      className="rounded-xl border border-border bg-background/70 p-2.5 text-xs"
                    >
                      <div className="flex items-start justify-between gap-2">
                        <div className="min-w-0">
                          <p className="font-bold text-foreground">{line.food.name}</p>
                          {(line.selections.length > 0 || line.addonNames.length > 0 || line.note) && (
                            <p className="mt-0.5 text-[11px] text-muted">
                              {[
                                ...line.selections.map((s) => s.choiceName),
                                ...line.addonNames.map((n) => `+ ${n}`),
                                line.note,
                              ]
                                .filter(Boolean)
                                .join(" · ")}
                            </p>
                          )}
                        </div>
                        <span className="shrink-0 font-bold text-foreground">
                          {formatUsd(line.unitPrice * line.quantity)}
                        </span>
                      </div>
                      <div className="mt-2 flex items-center gap-1.5">
                        <button
                          type="button"
                          onClick={() => adjustQty(line.key, -1)}
                          className="grid h-7 w-7 cursor-pointer place-items-center rounded-lg border border-border bg-card"
                        >
                          <Minus className="h-3.5 w-3.5" aria-hidden />
                        </button>
                        <span className="w-6 text-center font-bold">{line.quantity}</span>
                        <button
                          type="button"
                          onClick={() => adjustQty(line.key, 1)}
                          className="grid h-7 w-7 cursor-pointer place-items-center rounded-lg border border-border bg-card"
                        >
                          <Plus className="h-3.5 w-3.5" aria-hidden />
                        </button>
                      </div>
                    </div>
                  ))
                )}
              </div>

              <div className="space-y-3 border-t border-border pt-3 text-xs">
                {/* Explicit Fulfilment Mode */}
                <div>
                  <span className="mb-1.5 block font-semibold text-muted">
                    {t("pos.fulfilmentLabel")}
                  </span>
                  <div className="grid grid-cols-2 gap-1.5">
                    {(
                      [
                        { id: "pickup", label: t("pos.counterPickup") },
                        { id: "delivery", label: t("pos.deliveryOption") },
                      ] as const
                    ).map((opt) => (
                      <button
                        key={opt.id}
                        type="button"
                        onClick={() => setFulfilment(opt.id)}
                        className={cn(
                          "cursor-pointer rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition-colors",
                          fulfilment === opt.id
                            ? "border-primary bg-primary text-white"
                            : "border-border bg-background text-muted hover:text-foreground"
                        )}
                      >
                        {opt.label}
                      </button>
                    ))}
                  </div>
                </div>

                <div className="grid grid-cols-2 gap-2">
                  <input
                    placeholder={t("pos.customerName")}
                    value={customerName}
                    onChange={(e) => setCustomerName(e.target.value)}
                    className="h-9 rounded-lg border border-border bg-background px-2.5 outline-none focus:border-primary"
                  />
                  <input
                    placeholder={t("pos.customerPhone")}
                    value={customerPhone}
                    onChange={(e) => setCustomerPhone(e.target.value)}
                    className="h-9 rounded-lg border border-border bg-background px-2.5 outline-none focus:border-primary"
                  />
                </div>

                {fulfilment === "delivery" && (
                  <div className="grid grid-cols-2 gap-2">
                    <input
                      placeholder={t("pos.deliveryStreet")}
                      value={deliveryStreet}
                      onChange={(e) => setDeliveryStreet(e.target.value)}
                      className="h-9 rounded-lg border border-border bg-background px-2.5 outline-none focus:border-primary"
                    />
                    <input
                      placeholder={t("pos.deliveryDistrict")}
                      value={deliveryDistrict}
                      onChange={(e) => setDeliveryDistrict(e.target.value)}
                      className="h-9 rounded-lg border border-border bg-background px-2.5 outline-none focus:border-primary"
                    />
                  </div>
                )}

                {/* Real Coupon Validation */}
                <div className="space-y-1.5">
                  <div className="flex gap-1.5">
                    <div className="relative flex-1">
                      <Tag
                        className="pointer-events-none absolute left-2.5 top-2.5 h-3.5 w-3.5 text-muted"
                        aria-hidden
                      />
                      <input
                        placeholder={t("pos.couponPlaceholder")}
                        value={couponInput}
                        onChange={(e) => {
                          setCouponInput(e.target.value.toUpperCase());
                          setSubmitGuardError(null);
                        }}
                        className="h-9 w-full rounded-lg border border-border bg-background pl-8 pr-2.5 font-mono uppercase outline-none focus:border-primary"
                      />
                    </div>
                    <Button
                      type="button"
                      size="sm"
                      variant="outline"
                      disabled={cart.length === 0 || !couponInput.trim() || applyCouponMutation.isPending}
                      onClick={handleApplyCoupon}
                      className="h-9"
                    >
                      {t("pos.applyCoupon")}
                    </Button>
                    {appliedCoupon && (
                      <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={removeCoupon}
                        aria-label={t("pos.removeCoupon")}
                        className="h-9 px-2 text-error"
                      >
                        <X className="h-3.5 w-3.5" aria-hidden />
                      </Button>
                    )}
                  </div>
                  {couponFeedback && (
                    <p
                      role="status"
                      className={cn(
                        "text-[11px] font-medium",
                        couponFeedback.kind === "success" ? "text-success" : "text-error"
                      )}
                    >
                      {couponFeedback.message}
                    </p>
                  )}
                </div>

                <input
                  placeholder={t("pos.notesPlaceholder")}
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  className="h-9 w-full rounded-lg border border-border bg-background px-2.5 outline-none focus:border-primary"
                />

                <div>
                  <span className="mb-1.5 block font-semibold text-muted">
                    {t("pos.paymentMethod")}
                  </span>
                  <div className="flex flex-wrap gap-1.5">
                    {paymentMethods.map((method) => (
                      <button
                        key={method}
                        type="button"
                        onClick={() => {
                          setPaymentMethod(method);
                          setSubmitGuardError(null);
                          if (method !== "cash") {
                            setCompleteNow(false);
                          }
                        }}
                        className={cn(
                          "cursor-pointer rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition-colors",
                          paymentMethod === method
                            ? "border-primary bg-primary text-white"
                            : "border-border bg-background text-muted hover:text-foreground"
                        )}
                      >
                        {t(paymentMethodLabelKey(method))}
                      </button>
                    ))}
                  </div>
                </div>

                {isDigitalMethod ? (
                  <div className="flex items-start gap-2 rounded-lg border border-warning/30 bg-warning/10 p-2.5 text-[11px] font-medium text-warning">
                    <Clock className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden />
                    <span>{t("pos.digitalPendingNotice")}</span>
                  </div>
                ) : (
                  <>
                    <div className="grid grid-cols-2 gap-2">
                      <label className="block">
                        <div className="mb-1 flex items-center justify-between">
                          <span className="font-semibold text-muted">
                            {t("pos.cashReceived")}
                          </span>
                          {cart.length > 0 && (
                            <button
                              type="button"
                              onClick={() => {
                                setCashReceived(estimatedTotal.toFixed(2));
                                setSubmitGuardError(null);
                              }}
                              className="cursor-pointer font-semibold text-primary hover:underline"
                            >
                              {t("pos.exactCash")}
                            </button>
                          )}
                        </div>
                        <input
                          type="number"
                          step="0.01"
                          min="0"
                          value={cashReceived}
                          onChange={(e) => {
                            setCashReceived(e.target.value);
                            setSubmitGuardError(null);
                          }}
                          className="h-9 w-full rounded-lg border border-border bg-background px-2.5 outline-none focus:border-primary"
                        />
                      </label>
                      <div className="rounded-lg border border-border bg-background px-2.5 py-1.5">
                        <span className="block text-[11px] text-muted">{t("pos.changeDue")}</span>
                        <span className="text-sm font-bold text-success">
                          {formatUsd(changeDue)}
                        </span>
                      </div>
                    </div>

                    <label className="flex cursor-pointer items-center gap-2 font-medium text-foreground">
                      <input
                        type="checkbox"
                        checked={completeNow}
                        onChange={(e) => {
                          setCompleteNow(e.target.checked);
                          setSubmitGuardError(null);
                        }}
                        className="h-4 w-4 accent-[var(--primary)]"
                      />
                      <span>{t("pos.completeNow")}</span>
                    </label>
                  </>
                )}

                <div className="space-y-1 rounded-xl bg-background p-3">
                  <div className="flex justify-between text-muted">
                    <span>{t("orders.subtotal")}</span>
                    <span>{formatUsd(displaySubtotal)}</span>
                  </div>
                  {displayDiscount > 0 && (
                    <div className="flex justify-between text-success">
                      <span>
                        {t("orders.discount")}
                        {appliedCoupon ? ` (${appliedCoupon})` : ""}
                      </span>
                      <span>−{formatUsd(displayDiscount)}</span>
                    </div>
                  )}
                  {displayDeliveryFee > 0 && (
                    <div className="flex justify-between text-muted">
                      <span>{t("orders.deliveryFee")}</span>
                      <span>{formatUsd(displayDeliveryFee)}</span>
                    </div>
                  )}
                  {displayServiceFee > 0 && (
                    <div className="flex justify-between text-muted">
                      <span>{t("orders.serviceFee")}</span>
                      <span>{formatUsd(displayServiceFee)}</span>
                    </div>
                  )}
                  <div className="flex justify-between border-t border-border pt-1.5 text-sm font-bold text-foreground">
                    <span>{t("orders.colTotal")}</span>
                    <span>
                      {quoteQuery.isFetching
                        ? t("pos.syncingQuote")
                        : `${formatUsd(estimatedTotal)} (${formatKhr(estimatedTotal, khrRate)})`}
                    </span>
                  </div>
                </div>

                {(submitGuardError || createSaleMutation.isError) && (
                  <p role="alert" className="flex items-start gap-1.5 text-xs font-medium text-error">
                    <AlertCircle className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden />
                    <span>
                      {submitGuardError ??
                        (createSaleMutation.error instanceof Error
                          ? createSaleMutation.error.message
                          : t("common.errorTitle"))}
                    </span>
                  </p>
                )}

                <Button
                  type="button"
                  disabled={cart.length === 0 || createSaleMutation.isPending || quoteQuery.isFetching}
                  onClick={handleSubmitOrder}
                  className="h-11 w-full"
                >
                  {createSaleMutation.isPending ? t("common.saving") : t("pos.submitSale")}
                </Button>
              </div>
            </aside>
          </div>

          {/* Recent POS History */}
          <section className="rounded-[var(--radius)] border border-border bg-card p-5">
            <div className="mb-3 flex items-center justify-between">
              <h2 className="font-[family-name:var(--font-display)] text-base font-bold text-foreground">
                {t("pos.recentPosOrders")}
              </h2>
              <Link href="/orders" className="text-xs font-semibold text-primary hover:underline">
                {t("dashboard.viewAll")}
              </Link>
            </div>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
              {(recentPosQuery.data ?? []).map((order) => (
                <div
                  key={order.id}
                  className="flex items-center justify-between gap-3 rounded-xl border border-border bg-background/60 p-3 text-xs"
                >
                  <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-1.5">
                      <span className="font-bold text-foreground">{order.number}</span>
                      <StatusBadge
                        value={order.status}
                        label={t(orderStatusLabelKey(order.status))}
                      />
                      <StatusBadge
                        value={order.paymentStatus}
                        label={t(paymentStatusLabelKey(order.paymentStatus))}
                      />
                    </div>
                    <p className="mt-1 truncate text-muted">
                      {order.customerName ?? t("pos.walkInDefault")} ·{" "}
                      {formatDateTime(order.createdAt, locale)}
                    </p>
                  </div>
                  <div className="shrink-0 text-right">
                    <p className="font-bold text-foreground">{formatUsd(order.summary.total)}</p>
                    <button
                      type="button"
                      onClick={() => setReceiptOrder(order)}
                      className="mt-1 inline-flex cursor-pointer items-center gap-1 font-semibold text-primary hover:underline"
                    >
                      <Printer className="h-3 w-3" aria-hidden />
                      {t("common.print")}
                    </button>
                  </div>
                </div>
              ))}
            </div>
          </section>
        </div>
      )}

      {/* Customize Options Modal */}
      <Modal
        open={Boolean(customizingFood)}
        onClose={() => setCustomizingFood(null)}
        title={customizingFood?.name ?? t("pos.selectOptions")}
        size="md"
      >
        {customizingFood && (
          <div className="space-y-4">
            {customizingFood.optionGroups.map((group) => (
              <div key={group.id} className="space-y-2">
                <div className="flex items-center justify-between">
                  <p className="text-xs font-bold uppercase text-muted">{group.name}</p>
                  {group.required !== false && (
                    <span className="rounded-full bg-primary-soft px-2 py-0.5 text-[10px] font-semibold text-primary">
                      {t("pos.requiredOption")}
                    </span>
                  )}
                </div>
                <div className="flex flex-wrap gap-2">
                  {group.choices.map((choice) => {
                    const selected = draftSelections[group.id] === choice.id;
                    return (
                      <button
                        key={choice.id}
                        type="button"
                        onClick={() =>
                          setDraftSelections((prev) => ({
                            ...prev,
                            [group.id]: choice.id,
                          }))
                        }
                        className={cn(
                          "cursor-pointer rounded-xl border px-3 py-2 text-xs font-semibold transition-colors",
                          selected
                            ? "border-primary bg-primary text-white"
                            : "border-border bg-background text-foreground"
                        )}
                      >
                        {choice.name}
                        {choice.priceDelta > 0 ? ` (+${formatUsd(choice.priceDelta)})` : ""}
                      </button>
                    );
                  })}
                </div>
              </div>
            ))}

            {customizingFood.addons.length > 0 && (
              <div className="space-y-2">
                <p className="text-xs font-bold uppercase text-muted">{t("foods.addons")}</p>
                <div className="space-y-1.5">
                  {customizingFood.addons.map((addon) => {
                    const checked = draftAddons.includes(addon.id);
                    return (
                      <label
                        key={addon.id}
                        className="flex cursor-pointer items-center justify-between rounded-xl border border-border bg-background px-3 py-2 text-xs font-semibold"
                      >
                        <span className="flex items-center gap-2">
                          <input
                            type="checkbox"
                            checked={checked}
                            onChange={(e) =>
                              setDraftAddons((prev) =>
                                e.target.checked
                                  ? [...prev, addon.id]
                                  : prev.filter((id) => id !== addon.id)
                              )
                            }
                            className="h-4 w-4 accent-[var(--primary)]"
                          />
                          {addon.name}
                        </span>
                        <span>+{formatUsd(addon.price)}</span>
                      </label>
                    );
                  })}
                </div>
              </div>
            )}

            <input
              placeholder={t("pos.notesPlaceholder")}
              value={draftNote}
              onChange={(e) => setDraftNote(e.target.value)}
              className="h-10 w-full rounded-xl border border-border bg-background px-3 text-sm outline-none focus:border-primary"
            />

            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setCustomizingFood(null)}>
                {t("common.cancel")}
              </Button>
              <Button disabled={missingRequiredDraft} onClick={confirmCustomization}>
                {t("pos.addToCart")}
              </Button>
            </div>
          </div>
        )}
      </Modal>

      {/* POS Receipt Modal */}
      <Modal
        open={Boolean(receiptOrder)}
        onClose={() => setReceiptOrder(null)}
        title={t("pos.receiptTitle")}
        size="md"
      >
        {receiptOrder && (
          <div className="space-y-4 font-mono text-xs">
            <div className="flex flex-col items-center gap-1.5 border-b border-dashed border-border pb-3 text-center">
              {receiptOrder.paymentStatus === "PAID" ? (
                <CheckCircle2 className="h-7 w-7 text-success" aria-hidden />
              ) : (
                <Clock className="h-7 w-7 text-warning" aria-hidden />
              )}
              <p className="text-base font-bold">{receiptOrder.restaurantName}</p>
              <p className="text-muted">{receiptOrder.number}</p>
              <p className="text-muted">{formatDateTime(receiptOrder.createdAt, locale)}</p>
              <StatusBadge
                value={receiptOrder.paymentStatus}
                label={
                  receiptOrder.paymentStatus === "PAID"
                    ? `${t(paymentMethodLabelKey(receiptOrder.paymentMethod))} · ${t(paymentStatusLabelKey(receiptOrder.paymentStatus))}`
                    : `${t(paymentMethodLabelKey(receiptOrder.paymentMethod))} · ${t("orders.awaitingVerification")}`
                }
              />
            </div>

            <div className="space-y-1.5 border-b border-dashed border-border pb-3">
              {receiptOrder.lines.map((line) => (
                <div key={line.key} className="flex justify-between">
                  <span>
                    {line.quantity}× {line.name}
                  </span>
                  <span className="font-semibold">{formatUsd(line.lineTotal)}</span>
                </div>
              ))}
            </div>

            <div className="space-y-1">
              <div className="flex justify-between">
                <span>{t("orders.subtotal")}</span>
                <span>{formatUsd(receiptOrder.summary.subtotal)}</span>
              </div>
              {receiptOrder.summary.discount > 0 && (
                <div className="flex justify-between">
                  <span>
                    {t("orders.discount")}
                    {receiptOrder.couponCode ? ` (${receiptOrder.couponCode})` : ""}
                  </span>
                  <span>−{formatUsd(receiptOrder.summary.discount)}</span>
                </div>
              )}
              {receiptOrder.summary.deliveryFee > 0 && (
                <div className="flex justify-between">
                  <span>{t("orders.deliveryFee")}</span>
                  <span>{formatUsd(receiptOrder.summary.deliveryFee)}</span>
                </div>
              )}
              {receiptOrder.summary.serviceFee > 0 && (
                <div className="flex justify-between">
                  <span>{t("orders.serviceFee")}</span>
                  <span>{formatUsd(receiptOrder.summary.serviceFee)}</span>
                </div>
              )}
              <div className="flex justify-between border-t border-border pt-1.5 text-sm font-bold">
                <span>{t("orders.colTotal")}</span>
                <span>{formatUsd(receiptOrder.summary.total)}</span>
              </div>
              {receiptOrder.paidAmount !== null && (
                <div className="flex justify-between text-muted">
                  <span>{t("orders.paidAmount")}</span>
                  <span>{formatUsd(receiptOrder.paidAmount)}</span>
                </div>
              )}
              {receiptOrder.changeAmount !== null && receiptOrder.changeAmount > 0 && (
                <div className="flex justify-between text-muted">
                  <span>{t("orders.changeAmount")}</span>
                  <span>{formatUsd(receiptOrder.changeAmount)}</span>
                </div>
              )}
            </div>

            <div className="flex justify-end gap-2 pt-2 print:hidden">
              <Button variant="outline" onClick={() => setReceiptOrder(null)}>
                {t("pos.newSale")}
              </Button>
              <Button onClick={() => window.print()}>
                <Printer className="h-4 w-4" aria-hidden />
                {t("common.print")}
              </Button>
            </div>
          </div>
        )}
      </Modal>
    </AdminShell>
  );
}
