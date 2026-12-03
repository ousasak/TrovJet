import type { Metadata } from "next";
import { SearchHeader, SearchResults } from "@/components/search/search-results";

type Props = { searchParams: Promise<{ q?: string | string[] }> };

export async function generateMetadata({ searchParams }: Props): Promise<Metadata> {
  const { q } = await searchParams;
  const query = typeof q === "string" ? q : "";
  return { title: query ? `Search: ${query}` : "Search", robots: { index: false } };
}

export default async function SearchPage({ searchParams }: Props) {
  const { q } = await searchParams;
  const query = typeof q === "string" ? q.slice(0, 80) : "";
  return (
    <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6">
      <SearchHeader query={query} />
      <SearchResults query={query} />
    </div>
  );
}
