"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, CheckCircle2, MapPin, ShieldCheck, Truck, Wallet } from "lucide-react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { ErrorState, LoadingSkeleton } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { deliveryStatusLabelKey } from "@/lib/labels";
import { formatDateTime, formatKhr, formatUsd } from "@/lib/utils";
import type { AdminShop, DeliveryRecord, DriverProfileRecord } from "@/types";

export default function DeliveryDetailPage() {
  const { id } = useParams<{ id: string }>();
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [driverProfileId, setDriverProfileId] = useState("");
  const [note, setNote] = useState("");
  const [codAmount, setCodAmount] = useState("");
  const [msg, setMsg] = useState<string | null>(null);

  const shopQuery = useQuery({
    queryKey: ["primary-shop"],
    queryFn: async () => (await api.get<AdminShop>("/shop", { skipAuthRedirect: true })).data,
    enabled: Boolean(session.authenticated),
  });
  const khrRate = shopQuery.data?.exchangeRate ?? 4100;

  const detailQuery = useQuery({
    queryKey: ["admin-delivery-detail", id],
    queryFn: async () => (await api.get<DeliveryRecord>(`/admin/deliveries/${id}`)).data,
    enabled: Boolean(session.authenticated && id),
    refetchInterval: 10_000,
  });

  const driversQuery = useQuery({
    queryKey: ["admin-drivers"],
    queryFn: async () => (await api.get<DriverProfileRecord[]>("/admin/drivers")).data,
    enabled: Boolean(session.authenticated),
  });

  const assignMutation = useMutation({
    mutationFn: async () =>
      api.post<DeliveryRecord>(`/admin/deliveries/${id}/assign`, {
        driver_profile_id: Number(driverProfileId),
        reason: note.trim() || undefined,
      }),
    onSuccess: async () => {
      setNote("");
      setMsg(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["admin-delivery-detail", id] });
    },
    onError: (e) => setMsg(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const statusMutation = useMutation({
    mutationFn: async (status: string) =>
      api.patch<DeliveryRecord>(`/admin/deliveries/${id}/status`, {
        status,
        note: note.trim() || undefined,
        failure_reason: note.trim() || undefined,
      }),
    onSuccess: async () => {
      setNote("");
      setMsg(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["admin-delivery-detail", id] });
    },
    onError: (e) => setMsg(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const codCollectMutation = useMutation({
    mutationFn: async () =>
      api.post(`/admin/deliveries/${id}/cod-collect`, {
        collected_amount: Number(codAmount || detailQuery.data?.codCollection?.expectedAmount || 0),
        notes: note.trim() || undefined,
      }),
    onSuccess: async () => {
      setMsg(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["admin-delivery-detail", id] });
    },
    onError: (e) => setMsg(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const codSettleMutation = useMutation({
    mutationFn: async () =>
      api.post(`/admin/deliveries/${id}/cod-settle`, {
        notes: note.trim() || undefined,
      }),
    onSuccess: async () => {
      setMsg(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["admin-delivery-detail", id] });
    },
    onError: (e) => setMsg(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const del = detailQuery.data;

  return (
    <AdminShell
      title={del ? `${t("deliv.trackingCode")}: ${del.trackingCode}` : t("deliv.title")}
      subtitle={del?.orderNumber ? `${t("orders.title")} ${del.orderNumber}` : undefined}
    >
      <div className="space-y-5">
        <div className="flex items-center justify-between gap-2">
          <Link href="/deliveries">
            <Button variant="outline" size="sm">
              <ArrowLeft className="h-4 w-4" />
              {t("nav.deliveries")}
            </Button>
          </Link>
          {msg && <p className="text-sm font-medium text-primary">{msg}</p>}
        </div>

        {detailQuery.isLoading ? (
          <LoadingSkeleton rows={4} />
        ) : detailQuery.isError || !del ? (
          <ErrorState
            message={detailQuery.error instanceof Error ? detailQuery.error.message : null}
            onRetry={() => detailQuery.refetch()}
          />
        ) : (
          <div className="grid gap-5 lg:grid-cols-3">
            <div className="space-y-5 lg:col-span-2">
              <div className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <p className="text-xs font-semibold text-muted uppercase">{t("common.status")}</p>
                    <h2 className="text-xl font-bold text-foreground">{t(deliveryStatusLabelKey(del.status))}</h2>
                  </div>
                  <div className="text-right">
                    <p className="font-semibold text-foreground">{formatUsd(del.order?.total ?? 0)}</p>
                    <p className="text-xs text-muted">{formatKhr(del.order?.total ?? 0, khrRate)}</p>
                  </div>
                </div>
                <div className="grid gap-3 border-t border-border pt-3 sm:grid-cols-2 text-sm">
                  <div>
                    <p className="text-xs text-muted">{t("orders.colCustomer")}</p>
                    <p className="font-semibold text-foreground">{del.customerName ?? "—"}</p>
                    <p className="text-xs text-muted">{del.customerPhone ?? ""}</p>
                  </div>
                  <div>
                    <p className="text-xs text-muted">{t("deliv.zone")}</p>
                    <p className="font-semibold text-foreground">
                      {del.zone ? (locale === "km" && del.zone.nameKm ? del.zone.nameKm : del.zone.name) : "—"}
                    </p>
                    <p className="text-xs text-muted">
                      {[del.deliveryAddress?.street, del.deliveryAddress?.district, del.deliveryAddress?.city]
                        .filter(Boolean)
                        .join(", ")}
                    </p>
                  </div>
                </div>

                <div className="flex flex-wrap gap-2 border-t border-border pt-3">
                  {["READY_FOR_PICKUP", "PICKED_UP", "ON_THE_WAY", "DELIVERED", "DELIVERY_CANCELLED"].map((st) => (
                    <Button
                      key={st}
                      size="sm"
                      variant={st === "DELIVERY_CANCELLED" ? "outline" : "default"}
                      disabled={statusMutation.isPending}
                      onClick={() => statusMutation.mutate(st)}
                    >
                      {t(deliveryStatusLabelKey(st))}
                    </Button>
                  ))}
                </div>
              </div>

              <div className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-3">
                <h3 className="text-base font-bold text-foreground">{t("deliv.timeline")}</h3>
                <div className="space-y-2.5">
                  {(del.statusHistories ?? []).map((h) => (
                    <div key={h.id} className="flex items-start justify-between gap-3 rounded-sm border border-border/70 bg-surface/40 px-3 py-2 text-sm">
                      <div>
                        <p className="font-semibold text-foreground">{t(deliveryStatusLabelKey(h.toStatus))}</p>
                        <p className="text-xs text-muted">{h.note ?? ""} {h.actorName ? `· ${h.actorName}` : ""}</p>
                      </div>
                      <span className="shrink-0 text-xs text-muted">{formatDateTime(h.occurredAt, locale)}</span>
                    </div>
                  ))}
                </div>
              </div>

              <div className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-3">
                <h3 className="text-base font-bold text-foreground">{t("deliv.driver")} & {t("deliv.timeline")}</h3>
                <div className="space-y-2">
                  {(del.assignments ?? []).map((a) => (
                    <div key={a.id} className="flex items-center justify-between rounded-sm border border-border/70 px-3 py-2 text-sm">
                      <div>
                        <p className="font-semibold text-foreground">{a.driverName}</p>
                        <p className="text-xs text-muted">
                          {a.assignmentMode} · {a.status} {a.rejectionReason ? `· ${a.rejectionReason}` : ""} {a.reassignedReason ? `· ${a.reassignedReason}` : ""}
                        </p>
                      </div>
                      <span className="text-xs text-muted">{formatDateTime(a.assignedAt, locale)}</span>
                    </div>
                  ))}
                </div>
              </div>
            </div>

            <div className="space-y-5">
              <div className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-3">
                <h3 className="flex items-center gap-2 text-base font-bold text-foreground">
                  <Truck className="h-4 w-4 text-primary" />
                  {t("deliv.assignDriver")}
                </h3>
                <select
                  value={driverProfileId}
                  onChange={(e) => setDriverProfileId(e.target.value)}
                  className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
                >
                  <option value="">{t("deliv.driver")}</option>
                  {(driversQuery.data ?? []).filter((d) => d.isActive).map((d) => (
                    <option key={d.id} value={d.id}>
                      {d.name} ({d.availabilityStatus})
                    </option>
                  ))}
                </select>
                <input
                  value={note}
                  onChange={(e) => setNote(e.target.value)}
                  placeholder="..."
                  className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
                />
                <Button
                  className="w-full"
                  disabled={!driverProfileId || assignMutation.isPending}
                  onClick={() => assignMutation.mutate()}
                >
                  <CheckCircle2 className="h-4 w-4" />
                  {t("deliv.assignDriver")}
                </Button>
              </div>

              {del.codCollection && del.codCollection.status !== "NOT_APPLICABLE" && (
                <div className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-3">
                  <h3 className="flex items-center gap-2 text-base font-bold text-foreground">
                    <Wallet className="h-4 w-4 text-primary" />
                    {t("deliv.codCollect")}
                  </h3>
                  <div className="space-y-1 text-sm">
                    <p className="flex justify-between">
                      <span className="text-muted">{t("orders.colTotal")}</span>
                      <span className="font-bold">{formatUsd(del.codCollection.expectedAmount)}</span>
                    </p>
                    <p className="flex justify-between">
                      <span className="text-muted">{t("orders.paid")}</span>
                      <span className="font-bold">{formatUsd(del.codCollection.collectedAmount)}</span>
                    </p>
                    <p className="flex justify-between">
                      <span className="text-muted">{t("common.status")}</span>
                      <span className="font-semibold">{del.codCollection.status}</span>
                    </p>
                  </div>
                  {del.codCollection.status === "PENDING" && (
                    <>
                      <input
                        type="number"
                        step="0.01"
                        value={codAmount}
                        onChange={(e) => setCodAmount(e.target.value)}
                        placeholder={String(del.codCollection.expectedAmount)}
                        className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm"
                      />
                      <Button className="w-full" disabled={codCollectMutation.isPending} onClick={() => codCollectMutation.mutate()}>
                        {t("deliv.codCollect")}
                      </Button>
                    </>
                  )}
                  {(del.codCollection.status === "COLLECTED" || del.codCollection.status === "DISCREPANCY") && (
                    <Button className="w-full" variant="outline" disabled={codSettleMutation.isPending} onClick={() => codSettleMutation.mutate()}>
                      {t("deliv.codSettle")}
                    </Button>
                  )}
                </div>
              )}

              {(del.proofs ?? []).length > 0 && (
                <div className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-2">
                  <h3 className="flex items-center gap-2 text-base font-bold text-foreground">
                    <ShieldCheck className="h-4 w-4 text-primary" />
                    {t("driverPortal.submitProof")}
                  </h3>
                  {del.proofs!.map((p) => (
                    <div key={p.id} className="rounded-sm border border-border p-2.5 text-xs space-y-1">
                      <p className="font-semibold">{p.proofType} · {p.recipientName ?? "—"}</p>
                      {p.signatureNote && <p className="text-muted">{p.signatureNote}</p>}
                      {p.photoPath && <p className="text-primary break-all">{p.photoPath}</p>}
                    </div>
                  ))}
                </div>
              )}

              {(del.locations ?? []).length > 0 && (
                <div className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-2">
                  <h3 className="flex items-center gap-2 text-base font-bold text-foreground">
                    <MapPin className="h-4 w-4 text-primary" />
                    {t("driverPortal.sendLocation")}
                  </h3>
                  {del.locations!.slice(0, 5).map((loc, idx) => (
                    <p key={idx} className="font-mono text-xs text-muted">
                      {loc.latitude.toFixed(5)}, {loc.longitude.toFixed(5)} · {formatDateTime(loc.recordedAt, locale)}
                    </p>
                  ))}
                </div>
              )}
            </div>
          </div>
        )}
      </div>
    </AdminShell>
  );
}
