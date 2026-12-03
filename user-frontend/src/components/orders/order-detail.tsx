"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Bike, Check, CircleCheck, Clock, MapPin, Phone, RefreshCw, RotateCcw, ShieldCheck, XCircle } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { AuthRequiredCard } from "@/components/auth/auth-required-card";
import { SummaryRows } from "@/components/cart/cart-panel";
import { useCustomerAuth } from "@/components/providers/providers";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { EmptyState } from "@/components/ui/empty-state";
import { useLocale, useMoney, useT } from "@/hooks";
import { resolveBackendMediaUrl } from "@/lib/env";
import { ApiClientError } from "@/lib/error-info";
import { translateDeliveryStatus, translateOrderStatus, translatePaymentMethod, translatePaymentStatus, translateVehicleType } from "@/lib/i18n";
import { lineTotal } from "@/lib/pricing";
import { cn, formatDateTimeInCambodia, formatTimeInCambodia } from "@/lib/utils";
import { formatAddress } from "@/services/addresses";
import { fetchCustomerOrderDelivery } from "@/services/deliveries";
import {
  canCancel,
  cancelCustomerOrder,
  checkCustomerOrderPaymentStatus,
  fetchCustomerOrder,
  flowFor,
  initiateCustomerOrderPayment,
  isTerminalStatus,
  reorderLines,
} from "@/services/orders";
import type { InitiatedOrderPayment, PaymentMethod, PaymentStatus } from "@/types";

