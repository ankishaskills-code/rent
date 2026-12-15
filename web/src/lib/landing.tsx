import "server-only";
import { notFound } from "next/navigation";
import { categoryNames, getCity, getLocalities } from "./catalog";
import { segmentFor, type Segment } from "./segments";
import type { City, Locality } from "./types";

export type Landing = { city: City; locality: Locality | null; segment: Segment; path: string; where: string; whereHi: string };

/** Resolves /city/segment, /city/locality and /city/locality/segment. */
export async function resolveLanding(citySlug: string, a: string, b?: string): Promise<Landing> {
  const city = await getCity(citySlug);
  if (!city) notFound();
  const [names, localities] = await Promise.all([categoryNames(), getLocalities(citySlug)]);
  const locality = localities.find((l) => l.slug === a) ?? null;

  let segment: Segment | null;
  if (b !== undefined) {
    if (!locality) notFound();
    segment = segmentFor(b, names);
  } else {
    segment = locality ? segmentFor("property-for-rent", names) : segmentFor(a, names);
  }
  if (!segment) notFound();

  const where = locality ? `${locality.name}, ${city.name}` : city.name;
  const cityHi = city.name_hi || city.name;
  const whereHi = locality ? `${locality.name_hi || locality.name}, ${cityHi}` : cityHi;
  return { city, locality, segment, where, whereHi, path: `/${citySlug}/${a}${b ? `/${b}` : ""}` };
}
