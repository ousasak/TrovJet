"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import {
  ArrowLeftRight,
  ChevronDown,
  ClipboardCheck,
  FolderKanban,
  History,
  LayoutGrid,
  Package,
  Scale,
  SlidersHorizontal,
  Trash2,
} from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { useLanguage, type TranslationKey } from "@/components/providers/language-provider";
import { DropdownMenu } from "@/components/ui/dropdown-menu";
import { cn } from "@/lib/utils";

const PRIMARY_INVENTORY_LINKS: Array<{
  href: string;
  labelKey: TranslationKey;
  icon: typeof LayoutGrid;
}> = [
  { href: "/inventory", labelKey: "nav.inventory", icon: LayoutGrid },
  { href: "/inventory/ingredients", labelKey: "nav.ingredients", icon: Package },
  { href: "/inventory/stock-counts", labelKey: "nav.stockCounts", icon: ClipboardCheck },
  { href: "/inventory/adjustments", labelKey: "nav.adjustments", icon: SlidersHorizontal },
  { href: "/inventory/transactions", labelKey: "nav.transactions", icon: History },
];

const SECONDARY_INVENTORY_LINKS: Array<{
  href: string;
  labelKey: TranslationKey;
  icon: typeof LayoutGrid;
}> = [
  { href: "/inventory/categories", labelKey: "nav.ingredientCategories", icon: FolderKanban },
  { href: "/inventory/units", labelKey: "nav.units", icon: Scale },
  { href: "/inventory/waste", labelKey: "nav.waste", icon: Trash2 },
  { href: "/inventory/transfers", labelKey: "nav.transfers", icon: ArrowLeftRight },
];

export function InventorySubnav() {
  const pathname = usePathname();
  const { t } = useLanguage();
  const [moreOpen, setMoreOpen] = useState(false);
  const menuRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!moreOpen) return;
    function onPointerDown(event: MouseEvent) {
      if (menuRef.current && !menuRef.current.contains(event.target as Node)) {
        setMoreOpen(false);
      }
    }
    document.addEventListener("mousedown", onPointerDown);
    return () => document.removeEventListener("mousedown", onPointerDown);
  }, [moreOpen]);

  const activeSecondary = SECONDARY_INVENTORY_LINKS.find(
    (item) => pathname === item.href || pathname.startsWith(`${item.href}/`)
  );

  return (
    <div className="mb-4 flex flex-wrap items-center gap-1.5 rounded-[var(--radius)] border border-border bg-card p-1.5">
      {PRIMARY_INVENTORY_LINKS.map((item) => {
        const Icon = item.icon;
        const active =
          item.href === "/inventory"
            ? pathname === "/inventory"
            : pathname === item.href || pathname.startsWith(`${item.href}/`);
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

      <div className="relative" ref={menuRef}>
        <button
          type="button"
          onClick={() => setMoreOpen((prev) => !prev)}
          aria-expanded={moreOpen}
          className={cn(
            "inline-flex cursor-pointer items-center gap-1.5 rounded-sm px-3 py-1.5 text-xs font-semibold transition-colors",
            activeSecondary
              ? "bg-primary text-white shadow-xs"
              : "text-muted hover:bg-background hover:text-foreground"
          )}
        >
          <span>{activeSecondary ? t(activeSecondary.labelKey) : t("inv.moreTools")}</span>
          <ChevronDown className={cn("h-3.5 w-3.5 transition-transform", moreOpen && "rotate-180")} aria-hidden />
        </button>

        {moreOpen && (
          <div className="absolute left-0 top-full z-30 mt-1.5 w-52">
            <DropdownMenu className="space-y-0.5">
              {SECONDARY_INVENTORY_LINKS.map((item) => {
                const Icon = item.icon;
                const active =
                  pathname === item.href || pathname.startsWith(`${item.href}/`);
                return (
                  <Link
                    key={item.href}
                    href={item.href}
                    onClick={() => setMoreOpen(false)}
                    className={cn(
                      "flex items-center gap-2 rounded-sm px-2.5 py-2 text-xs font-semibold transition-colors",
                      active
                        ? "bg-primary text-white"
                        : "text-foreground hover:bg-primary-soft hover:text-primary"
                    )}
                  >
                    <Icon className="h-3.5 w-3.5 shrink-0" aria-hidden />
                    <span>{t(item.labelKey)}</span>
                  </Link>
                );
              })}
            </DropdownMenu>
          </div>
        )}
      </div>
    </div>
  );
}
