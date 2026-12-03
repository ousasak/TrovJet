"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { NAV_ICONS } from "@/components/layout/nav-icons";
import { useLanguage } from "@/components/providers/language-provider";
import {
  canAccessNav,
  findCurrentSubnav,
  type NavItem,
} from "@/lib/nav";
import { cn } from "@/lib/utils";
import type { AuthUser } from "@/types";

export function SectionSubnav({
  navItem,
  currentUser,
}: {
  navItem: NavItem;
  currentUser: AuthUser | null | undefined;
}) {
  const pathname = usePathname();
  const { t } = useLanguage();

  const visibleTabs = (navItem.subItems ?? []).filter((sub) =>
    canAccessNav(currentUser, sub)
  );
  if (visibleTabs.length === 0) return null;

  const activeHref = findCurrentSubnav(pathname, navItem)?.href;

  return (
    <nav
      aria-label={t(navItem.labelKey)}
      className="mb-4 flex flex-wrap gap-1.5 rounded-[var(--radius)] border border-border bg-card p-1.5"
    >
      {visibleTabs.map((item) => {
        const Icon = NAV_ICONS[item.icon];
        const active = item.href === activeHref;

        return (
          <Link
            key={item.href}
            href={item.href}
            className={cn(
              "inline-flex items-center gap-1.5 rounded-sm px-3 py-1.5 text-xs font-semibold transition-colors",
              active
                ? "bg-primary text-white shadow-xs"
                : "text-muted hover:bg-background hover:text-foreground"
            )}
          >
            <Icon className="h-3.5 w-3.5" aria-hidden />
            <span>{t(item.labelKey)}</span>
          </Link>
        );
      })}
    </nav>
  );
}