export function OrderDetail({ id, justPlaced }: { id: string; justPlaced: boolean }) {
  const t = useT();
  const locale = useLocale();
  const money = useMoney();
  const router = useRouter();
  const queryClient = useQueryClient();
  const { status: authStatus } = useCustomerAuth();
  const [actionError, setActionError] = useState<string | null>(null);
  const [confirmCancelOpen, setConfirmCancelOpen] = useState(false);
  const [initiatedPayment, setInitiatedPayment] = useState<InitiatedOrderPayment | null>(null);
  const [paymentCheckMessage, setPaymentCheckMessage] = useState<string | null>(null);

  const orderQuery = useQuery({
    queryKey: ["customer-order", id],
    queryFn: () => fetchCustomerOrder(id),
    enabled: authStatus === "authenticated",
    staleTime: 5_000,
    refetchInterval: (query) => {
      const current = query.state.data;
      if (!current) return false;
      return isTerminalStatus(current.status) ? false : 10_000;
    },
    retry: (count, error) =>
      !(error instanceof ApiClientError && (error.status === 403 || error.status === 404)) && count < 1,
  });

  const deliveryQuery = useQuery({
    queryKey: ["customer-order-delivery", id],
    queryFn: () => fetchCustomerOrderDelivery(id),
    enabled:
      authStatus === "authenticated" &&
      Boolean(orderQuery.data) &&
      orderQuery.data?.fulfilment === "delivery",
    staleTime: 5_000,
    refetchInterval: (query) => {
      const orderStatus = orderQuery.data?.status;
      if (orderStatus && isTerminalStatus(orderStatus)) return false;
      const dStatus = query.state.data?.status?.toUpperCase();
      if (dStatus === "DELIVERED" || dStatus === "FAILED" || dStatus === "CANCELLED") return false;
      return 10_000;
    },
    retry: false,
  });

  const cancelMutation = useMutation({
    mutationFn: (orderNumber: string) => cancelCustomerOrder(orderNumber),
    onSuccess: async (updated) => {
      setActionError(null);
      queryClient.setQueryData(["customer-order", id], updated);
      await queryClient.invalidateQueries({ queryKey: ["customer-orders"] });
    },
    onError: (error) => {
      setActionError(error instanceof ApiClientError ? error.message : t("apiLoadError"));
    },
    onSettled: () => setConfirmCancelOpen(false),
  });

  const initiatePaymentMutation = useMutation({
    mutationFn: ({
      orderNumber,
      method,
    }: {
      orderNumber: string;
      method: Exclude<PaymentMethod, "cash">;
    }) => initiateCustomerOrderPayment(orderNumber, method),
    onSuccess: async (data) => {
      setActionError(null);
      setPaymentCheckMessage(null);
      setInitiatedPayment(data);
      await queryClient.invalidateQueries({ queryKey: ["customer-order", id] });
    },
    onError: (error) => {
      setActionError(error instanceof ApiClientError ? error.message : t("apiLoadError"));
    },
  });

  const checkPaymentStatusMutation = useMutation({
    mutationFn: ({ orderNumber, paymentId }: { orderNumber: string; paymentId: number }) =>
      checkCustomerOrderPaymentStatus(orderNumber, paymentId),
    onSuccess: async (result) => {
      setActionError(null);
      setPaymentCheckMessage(
        result.configured
          ? `${translatePaymentStatus(locale, (result.orderPaymentStatus as PaymentStatus) ?? "PROCESSING")}`
          : t("digitalPaymentUnconfiguredNote"),
      );
      await queryClient.invalidateQueries({ queryKey: ["customer-order", id] });
    },
    onError: (error) => {
      setActionError(error instanceof ApiClientError ? error.message : t("apiLoadError"));
    },
  });

  if (authStatus === "loading" || (authStatus === "authenticated" && orderQuery.isLoading)) {
    return (
      <div className="space-y-4">
        <div className="h-44 animate-pulse rounded-3xl bg-border/60" />
        <p className="text-sm text-muted">{t("loadingData")}</p>
      </div>
    );
  }

  if (authStatus !== "authenticated") {
    return <AuthRequiredCard redirectPath={`/orders/${id}`} descriptionKey="authRequiredAccountText" />;
  }

  if (orderQuery.isError) {
    const err = orderQuery.error;
    if (err instanceof ApiClientError && (err.status === 403 || err.status === 404)) {
      return (
        <EmptyState
          emoji="🔍"
          title={t("orderNotFoundTitle")}
          text={t("orderNotFoundText")}
          actionLabel={t("viewMyOrders")}
          actionHref="/orders"
        />
      );
    }

    return (
      <EmptyState
        emoji="⚠️"
        title={t("apiLoadError")}
        text={err instanceof Error ? err.message : ""}
      >
        <button
          type="button"
          onClick={() => void orderQuery.refetch()}
          className="mt-6 inline-flex h-11 items-center gap-2 rounded-full bg-primary px-6 text-sm font-semibold text-white"
        >
          <RefreshCw className="h-4 w-4" aria-hidden /> {t("retry")}
        </button>
      </EmptyState>
    );
  }

  const order = orderQuery.data;
  if (!order) {
    return (
      <EmptyState
        emoji="🔍"
        title={t("orderNotFoundTitle")}
        text={t("orderNotFoundText")}
        actionLabel={t("viewMyOrders")}
        actionHref="/orders"
      />
    );
  }

  const flow = flowFor(order);
  const reachedIndex = order.status === "CANCELLED" ? -1 : flow.indexOf(order.status);
  const terminal = isTerminalStatus(order.status);

  return (
    <div className="space-y-5">
      {justPlaced && order.status === "PENDING" && (
        <div className="flex items-start gap-3 rounded-2xl bg-green-50 p-4 text-success" role="status">
          <CircleCheck className="mt-0.5 h-5 w-5 shrink-0" aria-hidden />
          <p className="text-sm">{t("orderPlacedSuccessBanner", { number: order.number })}</p>
        </div>
      )}

      <section className="rounded-3xl border border-border bg-card p-5 sm:p-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <p className="text-sm text-muted">{t("orderNumberLabel", { number: order.number })}</p>
            <h1 className="font-display text-2xl font-bold">{order.restaurantName}</h1>
            <p className="text-sm text-muted">{formatDateTimeInCambodia(order.createdAt, locale)}</p>
          </div>
          <span className="grid h-14 w-14 place-items-center rounded-2xl bg-primary-soft text-3xl" aria-hidden>
            {order.restaurantEmoji}
          </span>
        </div>

        <div className="mt-6 flex flex-wrap items-center justify-between gap-2">
          <h2 className="text-sm font-bold uppercase tracking-wide text-muted">{t("orderStatusHeading")}</h2>
          {!terminal && (
            <button
              type="button"
              onClick={() => {
                void orderQuery.refetch();
                if (order.fulfilment === "delivery") {
                  void deliveryQuery.refetch();
                }
              }}
              disabled={orderQuery.isFetching || deliveryQuery.isFetching}
              className="inline-flex items-center gap-1.5 text-xs font-semibold text-primary hover:underline disabled:opacity-60"
            >
              <RefreshCw
                className={cn("h-3.5 w-3.5", (orderQuery.isFetching || deliveryQuery.isFetching) && "animate-spin")}
                aria-hidden
              />
              {t("refreshStatusBtn")}
            </button>
          )}
        </div>

        {!terminal && <p className="mt-1 text-xs text-muted">{t("livePollingNote")}</p>}

        {order.status === "CANCELLED" ? (
          <p className="mt-3 flex items-center gap-2 font-semibold text-error">
            <XCircle className="h-5 w-5" aria-hidden /> {t("cancelledOrderText")}
          </p>
        ) : (
          <ol className="mt-4 space-y-0">
            {flow.map((status, index) => {
              const done = index <= reachedIndex;
              const current = index === reachedIndex;
              const entry = order.timeline.find((item) => item.status === status);
              return (
                <li key={status} className="relative flex gap-4 pb-6 last:pb-0">
                  {index < flow.length - 1 && (
                    <span
                      aria-hidden
                      className={cn(
                        "absolute left-[15px] top-8 h-[calc(100%-2rem)] w-0.5",
                        index < reachedIndex ? "bg-primary" : "bg-border"
                      )}
                    />
                  )}
                  <span
                    className={cn(
                      "grid h-8 w-8 shrink-0 place-items-center rounded-full border-2",
                      done ? "border-primary bg-primary text-white" : "border-border bg-card text-muted",
                      current && "ring-4 ring-primary/20"
                    )}
                  >
                    {done ? <Check className="h-4 w-4" aria-hidden /> : <span className="h-2 w-2 rounded-full bg-border" />}
                  </span>
                  <div className="pt-1">
                    <p className={cn("font-semibold", !done && "text-muted")}>
                      {translateOrderStatus(locale, status, order.fulfilment)}
                    </p>
                    {entry?.at && <p className="text-xs text-muted">{formatTimeInCambodia(entry.at, locale)}</p>}
                  </div>
                </li>
              );
            })}
          </ol>
        )}
      </section>

      {order.fulfilment === "delivery" && (deliveryQuery.data || order.delivery || order.deliveryZoneName) && (
        <section className="rounded-3xl border border-border bg-card p-5 sm:p-6">
          {(() => {
            const live = deliveryQuery.data;
            const summaryDelivery = order.delivery;
            const trackingCode = live?.trackingCode ?? summaryDelivery?.trackingCode;
            const dStatus = live?.status ?? summaryDelivery?.status ?? "PENDING_DISPATCH";
            const etaMinutes =
              live?.estimatedMinutes ?? summaryDelivery?.estimatedMinutes ?? order.estimatedDeliveryMinutes;
            const zoneLabel = live?.zone
              ? locale === "km" && live.zone.nameKm
                ? live.zone.nameKm
                : live.zone.name
              : order.deliveryZoneName;
            const driverName = live?.driver?.name ?? summaryDelivery?.driverName;
            const driverPhone = live?.driver?.phone ?? summaryDelivery?.driverPhone;
            const vehicleType = live?.driver?.vehicleType;
            const vehiclePlate = live?.driver?.vehiclePlate;

            return (
              <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <h2 className="flex items-center gap-2 font-display text-lg font-bold">
                      <Bike className="h-5 w-5 text-primary" aria-hidden />
                      {t("deliveryTrackingHeading")}
                    </h2>
                    {trackingCode && (
                      <p className="mt-0.5 text-xs font-mono text-muted">
                        {t("trackingCodeLabel", { code: trackingCode })}
                      </p>
                    )}
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="rounded-full bg-primary-soft px-3 py-1 text-xs font-bold text-primary">
                      {translateDeliveryStatus(locale, dStatus)}
                    </span>
                    {typeof etaMinutes === "number" && (
                      <span className="inline-flex items-center gap-1 rounded-full border border-border px-3 py-1 text-xs font-semibold">
                        <Clock className="h-3.5 w-3.5 text-primary" aria-hidden />
                        {t("estimatedDeliveryTime", { minutes: etaMinutes })}
                      </span>
                    )}
                  </div>
                </div>

                {zoneLabel && (
                  <p className="text-xs font-medium text-muted">
                    {t("deliveryZoneBadge", { zone: zoneLabel })}
                  </p>
                )}

                {driverName && (
                  <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-background p-4 text-sm">
                    <div>
                      <p className="text-xs text-muted">{t("driverHeading")}</p>
                      <p className="font-semibold">{driverName}</p>
                      {(vehicleType || vehiclePlate) && (
                        <p className="mt-0.5 text-xs text-muted">
                          {t("driverVehicleLabel", {
                            vehicle: translateVehicleType(locale, vehicleType),
                            plate: vehiclePlate || "—",
                          })}
                        </p>
                      )}
                    </div>
                    {driverPhone && (
                      <a
                        href={`tel:${driverPhone}`}
                        className="inline-flex items-center gap-1.5 rounded-full bg-primary-soft px-3 py-1.5 text-xs font-semibold text-primary hover:underline"
                      >
                        <Phone className="h-3.5 w-3.5" aria-hidden />
                        {t("callDriverLabel", { phone: driverPhone })}
                      </a>
                    )}
                  </div>
                )}

                {(live?.failureReason || summaryDelivery?.failureReason) && (
                  <p className="rounded-xl bg-red-50 p-3 text-xs text-error">
                    {live?.failureReason || summaryDelivery?.failureReason}
                  </p>
                )}

                {live && live.proofs.length > 0 && (
                  <div className="space-y-2 rounded-2xl border border-border bg-background p-4">
                    <p className="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wide text-success">
                      <ShieldCheck className="h-4 w-4" aria-hidden />
                      {t("deliveryProofHeading")}
                    </p>
                    {live.proofs.map((proof) => (
                      <div key={proof.id} className="space-y-1 text-xs text-muted">
                        {proof.recipientName && (
                          <p className="font-semibold text-foreground">
                            {t("deliveryProofRecipient", { name: proof.recipientName })}
                          </p>
                        )}
                        {proof.signatureNote && <p>{proof.signatureNote}</p>}
                        {proof.photoPath && (
                          // eslint-disable-next-line @next/next/no-img-element
                          <img
                            src={resolveBackendMediaUrl(proof.photoPath) ?? proof.photoPath}
                            alt={t("deliveryProofHeading")}
                            className="mt-2 h-32 w-auto rounded-xl border border-border object-cover"
                          />
                        )}
                      </div>
                    ))}
                  </div>
                )}

                {live && live.statusHistories.length > 0 && (
                  <div>
                    <h3 className="mb-2 text-xs font-bold uppercase tracking-wide text-muted">
                      {t("deliveryTimelineHeading")}
                    </h3>
                    <ul className="space-y-2 text-xs">
                      {live.statusHistories.map((h) => (
                        <li key={h.id} className="flex items-center justify-between gap-2">
                          <span className="font-medium text-foreground">
                            {translateDeliveryStatus(locale, h.toStatus)}
                            {h.note ? ` — ${h.note}` : ""}
                          </span>
                          <span className="shrink-0 text-muted">
                            {formatTimeInCambodia(h.occurredAt, locale)}
                          </span>
                        </li>
                      ))}
                    </ul>
                  </div>
                )}
              </div>
            );
          })()}
        </section>
      )}

      <section className="rounded-3xl border border-border bg-card p-5 sm:p-6">
        <h2 className="font-display text-lg font-bold">{t("itemsHeading")}</h2>
        <ul className="mt-3 divide-y divide-border">
          {order.lines.map((line) => (
            <li key={line.key} className="flex justify-between gap-3 py-3 text-sm">
              <span>
                <span className="font-semibold">
                  {line.quantity}× {line.name}
                </span>
                {((line.selections?.length ?? 0) > 0 || (line.addons?.length ?? 0) > 0) && (
                  <span className="block text-xs text-muted">
                    {[
                      ...(line.selections ?? []).map((selection) => selection.choiceName),
                      ...(line.addons ?? []).map((addon) => `+ ${addon.name}`),
                    ].join(", ")}
                  </span>
                )}
                {line.note && <span className="block text-xs italic text-muted">“{line.note}”</span>}
              </span>
              <span className="shrink-0">{money(lineTotal(line))}</span>
            </li>
          ))}
        </ul>

        <div className="mt-3 border-t border-border pt-4">
          <SummaryRows summary={order.summary} />
        </div>

        <dl className="mt-5 grid gap-4 text-sm sm:grid-cols-2">
          <div>
            <dt className="text-muted">{t("paymentHeading")}</dt>
            <dd className="font-semibold">
              {translatePaymentMethod(locale, order.paymentMethod)} ·{" "}
              {translatePaymentStatus(locale, order.paymentStatus)}
            </dd>
          </div>
          {typeof order.outstandingBalance === "number" && order.outstandingBalance > 0 && (
            <div>
              <dt className="text-muted">{t("outstandingBalanceLabel")}</dt>
              <dd className="font-semibold text-warning">{money(order.outstandingBalance)}</dd>
            </div>
          )}
          {typeof order.refundedAmount === "number" && order.refundedAmount > 0 && (
            <div>
              <dt className="text-muted">{t("refundedAmountLabel")}</dt>
              <dd className="font-semibold text-foreground">{money(order.refundedAmount)}</dd>
            </div>
          )}
          <div>
            <dt className="text-muted">
              {order.fulfilment === "delivery"
                ? t("deliverToHeading")
                : order.fulfilment === "dine_in"
                  ? t("dineIn")
                  : t("pickupAtHeading")}
            </dt>
            <dd className="flex items-start gap-1 font-semibold">
              <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-primary" aria-hidden />
              {order.address
                ? formatAddress(order.address)
                : order.tableNumber
                  ? `${order.restaurantName} · ${order.tableNumber}`
                  : t("collectAtStore", { name: order.restaurantName })}
            </dd>
          </div>
          {order.couponCode && (
            <div>
              <dt className="text-muted">{t("voucherHeading")}</dt>
              <dd className="font-semibold">{order.couponCode}</dd>
            </div>
          )}
          {order.specialInstructions && (
            <div>
              <dt className="text-muted">{t("noteHeading")}</dt>
              <dd className="font-semibold">{order.specialInstructions}</dd>
            </div>
          )}
        </dl>

        {order.status !== "CANCELLED" &&
          order.paymentMethod !== "cash" &&
          (order.paymentStatus === "UNPAID" ||
            order.paymentStatus === "PROCESSING" ||
            order.paymentStatus === "PARTIALLY_PAID") && (
            <div className="mt-5 rounded-2xl border border-border bg-background/70 p-4 text-sm">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-xs text-muted">{t("digitalPaymentPendingVerifyNote")}</p>
                <button
                  type="button"
                  disabled={initiatePaymentMutation.isPending}
                  onClick={() =>
                    initiatePaymentMutation.mutate({
                      orderNumber: order.number,
                      method: order.paymentMethod as Exclude<PaymentMethod, "cash">,
                    })
                  }
                  className="inline-flex h-10 items-center gap-2 rounded-full bg-primary px-4 text-xs font-semibold text-white hover:bg-primary-dark disabled:opacity-60"
                >
                  {initiatePaymentMutation.isPending
                    ? t("initiatingPaymentBtn")
                    : t("initiateDigitalPaymentBtn")}
                </button>
              </div>

              {initiatedPayment && (
                <div className="mt-3 space-y-2 border-t border-border pt-3 text-xs">
                  <p>
                    <span className="font-semibold text-muted">
                      {t("digitalPaymentNumberLabel")}:{" "}
                    </span>
                    <span className="font-mono font-semibold text-foreground">
                      {initiatedPayment.paymentNumber}
                    </span>
                  </p>
                  {initiatedPayment.qrPayload && (
                    <div className="rounded-xl border border-border bg-card p-2.5">
                      <p className="font-semibold text-muted">{t("digitalPaymentQrPayloadLabel")}</p>
                      <p className="mt-1 break-all font-mono text-[11px] text-foreground">
                        {initiatedPayment.qrPayload}
                      </p>
                    </div>
                  )}
                  <p className="text-muted">
                    {initiatedPayment.apiConfigured
                      ? t("digitalPaymentPendingVerifyNote")
                      : t("digitalPaymentUnconfiguredNote")}
                  </p>
                  {paymentCheckMessage && (
                    <p className="font-semibold text-primary">{paymentCheckMessage}</p>
                  )}
                  <button
                    type="button"
                    disabled={checkPaymentStatusMutation.isPending}
                    onClick={() =>
                      checkPaymentStatusMutation.mutate({
                        orderNumber: order.number,
                        paymentId: initiatedPayment.id,
                      })
                    }
                    className="inline-flex h-9 items-center gap-1.5 rounded-full border border-border px-3.5 text-xs font-semibold hover:border-primary disabled:opacity-60"
                  >
                    <RefreshCw
                      className={cn(
                        "h-3.5 w-3.5",
                        checkPaymentStatusMutation.isPending && "animate-spin",
                      )}
                      aria-hidden
                    />
                    {checkPaymentStatusMutation.isPending
                      ? t("checkingPaymentStatusBtn")
                      : t("checkPaymentStatusBtn")}
                  </button>
                </div>
              )}
            </div>
          )}
      </section>

      {actionError && (
        <p className="rounded-xl bg-red-50 p-3 text-sm text-error" role="alert">
          {actionError}
        </p>
      )}

      <div className="flex flex-wrap gap-3">
        <button
          type="button"
          onClick={() => {
            reorderLines(order);
            router.push("/cart");
          }}
          className="inline-flex h-12 items-center gap-2 rounded-full bg-primary px-6 font-semibold text-white hover:bg-primary-dark"
        >
          <RotateCcw className="h-4 w-4" aria-hidden /> {t("reorderBtn")}
        </button>

        {canCancel(order) && (
          <button
            type="button"
            disabled={cancelMutation.isPending}
            onClick={() => setConfirmCancelOpen(true)}
            className="h-12 rounded-full border border-error px-6 font-semibold text-error hover:bg-red-50 disabled:opacity-60"
          >
            {cancelMutation.isPending ? t("cancellingOrderBtn") : t("cancelOrderBtn")}
          </button>
        )}

        <Link
          href="/orders"
          className="inline-flex h-12 items-center rounded-full border border-border px-6 font-semibold hover:border-primary"
        >
          {t("allOrdersBtn")}
        </Link>
      </div>

      <ConfirmDialog
        open={confirmCancelOpen}
        onClose={() => setConfirmCancelOpen(false)}
        onConfirm={() => cancelMutation.mutate(order.number)}
        title={t("cancelOrderBtn")}
        description={t("confirmCancelOrder")}
        confirmLabel={t("cancelOrderBtn")}
        cancelLabel={t("cancel")}
        loading={cancelMutation.isPending}
      />
    </div>
  );
}
