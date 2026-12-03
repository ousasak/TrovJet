import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { CategoryView } from "@/components/marketplace/category-view";
import { fetchBootstrapServer } from "@/services/catalog-server";

export const dynamic = "force-dynamic";

type Props = { params: Promise<{ slug: string }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params;
  const bootstrap = await fetchBootstrapServer();
  const category = bootstrap
    ? [...bootstrap.cuisines, ...bootstrap.shopTypes].find((c) => c.slug === slug)
    : undefined;
  if (bootstrap && !category) return { title: "Not found" };
  return {
    title: category ? `${category.name}` : slug,
    alternates: { canonical: `/categories/${slug}` },
  };
}

export default async function CategoryPage({ params }: Props) {
  const { slug } = await params;
  const bootstrap = await fetchBootstrapServer();
  if (bootstrap) {
    const exists = [...bootstrap.cuisines, ...bootstrap.shopTypes].some((c) => c.slug === slug);
    if (!exists) notFound();
  }
  return <CategoryView slug={slug} />;
}
