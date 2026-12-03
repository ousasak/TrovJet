import type { LoyaltyReward } from "./loyalty";

export type ActivePromotion = {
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
  applicableFulfilments: string[];
  isHappyHour: boolean;
  happyHourStartTime: string | null;
  happyHourEndTime: string | null;
  showBanner: boolean;
  bannerImageUrl: string | null;
};

export type ActivePromotionsPayload = {
  restaurantSlug: string;
  promotions: ActivePromotion[];
  loyaltyEnabled: boolean;
  pointsPerUsd: number;
  rewardsPreview: LoyaltyReward[];
};

export type ComboMeal = {
  id: number;
  slug: string;
  name: string;
  description: string | null;
  comboDescription: string | null;
  price: number;
  discountPrice: number | null;
  effectivePrice: number;
  emoji: string | null;
  imageUrl: string | null;
  components: Array<{
    id: number;
    componentFoodId: number;
    componentFoodSlug: string | null;
    componentFoodName: string | null;
    componentFoodPrice: number;
    quantity: number;
  }>;
};
