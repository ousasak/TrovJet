"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { NAV_ICONS } from "@/components/layout/nav-icons";
import { SidebarBrand } from "@/components/layout/sidebar-brand";
import { useLanguage } from "@/components/providers/language-provider";
import { Sheet } from "@/components/ui/sheet";
import { isNavItemActive, resolveNavHref, type NavItem } from "@/lib/nav";
import { cn } from "@/lib/utils";
import type { AdminShop, AuthUser } from "@/types";

function SidebarList({
  collapsed,
  isAdmin,
  currentUser,
  shop,
  items,
  onNavigate,
}: {
  collapsed: boolean;
  isAdmin: boolean;
  currentUser?: AuthUser | null;
  shop?: AdminShop;
  items: NavItem[];
  onNavigate?: () => void;
}) {
  const pathname = usePathname();
  const { t } = useLanguage();

  return (
    <div className="flex h-full flex-col">
      <SidebarBrand collapsed={collapsed} isAdmin={isAdmin} shop={shop} />

      <nav
        className={cn("flex-1 space-y-0.5 overflow-y-auto", collapsed ? "p-2" : "p-2.5")}
        aria-label={t("brand.console")}
      >
        {items.map((item) => {
          const Icon = NAV_ICONS[item.icon];
          const active = isNavItemActive(pathname, item.href);
          const href = resolveNavHref(currentUser, item);
          const label = t(item.labelKey);

          return (
            <Link
              key={item.href}
              href={href}
              onClick={onNavigate}
              title={collapsed ? label : undefined}
              aria-label={collapsed ? label : undefined}
              className={cn(
                "flex items-center rounded-sm text-sm transition-colors",
                collapsed ? "justify-center px-2 py-2" : "gap-2.5 px-3 py-2",
                active
                  ? cn(
                      "bg-primary-soft font-bold text-primary dark:bg-primary/20 dark:text-blue-200",
                      collapsed
                        ? "ring-1 ring-primary/25"
                        : "shadow-[inset_3px_0_0_var(--primary)]"
                    )
                  : "font-semibold text-muted hover:bg-surface hover:text-foreground"
              )}
            >
              <Icon className="h-4 w-4 shrink-0" aria-hidden />
              {!collapsed && <span className="truncate">{label}</span>}
            </Link>
          );
        })}
      </nav>
    </div>
  );
}

export function Sidebar({
  collapsed,
  mobileOpen,
  onCloseMobile,
  isAdmin,
  currentUser,
  shop,
  items,
}: {
  collapsed: boolean;
  mobileOpen: boolean;
  onCloseMobile: () => void;
  isAdmin: boolean;
  currentUser?: AuthUser | null;
  shop?: AdminShop;
  items: NavItem[];
}) {
  const { t } = useLanguage();

  return (
    <>
      <aside
        className={cn(
          "hidden shrink-0 border-r border-border bg-card transition-[width] duration-200 lg:block",
          collapsed ? "w-16" : "w-60"
        )}
      >
        <div className="sticky top-0 h-screen">
          <SidebarList
            collapsed={collapsed}
            isAdmin={isAdmin}
            currentUser={currentUser}
            shop={shop}
            items={items}
          />
        </div>
      </aside>

      <Sheet open={mobileOpen} onClose={onCloseMobile} closeLabel={t("common.close")}>
        <SidebarList
          collapsed={false}
          isAdmin={isAdmin}
          currentUser={currentUser}
          shop={shop}
          items={items}
          onNavigate={onCloseMobile}
        />
      </Sheet>
    </>
  );
}
