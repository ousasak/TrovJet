"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Edit2, MapPin, Plus, Trash2 } from "lucide-react";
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
import type { DeliveryZoneRecord } from "@/types";

export default function DeliveryZonesPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [open, setOpen] = useState(false);
  const [editing, setEditing] = useState<DeliveryZoneRecord | null>(null);
  const [code, setCode] = useState("");
  const [name, setName] = useState("");
  const [nameKm, setNameKm] = useState("");
  const [cities, setCities] = useState("Phnom Penh");
  const [districts, setDistricts] = useState("");
  const [feeType, setFeeType] = useState<"FIXED" | "ORDER_THRESHOLD" | "DISTANCE_TIERED">("FIXED");
  const [deliveryFee, setDeliveryFee] = useState("1.00");
  const [freeThreshold, setFreeThreshold] = useState("20.00");
  const [minOrder, setMinOrder] = useState("3.00");
  const [etaMinutes, setEtaMinutes] = useState("30");
  const [priority, setPriority] = useState("10");
  const [isActive, setIsActive] = useState(true);
  const [errMsg, setErrMsg] = useState<string | null>(null);
  const [confirmDeleteZone, setConfirmDeleteZone] = useState<DeliveryZoneRecord | null>(null);

  const zonesQuery = useQuery({
    queryKey: ["admin-delivery-zones"],
    queryFn: async () => (await api.get<DeliveryZoneRecord[]>("/admin/delivery-zones")).data,
    enabled: Boolean(session.authenticated),
  });

  function openCreate() {
    setEditing(null);
    setCode("");
    setName("");
    setNameKm("");
    setCities("Phnom Penh");
    setDistricts("");
    setFeeType("FIXED");
    setDeliveryFee("1.00");
    setFreeThreshold("20.00");
    setMinOrder("3.00");
    setEtaMinutes("30");
    setPriority("10");
    setIsActive(true);
    setErrMsg(null);
    setOpen(true);
  }

  function openEdit(z: DeliveryZoneRecord) {
    setEditing(z);
    setCode(z.code ?? "");
    setName(z.name);
    setNameKm(z.nameKm ?? "");
    setCities((z.cities ?? []).join(", "));
    setDistricts((z.districts ?? []).join(", "));
    setFeeType(z.feeType);
    setDeliveryFee(String(z.deliveryFee));
    setFreeThreshold(z.freeDeliveryThreshold !== null ? String(z.freeDeliveryThreshold) : "");
    setMinOrder(String(z.minimumOrderAmount));
    setEtaMinutes(String(z.estimatedMinutes));
    setPriority(String(z.priority));
    setIsActive(z.isActive);
    setErrMsg(null);
    setOpen(true);
  }

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        code: code.trim() || null,
        name: name.trim(),
        name_km: nameKm.trim() || null,
        cities: cities.split(",").map((s) => s.trim()).filter(Boolean),
        districts: districts.split(",").map((s) => s.trim()).filter(Boolean),
        fee_type: feeType,
        delivery_fee: Number(deliveryFee || 0),
        free_delivery_threshold: freeThreshold ? Number(freeThreshold) : null,
        minimum_order_amount: Number(minOrder || 0),
        estimated_minutes: Number(etaMinutes || 30),
        priority: Number(priority || 10),
        is_active: isActive,
      };
      if (editing) {
        return api.patch<DeliveryZoneRecord>(`/admin/delivery-zones/${editing.id}`, payload);
      }
      return api.post<DeliveryZoneRecord>("/admin/delivery-zones", payload);
    },
    onSuccess: async () => {
      setOpen(false);
      await queryClient.invalidateQueries({ queryKey: ["admin-delivery-zones"] });
    },
    onError: (e) => setErrMsg(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => api.delete(`/admin/delivery-zones/${id}`),
    onSuccess: async () => queryClient.invalidateQueries({ queryKey: ["admin-delivery-zones"] }),
    onSettled: () => setConfirmDeleteZone(null),
  });

  const zones = zonesQuery.data ?? [];

  return (
    <AdminShell title={t("zone.title")} subtitle={t("zone.subtitle")}>
      <div className="space-y-5">
        <div className="flex justify-end">
          <Button size="sm" onClick={openCreate}>
            <Plus className="h-3.5 w-3.5" />
            {t("zone.create")}
          </Button>
        </div>

        {zonesQuery.isLoading ? (
          <LoadingSkeleton rows={4} />
        ) : zonesQuery.isError ? (
          <ErrorState message={zonesQuery.error instanceof Error ? zonesQuery.error.message : null} onRetry={() => zonesQuery.refetch()} />
        ) : zones.length === 0 ? (
          <EmptyState actionLabel={t("zone.create")} onAction={openCreate} />
        ) : (
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            {zones.map((z) => (
              <div key={z.id} className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-3">
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <div className="flex items-center gap-2">
                      <MapPin className="h-4 w-4 text-primary" />
                      <h3 className="font-bold text-foreground">
                        {locale === "km" && z.nameKm ? z.nameKm : z.name}
                      </h3>
                    </div>
                    {z.code && <p className="mt-0.5 font-mono text-xs text-muted">{z.code}</p>}
                  </div>
                  <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${z.isActive ? "bg-success/15 text-success" : "bg-surface text-muted"}`}>
                    {z.isActive ? t("common.all") : "Inactive"}
                  </span>
                </div>

                <div className="space-y-1 text-sm">
                  <p className="flex justify-between"><span className="text-muted">{t("zone.fee")}</span><span className="font-bold">{formatUsd(z.deliveryFee)}</span></p>
                  <p className="flex justify-between"><span className="text-muted">{t("zone.minOrder")}</span><span className="font-semibold">{formatUsd(z.minimumOrderAmount)}</span></p>
                  <p className="flex justify-between"><span className="text-muted">{t("zone.freeThreshold")}</span><span className="font-semibold">{z.freeDeliveryThreshold !== null ? formatUsd(z.freeDeliveryThreshold) : "—"}</span></p>
                  <p className="flex justify-between"><span className="text-muted">{t("zone.etaMinutes")}</span><span className="font-semibold">{z.estimatedMinutes} min</span></p>
                </div>

                {(z.districts ?? []).length > 0 && (
                  <p className="text-xs text-muted">{z.districts.join(", ")}</p>
                )}

                <div className="flex justify-end gap-2 border-t border-border pt-3">
                  <Button size="sm" variant="outline" onClick={() => openEdit(z)}>
                    <Edit2 className="h-3.5 w-3.5" />
                    {t("common.edit")}
                  </Button>
                  <Button
                    size="sm"
                    variant="outline"
                    disabled={deleteMutation.isPending}
                    onClick={() => setConfirmDeleteZone(z)}
                  >
                    <Trash2 className="h-3.5 w-3.5" />
                    {t("common.delete")}
                  </Button>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      <Modal open={open} onClose={() => setOpen(false)} title={editing ? t("common.edit") : t("zone.create")} size="lg">
        <div className="grid gap-3 sm:grid-cols-2">
          {errMsg && <p className="sm:col-span-2 text-sm text-error">{errMsg}</p>}
          <div>
            <label className="mb-1 block text-xs font-semibold text-muted">Code</label>
            <input value={code} onChange={(e) => setCode(e.target.value)} className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <div>
            <label className="mb-1 block text-xs font-semibold text-muted">{t("foods.name")}</label>
            <input value={name} onChange={(e) => setName(e.target.value)} className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <div>
            <label className="mb-1 block text-xs font-semibold text-muted">{t("foods.name")} (KM)</label>
            <input value={nameKm} onChange={(e) => setNameKm(e.target.value)} className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <div>
            <label className="mb-1 block text-xs font-semibold text-muted">{t("zone.fee")}</label>
            <input type="number" step="0.01" value={deliveryFee} onChange={(e) => setDeliveryFee(e.target.value)} className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <div>
            <label className="mb-1 block text-xs font-semibold text-muted">{t("zone.minOrder")}</label>
            <input type="number" step="0.01" value={minOrder} onChange={(e) => setMinOrder(e.target.value)} className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <div>
            <label className="mb-1 block text-xs font-semibold text-muted">{t("zone.freeThreshold")}</label>
            <input type="number" step="0.01" value={freeThreshold} onChange={(e) => setFreeThreshold(e.target.value)} className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <div>
            <label className="mb-1 block text-xs font-semibold text-muted">{t("zone.etaMinutes")}</label>
            <input type="number" value={etaMinutes} onChange={(e) => setEtaMinutes(e.target.value)} className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <div>
            <label className="mb-1 block text-xs font-semibold text-muted">Priority</label>
            <input type="number" value={priority} onChange={(e) => setPriority(e.target.value)} className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <div className="sm:col-span-2">
            <label className="mb-1 block text-xs font-semibold text-muted">Districts (comma-separated)</label>
            <input value={districts} onChange={(e) => setDistricts(e.target.value)} placeholder="Chamkar Mon, Daun Penh, Toul Kork" className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <label className="flex items-center gap-2 text-sm sm:col-span-2">
            <input type="checkbox" checked={isActive} onChange={(e) => setIsActive(e.target.checked)} />
            <span>Active</span>
          </label>
          <div className="flex justify-end gap-2 sm:col-span-2">
            <Button variant="outline" onClick={() => setOpen(false)}>{t("common.cancel")}</Button>
            <Button disabled={!name.trim() || saveMutation.isPending} onClick={() => saveMutation.mutate()}>{t("common.save")}</Button>
          </div>
        </div>
      </Modal>

      <ConfirmDialog
        open={Boolean(confirmDeleteZone)}
        onClose={() => setConfirmDeleteZone(null)}
        onConfirm={() => confirmDeleteZone && deleteMutation.mutate(confirmDeleteZone.id)}
        title={t("common.delete")}
        description={
          confirmDeleteZone
            ? `${locale === "km" && confirmDeleteZone.nameKm ? confirmDeleteZone.nameKm : confirmDeleteZone.name} — ${t("common.confirmDelete")}`
            : undefined
        }
        confirmLabel={t("common.delete")}
        cancelLabel={t("common.cancel")}
        loading={deleteMutation.isPending}
      />
    </AdminShell>
  );
}
