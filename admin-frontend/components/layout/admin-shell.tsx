"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import {
  BarChart3,
  Calculator,
  FolderTree,
  History,
  LayoutDashboard,
  LogOut,
  Menu,
  ReceiptText,
  Settings,
  ShieldAlert,
  TicketPercent,
  Users,
  UtensilsCrossed,
  X,
} from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";
import { Logo } from "@/components/brand/logo";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api";
import { clearAuthSession, setAuthUser, useAuthSession } from "@/lib/auth";
import { LanguageSwitcher, useLanguage, type TranslationKey } from "@/lib/i18n";
import { userRoleLabelKey } from "@/lib/labels";
import { useHydrated } from "@/lib/store";
import { cn } from "@/lib/utils";
import type { AdminShop, AuthUser } from "@/types";

type NavItem = {
  href: string;
  labelKey: TranslationKey;
  icon: typeof LayoutDashboard;
  adminOnly?: boolean;
};

const NAV_ITEMS: NavItem[] = [
  { href: "/", labelKey: "nav.dashboard", icon: LayoutDashboard, adminOnly: true },
  { href: "/pos", labelKey: "nav.pos", icon: Calculator },
  { href: "/orders", labelKey: "nav.orders", icon: ReceiptText },
  { href: "/foods", labelKey: "nav.foods", icon: UtensilsCrossed, adminOnly: true },
  { href: "/categories", labelKey: "nav.categories", icon: FolderTree, adminOnly: true },
  { href: "/coupons", labelKey: "nav.coupons", icon: TicketPercent, adminOnly: true },
  { href: "/users", labelKey: "nav.users", icon: Users, adminOnly: true },
  { href: "/reports", labelKey: "nav.reports", icon: BarChart3, adminOnly: true },
  { href: "/activity", labelKey: "nav.activity", icon: History, adminOnly: true },
  { href: "/settings", labelKey: "nav.settings", icon: Settings, adminOnly: true },
];

const STAFF_ROLES = new Set(["admin", "restaurant_owner", "restaurant_staff"]);

