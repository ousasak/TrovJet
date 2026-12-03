"use client";

import Link from "next/link";
import { useLanguage } from "@/components/providers/language-provider";
import { Button } from "@/components/ui/button";

export default function NotFound() {
  const { t } = useLanguage();

  return (
    <div className="grid min-h-screen place-items-center bg-background px-4">
      <div className="w-full max-w-md rounded-[var(--radius)] border border-border bg-card p-6 text-center shadow-sm">
        <p className="font-mono text-2xl font-bold text-primary">404</p>
        <h1 className="mt-2 font-[family-name:var(--font-display)] text-lg font-bold text-foreground">
          {t("common.emptyTitle")}
        </h1>
        <div className="mt-4">
          <Link href="/">
            <Button>{t("nav.dashboard")}</Button>
          </Link>
        </div>
      </div>
    </div>
  );
}
