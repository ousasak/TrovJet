"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Clock, Edit2, Plus, Sparkles, Trash2 } from "lucide-react";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { formatUsd } from "@/lib/utils";
import type { PromotionRecord } from "@/types";

export default function PromotionsPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [happyHourOnly, setHappyHourOnly] = useState(false);
  const [open, setOpen] = useState(false);
  const [editing, setEditing] = useState<PromotionRecord | null>(null);

  const [name, setName] = useState("");
  const [nameKm, setNameKm] = useState("");
  const [code, setCode] = useState("");
  const [type, setType] = useState("PERCENTAGE");
  const [discountUnit, setDiscountUnit] = useState("PERCENTAGE");
  const [discountValue, setDiscountValue] = useState("10");
  const [minOrder, setMinOrder] = useState("0");
  const [buyQty, setBuyQty] = useState("1");
  const [getQty, setGetQty] = useState("1");
  const [isHappyHour, setIsHappyHour] = useState(false);
  const [hhStart, setHhStart] = useState("14:00");
  const [hhEnd, setHhEnd] = useState("17:00");
  const [priority, setPriority] = useState("10");
  const [isStackable, setIsStackable] = useState(false);
  const [isActive, setIsActive] = useState(true);
  const [errMsg, setErrMsg] = useState<string | null>(null);
  const [confirmDeletePromo, setConfirmDeletePromo] = useState<PromotionRecord | null>(null);

  const promosQuery = useQuery({
    queryKey: ["admin-promotions", happyHourOnly],
    queryFn: async () => {
      const q = happyHourOnly ? "?is_happy_hour=1" : "";
      return (await api.get<PromotionRecord[]>(`/admin/promotions${q}`)).data;
    },
    enabled: Boolean(session.authenticated),
  });

  function openCreate() {
    setEditing(null);
    setName("");
    setNameKm("");
    setCode("");
    setType("PERCENTAGE");
    setDiscountUnit("PERCENTAGE");
    setDiscountValue("10");
    setMinOrder("0");
    setBuyQty("1");
    setGetQty("1");
    setIsHappyHour(false);
    setHhStart("14:00");
    setHhEnd("17:00");
    setPriority("10");
    setIsStackable(false);
    setIsActive(true);
    setErrMsg(null);
    setOpen(true);
  }

  function openEdit(p: PromotionRecord) {
    setEditing(p);
    setName(p.name);
    setNameKm(p.nameKm ?? "");
    setCode(p.code ?? "");
    setType(p.type);
    setDiscountUnit(p.discountUnit);
    setDiscountValue(String(p.discountValue));
    setMinOrder(String(p.minimumOrderAmount));
    setBuyQty(String(p.buyQuantity ?? 1));
    setGetQty(String(p.getQuantity ?? 1));
    setIsHappyHour(p.isHappyHour);
    setHhStart(p.happyHourStartTime ?? "14:00");
    setHhEnd(p.happyHourEndTime ?? "17:00");
    setPriority(String(p.priority));
    setIsStackable(p.isStackable);
    setIsActive(p.isActive);
    setErrMsg(null);
    setOpen(true);
  }

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        name: name.trim(),
        name_km: nameKm.trim() || null,
        code: code.trim() || null,
        type,
        discount_unit: discountUnit,
        discount_value: Number(discountValue || 0),
        minimum_order_amount: Number(minOrder || 0),
        buy_quantity: ["BOGO", "BUY_X_GET_Y"].includes(type) ? Number(buyQty || 1) : null,
        get_quantity: ["BOGO", "BUY_X_GET_Y"].includes(type) ? Number(getQty || 1) : null,
        is_happy_hour: isHappyHour || type === "HAPPY_HOUR",
        happy_hour_start_time: isHappyHour || type === "HAPPY_HOUR" ? hhStart : null,
        happy_hour_end_time: isHappyHour || type === "HAPPY_HOUR" ? hhEnd : null,
        priority: Number(priority || 10),
        is_stackable: isStackable,
        is_active: isActive,
      };
      if (editing) return api.patch<PromotionRecord>(`/admin/promotions/${editing.id}`, payload);
      return api.post<PromotionRecord>("/admin/promotions", payload);
    },
    onSuccess: async () => {
      setOpen(false);
      await queryClient.invalidateQueries({ queryKey: ["admin-promotions"] });
    },
    onError: (e) => setErrMsg(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => api.delete(`/admin/promotions/${id}`),
    onSuccess: async () => queryClient.invalidateQueries({ queryKey: ["admin-promotions"] }),
    onSettled: () => setConfirmDeletePromo(null),
  });

  const promos = promosQuery.data ?? [];

  return (
    <AdminShell title={t("promo.title")} subtitle={t("promo.subtitle")}>
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <button
            type="button"
            onClick={() => setHappyHourOnly((v) => !v)}
            className={`inline-flex h-8 cursor-pointer items-center rounded-sm border px-3 text-xs font-semibold transition-colors ${
              happyHourOnly ? "border-primary bg-primary text-white" : "border-border bg-card text-foreground"
            }`}
          >
            <Clock className="mr-1.5 inline h-3.5 w-3.5" />
            {t("promo.happyHourOnly")}
          </button>
          <Button size="sm" onClick={openCreate}>
            <Plus className="h-3.5 w-3.5" />
            {t("promo.create")}
          </Button>
        </div>

        {promosQuery.isLoading ? (
          <LoadingSkeleton rows={4} />
        ) : promosQuery.isError ? (
          <ErrorState message={promosQuery.error instanceof Error ? promosQuery.error.message : null} onRetry={() => promosQuery.refetch()} />
        ) : promos.length === 0 ? (
          <EmptyState actionLabel={t("promo.create")} onAction={openCreate} />
        ) : (
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            {promos.map((p) => (
              <div key={p.id} className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-3">
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <div className="flex items-center gap-1.5">
                      <Sparkles className="h-4 w-4 text-primary" />
                      <h3 className="font-bold text-foreground">{locale === "km" && p.nameKm ? p.nameKm : p.name}</h3>
                    </div>
                    <p className="mt-0.5 font-mono text-xs text-muted">
                      {p.code ?? "AUTO"} · {p.type} {p.isHappyHour && p.happyHourStartTime ? `· ${p.happyHourStartTime}-${p.happyHourEndTime}` : ""}
                    </p>
                  </div>
                  <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${p.isActive ? "bg-success/15 text-success" : "bg-surface text-muted"}`}>
                    {p.isActive ? "ON" : "OFF"}
                  </span>
                </div>
                <div className="text-xs text-muted space-y-1">
                  <p>Discount: {p.discountValue} ({p.discountUnit}) · Min: {formatUsd(p.minimumOrderAmount)}</p>
                  <p>Priority: {p.priority} · Stackable: {p.isStackable ? "Yes" : "No"} · Uses: {p.usageCount}</p>
                </div>
                <div className="flex justify-end gap-2 border-t border-border pt-3">
                  <Button size="sm" variant="outline" onClick={() => openEdit(p)}>
                    <Edit2 className="h-3.5 w-3.5" />
                    {t("common.edit")}
                  </Button>
                  <Button
                    size="sm"
                    variant="outline"
                    disabled={deleteMutation.isPending}
                    onClick={() => setConfirmDeletePromo(p)}
                  >
                    <Trash2 className="h-3.5 w-3.5" />
                  </Button>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      <Modal open={open} onClose={() => setOpen(false)} title={editing ? t("common.edit") : t("promo.create")} size="lg">
        <div className="grid gap-3 sm:grid-cols-2">
          {errMsg && <p className="sm:col-span-2 text-sm text-error">{errMsg}</p>}
          <input value={name} onChange={(e) => setName(e.target.value)} placeholder="Campaign Name" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
          <input value={nameKm} onChange={(e) => setNameKm(e.target.value)} placeholder="Campaign Name (KM)" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
          <input value={code} onChange={(e) => setCode(e.target.value)} placeholder="Promo Code (optional)" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
          <select value={type} onChange={(e) => setType(e.target.value)} className="h-10 rounded-sm border border-border bg-background px-3 text-sm">
            {["PERCENTAGE", "FIXED_AMOUNT", "FREE_DELIVERY", "BOGO", "BUY_X_GET_Y", "HAPPY_HOUR", "MINIMUM_SPEND", "LOYALTY_MEMBER", "NEW_CUSTOMER"].map((v) => (
              <option key={v} value={v}>{v}</option>
            ))}
          </select>
          <select value={discountUnit} onChange={(e) => setDiscountUnit(e.target.value)} className="h-10 rounded-sm border border-border bg-background px-3 text-sm">
            {["PERCENTAGE", "FIXED_USD", "FREE_ITEM", "FREE_DELIVERY"].map((v) => (
              <option key={v} value={v}>{v}</option>
            ))}
          </select>
          <input type="number" step="0.5" value={discountValue} onChange={(e) => setDiscountValue(e.target.value)} placeholder="Discount value" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
          <input type="number" step="0.5" value={minOrder} onChange={(e) => setMinOrder(e.target.value)} placeholder="Minimum Order ($)" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
          <input type="number" value={priority} onChange={(e) => setPriority(e.target.value)} placeholder="Priority" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
          {["BOGO", "BUY_X_GET_Y"].includes(type) && (
            <>
              <input type="number" value={buyQty} onChange={(e) => setBuyQty(e.target.value)} placeholder="Buy Qty" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
              <input type="number" value={getQty} onChange={(e) => setGetQty(e.target.value)} placeholder="Get Qty" className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
            </>
          )}
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={isHappyHour} onChange={(e) => setIsHappyHour(e.target.checked)} />
            <span>Happy Hour Schedule</span>
          </label>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={isStackable} onChange={(e) => setIsStackable(e.target.checked)} />
            <span>Stackable</span>
          </label>
          {(isHappyHour || type === "HAPPY_HOUR") && (
            <>
              <input type="time" value={hhStart} onChange={(e) => setHhStart(e.target.value)} className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
              <input type="time" value={hhEnd} onChange={(e) => setHhEnd(e.target.value)} className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
            </>
          )}
          <label className="flex items-center gap-2 text-sm sm:col-span-2">
            <input type="checkbox" checked={isActive} onChange={(e) => setIsActive(e.target.checked)} />
            <span>Active</span>
          </label>
          <div className="sm:col-span-2 flex justify-end gap-2">
            <Button variant="outline" onClick={() => setOpen(false)}>{t("common.cancel")}</Button>
            <Button disabled={!name.trim() || saveMutation.isPending} onClick={() => saveMutation.mutate()}>{t("common.save")}</Button>
          </div>
        </div>
      </Modal>

      <ConfirmDialog
        open={Boolean(confirmDeletePromo)}
        onClose={() => setConfirmDeletePromo(null)}
        onConfirm={() => confirmDeletePromo && deleteMutation.mutate(confirmDeletePromo.id)}
        title={t("common.delete")}
        description={
          confirmDeletePromo
            ? `${locale === "km" && confirmDeletePromo.nameKm ? confirmDeletePromo.nameKm : confirmDeletePromo.name} — ${t("common.confirmDelete")}`
            : undefined
        }
        confirmLabel={t("common.delete")}
        cancelLabel={t("common.cancel")}
        loading={deleteMutation.isPending}
      />
    </AdminShell>
  );
}
