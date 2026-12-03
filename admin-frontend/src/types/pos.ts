import type { OrderStatus, PaymentStatus } from "./orders";

export type KitchenStatus =
  | "NEW"
  | "ACCEPTED"
  | "PREPARING"
  | "READY"
  | "SERVED"
  | "CANCELLED";

export type PosQuote = {
  restaurantSlug: string;
  fulfilment: "delivery" | "pickup" | "dine_in";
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

export type KitchenStation = {
  id: number;
  restaurantId: number;
  code: string;
  name: string;
  nameKm: string | null;
  color: string;
  sortOrder: number;
  isDefault: boolean;
  isActive: boolean;
};

export type KitchenTicketItem = {
  id: number;
  orderItemId: number;
  stationId: number | null;
  stationCode: string | null;
  stationName: string | null;
  stationNameKm: string | null;
  stationColor: string | null;
  foodName: string;
  quantity: number;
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
  status: KitchenStatus;
  expectedPrepMinutes: number;
  acceptedAt: string | null;
  startedAt: string | null;
  readyAt: string | null;
  servedAt: string | null;
  cancelledAt: string | null;
  cancellationReason: string | null;
};

export type KitchenTicket = {
  id: number;
  ticketNumber: string;
  orderId: number;
  orderNumber: string;
  orderRound?: number;
  diningSessionId?: number | null;
  sessionNumber?: string | null;
  tableId?: number | null;
  tableNumber?: string | null;
  tableLabel?: string | null;
  originTableNumber?: string | null;
  waiterName?: string | null;
  guestCount?: number | null;
  restaurantId: number;
  restaurantName: string | null;
  channel: string | null;
  fulfilment: "delivery" | "pickup" | "dine_in" | string | null;
  orderStatus: OrderStatus | string | null;
  paymentStatus: PaymentStatus | string | null;
  customerDisplayName: string | null;
  specialInstructions: string;
  status: KitchenStatus;
  priority: number;
  expectedPrepMinutes: number;
  elapsedSeconds: number;
  isDelayed: boolean;
  delayMinutes: number;
  acceptedAt: string | null;
  startedAt: string | null;
  readyAt: string | null;
  servedAt: string | null;
  cancelledAt: string | null;
  createdAt: string | null;
  updatedAt: string | null;
  items: KitchenTicketItem[];
};

export type KitchenNotification = {
  id: number;
  restaurantId: number;
  orderId: number | null;
  kitchenTicketId: number | null;
  kitchenStationId: number | null;
  type: string;
  title: string;
  message: string;
  payload: Record<string, unknown>;
  acknowledgedAt: string | null;
  createdAt: string | null;
};

export type KdsBoardResponse = {
  tickets: KitchenTicket[];
  stations: KitchenStation[];
  counts: Record<KitchenStatus | "DELAYED", number>;
  notifications: KitchenNotification[];
  sync: {
    mode: "websocket" | "polling";
    broadcastDriver: string;
    pollIntervalMs: number;
    serverTime: string;
  };
};
