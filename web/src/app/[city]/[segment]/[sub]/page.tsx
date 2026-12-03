import type { Metadata } from "next";
import { Breadcrumbs, inventoryCount, landingMetadata } from "@/lib/seo-page";
import { resolveLanding } from "@/lib/landing";
import { SearchResults } from "@/components/SearchResults";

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
  return (
    <div className="container-page py-6">
      <Breadcrumbs items={[{ name: "Home", href: "/" }, { name: l.city.name, href: `/${city}` }, { name: l.locality!.name, href: `/${city}/${segment}` }, { name: l.segment.title, href: l.path }]} />
      <h1 className="text-2xl font-bold sm:text-3xl">{l.segment.h1(l.city.name, l.where)}</h1>
      <div className="mt-6"><SearchResults city={l.city} sp={await searchParams} preset={{ ...l.segment.filters, locality: [l.locality!.slug] }} basePath={l.path} locked={["locality", "category"]} /></div>
    </div>
  );
}
