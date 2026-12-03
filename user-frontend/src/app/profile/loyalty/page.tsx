"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Award, CheckCircle2, Gift, History, Info, RefreshCw, Sparkles, Tag, TicketCheck } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { AuthRequiredCard } from "@/components/auth/auth-required-card";
import { useCustomerAuth } from "@/components/providers/providers";
import { useLocale, useMoney, useStore, useT } from "@/hooks";
import { ApiClientError } from "@/lib/error-info";
import { translateLoyaltyTxType, translateRedemptionStatus } from "@/lib/i18n";
import { cn, formatDateTimeInCambodia } from "@/lib/utils";
import {
  cancelLoyaltyRedemption,
  fetchCustomerLoyalty,
  redeemLoyaltyReward,
} from "@/services/loyalty";
import { cartStore } from "@/stores/preferences-store";
import type { LoyaltyReward, LoyaltyTier } from "@/types";

export default function CustomerLoyaltyPage() {
  const t = useT();
  const locale = useLocale();
  const money = useMoney();
  const queryClient = useQueryClient();
  const { status: authStatus } = useCustomerAuth();
  const cart = useStore(cartStore);
  const [feedback, setFeedback] = useState<{ type: "success" | "error"; text: string } | null>(null);

  const loyaltyQuery = useQuery({
    queryKey: ["customer-loyalty", cart.restaurantSlug ?? "default"],
    queryFn: () => fetchCustomerLoyalty(cart.restaurantSlug ?? undefined),
    enabled: authStatus === "authenticated",
    staleTime: 15_000,
  });

  const redeemMutation = useMutation({
    mutationFn: (rewardId: number) => redeemLoyaltyReward(rewardId),
    onSuccess: async (res) => {
      setFeedback({
        type: "success",
        text: t("rewardRedeemedSuccess", { code: res.redemptionCode }),
      });
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["customer-loyalty"] }),
        queryClient.invalidateQueries({ queryKey: ["customer-order-preview"] }),
      ]);
    },
    onError: (err) => {
      setFeedback({
        type: "error",
        text: err instanceof ApiClientError ? err.message : t("apiLoadError"),
      });
    },
  });

  const cancelMutation = useMutation({
    mutationFn: (redemptionId: number) => cancelLoyaltyRedemption(redemptionId),
    onSuccess: async () => {
      setFeedback(null);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["customer-loyalty"] }),
        queryClient.invalidateQueries({ queryKey: ["customer-order-preview"] }),
      ]);
    },
    onError: (err) => {
      setFeedback({
        type: "error",
        text: err instanceof ApiClientError ? err.message : t("apiLoadError"),
      });
    },
  });

  if (authStatus === "loading" || (authStatus === "authenticated" && loyaltyQuery.isLoading)) {
    return (
      <div className="space-y-4">
        <div className="h-44 animate-pulse rounded-3xl bg-border/60" />
        <p className="text-sm text-muted">{t("loadingData")}</p>
      </div>
    );
  }

  if (authStatus !== "authenticated") {
    return (
      <AuthRequiredCard
        redirectPath="/profile/loyalty"
        descriptionKey="authRequiredAccountText"
      />
    );
  }

  if (loyaltyQuery.isError || !loyaltyQuery.data) {
    return (
      <div className="rounded-3xl border border-error/30 bg-red-50 p-6 text-sm text-error">
        <p>{loyaltyQuery.error instanceof ApiClientError ? loyaltyQuery.error.message : t("apiLoadError")}</p>
        <button
          type="button"
          onClick={() => void loyaltyQuery.refetch()}
          className="mt-4 inline-flex items-center gap-2 rounded-full bg-white px-4 py-2 font-semibold text-error ring-1 ring-error/30"
        >
          <RefreshCw className="h-4 w-4" aria-hidden /> {t("retry")}
        </button>
      </div>
    );
  }

  const data = loyaltyQuery.data;
  const currentTier = data.account.tier;
  const currentPriority = currentTier?.priority ?? 0;

  const tierLabel = (tier: Pick<LoyaltyTier, "name" | "name_km"> | null | undefined) => {
    if (!tier) return "—";
    return locale === "km" && tier.name_km ? tier.name_km : tier.name;
  };

  const rewardTitle = (reward: LoyaltyReward) =>
    locale === "km" && reward.titleKm ? reward.titleKm : reward.title;

  const rewardDesc = (reward: LoyaltyReward) =>
    locale === "km" && reward.descriptionKm ? reward.descriptionKm : reward.description;

  const rewardBenefitLabel = (reward: LoyaltyReward) => {
    const rType = reward.rewardType.toUpperCase();
    if (rType === "FREE_DELIVERY") return t("freeDeliveryBadge");
    if (rType === "PERCENTAGE_DISCOUNT") return `${reward.discountValue}%`;
    if (rType === "FREE_ITEM" && reward.freeFood) return reward.freeFood.name;
    return money(reward.discountValue);
  };

  const progressRatio = (() => {
    if (!data.nextTier) return 100;
    const min = Math.max(Number(data.nextTier.min_lifetime_spent), 1);
    const current = Math.max(Number(data.account.lifetime_qualifying_spent), 0);
    return Math.min(100, Math.round((current / min) * 100));
  })();

  return (
    <div className="space-y-6">
      <section className="rounded-3xl border border-border bg-card p-6">
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div>
            <p className="text-xs font-bold uppercase tracking-wider text-primary">{data.restaurant.name}</p>
            <h2 className="mt-1 font-display text-2xl font-bold">{t("loyaltyPageTitle")}</h2>
            <p className="mt-1 text-sm text-muted">{t("loyaltyPageSubtitle")}</p>
          </div>
          {currentTier && (
            <span
              className="inline-flex items-center gap-2 rounded-full border border-primary/30 bg-primary-soft px-4 py-1.5 text-sm font-bold text-primary"
              style={currentTier.badge_color ? { borderColor: currentTier.badge_color } : undefined}
            >
              <Award className="h-4 w-4" aria-hidden />
              {tierLabel(currentTier)}
            </span>
          )}
        </div>

        {!data.program.is_active && (
          <div className="mt-4 flex items-center gap-2 rounded-2xl bg-amber-50 p-3 text-xs text-warning">
            <Info className="h-4 w-4 shrink-0" aria-hidden />
            <span>{t("loyaltyDisabledBanner")}</span>
          </div>
        )}

        <div className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <div className="rounded-2xl bg-primary-soft p-4">
            <p className="text-xs text-muted">{t("pointsBalanceLabel")}</p>
            <p className="mt-1 font-display text-2xl font-bold text-primary">
              {t("pointsUnit", { points: data.account.points_balance })}
            </p>
          </div>
          <div className="rounded-2xl border border-border bg-background p-4">
            <p className="text-xs text-muted">{t("lifetimePointsEarned")}</p>
            <p className="mt-1 font-display text-xl font-bold">
              {t("pointsUnit", { points: data.account.lifetime_points_earned })}
            </p>
          </div>
          <div className="rounded-2xl border border-border bg-background p-4">
            <p className="text-xs text-muted">{t("lifetimePointsRedeemed")}</p>
            <p className="mt-1 font-display text-xl font-bold">
              {t("pointsUnit", { points: data.account.lifetime_points_redeemed })}
            </p>
          </div>
          <div className="rounded-2xl border border-border bg-background p-4">
            <p className="text-xs text-muted">{t("lifetimeQualifyingSpent")}</p>
            <p className="mt-1 font-display text-xl font-bold">
              {money(data.account.lifetime_qualifying_spent)}
            </p>
          </div>
        </div>

        <div className="mt-5 rounded-2xl border border-border bg-background p-4">
          <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted">
            <span>
              {t("earnRateText", {
                points: data.program.points_per_usd,
                multiplier: currentTier?.points_multiplier ?? 1,
              })}
            </span>
            <span>{progressRatio}%</span>
          </div>
          <div className="mt-2 h-2.5 w-full overflow-hidden rounded-full bg-border">
            <div
              className="h-full rounded-full bg-primary transition-all"
              style={{ width: `${progressRatio}%` }}
            />
          </div>
          <p className="mt-2 text-xs font-medium text-foreground">
            {data.nextTier
              ? t("progressToNextTier", {
                  amount: money(data.amountToNextTier),
                  tier: tierLabel(data.nextTier),
                })
              : t("highestTierReached")}
          </p>
        </div>
      </section>

      {feedback && (
        <div
          role={feedback.type === "error" ? "alert" : "status"}
          className={cn(
            "flex items-center gap-2 rounded-2xl p-4 text-sm",
            feedback.type === "success" ? "bg-green-50 text-success" : "bg-red-50 text-error"
          )}
        >
          {feedback.type === "success" && <CheckCircle2 className="h-5 w-5 shrink-0" aria-hidden />}
          <span>{feedback.text}</span>
        </div>
      )}

      <section className="rounded-3xl border border-border bg-card p-6">
        <h3 className="flex items-center gap-2 font-display text-lg font-bold">
          <Sparkles className="h-5 w-5 text-primary" aria-hidden /> {t("tierBenefitsTitle")}
        </h3>
        <div className="mt-4 grid gap-3 sm:grid-cols-2">
          {data.tiers.map((tier) => {
            const isCurrent = data.account.loyalty_tier_id === tier.id;
            return (
              <div
                key={tier.id}
                className={cn(
                  "rounded-2xl border p-4",
                  isCurrent ? "border-primary bg-primary-soft" : "border-border bg-background"
                )}
              >
                <div className="flex items-center justify-between gap-2">
                  <span className="font-display font-bold">{tierLabel(tier)}</span>
                  {isCurrent && (
                    <span className="rounded-full bg-primary px-2.5 py-0.5 text-xs font-semibold text-white">
                      {t("currentTierBadge")}
                    </span>
                  )}
                </div>
                <p className="mt-1 text-xs text-muted">
                  {t("tierMinSpend", { amount: money(tier.min_lifetime_spent) })} · ×{tier.points_multiplier}
                </p>
                {tier.discount_percent > 0 && (
                  <p className="mt-1 text-xs font-semibold text-success">
                    {t("tierDiscountPerOrder", { percent: tier.discount_percent })}
                  </p>
                )}
                {(locale === "km"
                  ? tier.benefits_summary_km || tier.benefits_summary
                  : tier.benefits_summary) && (
                  <p className="mt-2 text-xs text-muted">
                    {locale === "km"
                      ? tier.benefits_summary_km || tier.benefits_summary
                      : tier.benefits_summary}
                  </p>
                )}
              </div>
            );
          })}
        </div>
      </section>

      <section className="rounded-3xl border border-border bg-card p-6">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h3 className="flex items-center gap-2 font-display text-lg font-bold">
            <Gift className="h-5 w-5 text-primary" aria-hidden /> {t("rewardsCatalogTitle")}
          </h3>
          {cart.lines.length > 0 && (
            <Link href="/checkout" className="text-xs font-semibold text-primary hover:underline">
              {t("checkout")}
            </Link>
          )}
        </div>

        {data.rewards.length === 0 ? (
          <p className="mt-4 text-sm text-muted">{t("noRewardsAvailable")}</p>
        ) : (
          <div className="mt-4 grid gap-4 sm:grid-cols-2">
            {data.rewards.map((reward) => {
              const enoughPoints = data.account.points_balance >= reward.pointsCost;
              const tierOk = !reward.minTier || currentPriority >= reward.minTier.priority;
              const canRedeem = data.program.is_active && enoughPoints && tierOk;

              return (
                <div
                  key={reward.id}
                  className="flex flex-col justify-between rounded-2xl border border-border bg-background p-4"
                >
                  <div>
                    <div className="flex items-start justify-between gap-2">
                      <h4 className="font-display font-bold">{rewardTitle(reward)}</h4>
                      <span className="shrink-0 rounded-full bg-primary-soft px-3 py-1 text-xs font-bold text-primary">
                        {t("pointsUnit", { points: reward.pointsCost })}
                      </span>
                    </div>
                    {rewardDesc(reward) && (
                      <p className="mt-1 text-xs text-muted">{rewardDesc(reward)}</p>
                    )}
                    <p className="mt-2 text-xs font-semibold text-success">{rewardBenefitLabel(reward)}</p>
                    {reward.minTier && (
                      <p className="mt-1 text-xs text-muted">
                        {t("tierRequirementLabel", {
                          tier:
                            locale === "km" && reward.minTier.nameKm
                              ? reward.minTier.nameKm
                              : reward.minTier.name,
                        })}
                      </p>
                    )}
                  </div>

                  <button
                    type="button"
                    disabled={!canRedeem || redeemMutation.isPending}
                    onClick={() => redeemMutation.mutate(reward.id)}
                    className="mt-4 h-10 w-full rounded-full bg-primary px-4 text-sm font-semibold text-white hover:bg-primary-dark disabled:cursor-not-allowed disabled:bg-border disabled:text-muted"
                  >
                    {redeemMutation.isPending && redeemMutation.variables === reward.id
                      ? t("redeemingReward")
                      : !enoughPoints
                        ? t("notEnoughPoints")
                        : !tierOk && reward.minTier
                          ? t("tierRequirementLabel", {
                              tier:
                                locale === "km" && reward.minTier.nameKm
                                  ? reward.minTier.nameKm
                                  : reward.minTier.name,
                            })
                          : t("redeemRewardBtn")}
                  </button>
                </div>
              );
            })}
          </div>
        )}
      </section>

      <section className="rounded-3xl border border-border bg-card p-6">
        <h3 className="flex items-center gap-2 font-display text-lg font-bold">
          <TicketCheck className="h-5 w-5 text-primary" aria-hidden /> {t("activeVouchersTitle")}
        </h3>
        {data.redemptions.length === 0 ? (
          <p className="mt-3 text-sm text-muted">{t("noRedeemedVouchers")}</p>
        ) : (
          <ul className="mt-4 divide-y divide-border">
            {data.redemptions.map((redemption) => {
              const title = redemption.reward
                ? locale === "km" && redemption.reward.titleKm
                  ? redemption.reward.titleKm
                  : redemption.reward.title
                : redemption.redemptionCode;
              const reserved = redemption.status.toUpperCase() === "RESERVED";

              return (
                <li
                  key={redemption.id}
                  className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
                >
                  <div>
                    <p className="font-semibold">
                      {title} · <span className="font-mono text-primary">{redemption.redemptionCode}</span>
                    </p>
                    <p className="mt-0.5 text-xs text-muted">
                      {money(redemption.discountAmountUsd)} ·{" "}
                      {translateRedemptionStatus(locale, redemption.status)}
                      {redemption.expiresAt
                        ? ` · ${t("expiresAtLabel", {
                            date: formatDateTimeInCambodia(redemption.expiresAt, locale),
                          })}`
                        : ""}
                    </p>
                    {reserved && <p className="mt-0.5 text-xs text-success">{t("useAtCheckoutHint")}</p>}
                  </div>

                  {reserved && (
                    <button
                      type="button"
                      disabled={cancelMutation.isPending}
                      onClick={() => cancelMutation.mutate(redemption.id)}
                      className="rounded-full border border-border px-3 py-1.5 text-xs font-semibold text-error hover:border-error disabled:opacity-50"
                    >
                      {cancelMutation.isPending && cancelMutation.variables === redemption.id
                        ? t("cancellingRedemption")
                        : t("cancelRedemptionBtn")}
                    </button>
                  )}
                </li>
              );
            })}
          </ul>
        )}
      </section>

      <section className="rounded-3xl border border-border bg-card p-6">
        <h3 className="flex items-center gap-2 font-display text-lg font-bold">
          <History className="h-5 w-5 text-primary" aria-hidden /> {t("pointsHistoryTitle")}
        </h3>
        {data.transactions.length === 0 ? (
          <p className="mt-3 text-sm text-muted">{t("noPointsHistory")}</p>
        ) : (
          <ul className="mt-4 divide-y divide-border">
            {data.transactions.map((tx) => (
              <li key={tx.id} className="flex items-center justify-between gap-4 py-3 text-sm">
                <div>
                  <p className="font-semibold">
                    <Tag className="mr-1.5 inline h-3.5 w-3.5 text-primary" aria-hidden />
                    {translateLoyaltyTxType(locale, tx.type)}
                    {tx.orderNumber ? ` · #${tx.orderNumber}` : ""}
                  </p>
                  {tx.description && <p className="mt-0.5 text-xs text-muted">{tx.description}</p>}
                  <p className="mt-0.5 text-xs text-muted">
                    {formatDateTimeInCambodia(tx.occurredAt, locale)}
                  </p>
                </div>
                <div className="text-right">
                  <p
                    className={cn(
                      "font-display font-bold",
                      tx.points >= 0 ? "text-success" : "text-error"
                    )}
                  >
                    {tx.points >= 0 ? `+${tx.points}` : tx.points}
                  </p>
                  <p className="text-xs text-muted">
                    {t("pointsUnit", { points: tx.balanceAfter })}
                  </p>
                </div>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
