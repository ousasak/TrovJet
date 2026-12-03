"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Archive, Eye, Pencil, Plus, RotateCcw, Trash2 } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { InventorySubnav } from "@/components/shared/inventory-subnav";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import {
  FilterBar,
  FilterResetButton,
  FilterSearch,
  FilterSelect,
} from "@/components/shared/filter-bar";
import { AdminShell } from "@/components/layout/app-shell";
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
import { stockStateLabelKey } from "@/lib/labels";
import { formatUsd, resolveMediaUrl } from "@/lib/utils";
import type {
  Ingredient,
  IngredientCategory,
  MeasurementUnit,
  Supplier,
} from "@/types";

export default function IngredientsPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [page, setPage] = useState(1);
  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");
  const [categoryFilter, setCategoryFilter] = useState("");
  const [supplierFilter, setSupplierFilter] = useState("");
  const [stockStateFilter, setStockStateFilter] = useState("");
  const [statusFilter, setStatusFilter] = useState("ACTIVE");

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Ingredient | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [confirmAction, setConfirmAction] = useState<{
    type: "archive" | "delete";
    item: Ingredient;
  } | null>(null);

  // Form states
  const [sku, setSku] = useState("");
  const [nameEn, setNameEn] = useState("");
  const [nameKm, setNameKm] = useState("");
  const [imageUrl, setImageUrl] = useState("");
  const [description, setDescription] = useState("");
  const [categoryId, setCategoryId] = useState("");
  const [baseUnitId, setBaseUnitId] = useState("");
  const [purchaseUnitId, setPurchaseUnitId] = useState("");
  const [conversionFactor, setConversionFactor] = useState("");
  const [supplierId, setSupplierId] = useState("");
  const [storageLocation, setStorageLocation] = useState("");
  const [minimumStock, setMinimumStock] = useState("0");
  const [reorderLevel, setReorderLevel] = useState("0");
  const [averageUnitCost, setAverageUnitCost] = useState("");
  const [initialStock, setInitialStock] = useState("");
  const [trackExpiry, setTrackExpiry] = useState(false);
  const [trackBatch, setTrackBatch] = useState(false);

  const enabled = Boolean(session.authenticated);

  const ingredientsQuery = useQuery({
    queryKey: [
      "admin-ingredients",
      page,
      searchQuery,
      categoryFilter,
      supplierFilter,
      stockStateFilter,
      statusFilter,
    ],
    queryFn: async () => {
      const qs = new URLSearchParams({
        page: String(page),
        per_page: "20",
        status: statusFilter,
      });
      if (searchQuery) qs.set("q", searchQuery);
      if (categoryFilter) qs.set("category_id", categoryFilter);
      if (supplierFilter) qs.set("supplier_id", supplierFilter);
      if (stockStateFilter) qs.set("stock_state", stockStateFilter);
      return api.get<Ingredient[]>(`/admin/ingredients?${qs.toString()}`);
    },
    enabled,
  });

  const categoriesQuery = useQuery({
    queryKey: ["ingredient-categories"],
    queryFn: async () => (await api.get<IngredientCategory[]>("/admin/ingredients/categories")).data,
    enabled,
  });

  const unitsQuery = useQuery({
    queryKey: ["measurement-units"],
    queryFn: async () => (await api.get<MeasurementUnit[]>("/admin/units?active_only=1")).data,
    enabled,
  });

  const suppliersQuery = useQuery({
    queryKey: ["suppliers-dropdown"],
    queryFn: async () => (await api.get<Supplier[]>("/admin/suppliers?per_page=100")).data,
    enabled,
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload: Record<string, unknown> = {
        ingredient_category_id: Number(categoryId),
        sku: sku.trim() || undefined,
        name: nameEn.trim() || nameKm.trim(),
        name_en: nameEn.trim() || undefined,
        name_km: nameKm.trim() || undefined,
        image_url: imageUrl.trim() || undefined,
        description: description.trim() || undefined,
        base_unit_id: Number(baseUnitId),
        purchase_unit_id: purchaseUnitId ? Number(purchaseUnitId) : undefined,
        purchase_conversion_factor: conversionFactor ? Number(conversionFactor) : undefined,
        preferred_supplier_id: supplierId ? Number(supplierId) : null,
        storage_location: storageLocation.trim() || undefined,
        minimum_stock: Number(minimumStock || 0),
        reorder_level: Number(reorderLevel || 0),
        average_unit_cost: averageUnitCost !== "" ? Number(averageUnitCost) : undefined,
        track_expiry: trackExpiry,
        track_batch: trackBatch,
      };
      if (!editing && initialStock !== "" && Number(initialStock) > 0) {
        payload.initial_stock = Number(initialStock);
      }
      if (editing) {
        return api.put<Ingredient>(`/admin/ingredients/${editing.id}`, payload);
      }
      return api.post<Ingredient>("/admin/ingredients", payload);
    },
    onSuccess: async () => {
      setModalOpen(false);
      await queryClient.invalidateQueries({ queryKey: ["admin-ingredients"] });
      await queryClient.invalidateQueries({ queryKey: ["inventory-dashboard"] });
    },
  });

  const archiveMutation = useMutation({
    mutationFn: async (id: number) => api.post(`/admin/ingredients/${id}/archive`),
    onSuccess: async () => {
      setActionError(null);
      await queryClient.invalidateQueries({ queryKey: ["admin-ingredients"] });
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : t("common.errorTitle"));
    },
    onSettled: () => setConfirmAction(null),
  });

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => api.delete(`/admin/ingredients/${id}`),
    onSuccess: async () => {
      setActionError(null);
      await queryClient.invalidateQueries({ queryKey: ["admin-ingredients"] });
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : t("common.errorTitle"));
    },
    onSettled: () => setConfirmAction(null),
  });

  function openCreate() {
    setEditing(null);
    setSku("");
    setNameEn("");
    setNameKm("");
    setImageUrl("");
    setDescription("");
    setCategoryId(String(categoriesQuery.data?.[0]?.id ?? ""));
    setBaseUnitId(String(unitsQuery.data?.[0]?.id ?? ""));
    setPurchaseUnitId(String(unitsQuery.data?.[0]?.id ?? ""));
    setConversionFactor("");
    setSupplierId("");
    setStorageLocation("");
    setMinimumStock("5");
    setReorderLevel("10");
    setAverageUnitCost("");
    setInitialStock("");
    setTrackExpiry(false);
    setTrackBatch(false);
    saveMutation.reset();
    setModalOpen(true);
  }

  function openEdit(item: Ingredient) {
    setEditing(item);
    setSku(item.sku);
    setNameEn(item.nameEn ?? item.name);
    setNameKm(item.nameKm ?? "");
    setImageUrl(item.imageUrl ?? "");
    setDescription(item.description ?? "");
    setCategoryId(String(item.ingredientCategoryId));
    setBaseUnitId(String(item.baseUnitId));
    setPurchaseUnitId(item.purchaseUnitId ? String(item.purchaseUnitId) : String(item.baseUnitId));
    const pConv = (item.conversions ?? []).find((c) => c.fromUnitId === item.purchaseUnitId);
    setConversionFactor(pConv ? String(pConv.factor) : "");
    setSupplierId(item.preferredSupplierId ? String(item.preferredSupplierId) : "");
    setStorageLocation(item.storageLocation ?? "");
    setMinimumStock(String(item.minimumStock));
    setReorderLevel(String(item.reorderLevel));
    setAverageUnitCost(item.averageUnitCost !== null ? String(item.averageUnitCost) : "");
    setInitialStock("");
    setTrackExpiry(item.trackExpiry);
    setTrackBatch(item.trackBatch);
    saveMutation.reset();
    setModalOpen(true);
  }

  const hasActiveFilters = Boolean(
    categoryFilter ||
      supplierFilter ||
      stockStateFilter ||
      statusFilter !== "ACTIVE" ||
      searchInput.trim() ||
      searchQuery
  );

  function resetFilters() {
    setCategoryFilter("");
    setSupplierFilter("");
    setStockStateFilter("");
    setStatusFilter("ACTIVE");
    setSearchInput("");
    setSearchQuery("");
    setPage(1);
  }

  const ingredients = ingredientsQuery.data?.data ?? [];
  const meta = ingredientsQuery.data?.meta;
  const categories = categoriesQuery.data ?? [];
  const units = unitsQuery.data ?? [];
  const suppliers = suppliersQuery.data ?? [];

  return (
    <AdminShell title={t("inv.ingredientsTitle")} subtitle={t("inv.ingredientsSubtitle")}>
      <InventorySubnav />

      <div className="space-y-4">
        <FilterBar
          actions={
            <Button size="sm" onClick={openCreate}>
              <Plus className="h-4 w-4" aria-hidden />
              {t("inv.createIngredient")}
            </Button>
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

          <FilterSelect
            label={t("inv.category")}
            value={categoryFilter}
            onChange={(val) => {
              setCategoryFilter(val);
              setPage(1);
            }}
            options={categories.map((c) => ({
              value: String(c.id),
              label: locale === "km" && c.nameKm ? c.nameKm : c.name,
            }))}
          />

          <FilterSelect
            label={t("inv.preferredSupplier")}
            value={supplierFilter}
            onChange={(val) => {
              setSupplierFilter(val);
              setPage(1);
            }}
            options={suppliers.map((s) => ({
              value: String(s.id),
              label: s.name,
            }))}
          />

          <FilterSelect
            label={t("inv.stockState")}
            value={stockStateFilter}
            onChange={(val) => {
              setStockStateFilter(val);
              setPage(1);
            }}
            options={[
              { value: "LOW_STOCK", label: t("inv.stockLow") },
              { value: "OUT_OF_STOCK", label: t("inv.stockOut") },
              { value: "IN_STOCK", label: t("inv.stockIn") },
            ]}
          />

          <FilterSelect
            label={t("common.status")}
            value={statusFilter}
            includeAll={false}
            onChange={(val) => {
              setStatusFilter(val);
              setPage(1);
            }}
            options={[
              { value: "ACTIVE", label: `${t("common.status")}: ${t("common.active")}` },
              { value: "ARCHIVED", label: `${t("common.status")}: ${t("common.archived")}` },
              { value: "ALL", label: `${t("common.status")}: ${t("common.all")}` },
            ]}
          />

          <FilterResetButton visible={hasActiveFilters} onReset={resetFilters} />
        </FilterBar>

        {actionError && (
          <div role="alert" className="rounded-sm border border-error/30 bg-error/5 px-4 py-2.5 text-xs font-semibold text-error">
            {actionError}
          </div>
        )}

        {ingredientsQuery.isLoading ? (
          <LoadingSkeleton rows={6} />
        ) : ingredientsQuery.isError ? (
          <ErrorState
            message={
              ingredientsQuery.error instanceof Error
                ? ingredientsQuery.error.message
                : t("common.errorTitle")
            }
            onRetry={() => ingredientsQuery.refetch()}
          />
        ) : ingredients.length === 0 ? (
          <EmptyState title={t("common.emptyTitle")} />
        ) : (
          <>
            <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[960px] text-left text-xs">
                  <thead className="border-b border-border bg-background/60 uppercase text-muted">
                    <tr>
                      <th className="px-4 py-3 font-semibold">{t("inv.sku")} / {t("users.colName")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.category")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.onHandStock")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.availableStock")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.avgUnitCost")}</th>
                      <th className="px-4 py-3 font-semibold">{t("inv.valuationUsd")}</th>
                      <th className="px-4 py-3 font-semibold">{t("common.status")}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t("common.actions")}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {ingredients.map((item) => {
                      const img = resolveMediaUrl(item.imageUrl, API_BASE_URL);
                      const unitCode = item.baseUnit?.code ?? "";
                      const displayName = locale === "km" && item.nameKm ? item.nameKm : item.name;
                      return (
                        <tr key={item.id} className="hover:bg-background/40">
                          <td className="px-4 py-3">
                            <div className="flex items-center gap-3">
                              {img ? (
                                // eslint-disable-next-line @next/next/no-img-element
                                <img src={img} alt={displayName} className="h-9 w-9 rounded-md object-cover" />
                              ) : (
                                <div className="grid h-9 w-9 place-items-center rounded-md bg-primary-soft text-[11px] font-bold text-primary">
                                  {unitCode}
                                </div>
                              )}
                              <div>
                                <Link
                                  href={`/inventory/ingredients/${item.id}`}
                                  className="font-bold text-foreground hover:text-primary"
                                >
                                  {displayName}
                                </Link>
                                <p className="font-mono text-[11px] text-muted">{item.sku}</p>
                              </div>
                            </div>
                          </td>
                          <td className="px-4 py-3 text-muted">
                            {locale === "km" && item.category?.nameKm
                              ? item.category.nameKm
                              : (item.category?.name ?? "—")}
                          </td>
                          <td className="px-4 py-3 font-semibold text-foreground">
                            {item.currentStock} {unitCode}
                          </td>
                          <td className="px-4 py-3 font-bold text-foreground">
                            {item.availableStock} {unitCode}
                          </td>
                          <td className="px-4 py-3 text-foreground">
                            {item.averageUnitCost !== null ? `${formatUsd(item.averageUnitCost)}/${unitCode}` : "—"}
                          </td>
                          <td className="px-4 py-3 font-semibold text-foreground">
                            {formatUsd(item.stockValuationUsd)}
                          </td>
                          <td className="px-4 py-3">
                            <div className="flex flex-wrap gap-1">
                              <StatusBadge
                                value={item.stockState}
                                label={t(stockStateLabelKey(item.stockState))}
                              />
                              {item.status === "ARCHIVED" && (
                                <StatusBadge value="CANCELLED" label={t("common.archived")} />
                              )}
                            </div>
                          </td>
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1.5">
                              <Link href={`/inventory/ingredients/${item.id}`}>
                                <Button size="sm" variant="outline" title={t("common.viewDetails")}>
                                  <Eye className="h-3.5 w-3.5" aria-hidden />
                                </Button>
                              </Link>
                              <Button
                                size="sm"
                                variant="outline"
                                onClick={() => openEdit(item)}
                                title={t("common.edit")}
                              >
                                <Pencil className="h-3.5 w-3.5" aria-hidden />
                              </Button>
                              <Button
                                size="sm"
                                variant="outline"
                                disabled={archiveMutation.isPending}
                                onClick={() => setConfirmAction({ type: "archive", item })}
                                title={item.status === "ARCHIVED" ? t("common.restore") : t("common.archive")}
                              >
                                {item.status === "ARCHIVED" ? (
                                  <RotateCcw className="h-3.5 w-3.5 text-success" aria-hidden />
                                ) : (
                                  <Archive className="h-3.5 w-3.5 text-warning" aria-hidden />
                                )}
                              </Button>
                              <Button
                                size="sm"
                                variant="outline"
                                disabled={deleteMutation.isPending}
                                onClick={() => setConfirmAction({ type: "delete", item })}
                                title={t("common.delete")}
                              >
                                <Trash2 className="h-3.5 w-3.5 text-error" aria-hidden />
                              </Button>
                            </div>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </div>
            <PaginationControls meta={meta} onPageChange={setPage} />
          </>
        )}
      </div>

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? t("inv.editIngredient") : t("inv.createIngredient")}
        size="lg"
      >
        <form
          onSubmit={(e) => {
            e.preventDefault();
            saveMutation.mutate();
          }}
          className="space-y-4 text-xs"
        >
          <div className="grid gap-3 sm:grid-cols-2">
            <label className="block">
              <span className="font-semibold text-foreground">{t("inv.sku")}</span>
              <input
                value={sku}
                onChange={(e) => setSku(e.target.value.toUpperCase())}
                placeholder="ING-001"
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 font-mono outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold text-foreground">{t("inv.category")}</span>
              <select
                required
                value={categoryId}
                onChange={(e) => setCategoryId(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              >
                <option value="">—</option>
                {categories.map((c) => (
                  <option key={c.id} value={c.id}>
                    {locale === "km" && c.nameKm ? c.nameKm : c.name}
                  </option>
                ))}
              </select>
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("inv.nameEn")}</span>
              <input
                required={!nameKm.trim()}
                value={nameEn}
                onChange={(e) => setNameEn(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold text-foreground">{t("inv.nameKm")}</span>
              <input
                value={nameKm}
                onChange={(e) => setNameKm(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("inv.baseUnit")}</span>
              <select
                required
                value={baseUnitId}
                onChange={(e) => setBaseUnitId(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              >
                <option value="">—</option>
                {units.map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.name} ({u.code})
                  </option>
                ))}
              </select>
            </label>
            <label className="block">
              <span className="font-semibold text-foreground">{t("inv.purchaseUnit")}</span>
              <select
                value={purchaseUnitId}
                onChange={(e) => setPurchaseUnitId(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              >
                <option value="">—</option>
                {units.map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.name} ({u.code})
                  </option>
                ))}
              </select>
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("inv.conversionFactor")}</span>
              <input
                type="number"
                step="0.0001"
                min="0"
                value={conversionFactor}
                onChange={(e) => setConversionFactor(e.target.value)}
                placeholder="1 purchase = N base"
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold text-foreground">{t("inv.preferredSupplier")}</span>
              <select
                value={supplierId}
                onChange={(e) => setSupplierId(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              >
                <option value="">—</option>
                {suppliers.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.name}
                  </option>
                ))}
              </select>
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("inv.minStock")}</span>
              <input
                type="number"
                step="0.01"
                min="0"
                value={minimumStock}
                onChange={(e) => setMinimumStock(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
            <label className="block">
              <span className="font-semibold text-foreground">{t("inv.reorderLevel")}</span>
              <input
                type="number"
                step="0.01"
                min="0"
                value={reorderLevel}
                onChange={(e) => setReorderLevel(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>

            <label className="block">
              <span className="font-semibold text-foreground">{t("inv.avgUnitCost")}</span>
              <input
                type="number"
                step="0.0001"
                min="0"
                value={averageUnitCost}
                onChange={(e) => setAverageUnitCost(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
            {!editing && (
              <label className="block">
                <span className="font-semibold text-foreground">{t("inv.initialStock")}</span>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={initialStock}
                  onChange={(e) => setInitialStock(e.target.value)}
                  className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
                />
              </label>
            )}

            <label className="block sm:col-span-2">
              <span className="font-semibold text-foreground">{t("inv.storageLocation")}</span>
              <input
                value={storageLocation}
                onChange={(e) => setStorageLocation(e.target.value)}
                className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
              />
            </label>
          </div>

          <ImageUploadField
            label={t("common.uploadImage")}
            value={imageUrl}
            onChange={setImageUrl}
            folder="ingredients"
          />

          <div className="flex flex-wrap gap-5 pt-1">
            <label className="inline-flex cursor-pointer items-center gap-2 font-medium text-foreground">
              <input
                type="checkbox"
                checked={trackExpiry}
                onChange={(e) => setTrackExpiry(e.target.checked)}
                className="h-4 w-4 accent-[var(--primary)]"
              />
              <span>{t("inv.trackExpiry")}</span>
            </label>
            <label className="inline-flex cursor-pointer items-center gap-2 font-medium text-foreground">
              <input
                type="checkbox"
                checked={trackBatch}
                onChange={(e) => setTrackBatch(e.target.checked)}
                className="h-4 w-4 accent-[var(--primary)]"
              />
              <span>{t("inv.trackBatch")}</span>
            </label>
          </div>

          {saveMutation.isError && (
            <p role="alert" className="text-xs font-medium text-error">
              {saveMutation.error instanceof Error ? saveMutation.error.message : t("common.errorTitle")}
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
        open={Boolean(confirmAction)}
        onClose={() => setConfirmAction(null)}
        onConfirm={() => {
          if (!confirmAction) return;
          if (confirmAction.type === "delete") {
            deleteMutation.mutate(confirmAction.item.id);
          } else {
            archiveMutation.mutate(confirmAction.item.id);
          }
        }}
        title={
          confirmAction?.type === "delete"
            ? t("common.delete")
            : confirmAction?.item.status === "ARCHIVED"
              ? t("common.restore")
              : t("common.archive")
        }
        description={
          confirmAction
            ? `${confirmAction.item.name} (${confirmAction.item.sku}) — ${
                confirmAction.type === "delete"
                  ? t("common.confirmDelete")
                  : confirmAction.item.status === "ARCHIVED"
                    ? t("common.confirmRestore")
                    : t("common.confirmArchive")
              }`
            : undefined
        }
        confirmLabel={
          confirmAction?.type === "delete"
            ? t("common.delete")
            : confirmAction?.item.status === "ARCHIVED"
              ? t("common.restore")
              : t("common.archive")
        }
        cancelLabel={t("common.cancel")}
        loading={archiveMutation.isPending || deleteMutation.isPending}
        variant={
          confirmAction?.type === "archive" && confirmAction.item.status === "ARCHIVED"
            ? "default"
            : "destructive"
        }
      />
    </AdminShell>
  );
}
