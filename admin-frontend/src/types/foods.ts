export type MenuCategory = {
  id: number;
  kitchenStationId?: number | null;
  kitchenStationName?: string | null;
  name: string;
  imageUrl: string | null;
  active: boolean;
  position: number;
  foodsCount: number;
};

export type FoodOptionChoice = {
  id: string;
  dbId?: number;
  name: string;
  priceDelta: number;
};

export type FoodOptionGroup = {
  id: string;
  dbId?: number;
  name: string;
  required?: boolean;
  choices: FoodOptionChoice[];
};

export type FoodAddon = {
  id: string;
  dbId?: number;
  name: string;
  price: number;
};

export type AdminFood = {
  id: string;
  dbId?: number;
  isCombo?: boolean;
  sku: string | null;
  menuCategoryId: number;
  kitchenStationId?: number | null;
  kitchenStationName?: string | null;
  restaurantSlug: string;
  restaurantName: string;
  category: string;
  name: string;
  description: string | null;
  price: number;
  discountPrice: number | null;
  emoji: string | null;
  imageUrl: string | null;
  popular: boolean;
  available: boolean;
  prepMinutes: number;
  position: number;
  optionGroups: FoodOptionGroup[];
  addons: FoodAddon[];
};

export type FoodCard = AdminFood;

export type AdminCoupon = {
  id: number;
  code: string;
  description: string | null;
  discountType: "percent" | "fixed" | "free_delivery";
  value: number;
  minimumOrder: number;
  maximumDiscount: number | null;
  usageLimit: number | null;
  usageLimitPerUser: number | null;
  usedCount: number;
  active: boolean;
  startsAt: string | null;
  endsAt: string | null;
};

export type LoyaltyProgramSettings = {
  id: number;
  restaurantId: number;
  restaurantSlug: string;
  isActive: boolean;
  name: string;
  nameKm: string | null;
  pointsPerUsd: number;
  usdPerPoint: number;
  minimumOrderToEarn: number;
  minimumPointsToRedeem: number;
  maxRedemptionPercentOfOrder: number;
  pointsExpiryDays: number | null;
  roundingMode: "FLOOR" | "ROUND" | "CEIL";
  calculationBasis: "SUBTOTAL_AFTER_DISCOUNT" | "NET_PAID_TOTAL";
  earnOnStorefront: boolean;
  earnOnPos: boolean;
  earnOnDineIn: boolean;
  allowPartialRedemption: boolean;
};

export type LoyaltyTierRecord = {
  id: number;
  restaurantId: number;
  code: string;
  name: string;
  nameKm: string | null;
  minLifetimeSpent: number;
  minLifetimePoints: number;
  pointsMultiplier: number;
  discountPercent: number;
  freeDelivery: boolean;
  priority: number;
  badgeColor: string | null;
  benefitsSummary: string | null;
  benefitsSummaryKm: string | null;
  isActive: boolean;
};

export type LoyaltyRewardRecord = {
  id: number;
  restaurantId: number;
  code: string;
  title: string;
  titleKm: string | null;
  description: string | null;
  descriptionKm: string | null;
  rewardType: "FIXED_DISCOUNT" | "PERCENTAGE_DISCOUNT" | "FREE_ITEM" | "FREE_DELIVERY";
  pointsCost: number;
  discountValue: number;
  maxDiscountUsd: number | null;
  freeFoodId: number | null;
  minimumOrderAmount: number;
  minLoyaltyTierId: number | null;
  maxRedemptionsTotal: number | null;
  maxRedemptionsPerCustomer: number | null;
  redeemedCount: number;
  validFrom: string | null;
  validUntil: string | null;
  imageUrl: string | null;
  isActive: boolean;
};

export type LoyaltyCustomerRecord = {
  id: number;
  restaurantId: number;
  restaurantName: string | null;
  userId: number;
  customerName: string | null;
  customerEmail: string | null;
  customerPhone: string | null;
  tier: {
    id: number;
    code: string;
    name: string;
    nameKm: string | null;
    badgeColor: string | null;
  } | null;
  pointsBalance: number;
  lifetimePointsEarned: number;
  lifetimePointsRedeemed: number;
  lifetimePointsExpired: number;
  lifetimeQualifyingSpent: number;
  qualifyingOrdersCount: number;
  lastActivityAt: string | null;
};

export type LoyaltyTransactionRecord = {
  id: number;
  type: string;
  points: number;
  balanceAfter: number;
  customerName: string | null;
  customerEmail: string | null;
  orderNumber: string | null;
  actorName: string | null;
  description: string | null;
  expiresAt: string | null;
  occurredAt: string | null;
};

export type PromotionRecord = {
  id: number;
  restaurantId: number;
  restaurantSlug?: string | null;
  restaurantName?: string | null;
  code: string | null;
  name: string;
  nameKm: string | null;
  description: string | null;
  descriptionKm: string | null;
  type: string;
  targetScope: string;
  discountUnit: string;
  discountValue: number;
  maxDiscountUsd: number | null;
  minimumOrderAmount: number;
  buyQuantity: number | null;
  getQuantity: number | null;
  getDiscountPercent: number;
  applicableFoodIds: number[];
  applicableCategoryIds: number[];
  rewardFoodIds: number[];
  applicableChannels: string[];
  applicableFulfilments: string[];
  minLoyaltyTierId: number | null;
  requiresLoyaltyMember: boolean;
  newCustomerOnly: boolean;
  isHappyHour: boolean;
  activeWeekdays: number[];
  happyHourStartTime: string | null;
  happyHourEndTime: string | null;
  startsAt: string | null;
  endsAt: string | null;
  priority: number;
  isStackable: boolean;
  usageLimit: number | null;
  usageLimitPerCustomer: number | null;
  usageCount: number;
  isActive: boolean;
  showBanner: boolean;
  bannerImageUrl: string | null;
  createdAt: string | null;
};

export type ComboMealRecord = {
  id: number;
  slug: string;
  sku: string | null;
  name: string;
  description: string | null;
  comboDescription: string | null;
  price: number;
  discountPrice: number | null;
  imageUrl: string | null;
  emoji: string | null;
  available: boolean;
  comboStartAt: string | null;
  comboEndAt: string | null;
  comboActiveDays: number[];
  comboStartTime: string | null;
  comboEndTime: string | null;
  estimatedRecipeCost: number | null;
  foodCostPercent: number | null;
  components: Array<{
    id: number;
    componentFoodId: number;
    componentFoodName: string | null;
    componentFoodPrice: number;
    componentOptionChoiceId: number | null;
    optionLabel: string | null;
    quantity: number;
  }>;
};
