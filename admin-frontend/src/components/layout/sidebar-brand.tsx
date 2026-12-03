"use client";

import { useLanguage } from "@/components/providers/language-provider";
import { Logo } from "@/components/shared/logo";
import { cn } from "@/lib/utils";
import type { AdminShop } from "@/types";

export function SidebarBrand({
  collapsed,
  isAdmin,
  shop,
}: {
  collapsed: boolean;
  isAdmin: boolean;
  shop?: AdminShop;
}) {
  const { t } = useLanguage();

  return (
    <div
      className={cn(
        "border-b border-border",
        collapsed ? "flex justify-center px-2 py-3" : "px-4 py-3"
      )}
    >
      <Logo
        size="sm"
        compact={collapsed}
        href={isAdmin ? "/" : "/pos"}
        shopName={shop?.name}
        logoUrl={shop?.logoUrl}
      />
      {!collapsed && (
        <p className="mt-1 text-xs font-medium text-muted">{t("brand.console")}</p>
      )}
    </div>
  );
}
