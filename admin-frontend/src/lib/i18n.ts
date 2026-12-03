import kmAuth from "../locales/km/auth.json" with { type: "json" };
import kmCommon from "../locales/km/common.json" with { type: "json" };
import kmDashboard from "../locales/km/dashboard.json" with { type: "json" };
import kmDeliveries from "../locales/km/deliveries.json" with { type: "json" };
import kmFoods from "../locales/km/foods.json" with { type: "json" };
import kmInventory from "../locales/km/inventory.json" with { type: "json" };
import kmLayout from "../locales/km/layout.json" with { type: "json" };
import kmOrders from "../locales/km/orders.json" with { type: "json" };
import kmPos from "../locales/km/pos.json" with { type: "json" };
import kmReports from "../locales/km/reports.json" with { type: "json" };
import kmSettings from "../locales/km/settings.json" with { type: "json" };
import kmTables from "../locales/km/tables.json" with { type: "json" };
import kmUsers from "../locales/km/users.json" with { type: "json" };

import enAuth from "../locales/en/auth.json" with { type: "json" };
import enCommon from "../locales/en/common.json" with { type: "json" };
import enDashboard from "../locales/en/dashboard.json" with { type: "json" };
import enDeliveries from "../locales/en/deliveries.json" with { type: "json" };
import enFoods from "../locales/en/foods.json" with { type: "json" };
import enInventory from "../locales/en/inventory.json" with { type: "json" };
import enLayout from "../locales/en/layout.json" with { type: "json" };
import enOrders from "../locales/en/orders.json" with { type: "json" };
import enPos from "../locales/en/pos.json" with { type: "json" };
import enReports from "../locales/en/reports.json" with { type: "json" };
import enSettings from "../locales/en/settings.json" with { type: "json" };
import enTables from "../locales/en/tables.json" with { type: "json" };
import enUsers from "../locales/en/users.json" with { type: "json" };

import type { Locale } from "../types/api.ts";

export type { Locale };

export const DEFAULT_LOCALE: Locale = "km";
export const LOCALE_STORAGE_KEY = "trovjet_admin_lang";

const km = {
  ...kmAuth,
  ...kmCommon,
  ...kmLayout,
  ...kmDashboard,
  ...kmOrders,
  ...kmFoods,
  ...kmPos,
  ...kmTables,
  ...kmInventory,
  ...kmDeliveries,
  ...kmReports,
  ...kmSettings,
  ...kmUsers,
} as const;

export type TranslationKey = keyof typeof km;

const en: Record<TranslationKey, string> = {
  ...enAuth,
  ...enCommon,
  ...enLayout,
  ...enDashboard,
  ...enOrders,
  ...enFoods,
  ...enPos,
  ...enTables,
  ...enInventory,
  ...enDeliveries,
  ...enReports,
  ...enSettings,
  ...enUsers,
};

export const translations: Record<Locale, Record<TranslationKey, string>> = {
  km,
  en,
};

export function translate(locale: Locale, key: TranslationKey): string {
  return translations[locale]?.[key] ?? translations.km[key] ?? key;
}
