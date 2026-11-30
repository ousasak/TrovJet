import type { Metadata } from "next";
import { ProductsCatalog } from "@/components/marketplace/products-catalog";
import { ProductsHeader } from "@/components/marketplace/products-header";

export const metadata: Metadata = {
  title: "All dishes",
  description: "Browse live TrovJet dishes and prices from approved local kitchens.",
  alternates: { canonical: "/products" },
};

export default function ProductsPage() {
  return (
    <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6">
      <ProductsHeader />
      <div className="mt-8">
        <ProductsCatalog />
      </div>
    </div>
  );
}
