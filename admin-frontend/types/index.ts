export type Locale = "km" | "en";

export type UserRole =
  | "customer"
  | "restaurant_owner"
  | "restaurant_staff"
  | "admin";

export type AuthUser = {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  role: UserRole;
  restaurantId?: number | null;
  createdAt: string | null;
  ordersCount?: number;
  totalSpent?: number;
};

export type LoginPayload = {
  user: AuthUser;
  token: string;
  tokenType: string;
};

export type PaginationMeta = {
  current_page: number;
  per_page: number;
  total: number;
  total_pages: number;
};

export type RestaurantKind = "restaurant" | "shop";
export type RestaurantStatus = "pending" | "approved" | "rejected" | "suspended";
export type PaymentMethod = "cash" | "khqr" | "aba" | "acleda" | "wing";
export type PaymentStatus = "UNPAID" | "PAID" | "REFUNDED" | "FAILED";
export type BusinessDay = "mon" | "tue" | "wed" | "thu" | "fri" | "sat" | "sun";

export type SocialLinks = {
  facebook?: string | null;
  telegram?: string | null;
  instagram?: string | null;
  tiktok?: string | null;
  mapUrl?: string | null;
};

export type AdminShop = {
  id: number;
  slug: string;
  name: string;
  kind: RestaurantKind;
  status: RestaurantStatus;
  isPrimary: boolean;
  tags: string[];
  emoji: string | null;
  tint: [string, string];
  imageUrl: string | null;
  logoUrl: string | null;
  coverImageUrl: string | null;
  faviconUrl: string | null;
  rating: number;
  reviewCount: number;
  deliveryMinutes: number;
  deliveryFee: number;
  freeDeliveryThreshold: number | null;
  minimumOrder: number;
  serviceFee: number;
  priceLevel: number;
  distanceKm: number;
  isOpen: boolean;
  currentlyOpen: boolean;
  temporarilyClosed: boolean;
  enforceOpeningHours: boolean;
  deliveryEnabled: boolean;
  pickupEnabled: boolean;
  posEnabled: boolean;
  acceptsVouchers: boolean;
  freeDeliveryFirstOrder: boolean;
  promotion: string | null;
  pickupDiscountPercent: number | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  city: string | null;
  cityId: number | null;
  description: string | null;
  openingHours: string | null;
  openingTime: string | null;
  closingTime: string | null;
  businessDays: BusinessDay[];
  paymentMethods: PaymentMethod[];
  socialLinks: SocialLinks;
  exchangeRate: number;
  foodsCount: number;
};

export type AdminRestaurant = AdminShop;

export type MenuCategory = {
  id: number;
  name: string;
  imageUrl: string | null;
  active: boolean;
  position: number;
  foodsCount: number;
};

export type FoodOptionChoice = {
  id: string;
  name: string;
  priceDelta: number;
};

export type FoodOptionGroup = {
  id: string;
  name: string;
  required?: boolean;
  choices: FoodOptionChoice[];
};

export type FoodAddon = {
  id: string;
  name: string;
  price: number;
};

