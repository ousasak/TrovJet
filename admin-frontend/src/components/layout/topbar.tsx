"use client";

import { AlignLeft, Calculator, LogOut, Menu, Settings, User } from "lucide-react";
import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { LanguageSelector } from "@/components/layout/language-selector";
import { ThemeToggle } from "@/components/layout/theme-toggle";
import { useLanguage } from "@/components/providers/language-provider";
import { Button } from "@/components/ui/button";
import { DropdownMenu } from "@/components/ui/dropdown-menu";
import { userRoleLabelKey } from "@/lib/labels";
import type { AuthUser } from "@/types";

export function Topbar({
  isCollapsed,
  onToggleCollapse,
  onOpenMobile,
  currentUser,
  isAdmin,
  onLogout,
}: {
  isCollapsed: boolean;
  onToggleCollapse: () => void;
  onOpenMobile: () => void;
  currentUser: AuthUser | null;
  isAdmin: boolean;
  onLogout: () => void;
}) {
  const { t } = useLanguage();
  const [profileOpen, setProfileOpen] = useState(false);
  const profileMenuRef = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    if (!profileOpen) return;
    function onPointerDown(event: MouseEvent) {
      if (profileMenuRef.current && !profileMenuRef.current.contains(event.target as Node)) {
        setProfileOpen(false);
      }
    }
    function onKeyDown(event: KeyboardEvent) {
      if (event.key === "Escape") setProfileOpen(false);
    }
    document.addEventListener("mousedown", onPointerDown);
    window.addEventListener("keydown", onKeyDown);
    return () => {
      document.removeEventListener("mousedown", onPointerDown);
      window.removeEventListener("keydown", onKeyDown);
    };
  }, [profileOpen]);

  return (
    <header className="sticky top-0 z-30 border-b border-border bg-card/95 backdrop-blur">
      <div className="flex w-full items-center justify-between gap-3 px-4 py-2 sm:px-5 lg:px-6">
        <div className="flex items-center gap-2">
          <Button
            variant="ghost"
            size="icon"
            className="h-8 w-8 text-muted hover:bg-primary-soft hover:text-primary lg:hidden"
            aria-label={t("common.menu")}
            onClick={onOpenMobile}
          >
            <Menu className="h-4.5 w-4.5" aria-hidden />
          </Button>
          <Button
            variant="ghost"
            size="icon"
            className="hidden h-8 w-8 text-muted hover:bg-primary-soft hover:text-primary lg:inline-flex"
            aria-label={isCollapsed ? t("common.expandSidebar") : t("common.collapseSidebar")}
            title={isCollapsed ? t("common.expandSidebar") : t("common.collapseSidebar")}
            onClick={onToggleCollapse}
          >
            {isCollapsed ? (
              <Menu className="h-4.5 w-4.5" aria-hidden />
            ) : (
              <AlignLeft className="h-4.5 w-4.5" aria-hidden />
            )}
          </Button>
        </div>

        <div className="flex shrink-0 items-center gap-2">
          <ThemeToggle />
          <LanguageSelector />

          {currentUser && (
            <div ref={profileMenuRef} className="relative">
              <button
                type="button"
                aria-expanded={profileOpen}
                aria-haspopup="menu"
                aria-label={currentUser.name}
                title={currentUser.name}
                onClick={() => setProfileOpen((prev) => !prev)}
                className="grid h-8 w-8 cursor-pointer place-items-center rounded-sm bg-primary text-xs font-bold text-white transition-opacity hover:opacity-90"
              >
                {currentUser.name.trim().charAt(0).toUpperCase() || "A"}
              </button>

              {profileOpen && (
                <DropdownMenu className="absolute right-0 z-40 mt-1.5 w-56">
                  <div className="rounded-sm bg-background px-2.5 py-2">
                    <p className="truncate text-xs font-bold text-foreground">
                      {currentUser.name}
                    </p>
                    <p className="truncate text-[11px] text-muted">{currentUser.email}</p>
                    <span className="mt-1 inline-flex rounded-sm bg-primary-soft px-1.5 py-0.5 text-[10px] font-semibold text-primary">
                      {t(userRoleLabelKey(currentUser.role))}
                    </span>
                  </div>

                  <div className="my-1 border-t border-border" />

                  <Link
                    role="menuitem"
                    href="/settings/profile"
                    onClick={() => setProfileOpen(false)}
                    className="flex items-center gap-2 rounded-sm px-2.5 py-1.5 text-xs font-semibold text-foreground transition-colors hover:bg-primary-soft hover:text-primary"
                  >
                    <User className="h-3.5 w-3.5 shrink-0" aria-hidden />
                    <span>{t("auth.profileMenu")}</span>
                  </Link>

                  {currentUser.role !== "driver" && (
                    <Link
                      role="menuitem"
                      href="/pos"
                      onClick={() => setProfileOpen(false)}
                      className="flex items-center gap-2 rounded-sm px-2.5 py-1.5 text-xs font-semibold text-foreground transition-colors hover:bg-primary-soft hover:text-primary"
                    >
                      <Calculator className="h-3.5 w-3.5 shrink-0" aria-hidden />
                      <span>{t("nav.pos")}</span>
                    </Link>
                  )}

                  {isAdmin && (
                    <Link
                      role="menuitem"
                      href="/settings"
                      onClick={() => setProfileOpen(false)}
                      className="flex items-center gap-2 rounded-sm px-2.5 py-1.5 text-xs font-semibold text-foreground transition-colors hover:bg-primary-soft hover:text-primary"
                    >
                      <Settings className="h-3.5 w-3.5 shrink-0" aria-hidden />
                      <span>{t("nav.settings")}</span>
                    </Link>
                  )}

                  <div className="my-1 border-t border-border" />

                  <button
                    type="button"
                    role="menuitem"
                    onClick={() => {
                      setProfileOpen(false);
                      onLogout();
                    }}
                    className="flex w-full cursor-pointer items-center gap-2 rounded-sm px-2.5 py-1.5 text-xs font-semibold text-error transition-colors hover:bg-error/10"
                  >
                    <LogOut className="h-3.5 w-3.5 shrink-0" aria-hidden />
                    <span>{t("auth.logout")}</span>
                  </button>
                </DropdownMenu>
              )}
            </div>
          )}
        </div>
      </div>
    </header>
  );
}
