import type { AuthUser } from "../types/auth.ts";
import type { TranslationKey } from "./i18n.ts";

export type NavIconKey =
  | "bike"
  | "dashboard"
  | "analytics"
  | "pos"
  | "deliveries"
  | "deliveryZones"
  | "drivers"
  | "tables"
  | "floorPlan"
  | "tableSessions"
  | "waiter"
  | "reservations"
  | "splitBills"
  | "kds"
  | "orders"
  | "payments"
  | "shifts"
  | "refunds"
  | "loyalty"
  | "promotions"
  | "combos"
  | "inventory"
  | "suppliers"
  | "purchases"
  | "recipes"
  | "expenses"
  | "profitReport"
  | "foods"
  | "categories"
  | "coupons"
  | "users"
  | "reports"
  | "activity"
  | "settings";

export type NavAccessRule = {
  href: string;
  labelKey: TranslationKey;
  icon: NavIconKey;
  adminOnly?: boolean;
  driverOnly?: boolean;
  permission?: string;
  anyPermissions?: string[];
  matchPrefixes?: string[];
};

export type SubNavItem = NavAccessRule;

export type NavItem = NavAccessRule & {
  subItems?: SubNavItem[];
};

export const STAFF_ROLES = new Set(["admin", "restaurant_owner", "restaurant_staff", "driver"]);

export const NAV_ITEMS: NavItem[] = [
  { href: "/driver", labelKey: "nav.driverPortal", icon: "bike", driverOnly: true },
  { href: "/", labelKey: "nav.dashboard", icon: "dashboard", adminOnly: true },
  { href: "/pos", labelKey: "nav.pos", icon: "pos" },
  { href: "/kds", labelKey: "nav.kds", icon: "kds" },
  {
    href: "/orders",
    labelKey: "nav.ordersGroup",
    icon: "orders",
    matchPrefixes: ["/orders"],
    subItems: [
      { href: "/orders", labelKey: "nav.orders", icon: "orders" },
      { href: "/orders/payments", labelKey: "nav.payments", icon: "payments" },
      { href: "/orders/shifts", labelKey: "nav.shifts", icon: "shifts" },
      { href: "/orders/refunds", labelKey: "nav.refunds", icon: "refunds" },
    ],
  },
  {
    href: "/tables",
    labelKey: "nav.tablesGroup",
    icon: "tables",
    matchPrefixes: ["/tables"],
  },
  {
    href: "/deliveries",
    labelKey: "nav.deliveries",
    icon: "deliveries",
    anyPermissions: ["delivery.view", "drivers.view"],
    matchPrefixes: ["/deliveries"],
    subItems: [
      { href: "/deliveries", labelKey: "nav.deliveries", icon: "deliveries", permission: "delivery.view" },
      { href: "/deliveries/drivers", labelKey: "nav.drivers", icon: "drivers", permission: "drivers.view" },
      { href: "/deliveries/zones", labelKey: "nav.deliveryZones", icon: "deliveryZones", permission: "delivery.view" },
    ],
  },
  {
    href: "/menu/foods",
    labelKey: "nav.menuGroup",
    icon: "foods",
    anyPermissions: ["promotions.view", "recipe.view"],
    matchPrefixes: ["/menu", "/inventory/recipes"],
    subItems: [
      { href: "/menu/foods", labelKey: "nav.foods", icon: "foods", adminOnly: true },
      { href: "/menu/categories", labelKey: "nav.categories", icon: "categories", adminOnly: true },
      { href: "/menu/combos", labelKey: "nav.combos", icon: "combos", permission: "promotions.view" },
      { href: "/inventory/recipes", labelKey: "nav.recipes", icon: "recipes", permission: "recipe.view" },
    ],
  },
  {
    href: "/inventory",
    labelKey: "nav.inventory",
    icon: "inventory",
    permission: "inventory.view",
    matchPrefixes: ["/inventory"],
  },
  {
    href: "/inventory/purchases",
    labelKey: "nav.purchasingGroup",
    icon: "purchases",
    anyPermissions: ["purchase.view", "supplier.manage", "expense.view"],
    matchPrefixes: ["/inventory/purchases", "/inventory/suppliers", "/inventory/expenses"],
    subItems: [
      { href: "/inventory/purchases", labelKey: "nav.purchases", icon: "purchases", permission: "purchase.view" },
      { href: "/inventory/suppliers", labelKey: "nav.suppliers", icon: "suppliers", permission: "purchase.view" },
      { href: "/inventory/expenses", labelKey: "nav.expenses", icon: "expenses", permission: "expense.view" },
    ],
  },
  {
    href: "/marketing/promotions",
    labelKey: "nav.marketingGroup",
    icon: "promotions",
    anyPermissions: ["promotions.view", "loyalty.view"],
    matchPrefixes: ["/marketing"],
    subItems: [
      { href: "/marketing/promotions", labelKey: "nav.promotions", icon: "promotions", permission: "promotions.view" },
      { href: "/marketing/coupons", labelKey: "nav.coupons", icon: "coupons", adminOnly: true },
      { href: "/marketing/loyalty", labelKey: "nav.loyalty", icon: "loyalty", permission: "loyalty.view" },
    ],
  },
  {
    href: "/reports/analytics",
    labelKey: "nav.reportsGroup",
    icon: "analytics",
    anyPermissions: ["analytics.view", "reports.profit"],
    matchPrefixes: ["/reports"],
    subItems: [
      { href: "/reports/analytics", labelKey: "nav.analytics", icon: "analytics", permission: "analytics.view" },
      { href: "/reports", labelKey: "nav.reports", icon: "reports", adminOnly: true },
      { href: "/reports/profit", labelKey: "nav.profitReport", icon: "profitReport", permission: "reports.profit" },
      { href: "/reports/activity", labelKey: "nav.activity", icon: "activity", adminOnly: true },
    ],
  },
  {
    href: "/settings/users",
    labelKey: "nav.users",
    icon: "users",
    adminOnly: true,
    matchPrefixes: ["/settings/users"],
  },
  {
    href: "/settings",
    labelKey: "nav.settings",
    icon: "settings",
    adminOnly: true,
    matchPrefixes: ["/settings"],
  },
];

