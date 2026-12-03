import assert from "node:assert/strict";
import test from "node:test";
import {
  canAccessNav,
  findCurrentNav,
  findCurrentSubnav,
  isNavItemActive,
  NAV_ITEMS,
  resolveNavHref,
} from "../src/lib/nav.ts";
import type { AuthUser } from "../src/types/auth.ts";

const makeUser = (overrides: Partial<AuthUser>): AuthUser => ({
  id: 1,
  name: "Test",
  email: "test@example.com",
  phone: null,
  role: "admin",
  createdAt: null,
  ...overrides,
});

test("driver only sees driverPortal nav item", () => {
  const driver = makeUser({ role: "driver" });
  const visible = NAV_ITEMS.filter((item) => canAccessNav(driver, item)).map((item) => item.href);
  assert.deepEqual(visible, ["/driver"]);
});

test("admin sees 13 streamlined sidebar items excluding driver portal", () => {
  const admin = makeUser({ role: "admin" });
  const visible = NAV_ITEMS.filter((item) => canAccessNav(admin, item));
  assert.equal(visible.length, 13);
  assert.ok(visible.some((item) => item.href === "/settings"));
  assert.ok(visible.some((item) => item.href === "/settings/users"));
  assert.ok(!visible.some((item) => item.href === "/driver"));
});

test("restaurant_staff respects granular permissions across grouped navs and sub-tabs", () => {
  const staff = makeUser({
    role: "restaurant_staff",
    permissions: ["analytics.view", "drivers.view"],
  });
  const reports = NAV_ITEMS.find((i) => i.href === "/reports/analytics")!;
  const settings = NAV_ITEMS.find((i) => i.href === "/settings")!;
  const deliveries = NAV_ITEMS.find((i) => i.href === "/deliveries")!;
  const activitySub = findCurrentSubnav("/reports/activity", reports)!;

  assert.equal(canAccessNav(staff, reports), true);
  assert.equal(canAccessNav(staff, activitySub), false);
  assert.equal(canAccessNav(staff, settings), false);
  assert.equal(canAccessNav(staff, deliveries), true);
  assert.equal(resolveNavHref(staff, deliveries), "/deliveries/drivers");
});

test("findCurrentNav and findCurrentSubnav match grouped prefixes cleanly", () => {
  assert.equal(findCurrentNav("/dashboard")?.href, "/");
  assert.equal(findCurrentNav("/orders/payments")?.href, "/orders");
  assert.equal(isNavItemActive("/orders/payments", "/orders"), true);
  assert.equal(findCurrentSubnav("/orders/payments")?.href, "/orders/payments");
  assert.equal(findCurrentNav("/reports")?.href, "/reports/analytics");
  assert.equal(findCurrentSubnav("/reports")?.href, "/reports");
  assert.equal(findCurrentNav("/inventory/recipes")?.href, "/menu/foods");
  assert.equal(findCurrentSubnav("/inventory/recipes/cost-analysis")?.href, "/inventory/recipes");
  assert.equal(findCurrentNav("/inventory/suppliers")?.href, "/inventory/purchases");
  assert.equal(findCurrentNav("/inventory/ingredients")?.href, "/inventory");
  assert.equal(findCurrentNav("/settings/users")?.href, "/settings/users");
  assert.equal(findCurrentNav("/settings")?.href, "/settings");
  assert.equal(findCurrentNav("/settings/profile"), undefined);
});
