"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Pencil, Plus, Power, RefreshCw, Search, Trash2 } from "lucide-react";
import { useState, type FormEvent } from "react";
import { AdminShell } from "@/components/layout/admin-shell";
import { Button } from "@/components/ui/button";
import { ImageUploadField } from "@/components/ui/image-upload";
import { Modal } from "@/components/ui/modal";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  StatusBadge,
} from "@/components/ui/state-views";
import { API_BASE_URL, api } from "@/lib/api";
import { useAuthSession } from "@/lib/auth";
import { useLanguage } from "@/lib/i18n";
import { resolveMediaUrl } from "@/lib/utils";
import type { MenuCategory } from "@/types";

export default function CategoriesPage() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [searchInput, setSearchInput] = useState("");
  const [searchQuery, setSearchQuery] = useState("");
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<MenuCategory | null>(null);

  const [name, setName] = useState("");
  const [imageUrl, setImageUrl] = useState("");
  const [position, setPosition] = useState("0");
  const [active, setActive] = useState(true);
  const [actionError, setActionError] = useState<string | null>(null);

  const categoriesQuery = useQuery({
    queryKey: ["admin-categories", { q: searchQuery }],
    queryFn: async () => {
      const params = new URLSearchParams();
      if (searchQuery) params.set("q", searchQuery);
      const suffix = params.toString() ? `?${params.toString()}` : "";
      const res = await api.get<MenuCategory[]>(`/admin/categories${suffix}`);
      return res.data;
    },
    enabled: Boolean(session.token),
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        name: name.trim(),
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
  });

  function openCreate() {
    setEditing(null);
    setName("");
    setImageUrl("");
    setPosition(String(categoriesQuery.data?.length ?? 0));
    setActive(true);
    saveMutation.reset();
    setModalOpen(true);
  }

  function openEdit(category: MenuCategory) {
    setEditing(category);
    setName(category.name);
    setImageUrl(category.imageUrl ?? "");
    setPosition(String(category.position));
    setActive(category.active);
    saveMutation.reset();
    setModalOpen(true);
  }

  function handleSearch(event: FormEvent) {
    event.preventDefault();
    setSearchQuery(searchInput.trim());
  }

  function handleSave(event: FormEvent) {
    event.preventDefault();
    saveMutation.mutate();
  }

  const categories = categoriesQuery.data ?? [];

  return (
    <AdminShell title={t("categories.title")} subtitle={t("categories.subtitle")}>
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius)] border border-border bg-card p-4">
          <form onSubmit={handleSearch} className="flex flex-1 flex-wrap gap-2.5">
            <div className="relative min-w-[220px] flex-1">
              <Search
                className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-muted"
                aria-hidden
              />
              <input
                type="search"
                value={searchInput}
                onChange={(e) => setSearchInput(e.target.value)}
                placeholder={t("common.search")}
                className="h-10 w-full rounded-xl border border-border bg-background pl-9 pr-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </div>
            <Button type="submit">{t("common.search")}</Button>
          </form>

          <div className="flex items-center gap-2">
            <Button
              variant="outline"
              size="sm"
              onClick={() => void categoriesQuery.refetch()}
            >
              <RefreshCw className="h-3.5 w-3.5" aria-hidden />
              {t("common.refresh")}
            </Button>
            <Button size="sm" onClick={openCreate}>
              <Plus className="h-4 w-4" aria-hidden />
              {t("categories.add")}
            </Button>
          </div>
        </div>

        {actionError && (
          <div
            role="alert"
            className="rounded-xl border border-error/25 bg-error/10 px-4 py-3 text-sm font-medium text-error"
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
                                className="h-10 w-10 shrink-0 rounded-lg border border-border object-cover"
                              />
                            ) : (
                              <div className="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-primary-soft text-sm font-bold text-primary">
                                {cat.name.slice(0, 1).toUpperCase()}
                              </div>
                            )}
                            <span className="font-semibold text-foreground">{cat.name}</span>
                          </div>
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
                              onClick={() => toggleMutation.mutate(cat.id)}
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
                              onClick={() => {
                                if (window.confirm(t("common.confirmDelete"))) {
                                  deleteMutation.mutate(cat.id);
                                }
                              }}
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
              className="mt-1 h-10 w-full rounded-xl border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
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
              className="mt-1 h-10 w-full rounded-xl border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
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
    </AdminShell>
  );
}
