import { api } from "@/services/client";
import type { CustomerLoyaltySummary } from "@/types";

export async function fetchCustomerLoyalty(restaurantSlug?: string): Promise<CustomerLoyaltySummary> {
  const query = restaurantSlug ? `?restaurant_slug=${encodeURIComponent(restaurantSlug)}` : "";
  const response = await api.get<CustomerLoyaltySummary>(`/customer/loyalty${query}`);
  return response.data;
}

export async function redeemLoyaltyReward(rewardId: number): Promise<{
  id: number;
  redemptionCode: string;
  pointsSpent: number;
  discountAmountUsd: number;
  status: string;
  expiresAt: string | null;
  pointsBalanceAfter: number;
}> {
  const response = await api.post<{
    id: number;
    redemptionCode: string;
    pointsSpent: number;
    discountAmountUsd: number;
    status: string;
    expiresAt: string | null;
    pointsBalanceAfter: number;
  }>(`/customer/loyalty/rewards/${rewardId}/redeem`, {});
  return response.data;
}

export async function cancelLoyaltyRedemption(redemptionId: number): Promise<{ id: number; status: string }> {
  const response = await api.post<{ id: number; status: string }>(
    `/customer/loyalty/redemptions/${redemptionId}/cancel`,
    {}
  );
  return response.data;
}
