"use client";

import { PartnerForm } from "@/components/partner/partner-form";
import { useT } from "@/lib/i18n";

export function PartnerView() {
  const t = useT();
  const benefits = [
    { emoji: "📈", title: t("partnerBenefit1Title"), text: t("partnerBenefit1Text") },
    { emoji: "🧾", title: t("partnerBenefit2Title"), text: t("partnerBenefit2Text") },
    { emoji: "💬", title: t("partnerBenefit3Title"), text: t("partnerBenefit3Text") },
  ];

  return (
    <div className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
      <section className="rounded-3xl bg-primary p-8 text-white sm:p-12">
        <p className="text-xs font-bold uppercase tracking-[0.2em] text-secondary">
          {t("partnerPageBadge")}
        </p>
        <h1 className="mt-3 max-w-2xl font-display text-4xl font-extrabold leading-tight">
          {t("partnerPageTitle")}
        </h1>
        <p className="mt-4 max-w-xl text-white/80">{t("partnerPageIntro")}</p>
      </section>
      <div className="mt-8 grid gap-4 md:grid-cols-3">
        {benefits.map((benefit) => (
          <div key={benefit.title} className="rounded-2xl border border-border bg-card p-5">
            <span className="text-3xl" aria-hidden>
              {benefit.emoji}
            </span>
            <h2 className="mt-3 font-display font-bold">{benefit.title}</h2>
            <p className="mt-1 text-sm text-muted">{benefit.text}</p>
          </div>
        ))}
      </div>
      <section className="mt-8 rounded-3xl border border-border bg-card p-6 sm:p-8">
        <h2 className="font-display text-2xl font-bold">{t("partnerFormHeading")}</h2>
        <div className="mt-6">
          <PartnerForm />
        </div>
      </section>
    </div>
  );
}
