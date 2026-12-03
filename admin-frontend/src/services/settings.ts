import { api } from "@/services/client";
import type { AdminShop, CityOption } from "@/types";

export const settingsService = {
  getShop: () => api.get<AdminShop>("/shop", { skipAuthRedirect: true }),
  getCities: () => api.get<CityOption[]>("/cities"),
  updateShop: (payload: Record<string, unknown>) => api.put<AdminShop>("/admin/shop", payload),
};
