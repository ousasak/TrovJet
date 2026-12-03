"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Bike, Eye, Plus } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { driverAvailabilityLabelKey } from "@/lib/labels";
import type { DriverAvailabilityStatus, DriverProfileRecord, DriverVehicleType } from "@/types";

export default function DriversPage() {
  const { t } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [open, setOpen] = useState(false);
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [phone, setPhone] = useState("");
  const [password, setPassword] = useState("Driver@1234");
  const [vehicleType, setVehicleType] = useState<DriverVehicleType>("MOTORBIKE");
  const [vehiclePlate, setVehiclePlate] = useState("");
  const [errMsg, setErrMsg] = useState<string | null>(null);

  const driversQuery = useQuery({
    queryKey: ["admin-drivers"],
    queryFn: async () => (await api.get<DriverProfileRecord[]>("/admin/drivers")).data,
    enabled: Boolean(session.authenticated),
  });

  const createMutation = useMutation({
    mutationFn: async () =>
      api.post<DriverProfileRecord>("/admin/drivers", {
        name: name.trim(),
        email: email.trim(),
        phone: phone.trim() || null,
        password,
        vehicle_type: vehicleType,
        vehicle_plate: vehiclePlate.trim() || null,
        availability_status: "AVAILABLE",
      }),
    onSuccess: async () => {
      setOpen(false);
      setName("");
      setEmail("");
      setPhone("");
      setVehiclePlate("");
      await queryClient.invalidateQueries({ queryKey: ["admin-drivers"] });
    },
    onError: (e) => setErrMsg(e instanceof Error ? e.message : t("common.errorTitle")),
  });

  const availMutation = useMutation({
    mutationFn: async ({ id, availability_status }: { id: number; availability_status: DriverAvailabilityStatus }) =>
      api.patch<DriverProfileRecord>(`/admin/drivers/${id}/availability`, { availability_status }),
    onSuccess: async () => queryClient.invalidateQueries({ queryKey: ["admin-drivers"] }),
  });

  const drivers = driversQuery.data ?? [];

  return (
    <AdminShell title={t("drv.title")} subtitle={t("drv.subtitle")}>
      <div className="space-y-5">
        <div className="flex justify-end">
          <Button size="sm" onClick={() => setOpen(true)}>
            <Plus className="h-3.5 w-3.5" />
            {t("drv.create")}
          </Button>
        </div>

        {driversQuery.isLoading ? (
          <LoadingSkeleton rows={4} />
        ) : driversQuery.isError ? (
          <ErrorState message={driversQuery.error instanceof Error ? driversQuery.error.message : null} onRetry={() => driversQuery.refetch()} />
        ) : drivers.length === 0 ? (
          <EmptyState actionLabel={t("drv.create")} onAction={() => setOpen(true)} />
        ) : (
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            {drivers.map((d) => (
              <div key={d.id} className="rounded-[var(--radius)] border border-border bg-card p-5 space-y-3">
                <div className="flex items-start justify-between gap-2">
                  <div className="flex items-center gap-2.5">
                    <div className="grid h-10 w-10 place-items-center rounded-sm bg-primary-soft text-primary">
                      <Bike className="h-5 w-5" />
                    </div>
                    <div>
                      <h3 className="font-bold text-foreground">{d.name}</h3>
                      <p className="text-xs text-muted">{d.phone ?? d.email}</p>
                    </div>
                  </div>
                  <select
                    value={d.availabilityStatus}
                    onChange={(e) =>
                      availMutation.mutate({ id: d.id, availability_status: e.target.value as DriverAvailabilityStatus })
                    }
                    className="h-8 rounded-sm border border-border bg-surface px-2 text-xs font-semibold"
                  >
                    {(["AVAILABLE", "BUSY", "ON_BREAK", "OFFLINE", "SUSPENDED"] as DriverAvailabilityStatus[]).map((s) => (
                      <option key={s} value={s}>
                        {t(driverAvailabilityLabelKey(s))}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="grid grid-cols-3 gap-2 rounded-sm bg-surface/60 p-2.5 text-center text-xs">
                  <div>
                    <p className="text-muted">Active</p>
                    <p className="text-sm font-bold text-foreground">{d.activeDeliveriesCount ?? 0}/{d.maxConcurrentDeliveries}</p>
                  </div>
                  <div>
                    <p className="text-muted">{t("deliv.statusDelivered")}</p>
                    <p className="text-sm font-bold text-success">{d.deliveredCount ?? 0}</p>
                  </div>
                  <div>
                    <p className="text-muted">{t("drv.vehiclePlate")}</p>
                    <p className="text-sm font-bold text-foreground">{d.vehiclePlate ?? d.vehicleType}</p>
                  </div>
                </div>

                <div className="flex justify-end border-t border-border pt-2">
                  <Link href={`/deliveries/drivers/${d.id}`}>
                    <Button size="sm" variant="outline">
                      <Eye className="h-3.5 w-3.5" />
                      {t("common.actions")}
                    </Button>
                  </Link>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      <Modal open={open} onClose={() => setOpen(false)} title={t("drv.create")} size="md">
        <div className="space-y-3">
          {errMsg && <p className="text-sm text-error">{errMsg}</p>}
          <input value={name} onChange={(e) => setName(e.target.value)} placeholder="Driver name" className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <input value={email} onChange={(e) => setEmail(e.target.value)} placeholder={t("auth.email")} className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <input value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="Phone (+855...)" className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} placeholder={t("auth.password")} className="h-10 w-full rounded-sm border border-border bg-background px-3 text-sm" />
          <div className="grid grid-cols-2 gap-2">
            <select value={vehicleType} onChange={(e) => setVehicleType(e.target.value as DriverVehicleType)} className="h-10 rounded-sm border border-border bg-background px-3 text-sm">
              <option value="MOTORBIKE">MOTORBIKE</option>
              <option value="BICYCLE">BICYCLE</option>
              <option value="CAR">CAR</option>
              <option value="VAN">VAN</option>
            </select>
            <input value={vehiclePlate} onChange={(e) => setVehiclePlate(e.target.value)} placeholder={t("drv.vehiclePlate")} className="h-10 rounded-sm border border-border bg-background px-3 text-sm" />
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <Button variant="outline" onClick={() => setOpen(false)}>{t("common.cancel")}</Button>
            <Button disabled={!name.trim() || !email.trim() || createMutation.isPending} onClick={() => createMutation.mutate()}>
              {t("common.save")}
            </Button>
          </div>
        </div>
      </Modal>
    </AdminShell>
  );
}
