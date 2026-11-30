"use client";

import type { ReactNode } from "react";
import { useT } from "@/lib/i18n";

export function AuthShell({
  mode,
  children,
}: {
  mode: "login" | "register";
  children: ReactNode;
}) {
  const t = useT();
  const title = mode === "login" ? t("loginTitle") : t("registerTitle");
  const subtitle = mode === "login" ? t("loginSubtitle") : t("registerSubtitle");

  return (
    <div className="mx-auto grid max-w-5xl gap-8 px-4 py-10 sm:px-6 lg:grid-cols-2 lg:items-center">
      <div className="hidden overflow-hidden rounded-3xl bg-primary p-10 text-white lg:block">
        <p className="text-xs font-bold uppercase tracking-[0.2em] text-secondary">TrovJet</p>
        <h2 className="mt-3 font-display text-3xl font-extrabold leading-tight">
          {t("authPitchTitle")}
        </h2>
        <ul className="mt-6 space-y-3 text-white/85">
          <li>🍲 {t("authPitch1")}</li>
          <li>🛵 {t("authPitch2")}</li>
          <li>💵 {t("authPitch3")}</li>
        </ul>
        <div className="mt-10 flex gap-3 text-6xl" aria-hidden>
          <span>🍜</span>
          <span>🧋</span>
          <span>🥐</span>
        </div>
      </div>
      <div className="rounded-3xl border border-border bg-card p-6 sm:p-8">
        <h1 className="font-display text-3xl font-bold">{title}</h1>
        <p className="mt-2 text-sm text-muted">{subtitle}</p>
        <div className="mt-6">{children}</div>
      </div>
    </div>
  );
}
