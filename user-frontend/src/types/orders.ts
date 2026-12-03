import type { Fulfilment, PaymentMethod, PaymentStatus } from "./api";
import type { Address, CartLine } from "./cart";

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
  promotionDiscount?: number;
  tierDiscount?: number;
  loyaltyDiscount?: number;
  deliveryFee: number;
  serviceFee: number;
  total: number;
};

export type AppliedPromotionQuote = {
  promotionId: number;
  code: string | null;
  name: string;
  nameKm: string | null;
  type: string;
  discountAmount: number;
  freeDelivery: boolean;
  isHappyHour: boolean;
};

export type OrderPreview = {
  restaurantSlug: string;
  fulfilment: Fulfilment;
  couponCode: string | null;
  exchangeRate: number;
  minimumOrder: number;
  belowMinimumOrder: boolean;
  deliveryEligible?: boolean;
  deliveryZoneReason?: string | null;
  deliveryZoneMessage?: string | null;
  deliveryZone?: {
    id: number;
    name: string;
    nameKm: string | null;
    estimatedMinutes: number;
    minimumOrderAmount: number;
  } | null;
  estimatedDeliveryMinutes?: number | null;
  appliedPromotions?: AppliedPromotionQuote[];
  discountBreakdown?: Record<string, unknown> | null;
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
  tableNumber?: string | null;
  sessionNumber?: string | null;
  orderRound?: number;
  paymentMethod: PaymentMethod;
  paymentStatus: PaymentStatus;
  paymentReference?: string | null;
  refundedAmount?: number | null;
  outstandingBalance?: number;
  kitchenStatus?: string | null;
  status: OrderStatus;
  deliveryZoneName?: string | null;
  estimatedDeliveryMinutes?: number | null;
  delivery?: {
    id: number;
    trackingCode: string;
    status: string;
    statusLabel: string;
    estimatedMinutes: number | null;
    estimatedDeliveryAt: string | null;
    driverName: string | null;
    driverPhone: string | null;
    deliveredAt: string | null;
    failureReason: string | null;
    codStatus: string | null;
  } | null;
  address: Partial<Address> | null;
  specialInstructions: string;
  createdAt: string;
  timeline: { status: OrderStatus; note?: string | null; at: string | null }[];
};

export type InitiatedOrderPayment = {
  id: number;
  paymentNumber: string;
  method: string;
  provider: string;
  amount: number;
  currency: string;
  status: string;
  qrPayload: string | null;
  expiresAt: string | null;
  checkoutUrl: string | null;
  apiConfigured: boolean;
};

export type CheckedOrderPaymentStatus = {
  paymentNumber: string;
  status: string;
  orderPaymentStatus: PaymentStatus | string;
  verified: boolean;
  configured: boolean;
  reason: string | null;
};
