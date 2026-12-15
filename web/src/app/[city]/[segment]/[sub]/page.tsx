import type { Metadata } from "next";
import { Breadcrumbs, inventoryCount, landingMetadata } from "@/lib/seo-page";
import { resolveLanding } from "@/lib/landing";
import { SearchResults } from "@/components/SearchResults";
import { getTx } from "@/lib/tx";

type P = { params: Promise<{ city: string; segment: string; sub: string }>; searchParams: Promise<Record<string, string | string[] | undefined>> };

/** e.g. /lakhimpur-kheri/kashi-nagar/2-bhk */
export async function generateMetadata({ params }: P): Promise<Metadata> {
  const { city, segment, sub } = await params;
  const l = await resolveLanding(city, segment, sub);
  const n = await inventoryCount(city, { ...l.segment.filters, locality: [l.locality!.slug] });
  const h1 = l.segment.h1(l.city.name, l.where);
  return landingMetadata(l.path, h1, `${n} listings — ${h1.toLowerCase()}. Verified owners, no brokerage.`, n);
}

export default async function LocalitySegmentPage({ params, searchParams }: P) {
  const { city, segment, sub } = await params;
  const l = await resolveLanding(city, segment, sub);
  const { t, name, hi } = await getTx();
  return (
    <div className="container-page py-6">
      <Breadcrumbs items={[{ name: t("Home", "होम"), href: "/" }, { name: name(l.city), href: `/${city}` }, { name: name(l.locality), href: `/${city}/${segment}` }, { name: hi ? l.segment.titleHi : l.segment.title, href: l.path }]} />
      <h1 className="text-2xl font-bold sm:text-3xl">{hi ? l.segment.h1Hi(l.whereHi) : l.segment.h1(l.city.name, l.where)}</h1>
      <div className="mt-6"><SearchResults city={l.city} sp={await searchParams} preset={{ ...l.segment.filters, locality: [l.locality!.slug] }} basePath={l.path} locked={["locality", "category"]} /></div>
    </div>
  );
}
