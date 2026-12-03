"use client";

import { Award, Bell, CreditCard, Heart, MapPin, Receipt, Settings, ShieldCheck, User } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useT } from "@/hooks";
import { type TranslationKey } from "@/lib/i18n";
import { cn } from "@/lib/utils";

const items: { href: string; labelKey: TranslationKey; icon: typeof User }[] = [
  { href: "/profile", labelKey: "profile", icon: User },
  { href: "/profile/addresses", labelKey: "addresses", icon: MapPin },
  { href: "/orders", labelKey: "orders", icon: Receipt },
  { href: "/profile/loyalty", labelKey: "loyaltyNav", icon: Award },
  { href: "/favorites", labelKey: "favorites", icon: Heart },
  { href: "/profile/settings", labelKey: "languageCurrency", icon: Settings },
  { href: "/profile/settings#payments", labelKey: "payments", icon: CreditCard },
  { href: "/profile/settings#notifications", labelKey: "settingsNotificationsTitle", icon: Bell },
  { href: "/profile/settings#security", labelKey: "security", icon: ShieldCheck },
];

export function AccountNav() {
  const t = useT();
  const pathname = usePathname();
  return (
    <nav aria-label={t("accountSections")} className="no-scrollbar -mx-4 flex gap-2 overflow-x-auto px-4 pb-2 lg:mx-0 lg:flex-col lg:px-0">
      {items.map(({ href, labelKey, icon: Icon }) => {
        const active = pathname === href;
        return (
          <Link
            key={href}
            href={href}
            aria-current={active ? "page" : undefined}
            className={cn(
              "flex h-11 shrink-0 items-center gap-3 rounded-xl px-4 text-sm font-semibold",
              active ? "bg-primary text-white" : "bg-card ring-1 ring-border hover:ring-primary lg:bg-transparent lg:ring-0 lg:hover:bg-primary-soft"
            )}
          >
            <Icon className="h-4 w-4" aria-hidden /> {t(labelKey)}
          </Link>
        );
      })}
    </nav>
  );
}

export function ProfileHeading() {
  const t = useT();
  return <h1 className="mb-6 font-display text-3xl font-bold">{t("myAccount")}</h1>;
}
