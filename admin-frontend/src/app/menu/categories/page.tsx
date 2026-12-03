"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Pencil, Plus, Power, Trash2 } from "lucide-react";
import { useState, type FormEvent } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { RefreshButton } from "@/components/shared/refresh-button";
import { FilterBar, FilterResetButton, FilterSearch } from "@/components/shared/filter-bar";
import { Button } from "@/components/ui/button";
import { ImageUploadField } from "@/components/ui/image-upload";
import { Modal } from "@/components/ui/modal";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  StatusBadge,
} from "@/components/ui/state-views";
import { API_BASE_URL, api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { resolveMediaUrl } from "@/lib/utils";
import type { KitchenStation, MenuCategory } from "@/types";

export default function CategoriesPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<MenuCategory | null>(null);

  const [name, setName] = useState("");
  const [kitchenStationId, setKitchenStationId] = useState("");
  const [imageUrl, setImageUrl] = useState("");
  const [position, setPosition] = useState("0");
  const [active, setActive] = useState(true);
  const [actionError, setActionError] = useState<string | null>(null);
  const [confirmAction, setConfirmAction] = useState<{
    type: "toggle" | "delete";
    item: MenuCategory;
  } | null>(null);

  const stationsQuery = useQuery({
    queryKey: ["kds-stations"],
    queryFn: async () => {
      const res = await api.get<KitchenStation[]>("/admin/kds/stations");
      return res.data;
    },
    enabled: Boolean(session.authenticated),
  });

  const categoriesQuery = useQuery({
    queryKey: ["admin-categories", { q: searchQuery }],
    queryFn: async () => {
      const params = new URLSearchParams();
      if (searchQuery) params.set("q", searchQuery);
      const suffix = params.toString() ? `?${params.toString()}` : "";
      const res = await api.get<MenuCategory[]>(`/admin/categories${suffix}`);
      return res.data;
    },
    enabled: Boolean(session.authenticated),
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        name: name.trim(),
        kitchen_station_id: kitchenStationId ? Number(kitchenStationId) : null,
        image_url: imageUrl.trim() || null,
        position: Number(position || 0),
        active,
      };
      if (editing) {
        return api.patch<MenuCategory>(`/admin/categories/${editing.id}`, payload);
      }
      return api.post<MenuCategory>("/admin/categories", payload);
    },
    onSuccess: async () => {
      setModalOpen(false);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-categories"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
  });

  const toggleMutation = useMutation({
    mutationFn: async (id: number) => {
      return api.patch<MenuCategory>(`/admin/categories/${id}/toggle`);
    },
    onSuccess: async () => {
      setActionError(null);
      await queryClient.invalidateQueries({ queryKey: ["admin-categories"] });
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : t("common.errorTitle"));
    },
    onSettled: () => setConfirmAction(null),
  });

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => {
      return api.delete<null>(`/admin/categories/${id}`);
    },
    onSuccess: async () => {
      setActionError(null);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-categories"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : t("common.errorTitle"));
    },
    onSettled: () => setConfirmAction(null),
  });

  function openCreate() {
    setEditing(null);
    setName("");
    setKitchenStationId("");
    setImageUrl("");
    setPosition(String(categoriesQuery.data?.length ?? 0));
    setActive(true);
    saveMutation.reset();
    setModalOpen(true);
  }

  function openEdit(category: MenuCategory) {
    setEditing(category);
    setName(category.name);
    setKitchenStationId(category.kitchenStationId ? String(category.kitchenStationId) : "");
    setImageUrl(category.imageUrl ?? "");
    setPosition(String(category.position));
    setActive(category.active);
    saveMutation.reset();
    setModalOpen(true);
  }

  function handleSave(event: FormEvent) {
    event.preventDefault();
    saveMutation.mutate();
  }

  const categories = categoriesQuery.data ?? [];
  const stations = stationsQuery.data ?? [];

  return (
    <AdminShell title={t("categories.title")} subtitle={t("categories.subtitle")}>
      <div className="space-y-5">
        <FilterBar
          actions={
            <>
              <RefreshButton
                onRefresh={() => categoriesQuery.refetch()}
                isFetching={categoriesQuery.isFetching}
              />
              <Button size="sm" onClick={openCreate}>
                <Plus className="h-4 w-4" aria-hidden />
                {t("categories.add")}
              </Button>
            </>
          }
        >
          <FilterSearch
            value={searchInput}
            onChange={setSearchInput}
            onSearch={setSearchQuery}
            placeholder={t("common.search")}
          />

          <FilterResetButton
            visible={Boolean(searchInput.trim() || searchQuery)}
            onReset={() => {
              setSearchInput("");
              setSearchQuery("");
            }}
          />
        </FilterBar>

        {actionError && (
          <div
            role="alert"
            className="rounded-sm border border-error/25 bg-error/10 px-4 py-3 text-sm font-medium text-error"
          >
            {actionError}
          </div>
        )}

        {categoriesQuery.isLoading ? (
          <LoadingSkeleton rows={4} />
        ) : categoriesQuery.isError ? (
          <ErrorState
            message={categoriesQuery.error?.message}
            onRetry={() => void categoriesQuery.refetch()}
          />
        ) : categories.length === 0 ? (
          <EmptyState
            title={t("categories.empty")}
            actionLabel={t("categories.add")}
            onAction={openCreate}
          />
        ) : (
          <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
            <div className="overflow-x-auto">
              <table className="w-full min-w-[640px] text-left text-sm">
                <thead className="border-b border-border bg-background/70 text-xs font-semibold uppercase text-muted">
                  <tr>
                    <th className="px-4 py-3">{t("categories.colName")}</th>
                    <th className="px-4 py-3">{t("kds.stationLabel")}</th>
                    <th className="px-4 py-3">{t("categories.colFoods")}</th>
                    <th className="px-4 py-3">{t("categories.colPosition")}</th>
                    <th className="px-4 py-3">{t("common.status")}</th>
                    <th className="px-4 py-3 text-right">{t("common.actions")}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {categories.map((cat) => {
                    const img = resolveMediaUrl(cat.imageUrl, API_BASE_URL);
                    return (
                      <tr key={cat.id} className="hover:bg-background/40">
                        <td className="px-4 py-3.5">
                          <div className="flex items-center gap-3">
                            {img ? (
                              // eslint-disable-next-line @next/next/no-img-element
                              <img
                                src={img}
                                alt={cat.name}
                                className="h-10 w-10 shrink-0 rounded-md border border-border object-cover"
                              />
                            ) : (
                              <div className="grid h-10 w-10 shrink-0 place-items-center rounded-md bg-primary-soft text-sm font-bold text-primary">
                                {cat.name.slice(0, 1).toUpperCase()}
                              </div>
                            )}
                            <span className="font-semibold text-foreground">{cat.name}</span>
                          </div>
                        </td>
                        <td className="px-4 py-3.5 text-xs text-muted">
                          {cat.kitchenStationName ?? "—"}
                        </td>
                        <td className="px-4 py-3.5 font-semibold text-foreground">
                          {cat.foodsCount}
                        </td>
                        <td className="px-4 py-3.5 text-muted">{cat.position}</td>
                        <td className="px-4 py-3.5">
                          <StatusBadge
                            value={cat.active ? "active" : "inactive"}
                            label={cat.active ? t("categories.active") : t("categories.inactive")}
                          />
                        </td>
                        <td className="px-4 py-3.5">
                          <div className="flex items-center justify-end gap-1.5">
                            <Button
                              size="sm"
                              variant="outline"
                              disabled={toggleMutation.isPending}
                              onClick={() => setConfirmAction({ type: "toggle", item: cat })}
                            >
                              <Power className="h-3.5 w-3.5" aria-hidden />
                              {cat.active ? t("coupons.deactivate") : t("coupons.activate")}
                            </Button>
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() => openEdit(cat)}
                            >
                              <Pencil className="h-3.5 w-3.5" aria-hidden />
                              {t("common.edit")}
                            </Button>
                            <Button
                              size="sm"
                              variant="outline"
                              disabled={deleteMutation.isPending}
                              onClick={() => setConfirmAction({ type: "delete", item: cat })}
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
        )}
      </div>

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? t("categories.edit") : t("categories.add")}
        size="md"
      >
        <form onSubmit={handleSave} className="space-y-4">
          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("categories.colName")}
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
              {t("categories.colPosition")}
            </span>
            <input
              type="number"
              min="0"
              value={position}
              onChange={(e) => setPosition(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("kds.stationLabel")}
            </span>
            <select
              value={kitchenStationId}
              onChange={(e) => setKitchenStationId(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            >
              <option value="">{t("kds.stationKitchen")}</option>
              {stations.map((station) => (
                <option key={station.id} value={station.id}>
                  {locale === "km" && station.nameKm ? station.nameKm : station.name}
                </option>
              ))}
            </select>
          </label>

          <ImageUploadField
            label={t("common.uploadImage")}
            value={imageUrl}
            onChange={setImageUrl}
            folder="categories"
          />

          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
            <input
              type="checkbox"
              checked={active}
              onChange={(e) => setActive(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("categories.active")}</span>
          </label>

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
        open={Boolean(confirmAction)}
        onClose={() => setConfirmAction(null)}
        onConfirm={() => {
          if (!confirmAction) return;
          if (confirmAction.type === "delete") {
            deleteMutation.mutate(confirmAction.item.id);
          } else {
            toggleMutation.mutate(confirmAction.item.id);
          }
        }}
        title={
          confirmAction?.type === "delete"
            ? t("common.delete")
            : confirmAction?.item.active
              ? t("coupons.deactivate")
              : t("coupons.activate")
        }
        description={
          confirmAction
            ? `${confirmAction.item.name} — ${
                confirmAction.type === "delete"
                  ? t("common.confirmDelete")
                  : confirmAction.item.active
                    ? t("common.confirmDeactivate")
                    : t("common.confirmActivate")
              }`
            : undefined
        }
        confirmLabel={
          confirmAction?.type === "delete"
            ? t("common.delete")
            : confirmAction?.item.active
              ? t("coupons.deactivate")
              : t("coupons.activate")
        }
        cancelLabel={t("common.cancel")}
        loading={toggleMutation.isPending || deleteMutation.isPending}
        variant={
          confirmAction?.type === "toggle" && !confirmAction.item.active
            ? "default"
            : "destructive"
        }
      />
    </AdminShell>
  );
}
