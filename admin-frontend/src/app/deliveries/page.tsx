"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  Bike,
  CheckCircle2,
  Eye,
  MapPin,
  Sparkles,
  Truck,
  UserPlus,
} from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import {
  FilterBar,
  FilterResetButton,
  FilterSearch,
  FilterSelect,
} from "@/components/shared/filter-bar";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { EmptyState, ErrorState, LoadingSkeleton, PaginationControls } from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { deliveryStatusLabelKey } from "@/lib/labels";
import { cn, formatDateTime, formatKhr, formatUsd } from "@/lib/utils";
import type { AdminShop, DeliveryRecord, DeliveryZoneRecord, DriverProfileRecord } from "@/types";

export default function DeliveriesPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [statusFilter, setStatusFilter] = useState("");
  const [zoneFilter, setZoneFilter] = useState("");
  const [unassignedOnly, setUnassignedOnly] = useState(false);
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);

  const [assignTarget, setAssignTarget] = useState<DeliveryRecord | null>(null);
  const [selectedDriverId, setSelectedDriverId] = useState("");
  const [assignReason, setAssignReason] = useState("");
  const [actionError, setActionError] = useState<string | null>(null);

  const shopQuery = useQuery({
    queryKey: ["primary-shop"],
    queryFn: async () => (await api.get<AdminShop>("/shop", { skipAuthRedirect: true })).data,
    enabled: Boolean(session.authenticated),
  });
  const khrRate = shopQuery.data?.exchangeRate ?? 4100;

  const zonesQuery = useQuery({
    queryKey: ["admin-delivery-zones"],
    queryFn: async () => (await api.get<DeliveryZoneRecord[]>("/admin/delivery-zones")).data,
    enabled: Boolean(session.authenticated),
  });

  const driversQuery = useQuery({
    queryKey: ["admin-drivers"],
    queryFn: async () => (await api.get<DriverProfileRecord[]>("/admin/drivers")).data,
    enabled: Boolean(session.authenticated),
  });

  const deliveriesQuery = useQuery({
    queryKey: ["admin-deliveries", statusFilter, zoneFilter, unassignedOnly, search, page],
    queryFn: async () => {
      const qs = new URLSearchParams();
      if (statusFilter) qs.set("status", statusFilter);
      if (zoneFilter) qs.set("delivery_zone_id", zoneFilter);
      if (unassignedOnly) qs.set("unassigned_only", "1");
      if (search.trim()) qs.set("q", search.trim());
      qs.set("page", String(page));
      return api.get<DeliveryRecord[]>(`/admin/deliveries?${qs.toString()}`);
    },
    enabled: Boolean(session.authenticated),
    refetchInterval: 15_000,
  });

  const assignMutation = useMutation({
    mutationFn: async () => {
      if (!assignTarget || !selectedDriverId) return;
      return api.post<DeliveryRecord>(`/admin/deliveries/${assignTarget.id}/assign`, {
        driver_profile_id: Number(selectedDriverId),
        reason: assignReason.trim() || undefined,
      });
    },
    onSuccess: async () => {
      setAssignTarget(null);
      setSelectedDriverId("");
      setAssignReason("");
      setActionError(null);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-deliveries"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-drivers"] }),
      ]);
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const autoAssignMutation = useMutation({
    mutationFn: async (deliveryId: number) =>
      api.post<DeliveryRecord>(`/admin/deliveries/${deliveryId}/auto-assign`, {}),
    onSuccess: async () => {
      setActionError(null);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-deliveries"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-drivers"] }),
      ]);
    },
    onError: (err) => setActionError(err instanceof Error ? err.message : t("common.errorTitle")),
  });

  const deliveries = deliveriesQuery.data?.data ?? [];
  const meta = deliveriesQuery.data?.meta;
  const availableDrivers = (driversQuery.data ?? []).filter((d) => d.isActive);

  const hasActiveFilters = Boolean(statusFilter || zoneFilter || unassignedOnly || search);

  function resetFilters() {
    setStatusFilter("");
    setZoneFilter("");
    setUnassignedOnly(false);
    setSearch("");
    setPage(1);
  }

  return (
    <AdminShell title={t("deliv.title")} subtitle={t("deliv.subtitle")}>
      <div className="space-y-5">
        <FilterBar
          actions={
            <>
              <Link href="/deliveries/zones">
                <Button variant="outline" size="sm">
                  <MapPin className="h-4 w-4" aria-hidden />
                  {t("nav.deliveryZones")}
                </Button>
              </Link>
              <Link href="/deliveries/drivers">
                <Button variant="outline" size="sm">
                  <Bike className="h-4 w-4" aria-hidden />
                  {t("nav.drivers")}
                </Button>
              </Link>
            </>
          }
        >
          <FilterSearch
            value={search}
            onChange={(val) => {
              setSearch(val);
              setPage(1);
            }}
            placeholder={t("common.search")}
          />

          <FilterSelect
            label={t("common.status")}
            value={statusFilter}
            onChange={(val) => {
              setStatusFilter(val);
              setPage(1);
            }}
            options={[
              "PENDING_ASSIGNMENT",
              "ASSIGNED",
              "DRIVER_ACCEPTED",
              "READY_FOR_PICKUP",
              "PICKED_UP",
              "ON_THE_WAY",
              "DELIVERED",
              "DRIVER_REJECTED",
              "DELIVERY_FAILED",
              "DELIVERY_CANCELLED",
            ].map((s) => ({
              value: s,
              label: t(deliveryStatusLabelKey(s)),
            }))}
          />

          <FilterSelect
            label={t("deliv.zone")}
            value={zoneFilter}
            onChange={(val) => {
              setZoneFilter(val);
              setPage(1);
            }}
            options={(zonesQuery.data ?? []).map((z) => ({
              value: String(z.id),
              label: locale === "km" && z.nameKm ? z.nameKm : z.name,
            }))}
          />

          <button
            type="button"
            onClick={() => {
              setUnassignedOnly((v) => !v);
              setPage(1);
            }}
            className={cn(
              "inline-flex h-9 cursor-pointer items-center rounded-sm border px-3 text-xs font-semibold transition-colors",
              unassignedOnly
                ? "border-primary bg-primary text-white"
                : "border-border bg-background text-foreground hover:border-primary"
            )}
          >
            {t("deliv.unassignedQueue")}
          </button>

          <FilterResetButton visible={hasActiveFilters} onReset={resetFilters} />
        </FilterBar>

        {actionError && (
          <div className="rounded-sm border border-error/30 bg-error/10 px-4 py-3 text-sm font-medium text-error">
            {actionError}
          </div>
        )}

        {deliveriesQuery.isLoading ? (
          <LoadingSkeleton rows={5} />
        ) : deliveriesQuery.isError ? (
          <ErrorState
            message={deliveriesQuery.error instanceof Error ? deliveriesQuery.error.message : null}
            onRetry={() => deliveriesQuery.refetch()}
          />
        ) : deliveries.length === 0 ? (
          <EmptyState />
        ) : (
          <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="border-b border-border bg-surface/60 text-xs font-semibold text-muted uppercase">
                  <tr>
                    <th className="px-4 py-3">{t("deliv.trackingCode")}</th>
                    <th className="px-4 py-3">{t("orders.title")}</th>
                    <th className="px-4 py-3">{t("deliv.zone")}</th>
                    <th className="px-4 py-3">{t("deliv.driver")}</th>
                    <th className="px-4 py-3">{t("common.status")}</th>
                    <th className="px-4 py-3">{t("orders.colPayment")}</th>
                    <th className="px-4 py-3 text-right">{t("common.actions")}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {deliveries.map((del) => {
                    const isTerminal = ["DELIVERED", "DELIVERY_CANCELLED", "RETURNED_TO_RESTAURANT"].includes(del.status);
                    return (
                      <tr key={del.id} className="hover:bg-surface/40">
                        <td className="px-4 py-3">
                          <Link href={`/deliveries/${del.id}`} className="font-mono font-bold text-primary hover:underline">
                            {del.trackingCode}
                          </Link>
                          <p className="text-xs text-muted">{formatDateTime(del.createdAt, locale)}</p>
                        </td>
                        <td className="px-4 py-3">
                          <p className="font-semibold text-foreground">{del.orderNumber}</p>
                          <p className="text-xs text-muted">{del.customerName} {del.customerPhone ? `· ${del.customerPhone}` : ""}</p>
                        </td>
                        <td className="px-4 py-3">
                          <p className="font-medium text-foreground">
                            {del.zone ? (locale === "km" && del.zone.nameKm ? del.zone.nameKm : del.zone.name) : "—"}
                          </p>
                          <p className="text-xs text-muted">{formatUsd(del.deliveryFee)}</p>
                        </td>
                        <td className="px-4 py-3">
                          {del.driver ? (
                            <div>
                              <p className="font-medium text-foreground">{del.driver.name}</p>
                              <p className="text-xs text-muted">{del.driver.vehiclePlate ?? del.driver.phone ?? ""}</p>
                            </div>
                          ) : (
                            <span className="inline-flex items-center gap-1 rounded-full bg-warning/15 px-2.5 py-0.5 text-xs font-semibold text-warning">
                              <Truck className="h-3 w-3" /> {t("deliv.unassignedQueue")}
                            </span>
                          )}
                        </td>
                        <td className="px-4 py-3">
                          <span className="inline-flex rounded-full border border-border bg-surface px-2.5 py-0.5 text-xs font-semibold text-foreground">
                            {t(deliveryStatusLabelKey(del.status))}
                          </span>
                        </td>
                        <td className="px-4 py-3">
                          <p className="font-semibold text-foreground">
                            {formatUsd(del.order?.total ?? 0)}
                          </p>
                          <p className="text-xs text-muted">
                            {formatKhr(del.order?.total ?? 0, khrRate)}
                            {del.codCollection && del.codCollection.status !== "NOT_APPLICABLE"
                              ? ` · COD: ${del.codCollection.status}`
                              : ""}
                          </p>
                        </td>
                        <td className="px-4 py-3 text-right">
                          <div className="flex flex-wrap items-center justify-end gap-1.5">
                            {!isTerminal && (
                              <>
                                <Button
                                  size="sm"
                                  variant="outline"
                                  onClick={() => {
                                    setAssignTarget(del);
                                    setSelectedDriverId("");
                                    setAssignReason("");
                                  }}
                                >
                                  <UserPlus className="h-3.5 w-3.5" />
                                  {t("deliv.assignDriver")}
                                </Button>
                                <Button
                                  size="sm"
                                  variant="outline"
                                  disabled={autoAssignMutation.isPending}
                                  onClick={() => autoAssignMutation.mutate(del.id)}
                                >
                                  <Sparkles className="h-3.5 w-3.5" />
                                  {t("deliv.autoAssign")}
                                </Button>
                              </>
                            )}
                            <Link href={`/deliveries/${del.id}`}>
                              <Button size="sm" variant="outline">
                                <Eye className="h-3.5 w-3.5" />
                              </Button>
                            </Link>
                          </div>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
            {meta && <PaginationControls meta={meta} onPageChange={setPage} />}
          </div>
        )}
      </div>

      <Modal
        open={Boolean(assignTarget)}
        onClose={() => setAssignTarget(null)}
        title={`${t("deliv.assignDriver")} · ${assignTarget?.trackingCode ?? ""}`}
        size="md"
      >
        <div className="space-y-4">
          <div>
            <label className="mb-1 block text-xs font-semibold text-muted">{t("deliv.driver")}</label>
            <select
              value={selectedDriverId}
              onChange={(e) => setSelectedDriverId(e.target.value)}
              className="h-10 w-full rounded-sm border border-border bg-card px-3 text-sm text-foreground"
            >
              <option value="">{t("deliv.driver")}</option>
              {availableDrivers.map((d) => (
                <option key={d.id} value={d.id}>
                  {d.name} ({d.availabilityStatus} · {d.activeDeliveriesCount ?? 0}/{d.maxConcurrentDeliveries})
                </option>
              ))}
            </select>
          </div>
          <div>
            <label className="mb-1 block text-xs font-semibold text-muted">{t("common.actions")}</label>
            <input
              value={assignReason}
              onChange={(e) => setAssignReason(e.target.value)}
              placeholder="..."
              className="h-10 w-full rounded-sm border border-border bg-card px-3 text-sm text-foreground"
            />
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={() => setAssignTarget(null)}>
              {t("common.cancel")}
            </Button>
            <Button
              disabled={!selectedDriverId || assignMutation.isPending}
              onClick={() => assignMutation.mutate()}
            >
              <CheckCircle2 className="h-4 w-4" />
              {t("common.save")}
            </Button>
          </div>
        </div>
      </Modal>
    </AdminShell>
  );
}
