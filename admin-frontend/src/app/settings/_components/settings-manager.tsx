"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, Save } from "lucide-react";
import { useState, type FormEvent } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { RefreshButton } from "@/components/shared/refresh-button";
import { Button } from "@/components/ui/button";
import { ImageUploadField } from "@/components/ui/image-upload";
import { ErrorState, LoadingSkeleton } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage, type TranslationKey } from "@/components/providers/language-provider";
import { paymentMethodLabelKey } from "@/lib/labels";
import { cn } from "@/lib/utils";
import type { AdminShop, BusinessDay, CityOption, PaymentMethod, RestaurantKind } from "@/types";

const ALL_DAYS: Array<{ key: BusinessDay; labelKey: TranslationKey }> = [
  { key: "mon", labelKey: "settings.dayMon" },
  { key: "tue", labelKey: "settings.dayTue" },
  { key: "wed", labelKey: "settings.dayWed" },
  { key: "thu", labelKey: "settings.dayThu" },
  { key: "fri", labelKey: "settings.dayFri" },
  { key: "sat", labelKey: "settings.daySat" },
  { key: "sun", labelKey: "settings.daySun" },
];

const ALL_PAYMENTS: PaymentMethod[] = ["cash", "khqr", "aba", "acleda", "wing"];

function ShopSettingsForm({
  shop,
  cities,
  onRefresh,
  isFetching,
}: {
  shop: AdminShop;
  cities: CityOption[];
  onRefresh: () => Promise<unknown>;
  isFetching: boolean;
}) {
  const { t } = useLanguage();
  const queryClient = useQueryClient();

  const [name, setName] = useState(shop.name);
  const [kind, setKind] = useState<RestaurantKind>(shop.kind);
  const [emoji, setEmoji] = useState(shop.emoji ?? "🍲");
  const [description, setDescription] = useState(shop.description ?? "");
  const [logoUrl, setLogoUrl] = useState(shop.logoUrl ?? "");
  const [coverImageUrl, setCoverImageUrl] = useState(shop.coverImageUrl ?? "");
  const [faviconUrl, setFaviconUrl] = useState(shop.faviconUrl ?? "");
  const [tintFrom, setTintFrom] = useState(shop.tint?.[0] ?? "#00008B");
  const [tintTo, setTintTo] = useState(shop.tint?.[1] ?? "#3B5BDB");
  const [promotion, setPromotion] = useState(shop.promotion ?? "");

  const [phone, setPhone] = useState(shop.phone ?? "");
  const [email, setEmail] = useState(shop.email ?? "");
  const [address, setAddress] = useState(shop.address ?? "");
  const [cityId, setCityId] = useState<string>(shop.cityId ? String(shop.cityId) : "");
  const [mapUrl, setMapUrl] = useState(String(shop.socialLinks?.mapUrl ?? ""));
  const [facebook, setFacebook] = useState(String(shop.socialLinks?.facebook ?? ""));
  const [telegram, setTelegram] = useState(String(shop.socialLinks?.telegram ?? ""));

  const [openingHours, setOpeningHours] = useState(shop.openingHours ?? "");
  const [openingTime, setOpeningTime] = useState(shop.openingTime ?? "07:00");
  const [closingTime, setClosingTime] = useState(shop.closingTime ?? "22:00");
  const [businessDays, setBusinessDays] = useState<BusinessDay[]>(
    shop.businessDays?.length
      ? shop.businessDays
      : ["mon", "tue", "wed", "thu", "fri", "sat", "sun"]
  );
  const [isOpen, setIsOpen] = useState(shop.isOpen);
  const [temporarilyClosed, setTemporarilyClosed] = useState(shop.temporarilyClosed);
  const [enforceOpeningHours, setEnforceOpeningHours] = useState(shop.enforceOpeningHours);

  const [deliveryEnabled, setDeliveryEnabled] = useState(shop.deliveryEnabled);
  const [pickupEnabled, setPickupEnabled] = useState(shop.pickupEnabled);
  const [posEnabled, setPosEnabled] = useState(shop.posEnabled);
  const [dineInEnabled, setDineInEnabled] = useState(shop.dineInEnabled ?? true);
  const [allowNegativeStock, setAllowNegativeStock] = useState(Boolean(shop.allowNegativeStock ?? false));
  const [blockInsufficientStock, setBlockInsufficientStock] = useState(
    shop.blockOrderOnInsufficientStock ?? true
  );
  const [autoDeductOnOrder, setAutoDeductOnOrder] = useState(shop.autoDeductOnOrder ?? true);
  const [stockDeductionEvent, setStockDeductionEvent] = useState<
    "ORDER_PLACED" | "ORDER_CONFIRMED" | "PREPARING" | "COMPLETED"
  >(shop.stockDeductionEvent ?? "PREPARING");
  const [taxRatePercent, setTaxRatePercent] = useState(String(shop.taxRatePercent ?? 0));
  const [deliveryMinutes, setDeliveryMinutes] = useState(String(shop.deliveryMinutes ?? 25));
  const [deliveryFee, setDeliveryFee] = useState(String(shop.deliveryFee ?? 0));
  const [freeDeliveryThreshold, setFreeDeliveryThreshold] = useState(
    shop.freeDeliveryThreshold !== null && shop.freeDeliveryThreshold !== undefined
      ? String(shop.freeDeliveryThreshold)
      : ""
  );
  const [minimumOrder, setMinimumOrder] = useState(String(shop.minimumOrder ?? 0));
  const [serviceFee, setServiceFee] = useState(String(shop.serviceFee ?? 0.25));
  const [pickupDiscountPercent, setPickupDiscountPercent] = useState(
    shop.pickupDiscountPercent !== null && shop.pickupDiscountPercent !== undefined
      ? String(shop.pickupDiscountPercent)
      : "0"
  );
  const [exchangeRate, setExchangeRate] = useState(String(shop.exchangeRate ?? 4100));
  const [paymentMethods, setPaymentMethods] = useState<PaymentMethod[]>(
    shop.paymentMethods?.length ? shop.paymentMethods : ["cash"]
  );
  const [savedNotice, setSavedNotice] = useState(false);

  const saveMutation = useMutation({
    mutationFn: async () => {
      return api.put<AdminShop>("/admin/shop", {
        name: name.trim(),
        kind,
        emoji: emoji.trim() || "🍲",
        description: description.trim() || null,
        logo_url: logoUrl.trim() || null,
        cover_image_url: coverImageUrl.trim() || null,
        favicon_url: faviconUrl.trim() || null,
        tint_from: tintFrom,
        tint_to: tintTo,
        promotion: promotion.trim() || null,
        phone: phone.trim() || null,
        email: email.trim() || null,
        address: address.trim() || null,
        city_id: cityId ? Number(cityId) : null,
        opening_hours: openingHours.trim() || null,
        opening_time: openingTime || null,
        closing_time: closingTime || null,
        business_days: businessDays,
        is_open: isOpen,
        temporarily_closed: temporarilyClosed,
        enforce_opening_hours: enforceOpeningHours,
        delivery_enabled: deliveryEnabled,
        pickup_enabled: pickupEnabled,
        pos_enabled: posEnabled,
        dine_in_enabled: dineInEnabled,
        allow_negative_stock: allowNegativeStock,
        block_order_on_insufficient_stock: blockInsufficientStock,
        auto_deduct_on_order: autoDeductOnOrder,
        stock_deduction_event: stockDeductionEvent,
        tax_rate_percent: Number(taxRatePercent || 0),
        delivery_minutes: Number(deliveryMinutes || 25),
        delivery_fee: Number(deliveryFee || 0),
        free_delivery_threshold: freeDeliveryThreshold ? Number(freeDeliveryThreshold) : null,
        minimum_order: Number(minimumOrder || 0),
        service_fee: Number(serviceFee || 0),
        pickup_discount_percent: pickupDiscountPercent ? Number(pickupDiscountPercent) : 0,
        exchange_rate: exchangeRate ? Number(exchangeRate) : null,
        payment_methods: paymentMethods.length ? paymentMethods : ["cash"],
        social_links: {
          facebook: facebook.trim() || null,
          telegram: telegram.trim() || null,
          mapUrl: mapUrl.trim() || null,
        },
      });
    },
    onSuccess: async () => {
      setSavedNotice(true);
      setTimeout(() => setSavedNotice(false), 3000);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-shop-settings"] }),
        queryClient.invalidateQueries({ queryKey: ["primary-shop"] }),
        queryClient.invalidateQueries({ queryKey: ["public-shop-menu"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
  });

  function toggleDay(day: BusinessDay) {
    setBusinessDays((prev) =>
      prev.includes(day) ? prev.filter((item) => item !== day) : [...prev, day]
    );
  }

  function togglePayment(method: PaymentMethod) {
    setPaymentMethods((prev) => {
      if (prev.includes(method)) {
        return prev.length > 1 ? prev.filter((item) => item !== method) : prev;
      }
      return [...prev, method];
    });
  }

  function handleSubmit(event: FormEvent) {
    event.preventDefault();
    setSavedNotice(false);
    saveMutation.mutate();
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          {savedNotice && (
            <div
              role="status"
              className="inline-flex items-center gap-2 rounded-sm border border-success/25 bg-success/10 px-4 py-2 text-sm font-semibold text-success"
            >
              <Check className="h-4 w-4" aria-hidden />
              {t("common.savedSuccess")}
            </div>
          )}
          {saveMutation.isError && (
            <div
              role="alert"
              className="inline-flex items-center rounded-sm border border-error/25 bg-error/10 px-4 py-2 text-sm font-semibold text-error"
            >
              {saveMutation.error instanceof Error
                ? saveMutation.error.message
                : t("common.errorTitle")}
            </div>
          )}
        </div>
        <div className="flex items-center gap-2">
          <RefreshButton onRefresh={onRefresh} isFetching={isFetching} />
          <Button type="submit" size="sm" disabled={saveMutation.isPending}>
            <Save className="h-3.5 w-3.5" aria-hidden />
            {saveMutation.isPending ? t("common.saving") : t("common.save")}
          </Button>
        </div>
      </div>

      {/* 1. General & Branding */}
      <section className="rounded-[var(--radius)] border border-border bg-card p-5">
        <h2 className="mb-4 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
          {t("settings.sectionGeneral")}
        </h2>
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.shopName")}
            </span>
            <input
              required
              value={name}
              onChange={(e) => setName(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.businessType")}
            </span>
            <select
              value={kind}
              onChange={(e) => setKind(e.target.value as RestaurantKind)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            >
              <option value="restaurant">{t("settings.kindRestaurant")}</option>
              <option value="shop">{t("settings.kindShop")}</option>
            </select>
          </label>

          <label className="block">
            <span className="text-xs font-semibold text-foreground">{t("foods.emoji")}</span>
            <input
              value={emoji}
              onChange={(e) => setEmoji(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          <label className="block sm:col-span-2">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.promotionBanner")}
            </span>
            <input
              value={promotion}
              onChange={(e) => setPromotion(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          <div className="grid grid-cols-2 gap-3">
            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("settings.primaryColor")}
              </span>
              <input
                type="color"
                value={tintFrom}
                onChange={(e) => setTintFrom(e.target.value)}
                className="mt-1 h-10 w-full cursor-pointer rounded-sm border border-border bg-background p-1"
              />
            </label>
            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("settings.accentColor")}
              </span>
              <input
                type="color"
                value={tintTo}
                onChange={(e) => setTintTo(e.target.value)}
                className="mt-1 h-10 w-full cursor-pointer rounded-sm border border-border bg-background p-1"
              />
            </label>
          </div>

          <label className="block sm:col-span-2 lg:col-span-3">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.description")}
            </span>
            <textarea
              rows={3}
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              className="mt-1 w-full rounded-sm border border-border bg-background p-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
        </div>

        <div className="mt-5 grid gap-5 md:grid-cols-3">
          <ImageUploadField
            label={t("settings.logo")}
            value={logoUrl}
            onChange={setLogoUrl}
            folder="branding"
          />
          <ImageUploadField
            label={t("settings.coverImage")}
            value={coverImageUrl}
            onChange={setCoverImageUrl}
            folder="shop"
          />
          <ImageUploadField
            label={t("settings.favicon")}
            value={faviconUrl}
            onChange={setFaviconUrl}
            folder="branding"
          />
        </div>
      </section>

      {/* 2. Contact & Location */}
      <section className="rounded-[var(--radius)] border border-border bg-card p-5">
        <h2 className="mb-4 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
          {t("settings.sectionContact")}
        </h2>
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.phone")}
            </span>
            <input
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.email")}
            </span>
            <input
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.city")}
            </span>
            <select
              value={cityId}
              onChange={(e) => setCityId(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            >
              <option value="">—</option>
              {cities.map((city) => (
                <option key={city.id} value={city.id}>
                  {city.name}
                </option>
              ))}
            </select>
          </label>

          <label className="block sm:col-span-2">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.address")}
            </span>
            <input
              value={address}
              onChange={(e) => setAddress(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.mapUrl")}
            </span>
            <input
              value={mapUrl}
              onChange={(e) => setMapUrl(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          <label className="block">
            <span className="text-xs font-semibold text-foreground">Facebook</span>
            <input
              value={facebook}
              onChange={(e) => setFacebook(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          <label className="block">
            <span className="text-xs font-semibold text-foreground">Telegram</span>
            <input
              value={telegram}
              onChange={(e) => setTelegram(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
        </div>
      </section>

      {/* 3. Opening Hours */}
      <section className="rounded-[var(--radius)] border border-border bg-card p-5">
        <h2 className="mb-4 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
          {t("settings.sectionHours")}
        </h2>
        <div className="grid gap-4 sm:grid-cols-3">
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.openingTime")}
            </span>
            <input
              type="time"
              value={openingTime}
              onChange={(e) => setOpeningTime(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.closingTime")}
            </span>
            <input
              type="time"
              value={closingTime}
              onChange={(e) => setClosingTime(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.openingHoursLabel")}
            </span>
            <input
              value={openingHours}
              onChange={(e) => setOpeningHours(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
        </div>

        <div className="mt-4">
          <span className="mb-2 block text-xs font-semibold text-foreground">
            {t("settings.businessDays")}
          </span>
          <div className="flex flex-wrap gap-2">
            {ALL_DAYS.map((day) => {
              const selected = businessDays.includes(day.key);
              return (
                <button
                  key={day.key}
                  type="button"
                  onClick={() => toggleDay(day.key)}
                  className={cn(
                    "inline-flex h-8 cursor-pointer items-center rounded-sm border px-3 text-xs font-semibold transition-colors",
                    selected
                      ? "border-primary bg-primary text-white"
                      : "border-border bg-background text-muted hover:text-foreground"
                  )}
                >
                  {t(day.labelKey)}
                </button>
              );
            })}
          </div>
        </div>

        <div className="mt-4 flex flex-wrap gap-5">
          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
            <input
              type="checkbox"
              checked={isOpen}
              onChange={(e) => setIsOpen(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("settings.isOpen")}</span>
          </label>

          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
            <input
              type="checkbox"
              checked={temporarilyClosed}
              onChange={(e) => setTemporarilyClosed(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("settings.temporarilyClosed")}</span>
          </label>

          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
            <input
              type="checkbox"
              checked={enforceOpeningHours}
              onChange={(e) => setEnforceOpeningHours(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("settings.enforceHours")}</span>
          </label>
        </div>
      </section>

      {/* 4. Delivery, Channels & Payments */}
      <section className="rounded-[var(--radius)] border border-border bg-card p-5">
        <h2 className="mb-4 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
          {t("settings.sectionDelivery")}
        </h2>
        <div className="mb-4 flex flex-wrap gap-5">
          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
            <input
              type="checkbox"
              checked={deliveryEnabled}
              onChange={(e) => setDeliveryEnabled(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("settings.deliveryEnabled")}</span>
          </label>
          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
            <input
              type="checkbox"
              checked={pickupEnabled}
              onChange={(e) => setPickupEnabled(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("settings.pickupEnabled")}</span>
          </label>
          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
            <input
              type="checkbox"
              checked={posEnabled}
              onChange={(e) => setPosEnabled(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("settings.posEnabled")}</span>
          </label>
          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
            <input
              type="checkbox"
              checked={dineInEnabled}
              onChange={(e) => setDineInEnabled(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("settings.dineInEnabled")}</span>
          </label>
        </div>

        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.deliveryMinutes")}
            </span>
            <input
              type="number"
              min="1"
              value={deliveryMinutes}
              onChange={(e) => setDeliveryMinutes(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.deliveryFee")}
            </span>
            <input
              type="number"
              step="0.01"
              min="0"
              value={deliveryFee}
              onChange={(e) => setDeliveryFee(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.freeDeliveryThreshold")}
            </span>
            <input
              type="number"
              step="0.01"
              min="0"
              value={freeDeliveryThreshold}
              onChange={(e) => setFreeDeliveryThreshold(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.minimumOrder")}
            </span>
            <input
              type="number"
              step="0.01"
              min="0"
              value={minimumOrder}
              onChange={(e) => setMinimumOrder(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.serviceFee")}
            </span>
            <input
              type="number"
              step="0.01"
              min="0"
              value={serviceFee}
              onChange={(e) => setServiceFee(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.pickupDiscount")}
            </span>
            <input
              type="number"
              min="0"
              max="100"
              value={pickupDiscountPercent}
              onChange={(e) => setPickupDiscountPercent(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.exchangeRate")}
            </span>
            <input
              type="number"
              min="100"
              value={exchangeRate}
              onChange={(e) => setExchangeRate(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
        </div>

        <div className="mt-5">
          <span className="mb-2 block text-xs font-semibold text-foreground">
            {t("settings.sectionPayments")}
          </span>
          <div className="flex flex-wrap gap-2">
            {ALL_PAYMENTS.map((method) => {
              const selected = paymentMethods.includes(method);
              return (
                <button
                  key={method}
                  type="button"
                  onClick={() => togglePayment(method)}
                  className={cn(
                    "inline-flex h-8 cursor-pointer items-center rounded-sm border px-3 text-xs font-semibold transition-colors",
                    selected
                      ? "border-primary bg-primary text-white"
                      : "border-border bg-background text-muted hover:text-foreground"
                  )}
                >
                  {t(paymentMethodLabelKey(method))}
                </button>
              );
            })}
          </div>
        </div>
      </section>

      {/* 5. Inventory Deduction & Tax Policy */}
      <section className="rounded-[var(--radius)] border border-border bg-card p-5">
        <h2 className="mb-4 font-[family-name:var(--font-display)] text-base font-bold text-foreground">
          {t("settings.sectionInventoryPolicy")}
        </h2>
        <div className="mb-4 flex flex-wrap gap-5">
          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
            <input
              type="checkbox"
              checked={autoDeductOnOrder}
              onChange={(e) => setAutoDeductOnOrder(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("settings.autoDeductOnOrder")}</span>
          </label>
          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
            <input
              type="checkbox"
              checked={blockInsufficientStock}
              onChange={(e) => setBlockInsufficientStock(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("settings.blockInsufficientStock")}</span>
          </label>
          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
            <input
              type="checkbox"
              checked={allowNegativeStock}
              onChange={(e) => setAllowNegativeStock(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("settings.allowNegativeStock")}</span>
          </label>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.stockDeductionEvent")}
            </span>
            <select
              value={stockDeductionEvent}
              onChange={(e) =>
                setStockDeductionEvent(
                  e.target.value as "ORDER_PLACED" | "ORDER_CONFIRMED" | "PREPARING" | "COMPLETED"
                )
              }
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            >
              <option value="ORDER_PLACED">ORDER_PLACED</option>
              <option value="ORDER_CONFIRMED">ORDER_CONFIRMED</option>
              <option value="PREPARING">PREPARING</option>
              <option value="COMPLETED">COMPLETED</option>
            </select>
          </label>
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("settings.taxRatePercent")}
            </span>
            <input
              type="number"
              step="0.01"
              min="0"
              max="50"
              value={taxRatePercent}
              onChange={(e) => setTaxRatePercent(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>
        </div>
      </section>
    </form>
  );
}

export function SettingsManager() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const enabled = Boolean(session.authenticated);

  const shopQuery = useQuery({
    queryKey: ["admin-shop-settings"],
    queryFn: async () => {
      const res = await api.get<AdminShop>("/admin/shop");
      return res.data;
    },
    enabled,
  });

  const citiesQuery = useQuery({
    queryKey: ["admin-cities"],
    queryFn: async () => {
      const res = await api.get<CityOption[]>("/admin/cities");
      return res.data;
    },
    enabled,
  });

  return (
    <AdminShell title={t("settings.title")} subtitle={t("settings.subtitle")}>
      {shopQuery.isLoading ? (
        <LoadingSkeleton rows={6} />
      ) : shopQuery.isError || !shopQuery.data ? (
        <ErrorState
          message={shopQuery.error?.message}
          onRetry={() => void shopQuery.refetch()}
        />
      ) : (
        <ShopSettingsForm
          key={shopQuery.dataUpdatedAt}
          shop={shopQuery.data}
          cities={citiesQuery.data ?? []}
          onRefresh={() => shopQuery.refetch()}
          isFetching={shopQuery.isFetching}
        />
      )}
    </AdminShell>
  );
}
