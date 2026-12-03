"use client";

import { ProductsCatalog } from "@/components/marketplace/products-catalog";
import { useT } from "@/hooks";

export function ProductsHeader() {
  const t = useT();
  return (
    <>
      <h1 className="font-display text-3xl font-bold">{t("allDishesHeading")}</h1>
      <p className="mt-2 text-sm text-muted">{t("allDishesSubtitle")}</p>
    </>
  );
}

export default ProductsCatalog;
