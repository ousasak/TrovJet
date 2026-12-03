"use client";

import { LockKeyhole } from "lucide-react";
import Link from "next/link";
import { useT } from "@/hooks";
import { type TranslationKey } from "@/lib/i18n";

export function AuthRequiredCard({
  redirectPath,
  descriptionKey = "authRequiredAccountText",
}: {
  redirectPath: string;
  descriptionKey?: TranslationKey;
}) {
  const t = useT();
  const query = `?redirect=${encodeURIComponent(redirectPath)}`;

  return (
    <div className="mx-auto max-w-lg rounded-3xl border border-border bg-card p-6 text-center sm:p-8">
      <span className="mx-auto grid h-14 w-14 place-items-center rounded-full bg-primary-soft text-primary">
        <LockKeyhole className="h-6 w-6" aria-hidden />
      </span>
      <h2 className="mt-4 font-display text-xl font-bold">{t("authRequiredTitle")}</h2>
      <p className="mt-2 text-sm text-muted">{t(descriptionKey)}</p>
      <div className="mt-6 flex flex-wrap justify-center gap-3">
        <Link
          href={`/login${query}`}
          className="inline-flex h-11 items-center rounded-full bg-primary px-6 text-sm font-semibold text-white hover:bg-primary-dark"
        >
          {t("login")}
        </Link>
        <Link
          href={`/register${query}`}
          className="inline-flex h-11 items-center rounded-full border border-primary px-6 text-sm font-semibold text-primary hover:bg-primary-soft"
        >
          {t("signup")}
        </Link>
      </div>
    </div>
  );
}