export type AdminFood = {
  id: string;
  dbId?: number;
  sku: string | null;
  menuCategoryId: number;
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

export type OrderStatus =
  | "PENDING"
  | "CONFIRMED"
  | "PREPARING"
  | "READY"
  | "OUT_FOR_DELIVERY"
  | "DELIVERED"
  | "CANCELLED";

export type OrderLine = {
  key: string;
  foodId: string;
  name: string;
  emoji: string | null;
  imageUrl: string | null;
  unitPrice: number;
  quantity: number;
  lineTotal: number;
  selections: Array<{
    groupId: string;
    groupName: string;
    choiceId: string;
    choiceName: string;
    priceDelta: number;
  }>;
  addons: Array<{
    id: string;
    name: string;
    price: number;
  }>;
  note: string;
};

export type AdminOrder = {
  id: string;
  number: string;
  restaurantSlug: string;
  restaurantName: string;
  restaurantEmoji: string | null;
  channel: string;
  customerName: string | null;
  customerPhone: string | null;
  customer?: {
    id: number;
    name: string;
    email: string;
    phone: string | null;
  } | null;
  lines: OrderLine[];
  summary: {
    subtotal: number;
    discount: number;
    deliveryFee: number;
    serviceFee: number;
    total: number;
  };
  paidAmount: number | null;
  changeAmount: number | null;
  refundedAmount?: number | null;
  outstandingBalance?: number;
  couponCode: string | null;
  fulfilment: "delivery" | "pickup";
  paymentMethod: PaymentMethod | string;
  paymentStatus: PaymentStatus | string;
  paymentReference?: string | null;
  paymentVerifiedAt?: string | null;
  createdByUserId?: number | null;
  status: OrderStatus;
  address: Record<string, unknown> | null;
  specialInstructions: string;
  createdAt: string | null;
  timeline: Array<{
    status: OrderStatus;
    note: string | null;
    at: string | null;
  }>;
};

export type RevenueSeriesPoint = {
  date: string;
  revenue: number;
  bookedRevenue?: number;
  collectedRevenue?: number;
  orders: number;
};

export type PosQuote = {
  restaurantSlug: string;
  fulfilment: "delivery" | "pickup";
  couponCode: string | null;
  exchangeRate: number;
  summary: {
    subtotal: number;
    discount: number;
    deliveryFee: number;
    serviceFee: number;
    total: number;
  };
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

export type TopSellingProduct = {
  foodId: string;
  name: string;
  emoji: string | null;
  imageUrl?: string | null;
  quantitySold: number;
  revenue: number;
};

export type AdminOverview = {
  shop: AdminShop | null;
  restaurants: {
    total: number;
    approved: number;
    pending: number;
    rejected: number;
    suspended: number;
  };
  foods: {
    total: number;
    available: number;
    popular: number;
  };
  orders: {
    total: number;
    pending: number;
    active: number;
    delivered: number;
    cancelled: number;
    refunded?: number;
    revenue: number;
    bookedRevenue?: number;
    collectedRevenue?: number;
    outstandingBalance?: number;
    refundedAmount?: number;
  };
  today: {
    date?: string;
    orders: number;
    revenue: number;
    bookedRevenue?: number;
    collectedRevenue?: number;
    outstandingBalance?: number;
    refundedAmount?: number;
    onlineOrders: number;
    posOrders: number;
  };
  ordersByStatus: Record<OrderStatus, number>;
  ordersByChannel: {
    storefront: number;
    pos: number;
  };
  revenueSeries: RevenueSeriesPoint[];
  topFoods: TopSellingProduct[];
  categories: number;
  coupons: number;
  users: number;
  customers: number;
};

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

export type PeriodSummaryMetrics = {
  totalOrders: number;
  pendingOrders: number;
  activeOrders: number;
  deliveredOrders: number;
  cancelledOrders: number;
  refundedOrders: number;
  grossSales: number;
  discounts: number;
  deliveryFees: number;
  serviceFees: number;
  bookedRevenue: number;
  collectedRevenue: number;
  outstandingBalance: number;
  refundedAmount: number;
};

export type SalesReport = {
  timezone?: string;
  range: {
    from: string;
    to: string;
  };
  summary: {
    totalOrders: number;
    deliveredOrders: number;
    cancelledOrders: number;
    refundedOrders?: number;
    grossSales: number;
    discounts: number;
    deliveryFees: number;
    serviceFees: number;
    netRevenue: number;
    bookedRevenue?: number;
    collectedRevenue?: number;
    outstandingBalance?: number;
    refundedAmount?: number;
    averageOrderValue: number;
  };
  periods?: {
    today: PeriodSummaryMetrics;
    week: PeriodSummaryMetrics;
    month: PeriodSummaryMetrics;
  };
  byChannel: {
    storefront: { orders: number; revenue: number; bookedRevenue?: number; collectedRevenue?: number; outstandingBalance?: number };
    pos: { orders: number; revenue: number; bookedRevenue?: number; collectedRevenue?: number; outstandingBalance?: number };
  };
  byPaymentMethod: Array<{
    method: string;
    orders: number;
    revenue: number;
    bookedRevenue?: number;
    collectedRevenue?: number;
    outstandingBalance?: number;
  }>;
  dailySeries: RevenueSeriesPoint[];
  topProducts: TopSellingProduct[];
};

export type ActivityLogItem = {
  id: number;
  orderNumber: string | null;
  channel: string | null;
  status: OrderStatus;
  note: string | null;
  actorName: string | null;
  actorRole: UserRole | null;
  occurredAt: string | null;
};

export type CityOption = {
  id: number;
  name: string;
};

export type UploadResponse = {
  path: string;
  url: string;
};

export type HealthStatus = {
  status: string;
  service: string;
  database: string;
  timestamp: string;
};