export function AdminShell({
  title,
  subtitle,
  children,
}: {
  title: string;
  subtitle?: string;
  children: ReactNode;
}) {
  const hydrated = useHydrated();
  const session = useAuthSession();
  const pathname = usePathname();
  const router = useRouter();
  const queryClient = useQueryClient();
  const { t } = useLanguage();
  const [mobileOpen, setMobileOpen] = useState(false);

  const hasToken = hydrated && Boolean(session.token);

  useEffect(() => {
    if (hydrated && !session.token) {
      router.replace("/login");
    }
  }, [hydrated, session.token, router]);

  const meQuery = useQuery({
    queryKey: ["auth-me", session.token],
    queryFn: async () => {
      const res = await api.get<AuthUser>("/auth/me");
      setAuthUser(res.data);
      return res.data;
    },
    enabled: hasToken,
    staleTime: 60_000,
  });

  const shopQuery = useQuery({
    queryKey: ["primary-shop"],
    queryFn: async () => {
      const res = await api.get<AdminShop>("/shop", { skipAuthRedirect: true });
      return res.data;
    },
    enabled: hasToken,
    staleTime: 60_000,
  });


  const shop = shopQuery.data;

  useEffect(() => {
    if (shop?.name) {
      document.title = `${title} | ${shop.name}`;
    }
  }, [shop?.name, title]);

  async function handleLogout() {
    try {
      await api.post("/auth/logout", undefined, { skipAuthRedirect: true });
    } catch {
      // Ignore logout network error and clear local session anyway.
    } finally {
      clearAuthSession();
      queryClient.clear();
      router.replace("/login");
    }
  }

  if (!hydrated || !session.token) {
    return (
      <div className="grid min-h-screen place-items-center bg-background px-4">
        <div className="flex flex-col items-center gap-3 text-center">
          <div className="h-9 w-9 animate-spin rounded-full border-2 border-primary border-t-transparent" />
          <p className="text-sm font-medium text-muted">{t("auth.verifying")}</p>
        </div>
      </div>
    );
  }

  const currentUser = meQuery.data ?? session.user;

  if (meQuery.isLoading && !currentUser) {
    return (
      <div className="grid min-h-screen place-items-center bg-background px-4">
        <div className="flex flex-col items-center gap-3 text-center">
          <div className="h-9 w-9 animate-spin rounded-full border-2 border-primary border-t-transparent" />
          <p className="text-sm font-medium text-muted">{t("auth.verifying")}</p>
        </div>
      </div>
    );
  }

  if (currentUser && !STAFF_ROLES.has(currentUser.role)) {
    return (
      <div className="grid min-h-screen place-items-center bg-background px-4">
        <div className="w-full max-w-md rounded-[var(--radius)] border border-border bg-card p-6 text-center shadow-sm">
          <div className="mx-auto mb-3 grid h-12 w-12 place-items-center rounded-full bg-error/10 text-error">
            <ShieldAlert className="h-6 w-6" aria-hidden />
          </div>
          <h1 className="font-[family-name:var(--font-display)] text-xl font-bold text-foreground">
            {t("auth.forbiddenTitle")}
          </h1>
          <p className="mt-2 text-sm text-muted">{t("auth.forbiddenDescription")}</p>
          <div className="mt-5 flex justify-center gap-2">
            <LanguageSwitcher />
            <Button variant="outline" onClick={handleLogout}>
              <LogOut className="h-4 w-4" aria-hidden />
              {t("auth.logout")}
            </Button>
          </div>
        </div>
      </div>
    );
  }

  const isAdmin = currentUser?.role === "admin";
  const currentNav = NAV_ITEMS.find((item) =>
    item.href === "/" ? pathname === "/" : pathname.startsWith(item.href)
  );

  if (currentUser && !isAdmin && currentNav?.adminOnly) {
    return (
      <div className="grid min-h-screen place-items-center bg-background px-4">
        <div className="w-full max-w-md rounded-[var(--radius)] border border-border bg-card p-6 text-center shadow-sm">
          <div className="mx-auto mb-3 grid h-12 w-12 place-items-center rounded-full bg-warning/10 text-warning">
            <ShieldAlert className="h-6 w-6" aria-hidden />
          </div>
          <h1 className="font-[family-name:var(--font-display)] text-xl font-bold text-foreground">
            {t("auth.forbiddenTitle")}
          </h1>
          <p className="mt-2 text-sm text-muted">{t("auth.forbiddenDescription")}</p>
          <div className="mt-5 flex flex-wrap justify-center gap-2">
            <Link href="/pos">
              <Button>{t("nav.pos")}</Button>
            </Link>
            <Button variant="outline" onClick={handleLogout}>
              <LogOut className="h-4 w-4" aria-hidden />
              {t("auth.logout")}
            </Button>
          </div>
        </div>
      </div>
    );
  }

  const visibleNavItems = NAV_ITEMS.filter((item) => !item.adminOnly || isAdmin);

  const sidebarContent = (
    <div className="flex h-full flex-col">
      <div className="border-b border-border px-5 py-4">
        <Logo
          size="sm"
          href={isAdmin ? "/" : "/pos"}
          shopName={shop?.name}
          logoUrl={shop?.logoUrl}
        />
        <p className="mt-1 text-xs font-semibold text-primary">{t("brand.console")}</p>
      </div>

      <nav className="flex-1 space-y-1 overflow-y-auto p-3" aria-label={t("brand.console")}>
        {visibleNavItems.map((item) => {
          const Icon = item.icon;
          const active =
            item.href === "/" ? pathname === "/" : pathname.startsWith(item.href);

          return (
            <Link
              key={item.href}
              href={item.href}
              onClick={() => setMobileOpen(false)}
              className={cn(
                "flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition-colors",
                active
                  ? "bg-primary text-white shadow-xs"
                  : "text-muted hover:bg-primary-soft hover:text-primary"
              )}
            >
              <Icon className="h-4 w-4 shrink-0" aria-hidden />
              <span>{t(item.labelKey)}</span>
            </Link>
          );
        })}
      </nav>

      <div className="border-t border-border p-4">
        {currentUser && (
          <div className="mb-3 rounded-xl bg-background p-3">
            <p className="truncate text-sm font-semibold text-foreground">{currentUser.name}</p>
            <p className="truncate text-xs text-muted">{currentUser.email}</p>
            <span className="mt-2 inline-flex rounded-full bg-primary-soft px-2 py-0.5 text-[11px] font-semibold text-primary">
              {t(userRoleLabelKey(currentUser.role))}
            </span>
          </div>
        )}
        <Button
          variant="outline"
          size="sm"
          onClick={handleLogout}
          className="w-full justify-center"
        >
          <LogOut className="h-4 w-4" aria-hidden />
          {t("auth.logout")}
        </Button>
      </div>
    </div>
  );

  return (
    <div className="flex min-h-screen bg-background">
      <aside className="hidden w-64 shrink-0 border-r border-border bg-card lg:block">
        <div className="sticky top-0 h-screen">{sidebarContent}</div>
      </aside>

      {mobileOpen && (
        <div className="fixed inset-0 z-50 flex lg:hidden">
          <button
            type="button"
            aria-label={t("common.close")}
            onClick={() => setMobileOpen(false)}
            className="fixed inset-0 bg-foreground/40"
          />
          <aside className="relative z-10 h-full w-72 border-r border-border bg-card shadow-xl">
            <button
              type="button"
              aria-label={t("common.close")}
              onClick={() => setMobileOpen(false)}
              className="absolute right-3 top-3 grid h-8 w-8 place-items-center rounded-lg text-muted hover:bg-background"
            >
              <X className="h-4 w-4" aria-hidden />
            </button>
            {sidebarContent}
          </aside>
        </div>
      )}

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 border-b border-border bg-card/95 backdrop-blur">
          <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <div className="flex min-w-0 items-center gap-3">
              <Button
                variant="outline"
                size="icon"
                className="lg:hidden"
                aria-label={t("common.menu")}
                onClick={() => setMobileOpen(true)}
              >
                <Menu className="h-4 w-4" aria-hidden />
              </Button>
              <div className="min-w-0">
                <h1 className="truncate font-[family-name:var(--font-display)] text-lg font-bold text-foreground sm:text-xl">
                  {title}
                </h1>
                {subtitle && (
                  <p className="hidden truncate text-xs text-muted sm:block">{subtitle}</p>
                )}
              </div>
            </div>

            <div className="flex shrink-0 items-center gap-2.5">
              <LanguageSwitcher />
            </div>
          </div>
        </header>

        <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6">{children}</main>
      </div>
    </div>
  );
}
