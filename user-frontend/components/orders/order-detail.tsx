"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, CircleCheck, MapPin, RefreshCw, RotateCcw, XCircle } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { AuthRequiredCard } from "@/components/auth/auth-required-card";
import { SummaryRows } from "@/components/cart/cart-panel";
import { useCustomerAuth } from "@/components/providers";
import { EmptyState } from "@/components/ui/empty-state";
import { formatAddress } from "@/lib/addresses";
import { ApiClientError } from "@/lib/api";
import {
  translateOrderStatus,
  translatePaymentMethod,
  translatePaymentStatus,
  useLocale,
  useT,
} from "@/lib/i18n";
import { useMoney } from "@/lib/money";
import {
  canCancel,
  cancelCustomerOrder,
  fetchCustomerOrder,
  flowFor,
  isTerminalStatus,
  reorderLines,
} from "@/lib/orders";
import { lineTotal } from "@/lib/pricing";
import { cn, formatDateTimeInCambodia, formatTimeInCambodia } from "@/lib/utils";

export function OrderDetail({ id, justPlaced }: { id: string; justPlaced: boolean }) {
  const t = useT();
  const locale = useLocale();
  const money = useMoney();
  const router = useRouter();
  const queryClient = useQueryClient();
  const { status: authStatus } = useCustomerAuth();
  const [actionError, setActionError] = useState<string | null>(null);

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
              onClick={() => void orderQuery.refetch()}
              disabled={orderQuery.isFetching}
              className="inline-flex items-center gap-1.5 text-xs font-semibold text-primary hover:underline disabled:opacity-60"
            >
              <RefreshCw className={cn("h-3.5 w-3.5", orderQuery.isFetching && "animate-spin")} aria-hidden />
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
          <div>
            <dt className="text-muted">
              {order.fulfilment === "delivery" ? t("deliverToHeading") : t("pickupAtHeading")}
            </dt>
            <dd className="flex items-start gap-1 font-semibold">
              <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-primary" aria-hidden />
              {order.address
                ? formatAddress(order.address)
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
            onClick={() => {
              if (window.confirm(t("confirmCancelOrder"))) {
                cancelMutation.mutate(order.number);
              }
            }}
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
    </div>
  );
}
