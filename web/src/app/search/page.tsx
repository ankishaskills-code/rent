import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { getCity } from "@/lib/catalog";
import { DEFAULT_CITY } from "@/lib/config";
import { SearchResults } from "@/components/SearchResults";
import { SearchBox } from "@/components/SearchBox";
import { getTx } from "@/lib/tx";

export const metadata: Metadata = { title: "Search rentals", robots: { index: false, follow: true } };

export default async function SearchPage({ searchParams }: { searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const sp = await searchParams;
  const city = await getCity((sp.city as string) ?? DEFAULT_CITY);
  if (!city) notFound();
  const { city: _c, ...rest } = sp;
  const { hi, name } = await getTx();
  return (
    <div className="container-page py-6">
      <div className="mb-6"><SearchBox city={city.slug} compact /></div>
      <h1 className="mb-4 text-2xl font-bold">{hi ? `${name(city)} में किराये की जगहें` : `Rentals in ${city.name}`}</h1>
      <SearchResults city={city} sp={rest} preset={{}} basePath="/search" />
    </div>
  );
}
