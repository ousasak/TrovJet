export type Locale = "en" | "km";
export type Currency = "USD" | "KHR";
export type Fulfilment = "delivery" | "pickup" | "dine_in";
export type ListingKind = "restaurant" | "shop";
export type PaymentMethod = "cash" | "khqr" | "aba" | "acleda" | "wing";
export type PaymentStatus =
  | "UNPAID"
  | "PROCESSING"
  | "PARTIALLY_PAID"
  | "PAID"
  | "PARTIALLY_REFUNDED"
  | "REFUNDED"
  | "FAILED";

export type PaginationMeta = {
  current_page: number;
  per_page: number;
  total: number;
  total_pages: number;
};
