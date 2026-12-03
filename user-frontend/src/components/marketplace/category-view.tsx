"use client";

import { useStorefrontBootstrap } from "@/components/providers/providers";
import { Marketplace } from "@/components/marketplace/marketplace";
import { EmptyState } from "@/components/ui/empty-state";
import { useLocale, useT } from "@/hooks";

export function CategoryView({ slug }: { slug: string }) {
  const t = useT();
  const locale = useLocale();
  const { bootstrap, isLoading, findCategory } = useStorefrontBootstrap();
  const category = findCategory(slug);

  if (!isLoading && bootstrap && !category) {
    return (
      <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        <EmptyState
          emoji="🍽️"
          title={t("categoryNotFoundTitle")}
          text={t("noResults")}
          actionLabel={t("browse")}
          actionHref="/"
        />
      </div>
    );
  }

  const label = category ? (locale === "km" ? category.nameKm : category.name) : slug;
  const heading = category ? `${category.emoji} ${label}` : label;

  return <Marketplace mode="delivery" initialTags={[slug]} heading={heading} />;
}
