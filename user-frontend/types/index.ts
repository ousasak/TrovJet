export type Locale = "en" | "km";
export type Currency = "USD" | "KHR";
export type Fulfilment = "delivery" | "pickup";
export type ListingKind = "restaurant" | "shop";
export type PaymentMethod = "cash" | "khqr" | "aba" | "acleda" | "wing";
export type PaymentStatus = "UNPAID" | "PAID" | "REFUNDED" | "FAILED";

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

export type CartSelection = {
  groupId: string;
  groupName: string;
  choiceId: string;
  choiceName: string;
  priceDelta: number;
};

export type CartLine = {
  key: string;
  foodId: string;
  name: string;
  emoji: string;
  imageUrl?: string;
  unitPrice: number;
  quantity: number;
  selections: CartSelection[];
  addons: Addon[];
  note: string;
};

export type Cart = { restaurantSlug: string | null; lines: CartLine[] };

export type AddressLabel = "Home" | "Work" | "Other";

export type Address = {
  id: string;
  label: AddressLabel;
  recipientName: string;
  phone: string;
  province: string;
  city: string;
  district: string;
  commune: string;
  street: string;
  houseNumber: string;
  additionalInfo: string;
  latitude: number | null;
  longitude: number | null;
  isDefault: boolean;
};

export type OrderStatus =
  | "PENDING"
  | "CONFIRMED"
  | "PREPARING"
  | "READY"
  | "OUT_FOR_DELIVERY"
  | "DELIVERED"
  | "CANCELLED";

export type PriceSummary = {
  subtotal: number;
  discount: number;
  deliveryFee: number;
  serviceFee: number;
  total: number;
};

export type OrderPreview = {
  restaurantSlug: string;
  fulfilment: Fulfilment;
  couponCode: string | null;
  exchangeRate: number;
  minimumOrder: number;
  belowMinimumOrder: boolean;
  summary: PriceSummary;
};

export type Coupon = {
  code: string;
  description: string | null;
  discountType: "percent" | "fixed" | "free_delivery";
  value: number;
  minimumOrder: number;
  maximumDiscount?: number | null;
};

export type CouponValidationResult = {
  code: string;
  description: string | null;
  discountType: "percent" | "fixed" | "free_delivery";
  value: number;
  minimumOrder: number;
  maximumDiscount: number | null;
  estimatedDiscount: number;
  freeDelivery: boolean;
};

export type Order = {
  id: string;
  number: string;
  restaurantSlug: string;
  restaurantName: string;
  restaurantEmoji: string;
  channel?: string;
  customerName?: string | null;
  customerPhone?: string | null;
  lines: (CartLine & { lineTotal?: number })[];
  summary: PriceSummary;
  couponCode: string | null;
  fulfilment: Fulfilment;
  paymentMethod: PaymentMethod;
  paymentStatus: PaymentStatus;
  paymentReference?: string | null;
  status: OrderStatus;
  address: Partial<Address> | null;
  specialInstructions: string;
  createdAt: string;
  timeline: { status: OrderStatus; note?: string | null; at: string | null }[];
};

export type Profile = {
  id?: number;
  name: string;
  phone: string | null;
  email: string;
  role?: string;
  createdAt?: string | null;
};

export type AuthUser = {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  role: string;
  restaurantId?: number | null;
  createdAt?: string | null;
};
