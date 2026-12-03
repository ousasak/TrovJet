import type { ListingKind, PaymentMethod } from "./api";

export type OptionChoice = { id: string; name: string; priceDelta: number };
export type OptionGroup = { id: string; name: string; required?: boolean; choices: OptionChoice[] };
export type Addon = { id: string; name: string; price: number };

export type FoodItem = {
  id: string;
  dbId?: number;
  sku?: string;
  menuCategoryId?: number;
  restaurantSlug: string;
  restaurantName?: string;
  category: string;
  name: string;
  description: string;
  price: number;
  discountPrice?: number | null;
  emoji: string;
  imageUrl?: string | null;
  popular: boolean;
  available: boolean;
  prepMinutes: number;
  optionGroups: OptionGroup[];
  addons: Addon[];
};

export type Restaurant = {
  id?: number;
  slug: string;
  name: string;
  kind: ListingKind;
  tags: string[];
  emoji: string;
  tint: [string, string];
  imageUrl?: string | null;
  logoUrl?: string | null;
  coverImageUrl?: string | null;
  rating: number;
  reviewCount: number;
  deliveryMinutes: number;
  deliveryFee: number;
  freeDeliveryThreshold?: number | null;
  minimumOrder: number;
  serviceFee?: number;
  priceLevel: 1 | 2 | 3;
  distanceKm: number;
  isOpen: boolean;
  currentlyOpen?: boolean;
  deliveryEnabled?: boolean;
  pickupEnabled?: boolean;
  acceptsVouchers: boolean;
  freeDeliveryFirstOrder: boolean;
  promotion?: string | null;
  pickupDiscountPercent?: number | null;
  phone?: string | null;
  email?: string | null;
  address: string;
  city: string;
  description: string;
  openingHours: string;
  paymentMethods?: PaymentMethod[];
  exchangeRate?: number;
  foodsCount?: number;
};

export type Category = {
  slug: string;
  name: string;
  nameKm: string;
  emoji: string;
  kind?: "cuisine" | "shop_type";
  imageUrl?: string;
};

export type MenuCategoryItem = {
  id: number;
  name: string;
  imageUrl?: string | null;
  active: boolean;
  position: number;
  foodsCount: number;
};

export type Deal = {
  id: string;
  title: string;
  subtitle: string;
  restaurantSlug: string;
  section?: "food" | "shop";
  tint: [string, string];
  emoji: string;
  imageUrl?: string;
};

export type StorefrontBootstrap = {
  shop: Restaurant | null;
  menuCategories: MenuCategoryItem[];
  cities: string[];
  cuisines: Category[];
  shopTypes: Category[];
  deals: Deal[];
  shopDeals: Deal[];
  exchangeRate: {
    base: string;
    quote: string;
    rate: number;
  };
};
