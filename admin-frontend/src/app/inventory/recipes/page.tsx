"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  AlertTriangle,
  Archive,
  BarChart2,
  Copy,
  Eye,
  Pencil,
  Plus,
  RotateCcw,
  Settings2,
  Trash2,
} from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { FilterBar, FilterResetButton, FilterSearch } from "@/components/shared/filter-bar";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  PaginationControls,
  StatusBadge,
} from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { formatUsd } from "@/lib/utils";
import type {
  FoodRecipeSetup,
  Ingredient,
  MeasurementUnit,
  MenuProfitabilityReport,
  ModifierAdjustmentType,
  Recipe,
  RecipeCostBreakdown,
} from "@/types";

export default function RecipesPage() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");

  const [formOpen, setFormOpen] = useState(false);
  const [editing, setEditing] = useState<Recipe | null>(null);
  const [foodId, setFoodId] = useState("");
  const [choiceId, setChoiceId] = useState("");
  const [name, setName] = useState("");
  const [yieldQty, setYieldQty] = useState("1");
  const [changeNote, setChangeNote] = useState("");
  const [recipeLines, setRecipeLines] = useState<
    Array<{ ingredientId: string; unitId: string; quantity: string; wastagePercent: string }>
  >([{ ingredientId: "", unitId: "", quantity: "1", wastagePercent: "0" }]);

  const [detailId, setDetailId] = useState<number | null>(null);
  const [confirmRecipe, setConfirmRecipe] = useState<Recipe | null>(null);
  const [setupFoodId, setSetupFoodId] = useState<number | null>(null);
  const [modifierDraft, setModifierDraft] = useState<
    Array<{
      food_option_choice_id: string;
      food_addon_id: string;
      ingredient_id: string;
      unit_id: string;
      adjustment_type: ModifierAdjustmentType;
      quantity: string;
    }>
  >([]);
  const [comboDraft, setComboDraft] = useState<
    Array<{ component_food_id: string; quantity: string }>
  >([]);

  const enabled = Boolean(session.authenticated);

  const recipesQuery = useQuery({
    queryKey: ["admin-recipes", page, searchQuery],
    queryFn: async () => {
      const qs = new URLSearchParams({ page: String(page), per_page: "24" });
      if (searchQuery) qs.set("q", searchQuery);
      return api.get<Recipe[]>(`/admin/recipes?${qs.toString()}`);
    },
    enabled,
  });

  const menuProductsQuery = useQuery({
    queryKey: ["menu-profitability-foods"],
    queryFn: async () =>
      (await api.get<MenuProfitabilityReport>("/admin/reports/menu-profitability")).data,
    enabled,
  });

  const ingredientsQuery = useQuery({
    queryKey: ["ingredients-mini"],
    queryFn: async () => (await api.get<Ingredient[]>("/admin/ingredients?per_page=100")).data,
    enabled,
  });

  const unitsQuery = useQuery({
    queryKey: ["measurement-units"],
    queryFn: async () => (await api.get<MeasurementUnit[]>("/admin/units?active_only=1")).data,
    enabled,
  });

  const detailQuery = useQuery({
    queryKey: ["recipe-detail", detailId],
    queryFn: async () =>
      (
        await api.get<{
          recipe: Recipe;
          costBreakdown: RecipeCostBreakdown;
        }>(`/admin/recipes/${detailId}`)
      ).data,
    enabled: Boolean(session.authenticated && detailId),
  });

  const foodSetupQuery = useQuery({
    queryKey: ["food-recipe-setup", setupFoodId],
    queryFn: async () => {
      const data = (await api.get<FoodRecipeSetup>(`/admin/foods/${setupFoodId}/recipe-setup`)).data;
      setModifierDraft(
        data.modifiers.map((m) => ({
          food_option_choice_id: m.foodOptionChoiceId ? String(m.foodOptionChoiceId) : "",
          food_addon_id: m.foodAddonId ? String(m.foodAddonId) : "",
          ingredient_id: String(m.ingredientId),
          unit_id: m.unitId ? String(m.unitId) : "",
          adjustment_type: m.adjustmentType,
          quantity: String(m.quantity),
        }))
      );
      setComboDraft(
        data.comboItems.map((c) => ({
          component_food_id: String(c.componentFoodId),
          quantity: String(c.quantity),
        }))
      );
      return data;
    },
    enabled: Boolean(session.authenticated && setupFoodId),
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        food_id: editing ? editing.foodId : Number(foodId),
        food_option_choice_id: choiceId ? Number(choiceId) : null,
        name: name.trim() || undefined,
        yield_quantity: Number(yieldQty || 1),
        change_note: changeNote.trim() || undefined,
        items: recipeLines.map((l) => ({
          ingredient_id: Number(l.ingredientId),
          unit_id: Number(l.unitId),
          quantity: Number(l.quantity),
          wastage_percent: Number(l.wastagePercent || 0),
        })),
      };
      if (editing) {
        return api.put(`/admin/recipes/${editing.id}`, payload);
      }
      return api.post("/admin/recipes", payload);
    },
    onSuccess: async () => {
      setFormOpen(false);
      await queryClient.invalidateQueries({ queryKey: ["admin-recipes"] });
      await queryClient.invalidateQueries({ queryKey: ["recipe-detail"] });
      await queryClient.invalidateQueries({ queryKey: ["menu-profitability-foods"] });
    },
  });

  const duplicateMutation = useMutation({
    mutationFn: async (id: number) => api.post(`/admin/recipes/${id}/duplicate`),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["admin-recipes"] });
    },
  });

  const archiveMutation = useMutation({
    mutationFn: async (id: number) => api.post(`/admin/recipes/${id}/archive`),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["admin-recipes"] });
    },
    onSettled: () => setConfirmRecipe(null),
  });

  const saveSetupMutation = useMutation({
    mutationFn: async () => {
      if (!setupFoodId) return;
      await api.put(`/admin/foods/${setupFoodId}/recipe-modifiers`, {
        modifiers: modifierDraft.map((m) => ({
          food_option_choice_id: m.food_option_choice_id ? Number(m.food_option_choice_id) : null,
          food_addon_id: m.food_addon_id ? Number(m.food_addon_id) : null,
          ingredient_id: Number(m.ingredient_id),
          unit_id: m.unit_id ? Number(m.unit_id) : undefined,
          adjustment_type: m.adjustment_type,
          quantity: Number(m.quantity),
        })),
      });
      await api.put(`/admin/foods/${setupFoodId}/combo-items`, {
        components: comboDraft.map((c) => ({
          component_food_id: Number(c.component_food_id),
          quantity: Number(c.quantity || 1),
        })),
      });
    },
    onSuccess: async () => {
      setSetupFoodId(null);
      await queryClient.invalidateQueries({ queryKey: ["admin-recipes"] });
    },
  });

  function openCreate() {
    setEditing(null);
    const firstFood = menuProductsQuery.data?.items[0];
    setFoodId(firstFood ? String(firstFood.foodId) : "");
    setChoiceId("");
    setName("");
    setYieldQty("1");
    setChangeNote("");
    setRecipeLines([{ ingredientId: "", unitId: "", quantity: "1", wastagePercent: "0" }]);
    saveMutation.reset();
    setFormOpen(true);
  }

  function openEdit(r: Recipe) {
    setEditing(r);
    setFoodId(String(r.foodId));
    setChoiceId(r.foodOptionChoiceId ? String(r.foodOptionChoiceId) : "");
    setName(r.name);
    setYieldQty(String(r.yieldQuantity));
    setChangeNote("");
    setRecipeLines(
      (r.items ?? []).map((it) => ({
        ingredientId: String(it.ingredientId),
        unitId: String(it.unitId),
        quantity: String(it.quantity),
        wastagePercent: String(it.wastagePercent),
      }))
    );
    saveMutation.reset();
    setFormOpen(true);
  }

  const recipes = recipesQuery.data?.data ?? [];
  const meta = recipesQuery.data?.meta;
  const ingredients = ingredientsQuery.data ?? [];
  const units = unitsQuery.data ?? [];
  const uniqueFoods = Array.from(
    new Map(
      (menuProductsQuery.data?.items ?? []).map((m) => [
        m.foodId,
        { id: m.foodId, name: m.name, sellingPrice: m.sellingPrice },
      ])
    ).values()
  );

  return (
    <AdminShell title={t("rec.title")} subtitle={t("rec.subtitle")}>
      <div className="space-y-4">
        <FilterBar
          actions={
            <>
              <Link href="/inventory/recipes/cost-analysis">
                <Button size="sm" variant="outline">
                  <BarChart2 className="h-4 w-4" aria-hidden />
                  {t("nav.menuCostAnalysis")}
                </Button>
              </Link>
              <Button size="sm" onClick={openCreate}>
                <Plus className="h-4 w-4" aria-hidden />
                {t("rec.createRecipe")}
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
            placeholder={t("common.search")}
          />

          <FilterResetButton
            visible={Boolean(searchInput.trim() || searchQuery)}
            onReset={() => {
              setSearchInput("");
              setSearchQuery("");
              setPage(1);
            }}
          />
        </FilterBar>

        {recipesQuery.isLoading ? (
          <LoadingSkeleton rows={6} />
        ) : recipesQuery.isError ? (
          <ErrorState
            message={recipesQuery.error instanceof Error ? recipesQuery.error.message : t("common.errorTitle")}
            onRetry={() => recipesQuery.refetch()}
          />
        ) : recipes.length === 0 ? (
          <EmptyState title={t("common.emptyTitle")} />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[920px] text-left text-xs">
                  <thead className="border-b border-border bg-background/60 uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3 font-semibold">{t("rec.foodItem")}</th>
                      <th className="px-4 py-3 font-semibold">{t("rec.sellingPrice")}</th>
                      <th className="px-4 py-3 font-semibold">{t("rec.costPerServing")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.foodCostPct")}</th>
                      <th className="px-4 py-3 font-semibold">{t("rec.grossProfit")}</th>
                      <th className="px-4 py-3 font-semibold">{t("common.status")}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {recipes.map((r) => (
                      <tr key={r.id} className="hover:bg-background/40">
                        <td className="px-4 py-3">
                          <p className="font-bold text-foreground">
                            {r.name}
                            {r.variationName ? ` (${r.variationName})` : ""}
                          </p>
                          <p className="text-[11px] text-muted">
                            {r.foodName} · v{r.version}
                          </p>
                        </td>
                        <td className="px-4 py-3 font-semibold">{formatUsd(r.foodSellingPrice)}</td>
                        <td className="px-4 py-3 font-bold text-primary">
                          {r.cachedUnitCost !== null ? formatUsd(r.cachedUnitCost) : "—"}
                        </td>
                        <td className="px-4 py-3 font-semibold">
                          {r.foodCostPercent !== null ? `${r.foodCostPercent.toFixed(1)}%` : "—"}
                        </td>
                        <td className="px-4 py-3 font-bold text-success">
                          {r.estimatedGrossProfit !== null ? formatUsd(r.estimatedGrossProfit) : "—"}
                        </td>
                        <td className="px-4 py-3">
                          <div className="flex flex-wrap items-center gap-1">
                            <StatusBadge
                              value={r.status === "ACTIVE" ? "APPROVED" : "CANCELLED"}
                              label={r.status === "ACTIVE" ? t("common.active") : t("common.archived")}
                            />
                            {!r.costComplete && (
                              <span
                                title={t("rec.costIncompleteWarning")}
                                className="inline-flex items-center gap-1 rounded-full bg-warning/15 px-2 py-0.5 text-[10px] font-bold text-warning"
                              >
                                <AlertTriangle className="h-3 w-3" aria-hidden />
                              </span>
                            )}
                          </div>
                        </td>
                        <td className="px-4 py-3 text-right">
                          <div className="inline-flex gap-1.5">
                            <Button size="sm" variant="outline" onClick={() => setDetailId(r.id)}>
                              <Eye className="h-3.5 w-3.5" aria-hidden />
                            </Button>
                            <Button size="sm" variant="outline" onClick={() => openEdit(r)}>
                              <Pencil className="h-3.5 w-3.5" aria-hidden />
                            </Button>
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() => setSetupFoodId(r.foodId)}
                              title={t("rec.modifiersAndCombos")}
                            >
                              <Settings2 className="h-3.5 w-3.5" aria-hidden />
                            </Button>
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() => duplicateMutation.mutate(r.id)}
                              title={t("common.duplicate")}
                            >
                              <Copy className="h-3.5 w-3.5" aria-hidden />
                            </Button>
                            <Button
                              size="sm"
                              variant="outline"
                              disabled={archiveMutation.isPending}
                              onClick={() => setConfirmRecipe(r)}
                              title={r.status === "ARCHIVED" ? t("common.restore") : t("common.archive")}
                            >
                              {r.status === "ARCHIVED" ? (
                                <RotateCcw className="h-3.5 w-3.5 text-success" aria-hidden />
                              ) : (
                                <Archive className="h-3.5 w-3.5 text-warning" aria-hidden />
                              )}
                            </Button>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
            <PaginationControls meta={meta} onPageChange={setPage} />
          </>
        )}
      </div>

      {/* Create / Edit Recipe Modal */}
      <Modal
        open={formOpen}
        onClose={() => setFormOpen(false)}
        title={editing ? t("rec.editRecipe") : t("rec.createRecipe")}
        size="lg"
      >
        <form
          onSubmit={(e) => {
            e.preventDefault();
            saveMutation.mutate();
          }}
          className="space-y-3 text-xs"
        >
          <div className="grid grid-cols-2 gap-3">
            {!editing && (
              <label className="block">
                <span className="font-semibold">{t("rec.foodItem")}</span>
                <select
                  required
                  value={foodId}
                  onChange={(e) => setFoodId(e.target.value)}
                  className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
                >
                  <option value="">—</option>
                  {uniqueFoods.map((f) => (
                    <option key={f.id} value={f.id}>
                      {f.name} ({formatUsd(f.sellingPrice)})
                    </option>
                  ))}
                </select>
              </label>
            )}
            <label className="block">
              <span className="font-semibold">{t("users.colName")}</span>
              <input
                value={name}
                onChange={(e) => setName(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold">{t("rec.yieldQty")}</span>
              <input
                required
                type="number"
                step="0.01"
                min="0.01"
                value={yieldQty}
                onChange={(e) => setYieldQty(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
              />
            </label>
            <label className="block">
              <span className="font-semibold">{t("common.notes")}</span>
              <input
                value={changeNote}
                onChange={(e) => setChangeNote(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none"
              />
            </label>
          </div>

          <div className="space-y-2 rounded-sm border border-border bg-background/50 p-3">
            <div className="flex items-center justify-between">
              <span className="font-bold">{t("nav.ingredients")}</span>
              <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() =>
                  setRecipeLines((prev) => [
                    ...prev,
                    { ingredientId: "", unitId: "", quantity: "1", wastagePercent: "0" },
                  ])
                }
              >
                <Plus className="h-3.5 w-3.5" aria-hidden />
                {t("common.add")}
              </Button>
            </div>
            {recipeLines.map((line, idx) => (
              <div key={idx} className="grid grid-cols-12 items-center gap-2">
                <select
                  required
                  value={line.ingredientId}
                  onChange={(e) => {
                    const id = e.target.value;
                    const ing = ingredients.find((x) => x.id === Number(id));
                    setRecipeLines((prev) =>
                      prev.map((row, i) =>
                        i === idx
                          ? {
                              ...row,
                              ingredientId: id,
                              unitId: ing ? String(ing.baseUnitId) : row.unitId,
                            }
                          : row
                      )
                    );
                  }}
                  className="col-span-5 h-9 rounded-sm border border-border bg-card px-2"
                >
                  <option value="">—</option>
                  {ingredients.map((ing) => (
                    <option key={ing.id} value={ing.id}>
                      {ing.name} ({ing.baseUnit?.code})
                    </option>
                  ))}
                </select>
                <input
                  required
                  type="number"
                  step="0.0001"
                  min="0.0001"
                  value={line.quantity}
                  onChange={(e) =>
                    setRecipeLines((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, quantity: e.target.value } : row))
                    )
                  }
                  className="col-span-2 h-9 rounded-sm border border-border bg-card px-2"
                />
                <select
                  required
                  value={line.unitId}
                  onChange={(e) =>
                    setRecipeLines((prev) =>
                      prev.map((row, i) => (i === idx ? { ...row, unitId: e.target.value } : row))
                    )
                  }
                  className="col-span-2 h-9 rounded-sm border border-border bg-card px-1.5"
                >
                  {units.map((u) => (
                    <option key={u.id} value={u.id}>
                      {u.code}
                    </option>
                  ))}
                </select>
                <input
                  type="number"
                  step="0.5"
                  min="0"
                  max="100"
                  placeholder={t("rec.wastagePct")}
                  value={line.wastagePercent}
                  onChange={(e) =>
                    setRecipeLines((prev) =>
                      prev.map((row, i) =>
                        i === idx ? { ...row, wastagePercent: e.target.value } : row
                      )
                    )
                  }
                  className="col-span-2 h-9 rounded-sm border border-border bg-card px-2"
                />
                <button
                  type="button"
                  disabled={recipeLines.length <= 1}
                  onClick={() => setRecipeLines((prev) => prev.filter((_, i) => i !== idx))}
                  className="col-span-1 grid h-9 place-items-center text-error disabled:opacity-30"
                >
                  <Trash2 className="h-3.5 w-3.5" aria-hidden />
                </button>
              </div>
            ))}
          </div>

          {saveMutation.isError && (
            <p role="alert" className="text-error">
              {saveMutation.error instanceof Error ? saveMutation.error.message : t("common.errorTitle")}
            </p>
          )}
          <div className="flex justify-end gap-2">
            <Button type="button" variant="outline" onClick={() => setFormOpen(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={saveMutation.isPending}>
              {t("common.save")}
            </Button>
          </div>
        </form>
      </Modal>

      {/* Recipe Cost Breakdown + Version History Modal */}
      <Modal
        open={Boolean(detailId)}
        onClose={() => setDetailId(null)}
        title={detailQuery.data?.recipe.name ?? t("rec.title")}
        size="lg"
      >
        {detailQuery.isLoading || !detailQuery.data ? (
          <LoadingSkeleton rows={5} />
        ) : (
          <div className="space-y-4 text-xs">
            {!detailQuery.data.costBreakdown.costComplete && (
              <div className="flex items-center gap-2 rounded-sm border border-warning/40 bg-warning/10 px-3 py-2 text-warning">
                <AlertTriangle className="h-4 w-4 shrink-0" aria-hidden />
                <span>{t("rec.costIncompleteWarning")}</span>
              </div>
            )}
            <div className="grid grid-cols-4 gap-3 rounded-sm bg-background p-3">
              <div>
                <span className="text-muted">{t("rec.costPerServing")}</span>
                <p className="text-sm font-bold text-primary">
                  {formatUsd(detailQuery.data.costBreakdown.costPerServing)}
                </p>
              </div>
              <div>
                <span className="text-muted">{t("rec.sellingPrice")}</span>
                <p className="text-sm font-bold">{formatUsd(detailQuery.data.costBreakdown.sellingPrice)}</p>
              </div>
              <div>
                <span className="text-muted">{t("inv.foodCostPct")}</span>
                <p className="text-sm font-bold">
                  {detailQuery.data.costBreakdown.foodCostPercent !== null
                    ? `${detailQuery.data.costBreakdown.foodCostPercent.toFixed(1)}%`
                    : "—"}
                </p>
              </div>
              <div>
                <span className="text-muted">{t("rec.grossProfit")}</span>
                <p className="text-sm font-bold text-success">
                  {detailQuery.data.costBreakdown.estimatedGrossProfit !== null
                    ? formatUsd(detailQuery.data.costBreakdown.estimatedGrossProfit)
                    : "—"}
                </p>
              </div>
            </div>

            <table className="w-full text-left">
              <thead className="border-b border-border text-muted">
                <tr>
                  <th className="py-2">{t("nav.ingredients")}</th>
                  <th className="py-2">{t("inv.onHandStock")}</th>
                  <th className="py-2">{t("rec.wastagePct")}</th>
                  <th className="py-2 text-right">{t("orders.colTotal")}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {detailQuery.data.costBreakdown.items.map((line) => (
                  <tr key={line.id}>
                    <td className="py-2 font-semibold">{line.ingredientName}</td>
                    <td className="py-2">
                      {line.recipeQuantity} {line.unitCode} ({line.baseQuantity} {line.baseUnitCode})
                    </td>
                    <td className="py-2">{line.wastagePercent}%</td>
                    <td className="py-2 text-right font-bold">
                      {line.lineCost !== null ? formatUsd(line.lineCost) : "—"}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>

            <div>
              <h4 className="mb-1.5 font-bold">{t("rec.versionHistory")}</h4>
              <div className="space-y-1.5">
                {(detailQuery.data.recipe.versions ?? []).map((v) => (
                  <div
                    key={v.id}
                    className="flex items-center justify-between rounded-sm border border-border bg-background/60 px-3 py-2"
                  >
                    <span>
                      <strong>v{v.version}</strong> · {v.changeNote ?? "—"}
                    </span>
                    <span className="font-bold text-primary">
                      {v.costPerServingSnapshot !== null ? formatUsd(v.costPerServingSnapshot) : "—"}
                    </span>
                  </div>
                ))}
              </div>
            </div>
          </div>
        )}
      </Modal>

      {/* Modifiers & Combo Setup Modal */}
      <Modal
        open={Boolean(setupFoodId)}
        onClose={() => setSetupFoodId(null)}
        title={foodSetupQuery.data ? `${t("rec.modifiersAndCombos")} · ${foodSetupQuery.data.foodName}` : t("rec.modifiersAndCombos")}
        size="lg"
      >
        {foodSetupQuery.isLoading || !foodSetupQuery.data ? (
          <LoadingSkeleton rows={4} />
        ) : (
          <div className="space-y-4 text-xs">
            <div className="space-y-2 rounded-sm border border-border bg-background/50 p-3">
              <div className="flex items-center justify-between">
                <span className="font-bold">{t("foods.optionGroups")} / {t("foods.addons")}</span>
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() =>
                    setModifierDraft((prev) => [
                      ...prev,
                      {
                        food_option_choice_id: "",
                        food_addon_id: "",
                        ingredient_id: String(ingredients[0]?.id ?? ""),
                        unit_id: String(ingredients[0]?.baseUnitId ?? ""),
                        adjustment_type: "ADD",
                        quantity: "1",
                      },
                    ])
                  }
                >
                  <Plus className="h-3.5 w-3.5" aria-hidden />
                  {t("common.add")}
                </Button>
              </div>
              {modifierDraft.map((mod, idx) => (
                <div key={idx} className="grid grid-cols-12 items-center gap-1.5">
                  <select
                    value={mod.food_option_choice_id ? `c:${mod.food_option_choice_id}` : mod.food_addon_id ? `a:${mod.food_addon_id}` : ""}
                    onChange={(e) => {
                      const val = e.target.value;
                      setModifierDraft((prev) =>
                        prev.map((r, i) =>
                          i === idx
                            ? {
                                ...r,
                                food_option_choice_id: val.startsWith("c:") ? val.slice(2) : "",
                                food_addon_id: val.startsWith("a:") ? val.slice(2) : "",
                              }
                            : r
                        )
                      );
                    }}
                    className="col-span-4 h-8 rounded-sm border border-border bg-card px-1.5"
                  >
                    <option value="">—</option>
                    {foodSetupQuery.data.optionGroups.flatMap((g) =>
                      g.choices.map((c) => (
                        <option key={`c-${c.dbId}`} value={`c:${c.dbId}`}>
                          {g.name}: {c.name}
                        </option>
                      ))
                    )}
                    {foodSetupQuery.data.addons.map((a) => (
                      <option key={`a-${a.dbId}`} value={`a:${a.dbId}`}>
                        + {a.name}
                      </option>
                    ))}
                  </select>
                  <select
                    value={mod.adjustment_type}
                    onChange={(e) =>
                      setModifierDraft((prev) =>
                        prev.map((r, i) =>
                          i === idx
                            ? { ...r, adjustment_type: e.target.value as ModifierAdjustmentType }
                            : r
                        )
                      )
                    }
                    className="col-span-2 h-8 rounded-sm border border-border bg-card px-1.5"
                  >
                    <option value="ADD">ADD</option>
                    <option value="MULTIPLY">MULTIPLY</option>
                    <option value="REPLACE">REPLACE</option>
                    <option value="EXCLUDE">EXCLUDE</option>
                  </select>
                  <select
                    value={mod.ingredient_id}
                    onChange={(e) =>
                      setModifierDraft((prev) =>
                        prev.map((r, i) => (i === idx ? { ...r, ingredient_id: e.target.value } : r))
                      )
                    }
                    className="col-span-3 h-8 rounded-sm border border-border bg-card px-1.5"
                  >
                    {ingredients.map((ing) => (
                      <option key={ing.id} value={ing.id}>
                        {ing.name}
                      </option>
                    ))}
                  </select>
                  <input
                    type="number"
                    step="0.01"
                    min="0"
                    value={mod.quantity}
                    onChange={(e) =>
                      setModifierDraft((prev) =>
                        prev.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r))
                      )
                    }
                    className="col-span-2 h-8 rounded-sm border border-border bg-card px-2"
                  />
                  <button
                    type="button"
                    onClick={() => setModifierDraft((prev) => prev.filter((_, i) => i !== idx))}
                    className="col-span-1 grid h-8 place-items-center text-error"
                  >
                    <Trash2 className="h-3.5 w-3.5" aria-hidden />
                  </button>
                </div>
              ))}
            </div>

            <div className="space-y-2 rounded-sm border border-border bg-background/50 p-3">
              <div className="flex items-center justify-between">
                <span className="font-bold">{t("foods.isCombo")}</span>
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() =>
                    setComboDraft((prev) => [
                      ...prev,
                      { component_food_id: String(uniqueFoods[0]?.id ?? ""), quantity: "1" },
                    ])
                  }
                >
                  <Plus className="h-3.5 w-3.5" aria-hidden />
                  {t("common.add")}
                </Button>
              </div>
              {comboDraft.map((comp, idx) => (
                <div key={idx} className="grid grid-cols-12 items-center gap-2">
                  <select
                    value={comp.component_food_id}
                    onChange={(e) =>
                      setComboDraft((prev) =>
                        prev.map((r, i) =>
                          i === idx ? { ...r, component_food_id: e.target.value } : r
                        )
                      )
                    }
                    className="col-span-8 h-8 rounded-sm border border-border bg-card px-2"
                  >
                    {uniqueFoods.map((f) => (
                      <option key={f.id} value={f.id}>
                        {f.name}
                      </option>
                    ))}
                  </select>
                  <input
                    type="number"
                    step="0.5"
                    min="0.5"
                    value={comp.quantity}
                    onChange={(e) =>
                      setComboDraft((prev) =>
                        prev.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r))
                      )
                    }
                    className="col-span-3 h-8 rounded-sm border border-border bg-card px-2"
                  />
                  <button
                    type="button"
                    onClick={() => setComboDraft((prev) => prev.filter((_, i) => i !== idx))}
                    className="col-span-1 grid h-8 place-items-center text-error"
                  >
                    <Trash2 className="h-3.5 w-3.5" aria-hidden />
                  </button>
                </div>
              ))}
            </div>

            {saveSetupMutation.isError && (
              <p role="alert" className="text-error">
                {saveSetupMutation.error instanceof Error ? saveSetupMutation.error.message : t("common.errorTitle")}
              </p>
            )}
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setSetupFoodId(null)}>
                {t("common.cancel")}
              </Button>
              <Button type="button" disabled={saveSetupMutation.isPending} onClick={() => saveSetupMutation.mutate()}>
                {t("common.save")}
              </Button>
            </div>
          </div>
        )}
      </Modal>

      <ConfirmDialog
        open={Boolean(confirmRecipe)}
        onClose={() => setConfirmRecipe(null)}
        onConfirm={() => confirmRecipe && archiveMutation.mutate(confirmRecipe.id)}
        title={confirmRecipe?.status === "ARCHIVED" ? t("common.restore") : t("common.archive")}
        description={
          confirmRecipe
            ? `${confirmRecipe.name || confirmRecipe.foodName || ""} — ${
                confirmRecipe.status === "ARCHIVED"
                  ? t("common.confirmRestore")
                  : t("common.confirmArchive")
              }`
            : undefined
        }
        confirmLabel={confirmRecipe?.status === "ARCHIVED" ? t("common.restore") : t("common.archive")}
        cancelLabel={t("common.cancel")}
        loading={archiveMutation.isPending}
        variant={confirmRecipe?.status === "ARCHIVED" ? "default" : "destructive"}
      />
    </AdminShell>
  );
}
