import type { Metadata } from "next";
import { RestaurantView } from "@/components/menu/restaurant-view";
import { fetchRestaurantServer } from "@/services/catalog-server";

export const dynamic = "force-dynamic";

type Props = {
  params: Promise<{ slug: string }>;
  searchParams: Promise<{ item?: string | string[] }>;
};

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params;
  const restaurant = await fetchRestaurantServer(slug);
  if (!restaurant) return { title: slug };
  const title = `${restaurant.name}`;
  const description = `${restaurant.description} (${restaurant.rating.toFixed(1)}/5 · ${restaurant.deliveryMinutes} min · ${restaurant.city})`;
  return {
    title,
    description,
    alternates: { canonical: `/restaurants/${restaurant.slug}` },
    openGraph: { title, description, type: "website" },
    twitter: { card: "summary", title, description },
  };
}

export default async function RestaurantPage({ params, searchParams }: Props) {
  const { slug } = await params;
  const { item } = await searchParams;
  const restaurant = await fetchRestaurantServer(slug);

  const jsonLd = restaurant
    ? {
        "@context": "https://schema.org",
        "@type": restaurant.kind === "shop" ? "Store" : "Restaurant",
        name: restaurant.name,
        description: restaurant.description,
        address: {
          "@type": "PostalAddress",
          streetAddress: restaurant.address,
          addressLocality: restaurant.city,
          addressCountry: "KH",
        },
        aggregateRating: {
          "@type": "AggregateRating",
          ratingValue: restaurant.rating,
          reviewCount: restaurant.reviewCount,
        },
        openingHours: restaurant.openingHours,
      }
    : null;

  return (
    <>
      {jsonLd && (
        <script
          type="application/ld+json"
          dangerouslySetInnerHTML={{ __html: JSON.stringify(jsonLd) }}
        />
      )}
      <RestaurantView
        slug={slug}
        initialRestaurant={restaurant}
        initialItemId={typeof item === "string" ? item : undefined}
      />
    </>
  );
}
