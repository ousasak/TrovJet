import type { Metadata } from "next";
import { FavoritesHeading, FavoritesView } from "@/components/account/favorites-view";

export const metadata: Metadata = { title: "Favourites", robots: { index: false } };

export default function FavoritesPage() {
  return (
    <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6">
      <FavoritesHeading />
      <FavoritesView />
    </div>
  );
}
