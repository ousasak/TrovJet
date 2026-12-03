export type LoyaltyTier = {
  id: number;
  code: string;
  name: string;
  name_km: string | null;
  min_lifetime_spent: number;
  min_lifetime_points: number;
  discount_percent: number;
  points_multiplier: number;
  free_delivery: boolean;
  badge_color: string | null;
  priority: number;
  benefits_summary: string | null;
  benefits_summary_km: string | null;
  is_active: boolean;
};

export type LoyaltyReward = {
  id: number;
  restaurantId: number;
  code: string;
  title: string;
  titleKm: string | null;
  description: string | null;
  descriptionKm: string | null;
  rewardType: string;
  pointsCost: number;
  discountValue: number;
  maxDiscountUsd: number | null;
  freeFoodId: number | null;
  freeFood: {
    id: number;
    slug: string;
    name: string;
    price: number;
    imageUrl: string | null;
  } | null;
  minimumOrderAmount: number;
  minLoyaltyTierId: number | null;
  minTier: {
    id: number;
    code: string;
    name: string;
    nameKm: string | null;
    priority: number;
  } | null;
  isActive: boolean;
};

export type LoyaltyRedemption = {
  id: number;
  redemptionCode: string;
  pointsSpent: number;
  discountAmountUsd: number;
  status: string;
  reservedAt: string | null;
  appliedAt: string | null;
  expiresAt: string | null;
  reward: {
    id: number;
    code: string;
    title: string;
    titleKm: string | null;
    rewardType: string;
    minimumOrderAmount: number;
    freeFoodSlug: string | null;
  } | null;
};

export type LoyaltyTransaction = {
  id: number;
  type: string;
  points: number;
  balanceAfter: number;
  description: string | null;
  orderNumber: string | null;
  expiresAt: string | null;
  occurredAt: string | null;
};

export type CustomerLoyaltySummary = {
  restaurant: {
    id: number;
    slug: string;
    name: string;
  };
  program: {
    id: number;
    restaurant_id: number;
    is_active: boolean;
    points_per_usd: number;
    usd_per_point: number;
    minimum_order_to_earn: number;
    minimum_points_to_redeem: number;
    max_redemption_percent_of_order: number | null;
    points_expiry_days: number | null;
  };
  account: {
    id: number;
    restaurant_id: number;
    user_id: number;
    loyalty_tier_id: number | null;
    points_balance: number;
    lifetime_points_earned: number;
    lifetime_points_redeemed: number;
    lifetime_qualifying_spent: number;
    qualifying_orders_count: number;
    tier: LoyaltyTier | null;
  };
  tiers: LoyaltyTier[];
  nextTier: LoyaltyTier | null;
  amountToNextTier: number;
  rewards: LoyaltyReward[];
  redemptions: LoyaltyRedemption[];
  transactions: LoyaltyTransaction[];
};
