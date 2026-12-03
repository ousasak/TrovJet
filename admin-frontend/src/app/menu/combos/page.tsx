"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Edit2, PackageCheck, Plus, Trash2 } from "lucide-react";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { formatUsd } from "@/lib/utils";
import type { AdminFood, ComboMealRecord } from "@/types";

export default function CombosPage() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [open, setOpen] = useState(false);
  const [editing, setEditing] = useState<ComboMealRecord | null>(null);
  const [name, setName] = useState("");
  const [description, setDescription] = useState("");
  const [price, setPrice] = useState("6.90");
  const [available, setAvailable] = useState(true);
  const [components, setComponents] = useState<Array<{ component_food_id: number; quantity: number }>>([]);
  const [errMsg, setErrMsg] = useState<string | null>(null);

  const combosQuery = useQuery({
    queryKey: ["admin-combos"],
    queryFn: async () => (await api.get<ComboMealRecord[]>("/admin/combos")).data,
    enabled: Boolean(session.authenticated),
  });

  const foodsQuery = useQuery({
    queryKey: ["admin-foods-for-combo"],
    queryFn: async () => (await api.get<AdminFood[]>("/admin/foods?per_page=100")).data,
    enabled: Boolean(session.authenticated),
  });

  const nonComboFoods = (foodsQuery.data ?? []).filter((f) => !f.isCombo);

  function openCreate() {
    setEditing(null);
    setName("");
    setDescription("");
    setPrice("6.90");
    setAvailable(true);
    setComponents(nonComboFoods[0] ? [{ component_food_id: Number(nonComboFoods[0].id), quantity: 1 }] : []);
    setErrMsg(null);
    setOpen(true);
  }

  function openEdit(c: ComboMealRecord) {
    setEditing(c);
    setName(c.name);
    setDescription(c.comboDescription ?? c.description ?? "");
    setPrice(String(c.price));
    setAvailable(c.available);
    setComponents(c.components.map((it) => ({ component_food_id: it.componentFoodId, quantity: it.quantity })));
    setErrMsg(null);
    setOpen(true);
  }

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        name: name.trim(),
        description: description.trim() || null,
        combo_description: description.trim() || null,
        price: Number(price || 0),
        available,
        components,
      };
      if (editing) return api.patch(`/admin/combos/${editing.slug}`, payload);
      return api.post("/admin/combos", payload);
    },
    onSuccess: async () => {
      setOpen(false);
      await queryClient.invalidateQueries({ queryKey: ["admin-combos"] });
    },
    onError: (e) => setErrMsg(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const combos = combosQuery.data ?? [];

  return (
    <AdminShell title={t("combo.title")} subtitle={t("combo.subtitle")}>
      <div className="space-y-5">
        <div className="flex justify-end">
          <Button size="sm" onClick={openCreate}>
            <Plus className="h-3.5 w-3.5" />
            {t("combo.create")}
          </Button>
        </div>

        {combosQuery.isLoading ? (
          <LoadingSkeleton rows={4} />
        ) : combosQuery.isError ? (
          <ErrorState message={combosQuery.error instanceof Error ? combosQuery.error.message : null} onRetry={() => combosQuery.refetch()} />
        ) : combos.length === 0 ? (
          <EmptyState actionLabel={t("combo.create")} onAction={openCreate} />
        ) : (
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            {combos.map((c) => (
              <div key={c.id} className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-3">
                <div className="flex items-start justify-between gap-2">
                  <div className="flex items-center gap-2">
                    <PackageCheck className="h-4 w-4 text-primary" />
                    <h3 className="font-bold text-foreground">{c.name}</h3>
                  </div>
                  <span className="font-bold text-primary">{formatUsd(c.price)}</span>
                </div>
                {c.comboDescription && <p className="text-xs text-muted">{c.comboDescription}</p>}
                <div className="rounded-sm bg-surface/60 p-2.5 text-xs space-y-1">
                  {c.components.map((comp) => (
                    <p key={comp.id} className="flex justify-between">
                      <span>{comp.quantity}x {comp.componentFoodName}</span>
                      <span className="text-muted">{formatUsd(comp.componentFoodPrice)}</span>
                    </p>
                  ))}
                </div>
                {c.estimatedRecipeCost !== null && (
                  <p className="text-xs text-muted">
                    BOM Cost: {formatUsd(c.estimatedRecipeCost)} ({c.foodCostPercent ?? 0}%)
                  </p>
                )}
                <div className="flex justify-end border-t border-border pt-2">
                  <Button size="sm" variant="outline" onClick={() => openEdit(c)}>
                    <Edit2 className="h-3.5 w-3.5" />
                    {t("common.edit")}
                  </Button>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      <Modal open={open} onClose={() => setOpen(false)} title={editing ? t("common.edit") : t("combo.create")} size="lg">
        <div className="space-y-3">
          {errMsg && <p className="text-sm text-error">{errMsg}</p>}
          <div className="grid gap-2 sm:grid-cols-2">
            <input value={name} onChange={(e) => setName(e.target.value)} placeholder="Combo Name" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
            <input type="number" step="0.01" value={price} onChange={(e) => setPrice(e.target.value)} placeholder="Combo Price ($)" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <input value={description} onChange={(e) => setDescription(e.target.value)} placeholder="Combo summary" className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <div className="space-y-2">
            {components.map((comp, idx) => (
              <div key={idx} className="flex items-center gap-2">
                <select
                  value={comp.component_food_id}
                  onChange={(e) => {
                    const next = [...components];
                    next[idx] = { ...next[idx], component_food_id: Number(e.target.value) };
                    setComponents(next);
                  }}
                  className="h-9 flex-1 rounded-sm border border-border bg-background px-3 text-sm"
                >
                  {nonComboFoods.map((f) => (
                    <option key={f.id} value={f.id}>{f.name} ({formatUsd(f.price)})</option>
                  ))}
                </select>
                <input
                  type="number"
                  step="1"
                  min="1"
                  value={comp.quantity}
                  onChange={(e) => {
                    const next = [...components];
                    next[idx] = { ...next[idx], quantity: Number(e.target.value || 1) };
                    setComponents(next);
                  }}
                  className="h-9 w-20 rounded-sm border border-border bg-background px-3 text-sm"
                />
                <Button size="sm" variant="outline" onClick={() => setComponents((prev) => prev.filter((_, i) => i !== idx))}>
                  <Trash2 className="h-3.5 w-3.5" />
                </Button>
              </div>
            ))}
            <Button
              size="sm"
              variant="outline"
              onClick={() => {
                if (nonComboFoods[0]) {
                  setComponents((prev) => [...prev, { component_food_id: Number(nonComboFoods[0].id), quantity: 1 }]);
                }
              }}
            >
              <Plus className="h-3.5 w-3.5" /> Add item
            </Button>
          </div>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={available} onChange={(e) => setAvailable(e.target.checked)} />
            <span>Available</span>
          </label>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={() => setOpen(false)}>{t("common.cancel")}</Button>
            <Button disabled={!name.trim() || components.length === 0 || saveMutation.isPending} onClick={() => saveMutation.mutate()}>
              {t("common.save")}
            </Button>
          </div>
        </div>
      </Modal>
    </AdminShell>
  );
}
