"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Pencil, Plus } from "lucide-react";
import { useState } from "react";
import { InventorySubnav } from "@/components/shared/inventory-subnav";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton, StatusBadge } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import type { IngredientCategory } from "@/types";

export default function IngredientCategoriesPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<IngredientCategory | null>(null);
  const [name, setName] = useState("");
  const [nameKm, setNameKm] = useState("");
  const [description, setDescription] = useState("");
  const [sortOrder, setSortOrder] = useState("0");
  const [isActive, setIsActive] = useState(true);

  const categoriesQuery = useQuery({
    queryKey: ["ingredient-categories"],
    queryFn: async () => (await api.get<IngredientCategory[]>("/admin/ingredients/categories")).data,
    enabled: Boolean(session.authenticated),
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        name: name.trim(),
        name_km: nameKm.trim() || undefined,
        description: description.trim() || undefined,
        sort_order: Number(sortOrder || 0),
        is_active: isActive,
      };
      if (editing) {
        return api.put(`/admin/ingredients/categories/${editing.id}`, payload);
      }
      return api.post("/admin/ingredients/categories", payload);
    },
    onSuccess: async () => {
      setModalOpen(false);
      await queryClient.invalidateQueries({ queryKey: ["ingredient-categories"] });
    },
  });

  function openCreate() {
    setEditing(null);
    setName("");
    setNameKm("");
    setDescription("");
    setSortOrder("0");
    setIsActive(true);
    saveMutation.reset();
    setModalOpen(true);
  }

  function openEdit(cat: IngredientCategory) {
    setEditing(cat);
    setName(cat.name);
    setNameKm(cat.nameKm ?? "");
    setDescription(cat.description ?? "");
    setSortOrder(String(cat.sortOrder));
    setIsActive(cat.isActive);
    saveMutation.reset();
    setModalOpen(true);
  }

  const items = categoriesQuery.data ?? [];

  return (
    <AdminShell title={t("inv.categoriesTitle")} subtitle={t("inv.categoriesSubtitle")}>
      <InventorySubnav />

      <div className="space-y-4">
        <div className="flex justify-end">
          <Button size="sm" onClick={openCreate}>
            <Plus className="h-4 w-4" aria-hidden />
            {t("common.create")}
          </Button>
        </div>

        {categoriesQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : categoriesQuery.isError ? (
          <ErrorState
            message={
              categoriesQuery.error instanceof Error ? categoriesQuery.error.message : t("common.errorTitle")
            }
            onRetry={() => categoriesQuery.refetch()}
          />
        ) : items.length === 0 ? (
          <EmptyState title={t("common.emptyTitle")} />
        ) : (
          <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
            <table className="w-full text-left text-xs">
              <thead className="border-b border-border bg-background/60 uppercase text-muted">
                <tr>
                  <th className="px-4 py-3 font-semibold">{t("inv.nameEn")}</th>
                  <th className="px-4 py-3 font-semibold">{t("inv.nameKm")}</th>
                  <th className="px-4 py-3 font-semibold">{t("nav.ingredients")}</th>
                  <th className="px-4 py-3 font-semibold">{t("common.status")}</th>
                  <th className="px-4 py-3 text-right font-semibold">{t("common.actions")}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {items.map((cat) => (
                  <tr key={cat.id} className="hover:bg-background/40">
                    <td className="px-4 py-3 font-bold text-foreground">
                      {locale === "km" && cat.nameKm ? cat.nameKm : cat.name}
                    </td>
                    <td className="px-4 py-3 text-muted">{cat.nameKm ?? cat.name}</td>
                    <td className="px-4 py-3 font-semibold text-foreground">{cat.ingredientsCount ?? 0}</td>
                    <td className="px-4 py-3">
                      <StatusBadge
                        value={cat.isActive ? "APPROVED" : "CANCELLED"}
                        label={cat.isActive ? t("common.active") : t("common.archived")}
                      />
                    </td>
                    <td className="px-4 py-3 text-right">
                      <Button size="sm" variant="outline" onClick={() => openEdit(cat)}>
                        <Pencil className="h-3.5 w-3.5" aria-hidden />
                        {t("common.edit")}
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? t("common.edit") : t("common.create")}
        size="md"
      >
        <form
          onSubmit={(e) => {
            e.preventDefault();
            saveMutation.mutate();
          }}
          className="space-y-3 text-xs"
        >
          <label className="block">
            <span className="font-semibold text-foreground">{t("inv.nameEn")}</span>
            <input
              required
              value={name}
              onChange={(e) => setName(e.target.value)}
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
            <span className="font-semibold text-foreground">{t("common.notes")}</span>
            <input
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              className="mt-1 h-9 w-full rounded-sm border border-border bg-background px-3 outline-none focus:border-primary"
            />
          </label>
          <label className="inline-flex cursor-pointer items-center gap-2 font-medium text-foreground">
            <input
              type="checkbox"
              checked={isActive}
              onChange={(e) => setIsActive(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("common.active")}</span>
          </label>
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
