"use client";

import { useQuery } from "@tanstack/react-query";
import { ChevronRight, RefreshCw } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { AuthRequiredCard } from "@/components/auth/auth-required-card";
import { useCustomerAuth } from "@/components/providers/providers";
import { EmptyState } from "@/components/ui/empty-state";
import { useLocale, useT } from "@/hooks";
import { translateOrderStatus, translatePaymentStatus } from "@/lib/i18n";
import { useMoney } from "@/hooks";
import { fetchCustomerOrders } from "@/services/orders";
import { cn, formatDateTimeInCambodia } from "@/lib/utils";
import type { OrderStatus } from "@/types";

const FILTER_OPTIONS: (OrderStatus | "ALL")[] = [
  "ALL",
  "PENDING",
  "CONFIRMED",
  "PREPARING",
  "READY",
  "OUT_FOR_DELIVERY",
  "DELIVERED",
  "CANCELLED",
];

export function OrdersHeading() {
  const t = useT();
  return <h1 className="mb-6 font-display text-3xl font-bold">{t("myOrdersTitle")}</h1>;
}

export function OrdersList() {
  const t = useT();
  const locale = useLocale();
  const money = useMoney();
  const { status: authStatus } = useCustomerAuth();
  const [statusFilter, setStatusFilter] = useState<OrderStatus | "ALL">("ALL");
  const [page, setPage] = useState(1);

  const ordersQuery = useQuery({
    queryKey: ["customer-orders", statusFilter, page],
    queryFn: () => fetchCustomerOrders({ status: statusFilter, page, perPage: 10 }),
    enabled: authStatus === "authenticated",
    staleTime: 10_000,
  });

  if (authStatus === "loading") {
    return (
      <div className="space-y-3">
        <div className="h-24 animate-pulse rounded-2xl bg-border/60" />
        <p className="text-sm text-muted">{t("loadingData")}</p>
      </div>
    );
  }

  if (authStatus !== "authenticated") {
    return <AuthRequiredCard redirectPath="/orders" descriptionKey="authRequiredAccountText" />;
  }

  const orders = ordersQuery.data?.orders ?? [];
  const meta = ordersQuery.data?.meta;

  return (
    <div className="space-y-5">
      <div className="no-scrollbar flex gap-2 overflow-x-auto pb-1">
        {FILTER_OPTIONS.map((option) => (
          <button
            key={option}
            type="button"
            onClick={() => {
              setStatusFilter(option);
              setPage(1);
            }}
            aria-pressed={statusFilter === option}
            className={cn(
              "whitespace-nowrap rounded-full border px-3.5 py-1.5 text-sm font-semibold",
              statusFilter === option
                ? "border-primary bg-primary text-white"
                : "border-border bg-card hover:border-primary"
            )}
          >
            {option === "ALL" ? t("statusAll") : translateOrderStatus(locale, option)}
          </button>
        ))}
      </div>

      {ordersQuery.isLoading ? (
        <p className="text-sm text-muted">{t("loadingData")}</p>
      ) : ordersQuery.isError ? (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-error/30 bg-red-50 p-4 text-sm text-error">
          <span>{t("apiLoadError")}</span>
          <button
            type="button"
            onClick={() => void ordersQuery.refetch()}
            className="inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-1.5 font-semibold text-error ring-1 ring-error/30"
          >
            <RefreshCw className="h-3.5 w-3.5" aria-hidden /> {t("retry")}
          </button>
        </div>
      ) : orders.length === 0 ? (
        <EmptyState
          emoji="🧾"
          title={statusFilter === "ALL" ? t("noOrdersTitle") : t("noOrdersFilteredTitle")}
          text={t("noOrdersText")}
          actionLabel={t("findFoodCta")}
          actionHref="/"
        />
      ) : (
        <>
          <ul className="space-y-3">
            {orders.map((order) => {
              const itemCount = order.lines.reduce((sum, line) => sum + line.quantity, 0);
              return (
                <li key={order.id}>
                  <Link
                    href={`/orders/${encodeURIComponent(order.number)}`}
                    className="flex items-center gap-4 rounded-2xl border border-border bg-card p-4 hover:border-primary"
                  >
                    <span
                      className="grid h-14 w-14 shrink-0 place-items-center rounded-xl bg-primary-soft text-2xl"
                      aria-hidden
                    >
                      {order.restaurantEmoji}
                    </span>
                    <div className="min-w-0 flex-1">
                      <div className="flex flex-wrap items-center gap-2">
                        <p className="font-semibold">{order.restaurantName}</p>
                        <span
                          className={cn(
                            "rounded-full px-2 py-0.5 text-[11px] font-bold",
                            order.status === "CANCELLED"
                              ? "bg-red-50 text-error"
                              : order.status === "DELIVERED"
                                ? "bg-green-50 text-success"
                                : "bg-primary-soft text-primary"
                          )}
                        >
                          {translateOrderStatus(locale, order.status, order.fulfilment)}
                        </span>
                        <span
                          className={cn(
                            "rounded-full px-2 py-0.5 text-[11px] font-semibold",
                            order.paymentStatus === "PAID"
                              ? "bg-green-50 text-success"
                              : order.paymentStatus === "REFUNDED"
                                ? "bg-amber-50 text-warning"
                                : "bg-background text-muted"
                          )}
                        >
                          {translatePaymentStatus(locale, order.paymentStatus)}
                        </span>
                      </div>
                      <p className="mt-0.5 text-sm text-muted">
                        #{order.number} · {formatDateTimeInCambodia(order.createdAt, locale)} ·{" "}
                        {t("itemsCount", { count: itemCount })} ·{" "}
                        {order.fulfilment === "dine_in"
                          ? t("dineIn")
                          : order.fulfilment === "pickup"
                            ? t("pickup")
                            : t("delivery")}
                      </p>
                    </div>
                    <p className="font-bold">{money(order.summary.total)}</p>
                    <ChevronRight className="h-5 w-5 text-muted" aria-hidden />
                  </Link>
                </li>
              );
            })}
          </ul>

          {meta && meta.total_pages > 1 && (
            <div className="flex items-center justify-center gap-3 pt-2">
              <button
                type="button"
                disabled={page <= 1}
                onClick={() => setPage((p) => Math.max(1, p - 1))}
                className="h-10 rounded-full border border-border px-4 text-sm font-semibold disabled:opacity-40"
              >
                {t("previous")}
              </button>
              <span className="text-sm text-muted">
                {t("pageOf", { page, total: meta.total_pages })}
              </span>
              <button
                type="button"
                disabled={page >= meta.total_pages}
                onClick={() => setPage((p) => Math.min(meta.total_pages, p + 1))}
                className="h-10 rounded-full border border-border px-4 text-sm font-semibold disabled:opacity-40"
              >
                {t("next")}
              </button>
            </div>
          )}
        </>
      )}
    </div>
  );
}
