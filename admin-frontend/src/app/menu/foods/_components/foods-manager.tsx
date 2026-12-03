"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Clock, Pencil, Plus, Star, Trash2 } from "lucide-react";
import { useState, type FormEvent } from "react";
import Link from "next/link";
import { AdminShell } from "@/components/layout/app-shell";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { RefreshButton } from "@/components/shared/refresh-button";
import {
  FilterBar,
  FilterResetButton,
  FilterSearch,
  FilterSelect,
} from "@/components/shared/filter-bar";
import { Button } from "@/components/ui/button";
import { ImageUploadField } from "@/components/ui/image-upload";
import { Modal } from "@/components/ui/modal";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  PaginationControls,
  StatusBadge,
} from "@/components/ui/state-views";
import { API_BASE_URL, api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { cn, formatUsd, resolveMediaUrl } from "@/lib/utils";
import type { AdminFood, KitchenStation, MenuCategory } from "@/types";

type DraftChoice = { name: string; price_delta: string };
type DraftGroup = { name: string; required: boolean; choices: DraftChoice[] };
type DraftAddon = { name: string; price: string };

export function FoodsManager() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");
  const [categoryFilter, setCategoryFilter] = useState("");
  const [availableFilter, setAvailableFilter] = useState<"" | "true" | "false">("");
  const [popularOnly, setPopularOnly] = useState(false);
  const [page, setPage] = useState(1);

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<AdminFood | null>(null);
  const [menuCategoryId, setMenuCategoryId] = useState("");
  const [kitchenStationId, setKitchenStationId] = useState("");
  const [name, setName] = useState("");
  const [sku, setSku] = useState("");
  const [price, setPrice] = useState("0");
  const [discountPrice, setDiscountPrice] = useState("");
  const [prepMinutes, setPrepMinutes] = useState("15");
  const [emoji, setEmoji] = useState("🍲");
  const [imageUrl, setImageUrl] = useState("");
  const [description, setDescription] = useState("");
  const [available, setAvailable] = useState(true);
  const [popular, setPopular] = useState(false);
  const [isCombo, setIsCombo] = useState(false);
  const [optionGroups, setOptionGroups] = useState<DraftGroup[]>([]);
  const [addons, setAddons] = useState<DraftAddon[]>([]);
  const [actionError, setActionError] = useState<string | null>(null);
  const [confirmDeleteFood, setConfirmDeleteFood] = useState<AdminFood | null>(null);

  const categoriesQuery = useQuery({
    queryKey: ["admin-categories"],
    queryFn: async () => {
      const res = await api.get<MenuCategory[]>("/admin/categories");
      return res.data;
    },
    enabled: Boolean(session.authenticated),
  });

  const stationsQuery = useQuery({
    queryKey: ["kds-stations"],
    queryFn: async () => {
      const res = await api.get<KitchenStation[]>("/admin/kds/stations");
      return res.data;
    },
    enabled: Boolean(session.authenticated),
  });

  const foodsQuery = useQuery({
    queryKey: [
      "admin-foods",
      {
        q: searchQuery,
        category: categoryFilter,
        available: availableFilter,
        popular: popularOnly,
        page,
      },
    ],
    queryFn: async () => {
      const params = new URLSearchParams();
      params.set("page", String(page));
      params.set("per_page", "24");
      if (searchQuery) params.set("q", searchQuery);
      if (categoryFilter) params.set("menu_category_id", categoryFilter);
      if (availableFilter) params.set("available", availableFilter);
      if (popularOnly) params.set("popular", "true");
      return api.get<AdminFood[]>(`/admin/foods?${params.toString()}`);
    },
    enabled: Boolean(session.authenticated),
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        menu_category_id: Number(menuCategoryId),
        kitchen_station_id: kitchenStationId ? Number(kitchenStationId) : null,
        name: name.trim(),
        sku: sku.trim() || null,
        description: description.trim() || null,
        price: Number(price),
        discount_price: discountPrice ? Number(discountPrice) : null,
        prep_minutes: Number(prepMinutes || 15),
        emoji: emoji.trim() || "🍲",
        image_url: imageUrl.trim() || null,
        available,
        popular,
        is_combo: isCombo,
        option_groups: optionGroups
          .filter((g) => g.name.trim() && g.choices.some((c) => c.name.trim()))
          .map((g) => ({
            name: g.name.trim(),
            required: g.required,
            choices: g.choices
              .filter((c) => c.name.trim())
              .map((c) => ({
                name: c.name.trim(),
                price_delta: Number(c.price_delta || 0),
              })),
          })),
        addons: addons
          .filter((a) => a.name.trim())
          .map((a) => ({
            name: a.name.trim(),
            price: Number(a.price || 0),
          })),
      };

      if (editing) {
        return api.patch<AdminFood>(`/admin/foods/${editing.dbId ?? editing.id}`, payload);
      }
      return api.post<AdminFood>("/admin/foods", payload);
    },
    onSuccess: async () => {
      setModalOpen(false);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-foods"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-categories"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
  });

  const toggleAvailableMutation = useMutation({
    mutationFn: async (food: AdminFood) => {
      return api.patch<AdminFood>(`/admin/foods/${food.dbId ?? food.id}/toggle-available`);
    },
    onSuccess: async () => {
      setActionError(null);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-foods"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : t("common.errorTitle"));
    },
  });

  const togglePopularMutation = useMutation({
    mutationFn: async (food: AdminFood) => {
      return api.patch<AdminFood>(`/admin/foods/${food.dbId ?? food.id}/toggle-popular`);
    },
    onSuccess: async () => {
      setActionError(null);
      await queryClient.invalidateQueries({ queryKey: ["admin-foods"] });
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : t("common.errorTitle"));
    },
  });

  const deleteMutation = useMutation({
    mutationFn: async (food: AdminFood) => {
      return api.delete<null>(`/admin/foods/${food.dbId ?? food.id}`);
    },
    onSuccess: async () => {
      setActionError(null);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-foods"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-categories"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : t("common.errorTitle"));
    },
    onSettled: () => setConfirmDeleteFood(null),
  });

  function openCreate() {
    const firstCatId = categoriesQuery.data?.[0]?.id;
    setEditing(null);
    setMenuCategoryId(firstCatId ? String(firstCatId) : "");
    setKitchenStationId("");
    setName("");
    setSku("");
    setPrice("3.50");
    setDiscountPrice("");
    setPrepMinutes("15");
    setEmoji("🍲");
    setImageUrl("");
    setDescription("");
    setAvailable(true);
    setPopular(false);
    setIsCombo(false);
    setOptionGroups([]);
    setAddons([]);
    saveMutation.reset();
    setModalOpen(true);
  }

  function openEdit(food: AdminFood) {
    setEditing(food);
    setMenuCategoryId(String(food.menuCategoryId));
    setKitchenStationId(food.kitchenStationId ? String(food.kitchenStationId) : "");
    setName(food.name);
    setSku(food.sku ?? "");
    setPrice(String(food.price));
    setDiscountPrice(food.discountPrice !== null ? String(food.discountPrice) : "");
    setPrepMinutes(String(food.prepMinutes));
    setEmoji(food.emoji ?? "🍲");
    setImageUrl(food.imageUrl ?? "");
    setDescription(food.description ?? "");
    setAvailable(food.available);
    setPopular(food.popular);
    setIsCombo(Boolean(food.isCombo));
    setOptionGroups(
      food.optionGroups.map((g) => ({
        name: g.name,
        required: g.required ?? true,
        choices: g.choices.map((c) => ({
          name: c.name,
          price_delta: String(c.priceDelta),
        })),
      }))
    );
    setAddons(
      food.addons.map((a) => ({
        name: a.name,
        price: String(a.price),
      }))
    );
    saveMutation.reset();
    setModalOpen(true);
  }

  function handleSave(event: FormEvent) {
    event.preventDefault();
    saveMutation.mutate();
  }

  const hasActiveFilters = Boolean(
    categoryFilter || availableFilter || popularOnly || searchInput.trim() || searchQuery
  );

  function resetFilters() {
    setCategoryFilter("");
    setAvailableFilter("");
    setPopularOnly(false);
    setSearchInput("");
    setSearchQuery("");
    setPage(1);
  }

  const foods = foodsQuery.data?.data ?? [];
  const meta = foodsQuery.data?.meta;
  const categories = categoriesQuery.data ?? [];

  return (
    <AdminShell title={t("foods.title")} subtitle={t("foods.subtitle")}>
      <div className="space-y-5">
        <FilterBar
          actions={
            <>
              <RefreshButton
                onRefresh={() => foodsQuery.refetch()}
                isFetching={foodsQuery.isFetching}
              />
              <Button size="sm" onClick={openCreate}>
                <Plus className="h-4 w-4" aria-hidden />
                {t("foods.addProduct")}
              </Button>
            </>
          }
        >
          <FilterSearch
            value={searchInput}
            onChange={setSearchInput}
            onSearch={(q) => {
              setSearchQuery(q);
              setPage(1);
            }}
            placeholder={t("foods.searchPlaceholder")}
          />

          <FilterSelect
            label={t("foods.category")}
            value={categoryFilter}
            onChange={(val) => {
              setCategoryFilter(val);
              setPage(1);
            }}
            options={categories.map((cat) => ({
              value: String(cat.id),
              label: cat.name,
            }))}
          />

          <FilterSelect
            label={t("common.status")}
            value={availableFilter}
            onChange={(val) => {
              setAvailableFilter(val as "" | "true" | "false");
              setPage(1);
            }}
            options={[
              { value: "true", label: t("foods.filterAvailableOnly") },
              { value: "false", label: t("foods.filterUnavailableOnly") },
            ]}
          />

          <button
            type="button"
            onClick={() => {
              setPopularOnly((v) => !v);
              setPage(1);
            }}
            className={cn(
              "h-9 cursor-pointer rounded-sm border px-3 text-xs font-semibold transition-colors",
              popularOnly
                ? "border-primary bg-primary text-white"
                : "border-border bg-background text-muted hover:text-foreground"
            )}
          >
            {t("foods.filterPopularOnly")}
          </button>

          <FilterResetButton visible={hasActiveFilters} onReset={resetFilters} />
        </FilterBar>

        {actionError && (
          <div
            role="alert"
            className="rounded-sm border border-error/25 bg-error/10 px-4 py-3 text-sm font-medium text-error"
          >
            {actionError}
          </div>
        )}

        {foodsQuery.isLoading ? (
          <LoadingSkeleton rows={6} />
        ) : foodsQuery.isError ? (
          <ErrorState
            message={foodsQuery.error?.message}
            onRetry={() => void foodsQuery.refetch()}
          />
        ) : foods.length === 0 ? (
          <EmptyState
            title={t("foods.empty")}
            actionLabel={t("foods.addProduct")}
            onAction={openCreate}
          />
        ) : (
          <>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
              {foods.map((food) => {
                const img = resolveMediaUrl(food.imageUrl, API_BASE_URL);

                return (
                  <article
                    key={food.id}
                    className="flex flex-col overflow-hidden rounded-[var(--radius)] border border-border bg-card"
                  >
                    <div className="relative h-40 w-full bg-background">
                      {img ? (
                        // eslint-disable-next-line @next/next/no-img-element
                        <img
                          src={img}
                          alt={food.name}
                          className="h-full w-full object-cover"
                        />
                      ) : (
                        <div className="grid h-full w-full place-items-center text-4xl">
                          {food.emoji ?? "🍲"}
                        </div>
                      )}
                      {food.popular && (
                        <span className="absolute left-2.5 top-2.5 rounded-full bg-secondary px-2.5 py-0.5 text-[11px] font-bold text-foreground">
                          {t("foods.popular")}
                        </span>
                      )}
                      {food.sku && (
                        <span className="absolute right-2.5 top-2.5 rounded-full bg-card/90 px-2 py-0.5 font-mono text-[10px] font-semibold text-foreground">
                          {food.sku}
                        </span>
                      )}
                    </div>

                    <div className="flex flex-1 flex-col p-4">
                      <div className="flex items-start justify-between gap-2">
                        <h3 className="line-clamp-1 text-sm font-bold text-foreground">
                          {food.name}
                        </h3>
                        <button
                          type="button"
                          onClick={() => toggleAvailableMutation.mutate(food)}
                          className="cursor-pointer"
                        >
                          <StatusBadge
                            value={food.available ? "available" : "unavailable"}
                            label={
                              food.available ? t("foods.available") : t("foods.unavailable")
                            }
                          />
                        </button>
                      </div>

                      <p className="mt-1 truncate text-xs font-medium text-primary">
                        {food.category}
                      </p>

                      {food.description && (
                        <p className="mt-2 line-clamp-2 text-xs text-muted">
                          {food.description}
                        </p>
                      )}

                      <div className="mt-auto pt-3">
                        <div className="flex items-center justify-between text-sm">
                          <div className="flex items-baseline gap-1.5">
                            <span className="font-bold text-foreground">
                              {formatUsd(food.discountPrice ?? food.price)}
                            </span>
                            {food.discountPrice !== null && (
                              <span className="text-xs text-muted line-through">
                                {formatUsd(food.price)}
                              </span>
                            )}
                          </div>
                          <span className="inline-flex items-center gap-1 text-xs text-muted">
                            <Clock className="h-3.5 w-3.5" aria-hidden />
                            {food.prepMinutes} {t("foods.prepMinutes")}
                          </span>
                        </div>

                        <div className="mt-3 flex items-center justify-between gap-1.5 border-t border-border pt-3">
                          <Button
                            size="sm"
                            variant={food.popular ? "secondary" : "outline"}
                            onClick={() => togglePopularMutation.mutate(food)}
                          >
                            <Star className="h-3.5 w-3.5" aria-hidden />
                          </Button>
                          <div className="flex items-center gap-1.5">
                            <Link href="/inventory/recipes">
                              <Button size="sm" variant="outline" title={t("foods.manageRecipe")}>
                                {t("nav.recipes")}
                              </Button>
                            </Link>
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() => openEdit(food)}
                            >
                              <Pencil className="h-3.5 w-3.5" aria-hidden />
                              {t("common.edit")}
                            </Button>
                            <Button
                              size="sm"
                              variant="outline"
                              disabled={deleteMutation.isPending}
                              onClick={() => setConfirmDeleteFood(food)}
                            >
                              <Trash2 className="h-3.5 w-3.5 text-error" aria-hidden />
                            </Button>
                          </div>
                        </div>
                      </div>
                    </div>
                  </article>
                );
              })}
            </div>

            <PaginationControls meta={meta} onPageChange={setPage} />
          </>
        )}
      </div>

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? t("foods.editProduct") : t("foods.addProduct")}
        size="xl"
      >
        <form onSubmit={handleSave} className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <label className="block">
              <span className="text-xs font-semibold text-foreground">{t("foods.name")}</span>
              <input
                required
                value={name}
                onChange={(e) => setName(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </label>

            <label className="block">
              <span className="text-xs font-semibold text-foreground">{t("foods.category")}</span>
              <select
                required
                value={menuCategoryId}
                onChange={(e) => setMenuCategoryId(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              >
                <option value="">—</option>
                {categories.map((cat) => (
                  <option key={cat.id} value={cat.id}>
                    {cat.name}
                  </option>
                ))}
              </select>
            </label>

            <label className="block">
              <span className="text-xs font-semibold text-foreground">{t("foods.sku")}</span>
              <input
                value={sku}
                onChange={(e) => setSku(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 font-mono text-sm outline-none focus:border-primary focus:bg-card"
              />
            </label>

            <label className="block">
              <span className="text-xs font-semibold text-foreground">{t("kds.stationLabel")}</span>
              <select
                value={kitchenStationId}
                onChange={(e) => setKitchenStationId(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              >
                <option value="">{t("kds.stationKitchen")}</option>
                {(stationsQuery.data ?? []).map((station) => (
                  <option key={station.id} value={station.id}>
                    {locale === "km" && station.nameKm ? station.nameKm : station.name}
                  </option>
                ))}
              </select>
            </label>

            <div className="grid grid-cols-2 gap-3">
              <label className="block">
                <span className="text-xs font-semibold text-foreground">
                  {t("foods.prepMinutesLabel")}
                </span>
                <input
                  type="number"
                  min="1"
                  value={prepMinutes}
                  onChange={(e) => setPrepMinutes(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
                />
              </label>

              <label className="block">
                <span className="text-xs font-semibold text-foreground">{t("foods.emoji")}</span>
                <input
                  value={emoji}
                  onChange={(e) => setEmoji(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
                />
              </label>
            </div>

            <label className="block">
              <span className="text-xs font-semibold text-foreground">{t("foods.price")}</span>
              <input
                required
                type="number"
                step="0.01"
                min="0"
                value={price}
                onChange={(e) => setPrice(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </label>

            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("foods.discountPrice")}
              </span>
              <input
                type="number"
                step="0.01"
                min="0"
                value={discountPrice}
                onChange={(e) => setDiscountPrice(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </label>
          </div>

          <label className="block">
            <span className="text-xs font-semibold text-foreground">{t("foods.description")}</span>
            <textarea
              rows={2}
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              className="mt-1 w-full rounded-sm border border-border bg-background p-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          <ImageUploadField
            label={t("common.uploadImage")}
            value={imageUrl}
            onChange={setImageUrl}
            folder="foods"
          />

          <div className="flex flex-wrap gap-5">
            <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
              <input
                type="checkbox"
                checked={available}
                onChange={(e) => setAvailable(e.target.checked)}
                className="h-4 w-4 accent-[var(--primary)]"
              />
              <span>{t("foods.available")}</span>
            </label>
            <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
              <input
                type="checkbox"
                checked={popular}
                onChange={(e) => setPopular(e.target.checked)}
                className="h-4 w-4 accent-[var(--primary)]"
              />
              <span>{t("foods.popular")}</span>
            </label>
            <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
              <input
                type="checkbox"
                checked={isCombo}
                onChange={(e) => setIsCombo(e.target.checked)}
                className="h-4 w-4 accent-[var(--primary)]"
              />
              <span>{t("foods.isCombo")}</span>
            </label>
          </div>

          {/* Option Groups Editor */}
          <div className="space-y-3 rounded-sm border border-border bg-background/60 p-3.5">
            <div className="flex items-center justify-between">
              <span className="text-xs font-bold uppercase text-muted">
                {t("foods.optionGroups")}
              </span>
              <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() =>
                  setOptionGroups((prev) => [
                    ...prev,
                    { name: "", required: true, choices: [{ name: "", price_delta: "0" }] },
                  ])
                }
              >
                <Plus className="h-3.5 w-3.5" aria-hidden />
                {t("foods.addOptionGroup")}
              </Button>
            </div>

            {optionGroups.map((group, gIdx) => (
              <div
                key={gIdx}
                className="space-y-2 rounded-md border border-border bg-card p-3"
              >
                <div className="flex items-center gap-2">
                  <input
                    placeholder={t("foods.optionGroupName")}
                    value={group.name}
                    onChange={(e) => {
                      const val = e.target.value;
                      setOptionGroups((prev) =>
                        prev.map((item, idx) => (idx === gIdx ? { ...item, name: val } : item))
                      );
                    }}
                    className="h-9 flex-1 rounded-sm border border-border bg-background px-3 text-xs outline-none focus:border-primary"
                  />
                  <label className="flex cursor-pointer items-center gap-1.5 text-xs font-medium text-muted">
                    <input
                      type="checkbox"
                      checked={group.required}
                      onChange={(e) => {
                        const checked = e.target.checked;
                        setOptionGroups((prev) =>
                          prev.map((item, idx) => (idx === gIdx ? { ...item, required: checked } : item))
                        );
                      }}
                      className="h-4 w-4 accent-[var(--primary)]"
                    />
                    <span>{t("pos.requiredOption")}</span>
                  </label>
                  <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() =>
                      setOptionGroups((prev) => prev.filter((_, idx) => idx !== gIdx))
                    }
                  >
                    <Trash2 className="h-3.5 w-3.5 text-error" aria-hidden />
                  </Button>
                </div>

                <div className="space-y-1.5 pl-3">
                  {group.choices.map((choice, cIdx) => (
                    <div key={cIdx} className="flex items-center gap-2">
                      <input
                        placeholder={t("foods.choiceName")}
                        value={choice.name}
                        onChange={(e) => {
                          const val = e.target.value;
                          setOptionGroups((prev) =>
                            prev.map((item, idx) =>
                              idx === gIdx
                                ? {
                                    ...item,
                                    choices: item.choices.map((c, j) =>
                                      j === cIdx ? { ...c, name: val } : c
                                    ),
                                  }
                                : item
                            )
                          );
                        }}
                        className="h-8 flex-1 rounded-sm border border-border bg-background px-2.5 text-xs outline-none focus:border-primary"
                      />
                      <input
                        type="number"
                        step="0.01"
                        min="0"
                        placeholder={t("foods.priceDelta")}
                        value={choice.price_delta}
                        onChange={(e) => {
                          const val = e.target.value;
                          setOptionGroups((prev) =>
                            prev.map((item, idx) =>
                              idx === gIdx
                                ? {
                                    ...item,
                                    choices: item.choices.map((c, j) =>
                                      j === cIdx ? { ...c, price_delta: val } : c
                                    ),
                                  }
                                : item
                            )
                          );
                        }}
                        className="h-8 w-24 rounded-sm border border-border bg-background px-2.5 text-xs outline-none focus:border-primary"
                      />
                      {group.choices.length > 1 && (
                        <button
                          type="button"
                          onClick={() =>
                            setOptionGroups((prev) =>
                              prev.map((item, idx) =>
                                idx === gIdx
                                  ? {
                                      ...item,
                                      choices: item.choices.filter((_, j) => j !== cIdx),
                                    }
                                  : item
                              )
                            )
                          }
                          className="cursor-pointer p-1 text-error"
                        >
                          <Trash2 className="h-3.5 w-3.5" aria-hidden />
                        </button>
                      )}
                    </div>
                  ))}
                  <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={() =>
                      setOptionGroups((prev) =>
                        prev.map((item, idx) =>
                          idx === gIdx
                            ? {
                                ...item,
                                choices: [...item.choices, { name: "", price_delta: "0" }],
                              }
                            : item
                        )
                      )
                    }
                  >
                    <Plus className="h-3 w-3" aria-hidden />
                    {t("foods.addChoice")}
                  </Button>
                </div>
              </div>
            ))}
          </div>

          {/* Add-ons Editor */}
          <div className="space-y-2.5 rounded-sm border border-border bg-background/60 p-3.5">
            <div className="flex items-center justify-between">
              <span className="text-xs font-bold uppercase text-muted">
                {t("foods.addons")}
              </span>
              <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => setAddons((prev) => [...prev, { name: "", price: "0.50" }])}
              >
                <Plus className="h-3.5 w-3.5" aria-hidden />
                {t("foods.addAddon")}
              </Button>
            </div>
            {addons.map((addon, aIdx) => (
              <div key={aIdx} className="flex items-center gap-2">
                <input
                  placeholder={t("foods.addonName")}
                  value={addon.name}
                  onChange={(e) => {
                    const val = e.target.value;
                    setAddons((prev) =>
                      prev.map((item, idx) => (idx === aIdx ? { ...item, name: val } : item))
                    );
                  }}
                  className="h-9 flex-1 rounded-sm border border-border bg-card px-3 text-xs outline-none focus:border-primary"
                />
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={addon.price}
                  onChange={(e) => {
                    const val = e.target.value;
                    setAddons((prev) =>
                      prev.map((item, idx) => (idx === aIdx ? { ...item, price: val } : item))
                    );
                  }}
                  className="h-9 w-24 rounded-sm border border-border bg-card px-3 text-xs outline-none focus:border-primary"
                />
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() => setAddons((prev) => prev.filter((_, idx) => idx !== aIdx))}
                >
                  <Trash2 className="h-3.5 w-3.5 text-error" aria-hidden />
                </Button>
              </div>
            ))}
          </div>

          {saveMutation.isError && (
            <p role="alert" className="text-xs font-medium text-error">
              {saveMutation.error instanceof Error
                ? saveMutation.error.message
                : t("common.errorTitle")}
            </p>
          )}

          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={saveMutation.isPending}>
              {saveMutation.isPending ? t("common.saving") : t("common.save")}
            </Button>
          </div>
        </form>
      </Modal>

      <ConfirmDialog
        open={Boolean(confirmDeleteFood)}
        onClose={() => setConfirmDeleteFood(null)}
        onConfirm={() => confirmDeleteFood && deleteMutation.mutate(confirmDeleteFood)}
        title={t("common.delete")}
        description={
          confirmDeleteFood
            ? `${confirmDeleteFood.name} — ${t("common.confirmDelete")}`
            : undefined
        }
        confirmLabel={t("common.delete")}
        cancelLabel={t("common.cancel")}
        loading={deleteMutation.isPending}
      />
    </AdminShell>
  );
}
