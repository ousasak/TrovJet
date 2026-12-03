"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Pencil, Plus, Power, Trash2 } from "lucide-react";
import { useState, type FormEvent } from "react";
import { AdminShell } from "@/components/layout/app-shell";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { RefreshButton } from "@/components/shared/refresh-button";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import {
  EmptyState,
  ErrorState,
  LoadingSkeleton,
  StatusBadge,
} from "@/components/ui/state-views";
import { api } from "@/services/client";
import { useAuthSession } from "@/stores/auth-store";
import { useLanguage } from "@/components/providers/language-provider";
import { formatDateTime, formatUsd } from "@/lib/utils";
import type { AdminCoupon } from "@/types";

function toDatetimeLocal(iso: string | null): string {
  if (!iso) return "";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return "";
  const pad = (n: number) => String(n).padStart(2, "0");
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

export default function CouponsPage() {
  const { t, locale } = useLanguage();
  const session = useAuthSession();
  const queryClient = useQueryClient();

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<AdminCoupon | null>(null);
  const [code, setCode] = useState("");
  const [description, setDescription] = useState("");
  const [discountType, setDiscountType] = useState<AdminCoupon["discountType"]>("percent");
  const [value, setValue] = useState("10");
  const [minimumOrder, setMinimumOrder] = useState("5");
  const [maximumDiscount, setMaximumDiscount] = useState("");
  const [usageLimit, setUsageLimit] = useState("");
  const [usageLimitPerUser, setUsageLimitPerUser] = useState("");
  const [startsAt, setStartsAt] = useState("");
  const [endsAt, setEndsAt] = useState("");
  const [active, setActive] = useState(true);
  const [actionError, setActionError] = useState<string | null>(null);
  const [confirmAction, setConfirmAction] = useState<{
    type: "toggle" | "delete";
    item: AdminCoupon;
  } | null>(null);

  const couponsQuery = useQuery({
    queryKey: ["admin-coupons"],
    queryFn: async () => {
      const res = await api.get<AdminCoupon[]>("/admin/coupons");
      return res.data;
    },
    enabled: Boolean(session.authenticated),
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        code: code.trim().toUpperCase(),
        description: description.trim() || null,
        discount_type: discountType,
        value: discountType === "free_delivery" ? 0 : Number(value || 0),
        minimum_order: Number(minimumOrder || 0),
        maximum_discount: maximumDiscount ? Number(maximumDiscount) : null,
        usage_limit: usageLimit ? Number(usageLimit) : null,
        usage_limit_per_user: usageLimitPerUser ? Number(usageLimitPerUser) : null,
        starts_at: startsAt || null,
        ends_at: endsAt || null,
        active,
      };
      if (editing) {
        return api.patch<AdminCoupon>(`/admin/coupons/${editing.id}`, payload);
      }
      return api.post<AdminCoupon>("/admin/coupons", payload);
    },
    onSuccess: async () => {
      setModalOpen(false);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-coupons"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
  });

  const toggleMutation = useMutation({
    mutationFn: async (id: number) => {
      return api.patch<AdminCoupon>(`/admin/coupons/${id}/toggle`);
    },
    onSuccess: async () => {
      setActionError(null);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-coupons"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : t("common.errorTitle"));
    },
    onSettled: () => setConfirmAction(null),
  });

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => {
      return api.delete<null>(`/admin/coupons/${id}`);
    },
    onSuccess: async () => {
      setActionError(null);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["admin-coupons"] }),
        queryClient.invalidateQueries({ queryKey: ["admin-overview"] }),
      ]);
    },
    onError: (err) => {
      setActionError(err instanceof Error ? err.message : t("common.errorTitle"));
    },
    onSettled: () => setConfirmAction(null),
  });

  function openCreate() {
    setEditing(null);
    setCode("");
    setDescription("");
    setDiscountType("percent");
    setValue("10");
    setMinimumOrder("5");
    setMaximumDiscount("");
    setUsageLimit("");
    setUsageLimitPerUser("");
    setStartsAt("");
    setEndsAt("");
    setActive(true);
    saveMutation.reset();
    setModalOpen(true);
  }

  function openEdit(coupon: AdminCoupon) {
    setEditing(coupon);
    setCode(coupon.code);
    setDescription(coupon.description ?? "");
    setDiscountType(coupon.discountType);
    setValue(String(coupon.value));
    setMinimumOrder(String(coupon.minimumOrder));
    setMaximumDiscount(coupon.maximumDiscount !== null ? String(coupon.maximumDiscount) : "");
    setUsageLimit(coupon.usageLimit !== null ? String(coupon.usageLimit) : "");
    setUsageLimitPerUser(
      coupon.usageLimitPerUser !== null ? String(coupon.usageLimitPerUser) : ""
    );
    setStartsAt(toDatetimeLocal(coupon.startsAt));
    setEndsAt(toDatetimeLocal(coupon.endsAt));
    setActive(coupon.active);
    saveMutation.reset();
    setModalOpen(true);
  }

  function formatDiscount(coupon: AdminCoupon): string {
    if (coupon.discountType === "free_delivery") return t("coupons.freeDelivery");
    if (coupon.discountType === "percent") return `${coupon.value}%`;
    return formatUsd(coupon.value);
  }

  function handleSave(event: FormEvent) {
    event.preventDefault();
    saveMutation.mutate();
  }

  const coupons = couponsQuery.data ?? [];

  return (
    <AdminShell title={t("coupons.title")} subtitle={t("coupons.subtitle")}>
      <div className="space-y-5">
        <div className="flex flex-wrap justify-end gap-2">
          <RefreshButton
            onRefresh={() => couponsQuery.refetch()}
            isFetching={couponsQuery.isFetching}
          />
          <Button size="sm" onClick={openCreate}>
            <Plus className="h-4 w-4" aria-hidden />
            {t("coupons.add")}
          </Button>
        </div>

        {actionError && (
          <div
            role="alert"
            className="rounded-sm border border-error/25 bg-error/10 px-4 py-3 text-sm font-medium text-error"
          >
            {actionError}
          </div>
        )}

        {couponsQuery.isLoading ? (
          <LoadingSkeleton rows={4} />
        ) : couponsQuery.isError ? (
          <ErrorState
            message={couponsQuery.error?.message}
            onRetry={() => void couponsQuery.refetch()}
          />
        ) : coupons.length === 0 ? (
          <EmptyState
            title={t("coupons.empty")}
            actionLabel={t("coupons.add")}
            onAction={openCreate}
          />
        ) : (
          <div className="overflow-hidden rounded-[var(--radius)] border border-border bg-card">
            <div className="overflow-x-auto">
              <table className="w-full min-w-[780px] text-left text-sm">
                <thead className="border-b border-border bg-background/70 text-xs font-semibold uppercase text-muted">
                  <tr>
                    <th className="px-4 py-3">{t("coupons.colCode")}</th>
                    <th className="px-4 py-3">{t("coupons.colDiscount")}</th>
                    <th className="px-4 py-3">{t("coupons.colMinOrder")}</th>
                    <th className="px-4 py-3">{t("coupons.colUsed")}</th>
                    <th className="px-4 py-3">{t("coupons.colValidity")}</th>
                    <th className="px-4 py-3">{t("common.status")}</th>
                    <th className="px-4 py-3 text-right">{t("common.actions")}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {coupons.map((coupon) => (
                    <tr key={coupon.id} className="hover:bg-background/40">
                      <td className="px-4 py-3.5">
                        <p className="font-mono text-sm font-bold text-primary">
                          {coupon.code}
                        </p>
                        {coupon.description && (
                          <p className="mt-0.5 text-xs text-muted">{coupon.description}</p>
                        )}
                      </td>
                      <td className="px-4 py-3.5 font-semibold text-foreground">
                        {formatDiscount(coupon)}
                        {coupon.maximumDiscount !== null && (
                          <span className="ml-1 text-xs font-normal text-muted">
                            (max {formatUsd(coupon.maximumDiscount)})
                          </span>
                        )}
                      </td>
                      <td className="px-4 py-3.5 text-muted">
                        {formatUsd(coupon.minimumOrder)}
                      </td>
                      <td className="px-4 py-3.5 font-medium text-foreground">
                        {coupon.usedCount}
                        {coupon.usageLimit !== null ? ` / ${coupon.usageLimit}` : ""}
                      </td>
                      <td className="px-4 py-3.5 text-xs text-muted">
                        {coupon.startsAt || coupon.endsAt ? (
                          <div>
                            {coupon.startsAt && <p>{formatDateTime(coupon.startsAt, locale)}</p>}
                            {coupon.endsAt && <p>{formatDateTime(coupon.endsAt, locale)}</p>}
                          </div>
                        ) : (
                          "—"
                        )}
                      </td>
                      <td className="px-4 py-3.5">
                        <StatusBadge
                          value={coupon.active ? "active" : "inactive"}
                          label={coupon.active ? t("coupons.active") : t("coupons.inactive")}
                        />
                      </td>
                      <td className="px-4 py-3.5">
                        <div className="flex items-center justify-end gap-1.5">
                          <Button
                            size="sm"
                            variant={coupon.active ? "outline" : "default"}
                            disabled={toggleMutation.isPending}
                            onClick={() => setConfirmAction({ type: "toggle", item: coupon })}
                          >
                            <Power className="h-3.5 w-3.5" aria-hidden />
                            {coupon.active ? t("coupons.deactivate") : t("coupons.activate")}
                          </Button>
                          <Button
                            size="sm"
                            variant="outline"
                            onClick={() => openEdit(coupon)}
                          >
                            <Pencil className="h-3.5 w-3.5" aria-hidden />
                          </Button>
                          <Button
                            size="sm"
                            variant="outline"
                            disabled={deleteMutation.isPending}
                            onClick={() => setConfirmAction({ type: "delete", item: coupon })}
                          >
                            <Trash2 className="h-3.5 w-3.5 text-error" aria-hidden />
                          </Button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        )}
      </div>

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? t("coupons.edit") : t("coupons.add")}
        size="lg"
      >
        <form onSubmit={handleSave} className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("coupons.colCode")}
              </span>
              <input
                required
                value={code}
                onChange={(e) => setCode(e.target.value.toUpperCase())}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 font-mono text-sm uppercase outline-none focus:border-primary focus:bg-card"
              />
            </label>

            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("coupons.colDiscount")}
              </span>
              <select
                value={discountType}
                onChange={(e) =>
                  setDiscountType(e.target.value as AdminCoupon["discountType"])
                }
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              >
                <option value="percent">{t("coupons.typePercent")}</option>
                <option value="fixed">{t("coupons.typeFixed")}</option>
                <option value="free_delivery">{t("coupons.typeFreeDelivery")}</option>
              </select>
            </label>

            {discountType !== "free_delivery" && (
              <label className="block">
                <span className="text-xs font-semibold text-foreground">
                  {t("coupons.value")}
                </span>
                <input
                  required
                  type="number"
                  step="0.01"
                  min="0"
                  max={discountType === "percent" ? "100" : undefined}
                  value={value}
                  onChange={(e) => setValue(e.target.value)}
                  className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
                />
              </label>
            )}

            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("coupons.colMinOrder")}
              </span>
              <input
                type="number"
                step="0.01"
                min="0"
                value={minimumOrder}
                onChange={(e) => setMinimumOrder(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </label>

            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("coupons.maxDiscount")}
              </span>
              <input
                type="number"
                step="0.01"
                min="0"
                value={maximumDiscount}
                onChange={(e) => setMaximumDiscount(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </label>

            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("coupons.usageLimit")}
              </span>
              <input
                type="number"
                min="1"
                value={usageLimit}
                onChange={(e) => setUsageLimit(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </label>

            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("coupons.perUserLimit")}
              </span>
              <input
                type="number"
                min="1"
                value={usageLimitPerUser}
                onChange={(e) => setUsageLimitPerUser(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </label>

            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("coupons.startsAt")}
              </span>
              <input
                type="datetime-local"
                value={startsAt}
                onChange={(e) => setStartsAt(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </label>

            <label className="block">
              <span className="text-xs font-semibold text-foreground">
                {t("coupons.endsAt")}
              </span>
              <input
                type="datetime-local"
                value={endsAt}
                onChange={(e) => setEndsAt(e.target.value)}
                className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
              />
            </label>
          </div>

          <label className="block">
            <span className="text-xs font-semibold text-foreground">
              {t("coupons.description")}
            </span>
            <input
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              className="mt-1 h-10 w-full rounded-sm border border-border bg-background px-3 text-sm outline-none focus:border-primary focus:bg-card"
            />
          </label>

          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
            <input
              type="checkbox"
              checked={active}
              onChange={(e) => setActive(e.target.checked)}
              className="h-4 w-4 accent-[var(--primary)]"
            />
            <span>{t("coupons.active")}</span>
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

      <ConfirmDialog
        open={Boolean(confirmAction)}
        onClose={() => setConfirmAction(null)}
        onConfirm={() => {
          if (!confirmAction) return;
          if (confirmAction.type === "delete") {
            deleteMutation.mutate(confirmAction.item.id);
          } else {
            toggleMutation.mutate(confirmAction.item.id);
          }
        }}
        title={
          confirmAction?.type === "delete"
            ? t("common.delete")
            : confirmAction?.item.active
              ? t("coupons.deactivate")
              : t("coupons.activate")
        }
        description={
          confirmAction
            ? `${confirmAction.item.code} — ${
                confirmAction.type === "delete"
                  ? t("common.confirmDelete")
                  : confirmAction.item.active
                    ? t("common.confirmDeactivate")
                    : t("common.confirmActivate")
              }`
            : undefined
        }
        confirmLabel={
          confirmAction?.type === "delete"
            ? t("common.delete")
            : confirmAction?.item.active
              ? t("coupons.deactivate")
              : t("coupons.activate")
        }
        cancelLabel={t("common.cancel")}
        loading={toggleMutation.isPending || deleteMutation.isPending}
        variant={
          confirmAction?.type === "toggle" && !confirmAction.item.active
            ? "default"
            : "destructive"
        }
      />
    </AdminShell>
  );
}
