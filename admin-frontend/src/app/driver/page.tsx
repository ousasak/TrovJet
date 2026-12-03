"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Bike, CheckCircle2, MapPin, ShieldCheck, Wallet, XCircle } from "lucide-react";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { EmptyState, ErrorState, LoadingSkeleton } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { deliveryStatusLabelKey, driverAvailabilityLabelKey } from "@/lib/labels";
import { formatDateTime, formatUsd } from "@/lib/utils";
import type { DeliveryRecord, DriverAvailabilityStatus, DriverMetrics, DriverProfileRecord } from "@/types";

export default function DriverPortalPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [bucket, setBucket] = useState<"active" | "history">("active");
  const [rejectReasons, setRejectReasons] = useState<Record<number, string>>({});
  const [codInputs, setCodInputs] = useState<Record<number, string>>({});
  const [proofNotes, setProofNotes] = useState<Record<number, string>>({});
  const [feedback, setFeedback] = useState<string | null>(null);

  const profileQuery = useQuery({
    queryKey: ["driver-portal-profile"],
    queryFn: async () =>
      (await api.get<{ profile: DriverProfileRecord; metrics: DriverMetrics }>("/driver/profile")).data,
    enabled: Boolean(session.authenticated),
  });

  const deliveriesQuery = useQuery({
    queryKey: ["driver-portal-deliveries", bucket],
    queryFn: async () =>
      (await api.get<DeliveryRecord[]>(`/driver/deliveries?bucket=${bucket}`)).data,
    enabled: Boolean(session.authenticated),
    refetchInterval: 10_000,
  });

  const availMutation = useMutation({
    mutationFn: async (availability_status: DriverAvailabilityStatus) =>
      api.patch<DriverProfileRecord>("/driver/availability", { availability_status }),
    onSuccess: async () => {
      setFeedback(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["driver-portal-profile"] });
    },
    onError: (e) => setFeedback(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const respondMutation = useMutation({
    mutationFn: async ({ id, accept, reason }: { id: number; accept: boolean; reason?: string }) =>
      api.post<DeliveryRecord>(`/driver/deliveries/${id}/respond`, { accept, reason }),
    onSuccess: async () => {
      setFeedback(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["driver-portal-deliveries"] });
    },
    onError: (e) => setFeedback(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const statusMutation = useMutation({
    mutationFn: async ({ id, status }: { id: number; status: string }) =>
      api.patch<DeliveryRecord>(`/driver/deliveries/${id}/status`, { status }),
    onSuccess: async () => {
      setFeedback(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["driver-portal-deliveries"] });
    },
    onError: (e) => setFeedback(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const locationMutation = useMutation({
    mutationFn: async (id: number) => {
      let latitude = 11.5564;
      let longitude = 104.9282;
      if (typeof navigator !== "undefined" && navigator.geolocation) {
        try {
          const pos = await new Promise<GeolocationPosition>((resolve, reject) =>
            navigator.geolocation.getCurrentPosition(resolve, reject, { timeout: 3000 })
          );
          latitude = pos.coords.latitude;
          longitude = pos.coords.longitude;
        } catch {
          // Keep current coordinates fallback when device GPS prompt is unavailable
        }
      }
      return api.post(`/driver/deliveries/${id}/location`, { latitude, longitude });
    },
    onSuccess: () => setFeedback(t("common.savedSuccess")),
    onError: (e) => setFeedback(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const proofMutation = useMutation({
    mutationFn: async ({ id, recipientName, signatureNote }: { id: number; recipientName?: string; signatureNote?: string }) =>
      api.post(`/driver/deliveries/${id}/proof`, {
        proof_type: "SIGNATURE_NOTE",
        recipient_name: recipientName || undefined,
        signature_note: signatureNote || "Confirmed handoff",
      }),
    onSuccess: async () => {
      setFeedback(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["driver-portal-deliveries"] });
    },
    onError: (e) => setFeedback(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const codMutation = useMutation({
    mutationFn: async ({ id, amount }: { id: number; amount: number }) =>
      api.post(`/driver/deliveries/${id}/cod-collect`, { collected_amount: amount }),
    onSuccess: async () => {
      setFeedback(t("common.savedSuccess"));
      await queryClient.invalidateQueries({ queryKey: ["driver-portal-deliveries"] });
    },
    onError: (e) => setFeedback(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const profile = profileQuery.data?.profile;
  const metrics = profileQuery.data?.metrics;
  const list = deliveriesQuery.data ?? [];

  return (
    <AdminShell title={t("driverPortal.title")} subtitle={t("driverPortal.subtitle")}>
      <div className="space-y-5">
        {profile && (
          <div className="rounded-[var(--radius)] border border-border bg-card p-4 flex flex-wrap items-center justify-between gap-4">
            <div className="flex items-center gap-3">
              <div className="grid h-11 w-11 place-items-center rounded-sm bg-primary-soft text-primary">
                <Bike className="h-5 w-5" />
              </div>
              <div>
                <p className="font-bold text-foreground">{profile.name}</p>
                <p className="text-xs text-muted">
                  {profile.vehicleType} {profile.vehiclePlate ? `· ${profile.vehiclePlate}` : ""} · {t("deliv.statusDelivered")}: {metrics?.deliveredCount ?? 0}
                </p>
              </div>
            </div>
            <div className="flex flex-wrap gap-2">
              {(["AVAILABLE", "ON_BREAK", "OFFLINE"] as DriverAvailabilityStatus[]).map((st) => (
                <button
                  key={st}
                  type="button"
                  disabled={availMutation.isPending}
                  onClick={() => availMutation.mutate(st)}
                  className={`cursor-pointer rounded-sm px-3.5 py-1.5 text-xs font-semibold border transition-colors ${
                    profile.availabilityStatus === st
                      ? "border-primary bg-primary text-white"
                      : "border-border bg-surface text-foreground"
                  }`}
                >
                  {t(driverAvailabilityLabelKey(st))}
                </button>
              ))}
            </div>
          </div>
        )}

        <div className="flex items-center justify-between gap-3">
          <div className="flex gap-2">
            <Button variant={bucket === "active" ? "default" : "outline"} size="sm" onClick={() => setBucket("active")}>
              {t("driverPortal.activeTab")}
            </Button>
            <Button variant={bucket === "history" ? "default" : "outline"} size="sm" onClick={() => setBucket("history")}>
              {t("driverPortal.historyTab")}
            </Button>
          </div>
          {feedback && <span className="text-xs font-semibold text-primary">{feedback}</span>}
        </div>

        {deliveriesQuery.isLoading ? (
          <LoadingSkeleton rows={3} />
        ) : deliveriesQuery.isError ? (
          <ErrorState message={deliveriesQuery.error instanceof Error ? deliveriesQuery.error.message : null} onRetry={() => deliveriesQuery.refetch()} />
        ) : list.length === 0 ? (
          <EmptyState />
        ) : (
          <div className="space-y-4">
            {list.map((del) => (
              <div key={del.id} className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div>
                    <div className="flex items-center gap-2">
                      <span className="font-mono font-bold text-primary">{del.trackingCode}</span>
                      <span className="rounded-full bg-surface px-2.5 py-0.5 text-xs font-semibold">
                        {t(deliveryStatusLabelKey(del.status))}
                      </span>
                    </div>
                    <p className="mt-1 font-semibold text-foreground">
                      {del.orderNumber} · {del.customerName ?? "—"} ({del.customerPhone ?? "—"})
                    </p>
                    <p className="text-xs text-muted">
                      {[del.deliveryAddress?.street, del.deliveryAddress?.district, del.deliveryAddress?.city]
                        .filter(Boolean)
                        .join(", ")}
                    </p>
                  </div>
                  <div className="text-right">
                    <p className="text-lg font-extrabold text-foreground">{formatUsd(del.order?.total ?? 0)}</p>
                    <p className="text-xs text-muted">{del.order?.paymentMethod} · {del.order?.paymentStatus}</p>
                    <p className="text-xs text-muted">{formatDateTime(del.assignedAt, locale)}</p>
                  </div>
                </div>

                {del.status === "ASSIGNED" && (
                  <div className="flex flex-wrap items-center gap-2 border-t border-border pt-3">
                    <Button size="sm" disabled={respondMutation.isPending} onClick={() => respondMutation.mutate({ id: del.id, accept: true })}>
                      <CheckCircle2 className="h-4 w-4" />
                      {t("driverPortal.accept")}
                    </Button>
                    <input
                      value={rejectReasons[del.id] ?? ""}
                      onChange={(e) => setRejectReasons((prev) => ({ ...prev, [del.id]: e.target.value }))}
                      placeholder="..."
                      className="h-8 rounded-sm border border-border bg-background px-2.5 text-xs"
                    />
                    <Button
                      size="sm"
                      variant="outline"
                      disabled={respondMutation.isPending}
                      onClick={() => respondMutation.mutate({ id: del.id, accept: false, reason: rejectReasons[del.id] || "Unavailable" })}
                    >
                      <XCircle className="h-4 w-4" />
                      {t("driverPortal.reject")}
                    </Button>
                  </div>
                )}

                {["DRIVER_ACCEPTED", "PREPARING_FOR_PICKUP", "READY_FOR_PICKUP", "PICKED_UP", "ON_THE_WAY"].includes(del.status) && (
                  <div className="space-y-3 border-t border-border pt-3">
                    <div className="flex flex-wrap gap-2">
                      {["DRIVER_ACCEPTED", "PREPARING_FOR_PICKUP", "READY_FOR_PICKUP"].includes(del.status) && (
                        <Button size="sm" disabled={statusMutation.isPending} onClick={() => statusMutation.mutate({ id: del.id, status: "PICKED_UP" })}>
                          {t("driverPortal.pickedUp")}
                        </Button>
                      )}
                      {["PICKED_UP", "READY_FOR_PICKUP"].includes(del.status) && (
                        <Button size="sm" disabled={statusMutation.isPending} onClick={() => statusMutation.mutate({ id: del.id, status: "ON_THE_WAY" })}>
                          {t("driverPortal.onTheWay")}
                        </Button>
                      )}
                      {["PICKED_UP", "ON_THE_WAY"].includes(del.status) && (
                        <Button size="sm" disabled={statusMutation.isPending} onClick={() => statusMutation.mutate({ id: del.id, status: "DELIVERED" })}>
                          <CheckCircle2 className="h-4 w-4" />
                          {t("driverPortal.delivered")}
                        </Button>
                      )}
                      <Button size="sm" variant="outline" disabled={locationMutation.isPending} onClick={() => locationMutation.mutate(del.id)}>
                        <MapPin className="h-4 w-4" />
                        {t("driverPortal.sendLocation")}
                      </Button>
                    </div>

                    <div className="grid gap-2 sm:grid-cols-2">
                      <div className="flex items-center gap-2">
                        <input
                          value={proofNotes[del.id] ?? ""}
                          onChange={(e) => setProofNotes((prev) => ({ ...prev, [del.id]: e.target.value }))}
                          placeholder={t("driverPortal.submitProof")}
                          className="h-9 flex-1 rounded-sm border border-border bg-background px-3 text-xs"
                        />
                        <Button
                          size="sm"
                          variant="outline"
                          disabled={proofMutation.isPending}
                          onClick={() =>
                            proofMutation.mutate({
                              id: del.id,
                              recipientName: del.customerName ?? undefined,
                              signatureNote: proofNotes[del.id],
                            })
                          }
                        >
                          <ShieldCheck className="h-3.5 w-3.5" />
                        </Button>
                      </div>

                      {del.codCollection && del.codCollection.status === "PENDING" && (
                        <div className="flex items-center gap-2">
                          <input
                            type="number"
                            step="0.01"
                            value={codInputs[del.id] ?? String(del.codCollection.expectedAmount)}
                            onChange={(e) => setCodInputs((prev) => ({ ...prev, [del.id]: e.target.value }))}
                            className="h-9 flex-1 rounded-sm border border-border bg-background px-3 text-xs"
                          />
                          <Button
                            size="sm"
                            disabled={codMutation.isPending}
                            onClick={() =>
                              codMutation.mutate({
                                id: del.id,
                                amount: Number(codInputs[del.id] ?? del.codCollection?.expectedAmount ?? 0),
                              })
                            }
                          >
                            <Wallet className="h-3.5 w-3.5" />
                            {t("deliv.codCollect")}
                          </Button>
                        </div>
                      )}
                    </div>
                  </div>
                )}
              </div>
            ))}
          </div>
        )}
      </div>
    </AdminShell>
  );
}
