"use client";

import { useLanguage } from "@/components/providers/language-provider";
import { cn } from "@/lib/utils";

export function LanguageSelector({ className }: { className?: string }) {
  const { locale, setLocale, t } = useLanguage();

  return (
    <div
      role="group"
      aria-label={t("common.language")}
      className={cn(
        "inline-flex h-8 items-center rounded-sm border border-border bg-card p-0.5 text-xs font-semibold",
        className
      )}
    >
      <button
        type="button"
        onClick={() => setLocale("km")}
        className={cn(
          "inline-flex h-full cursor-pointer items-center rounded-xs px-2.5 transition-colors",
          locale === "km"
            ? "bg-primary text-white"
            : "text-muted hover:text-foreground"
        )}
      >
        ខ្មែរ
      </button>
      <button
        type="button"
        onClick={() => setLocale("en")}
        className={cn(
          "inline-flex h-full cursor-pointer items-center rounded-xs px-2.5 transition-colors",
          locale === "en"
            ? "bg-primary text-white"
            : "text-muted hover:text-foreground"
        )}
      >
        EN
      </button>
    </div>
  );
}

export { LanguageSelector as LanguageSwitcher };
