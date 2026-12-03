"use client";

import { CalendarClock, ConciergeBell, Grid2x2, LayoutGrid, Map as MapIcon, Split, Wifi } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { RefreshButton } from "@/components/shared/refresh-button";
import { useLanguage, type TranslationKey } from "@/components/providers/language-provider";
import { cn } from "@/lib/utils";

const LINKS: Array<{ href: string; labelKey: TranslationKey; icon: typeof Grid2x2 }> = [
  { href: "/tables", labelKey: "tables.dashboard", icon: Grid2x2 },
  { href: "/tables/floor-plan", labelKey: "tables.floorPlan", icon: MapIcon },
  { href: "/tables/sessions", labelKey: "tables.sessions", icon: LayoutGrid },
  { href: "/tables/waiter", labelKey: "nav.waiter", icon: ConciergeBell },
  { href: "/tables/reservations", labelKey: "nav.reservations", icon: CalendarClock },
  { href: "/tables/split-bills", labelKey: "nav.splitBills", icon: Split },
];

export function TablesSubnav({
  syncMode = "polling",
  onRefresh,
  isFetching = false,
}: {
  syncMode?: "websocket" | "polling";
  onRefresh?: () => void | Promise<unknown>;
  isFetching?: boolean;
}) {
  const pathname = usePathname();
  const { t } = useLanguage();

  return (
    <div className="flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius)] border border-border bg-card px-4 py-2.5">
      <div className="flex flex-wrap items-center gap-1.5">
        {LINKS.map((item) => {
          const Icon = item.icon;
          const active =
            item.href === "/tables" ? pathname === "/tables" : pathname.startsWith(item.href);
          return (
            <Link
              key={item.href}
              href={item.href}
              className={cn(
                "inline-flex items-center gap-1.5 rounded-sm px-3 py-1.5 text-xs font-semibold transition-colors",
                active
                  ? "bg-primary text-white shadow-xs"
                  : "bg-background text-muted hover:text-foreground"
              )}
            >
              <Icon className="h-3.5 w-3.5" aria-hidden />
              <span>{t(item.labelKey)}</span>
            </Link>
          );
        })}
      </div>

      <div className="flex items-center gap-2">
        <span className="inline-flex items-center gap-1 rounded-sm border border-border bg-background px-2.5 py-1 text-[11px] font-semibold text-muted">
          <Wifi className="h-3 w-3 text-success" aria-hidden />
          {syncMode === "websocket" ? t("kds.syncWebsocket") : t("kds.syncPolling")}
        </span>
        {onRefresh && <RefreshButton onRefresh={onRefresh} isFetching={isFetching} />}
      </div>
    </div>
  );
}
