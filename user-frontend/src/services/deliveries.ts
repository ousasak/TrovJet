import { api } from "@/services/client";
import type {
  CustomerDeliveryTracking,
  DeliveryZone,
  DeliveryZoneCheckResult,
} from "@/types";

export async function fetchPublicDeliveryZones(restaurantSlug?: string): Promise<DeliveryZone[]> {
  const query = restaurantSlug ? `?restaurant_slug=${encodeURIComponent(restaurantSlug)}` : "";
  const response = await api.get<DeliveryZone[]>(`/delivery-zones${query}`, { skipAuthClear: true });
  return response.data;
}

export async function checkCustomerDeliveryZone(input: {
  restaurantSlug: string;
  addressId?: string | null;
  subtotal: number;
}): Promise<DeliveryZoneCheckResult> {
  const response = await api.post<DeliveryZoneCheckResult>("/customer/delivery-zones/check", {
    restaurant_slug: input.restaurantSlug,
    address_id: input.addressId ? Number(input.addressId) : null,
    subtotal: input.subtotal,
  });
  return response.data;
}

export async function fetchCustomerOrderDelivery(
  orderNumber: string
): Promise<CustomerDeliveryTracking | null> {
  const response = await api.get<CustomerDeliveryTracking | null>(
    `/customer/orders/${encodeURIComponent(orderNumber)}/delivery`
  );
  return response.data;
}
