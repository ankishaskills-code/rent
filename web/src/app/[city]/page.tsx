import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { getCity } from "@/lib/catalog";
import { Breadcrumbs, inventoryCount, landingMetadata } from "@/lib/seo-page";
import { SEGMENTS } from "@/lib/segments";
import { SearchResults } from "@/components/SearchResults";
import { getTx } from "@/lib/tx";
import { SegmentGuide, SegmentIntro, guideMeta } from "@/components/SegmentGuide";

type P = { params: Promise<{ city: string }>; searchParams: Promise<Record<string, string | string[] | undefined>> };

export async function generateMetadata({ params }: P): Promise<Metadata> {
  const { city: slug } = await params;
  const city = await getCity(slug);
  if (!city) return {};
  const n = await inventoryCount(slug, {});
  const m = guideMeta("city", city.name);
  return landingMetadata(`/${slug}`, m.title, m.description, n, true);
}

export default async function CityPage({ params, searchParams }: P) {
  const { city: slug } = await params;
  const city = await getCity(slug);
  if (!city) notFound();
  const { t, name, hi } = await getTx();
  return (
    <div className="container-page py-6">
      <Breadcrumbs items={[{ name: t("Home", "होम"), href: "/" }, { name: name(city), href: `/${slug}` }]} />
      <h1 className="text-2xl font-bold sm:text-3xl">{hi ? `${name(city)} में किराये की जगहें` : `Rentals in ${city.name}`}</h1>
      <SegmentIntro kind="city" city={slug} cityName={name(city)} t={t} />
      <div className="mt-3 mb-6 flex flex-wrap gap-2">
        {Object.entries(SEGMENTS).filter(([k]) => k !== "property-for-rent").map(([k, s]) => (
          <Link key={k} href={`/${slug}/${k}`} className="chip px-3 py-1.5 hover:bg-brand-50 hover:text-brand-700">{hi ? s.titleHi : s.title}</Link>
        ))}
      </div>
      <SearchResults city={city} sp={await searchParams} preset={{}} basePath={`/${slug}`} />
      <SegmentGuide kind="city" city={slug} cityName={name(city)} path={`/${slug}`} t={t} />
    </div>
  );
}
