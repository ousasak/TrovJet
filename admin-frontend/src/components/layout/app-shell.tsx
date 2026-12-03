"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { LogOut, ShieldAlert } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";
import { cn } from "@/lib/utils";
import { LanguageSelector } from "@/components/layout/language-selector";
import { Sidebar } from "@/components/layout/sidebar";
import { Topbar } from "@/components/layout/topbar";
import { useLanguage } from "@/components/providers/language-provider";
import { PageHeader } from "@/components/shared/page-header";
import { SectionSubnav } from "@/components/shared/section-subnav";
import { Button } from "@/components/ui/button";
import {
  canAccessNav,
  findCurrentNav,
  findCurrentSubnav,
  NAV_ITEMS,
  STAFF_ROLES,
} from "@/lib/nav";
import { useHydrated, useStore } from "@/lib/store";
import { authService } from "@/services/auth";
import { settingsService } from "@/services/settings";
import { clearAuthSession, setAuthUser, useAuthSession } from "@/stores/auth-store";
import { sidebarCollapsedStore } from "@/stores/theme-store";

export function AppShell({
  title,
  subtitle,
  compactLayout = false,
  children,
}: {
  title: string;
  subtitle?: string;
  compactLayout?: boolean;
  children: ReactNode;
}) {
  const hydrated = useHydrated();
  const session = useAuthSession();
  const pathname = usePathname();
  const router = useRouter();
  const queryClient = useQueryClient();
  const { t } = useLanguage();
  const [mobileOpen, setMobileOpen] = useState(false);
  const sidebarCollapsed = useStore(sidebarCollapsedStore);
  const isCollapsed = hydrated && sidebarCollapsed;

  const hasSession = hydrated && session.authenticated;

  useEffect(() => {
    if (hydrated && !session.authenticated) {
      router.replace("/login");
    }
  }, [hydrated, session.authenticated, router]);

  const meQuery = useQuery({
    queryKey: ["auth-me", session.authenticated],
    queryFn: async () => {
      const res = await authService.me();
      setAuthUser(res.data);
      return res.data;
    },
    enabled: hasSession,
    staleTime: 60_000,
  });

  const shopQuery = useQuery({
    queryKey: ["primary-shop"],
    queryFn: async () => {
      const res = await settingsService.getShop();
      return res.data;
    },
    enabled: hasSession,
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
      await authService.logout();
    } catch {
      // Ignore logout network error and clear local session anyway.
    } finally {
      clearAuthSession();
      queryClient.clear();
      router.replace("/login");
    }
  }

  if (!hydrated || !session.authenticated) {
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
            <LanguageSelector />
            <Button variant="outline" onClick={() => void handleLogout()}>
              <LogOut className="h-4 w-4" aria-hidden />
              {t("auth.logout")}
            </Button>
          </div>
        </div>
      </div>
    );
  }

  const isAdmin = currentUser?.role === "admin";
  const currentNav = findCurrentNav(pathname);
  const currentSubnav = findCurrentSubnav(pathname, currentNav);
  const accessRule = currentSubnav ?? currentNav;

  if (currentUser && accessRule && !canAccessNav(currentUser, accessRule)) {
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
            <Link href={currentUser.role === "driver" ? "/driver" : "/pos"}>
              <Button>{currentUser.role === "driver" ? t("nav.driverPortal") : t("nav.pos")}</Button>
            </Link>
            <Button variant="outline" onClick={() => void handleLogout()}>
              <LogOut className="h-4 w-4" aria-hidden />
              {t("auth.logout")}
            </Button>
          </div>
        </div>
      </div>
    );
  }

  const visibleNavItems = NAV_ITEMS.filter((item) => canAccessNav(currentUser, item));

  return (
    <div
      className={cn(
        "flex min-h-screen bg-background",
        compactLayout && "lg:h-screen lg:overflow-hidden"
      )}
    >
      <Sidebar
        collapsed={isCollapsed}
        mobileOpen={mobileOpen}
        onCloseMobile={() => setMobileOpen(false)}
        isAdmin={Boolean(isAdmin)}
        currentUser={currentUser}
        shop={shop}
        items={visibleNavItems}
      />

      <div
        className={cn(
          "flex min-w-0 flex-1 flex-col",
          compactLayout && "lg:h-screen lg:overflow-hidden"
        )}
      >
        <Topbar
          isCollapsed={isCollapsed}
          onToggleCollapse={() => sidebarCollapsedStore.set((prev) => !prev)}
          onOpenMobile={() => setMobileOpen(true)}
          currentUser={currentUser}
          isAdmin={Boolean(isAdmin)}
          onLogout={() => void handleLogout()}
        />

        <main
          className={cn(
            "w-full flex-1 px-4 py-4 sm:px-5 lg:px-6",
            compactLayout && "lg:flex lg:min-h-0 lg:flex-col lg:overflow-hidden lg:px-5 lg:py-3"
          )}
        >
          {!compactLayout && <PageHeader title={title} subtitle={subtitle} />}
          {currentNav?.subItems?.length ? (
            <SectionSubnav navItem={currentNav} currentUser={currentUser} />
          ) : null}
          {children}
        </main>
      </div>
    </div>
  );
}

export { AppShell as AdminShell };
