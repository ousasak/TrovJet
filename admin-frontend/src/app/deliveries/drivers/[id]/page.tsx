"use client";

import { useQuery } from "@tanstack/react-query";
import { ArrowLeft, Bike } from "lucide-react";
import Link from "next/link";
import { useParams } from "next/navigation";
import { AdminShell } from "@/components/layout/app-shell";
import { Button } from "@/components/ui/button";
import { ErrorState, LoadingSkeleton } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { driverAvailabilityLabelKey } from "@/lib/labels";
import { formatUsd } from "@/lib/utils";
import type { DriverMetrics, DriverProfileRecord } from "@/types";

export default function DriverDetailPage() {
  const { id } = useParams<{ id: string }>();
  const { t } = useLanguage();
  const session = useAuthSession();

  const detailQuery = useQuery({
    queryKey: ["admin-driver-detail", id],
    queryFn: async () =>
      (await api.get<{ driver: DriverProfileRecord; metrics: DriverMetrics }>(`/admin/drivers/${id}`)).data,
    enabled: Boolean(session.authenticated && id),
  });

  const driver = detailQuery.data?.driver;
  const metrics = detailQuery.data?.metrics;

  return (
    <AdminShell title={driver?.name ?? t("drv.title")} subtitle={driver?.email}>
      <div className="space-y-5">
        <Link href="/deliveries/drivers">
          <Button variant="outline" size="sm">
            <ArrowLeft className="h-4 w-4" />
            {t("nav.drivers")}
          </Button>
        </Link>

        {detailQuery.isLoading ? (
          <LoadingSkeleton rows={3} />
        ) : detailQuery.isError || !driver || !metrics ? (
          <ErrorState message={detailQuery.error instanceof Error ? detailQuery.error.message : null} onRetry={() => detailQuery.refetch()} />
        ) : (
          <div className="space-y-5">
            <div className="rounded-[var(--radius)] border border-border bg-card p-5 flex flex-wrap items-center justify-between gap-4">
              <div className="flex items-center gap-3">
                <div className="grid h-12 w-12 place-items-center rounded-md bg-primary-soft text-primary">
                  <Bike className="h-6 w-6" />
                </div>
                <div>
                  <h2 className="text-lg font-bold text-foreground">{driver.name}</h2>
                  <p className="text-sm text-muted">
                    {driver.phone ?? "—"} · {driver.vehicleType} {driver.vehiclePlate ? `(${driver.vehiclePlate})` : ""}
                  </p>
                </div>
              </div>
              <span className="rounded-full bg-surface px-3 py-1 text-xs font-bold">
                {t(driverAvailabilityLabelKey(driver.availabilityStatus))}
              </span>
            </div>

            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs text-muted">{t("deliv.statusDelivered")}</p>
                <p className="mt-1 text-2xl font-extrabold text-foreground">{metrics.deliveredCount}</p>
                <p className="text-xs text-success">Rate: {metrics.completionRatePercent}%</p>
              </div>
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs text-muted">Rejected / Failed</p>
                <p className="mt-1 text-2xl font-extrabold text-foreground">{metrics.rejectedAssignments} / {metrics.failedCount}</p>
                <p className="text-xs text-muted">Reject rate: {metrics.rejectionRatePercent}%</p>
              </div>
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs text-muted">Avg Delivery Time</p>
                <p className="mt-1 text-2xl font-extrabold text-foreground">
                  {metrics.averageAssignmentToDeliveryMinutes !== null ? `${metrics.averageAssignmentToDeliveryMinutes} min` : "—"}
                </p>
                <p className="text-xs text-muted">Transit: {metrics.averageTransitMinutes ?? "—"} min</p>
              </div>
              <div className="rounded-[var(--radius)] border border-border bg-card p-4">
                <p className="text-xs text-muted">COD Collected / Expected</p>
                <p className="mt-1 text-2xl font-extrabold text-foreground">{formatUsd(metrics.codCollectedTotal)}</p>
                <p className="text-xs text-muted">Expected: {formatUsd(metrics.codExpectedTotal)}</p>
              </div>
            </div>
          </div>
        )}
      </div>
    </AdminShell>
  );
}