function hasSinglePermission(perms: string[], permission: string): boolean {
  if (permission === "purchase.view") {
    return perms.includes("purchase.view") || perms.includes("supplier.manage");
  }
  return perms.includes(permission);
}

export function canAccessNav(user: AuthUser | null | undefined, item: NavAccessRule): boolean {
  if (!user) return false;
  if (user.role === "driver") {
    return Boolean(item.driverOnly);
  }
  if (item.driverOnly) return false;
  if (user.role === "admin") return true;

  const perms = user.permissions ?? [];
  if (item.anyPermissions?.length) {
    if (user.role === "restaurant_owner") return true;
    return item.anyPermissions.some((perm) => hasSinglePermission(perms, perm));
  }
  if (item.permission) {
    if (user.role === "restaurant_owner") return true;
    return hasSinglePermission(perms, item.permission);
  }
  return !item.adminOnly;
}

function getBestPrefixLength(pathname: string, item: NavAccessRule): number {
  const prefixes = item.matchPrefixes ?? [item.href];
  let best = -1;
  for (const prefix of prefixes) {
    if (prefix === "/") {
      if (pathname === "/") best = Math.max(best, 1);
      continue;
    }
    if (pathname === prefix || pathname.startsWith(`${prefix}/`)) {
      best = Math.max(best, prefix.length);
    }
  }
  return best;
}

function findBestMatch<T extends NavAccessRule>(pathname: string, items: T[]): T | undefined {
  let bestItem: T | undefined;
  let bestScore = -1;
  for (const item of items) {
    const score = getBestPrefixLength(pathname, item);
    if (score > bestScore) {
      bestScore = score;
      bestItem = item;
    }
  }
  return bestItem;
}

export function findCurrentNav(pathname: string): NavItem | undefined {
  if (pathname === "/settings/profile") return undefined;
  const normalized = pathname === "/dashboard" ? "/" : pathname;
  return findBestMatch(normalized, NAV_ITEMS);
}

export function findCurrentSubnav(pathname: string, navItem?: NavItem): SubNavItem | undefined {
  const parent = navItem ?? findCurrentNav(pathname);
  if (!parent?.subItems?.length) return undefined;
  return findBestMatch(pathname, parent.subItems);
}

export function resolveNavHref(user: AuthUser | null | undefined, item: NavItem): string {
  if (!item.subItems?.length) return item.href;
  const firstAccessible = item.subItems.find((sub) => canAccessNav(user, sub));
  return firstAccessible?.href ?? item.href;
}

export function isNavItemActive(pathname: string, href: string): boolean {
  return findCurrentNav(pathname)?.href === href;
}
