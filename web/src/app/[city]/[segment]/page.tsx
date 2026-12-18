import type { Metadata } from "next";
import { SEO_MIN_LISTINGS } from "@/lib/config";
import { Breadcrumbs, inventoryCount, landingMetadata, seoOverride } from "@/lib/seo-page";
import { resolveLanding } from "@/lib/landing";
import { SearchResults } from "@/components/SearchResults";
import { getTx } from "@/lib/tx";
import { SegmentGuide, SegmentIntro, guideMeta, hasGuide } from "@/components/SegmentGuide";

type P = { params: Promise<{ city: string; segment: string }>; searchParams: Promise<Record<string, string | string[] | undefined>> };

export async function generateMetadata({ params }: P): Promise<Metadata> {
  const { city, segment } = await params;
  const l = await resolveLanding(city, segment);
  const filters = { ...l.segment.filters, ...(l.locality ? { locality: [l.locality.slug] } : {}) };
  const n = await inventoryCount(city, filters);
  const h1 = l.segment.h1(l.city.name, l.locality ? l.where : undefined);
  if (!l.locality && hasGuide(segment)) {
    const m = guideMeta(segment, l.city.name);
    return landingMetadata(l.path, m.title, m.description, n, true);
  }
  const lead = n >= SEO_MIN_LISTINGS ? `${n} listings: ${h1}.` : `${h1}.`;
  return landingMetadata(l.path, h1, `${lead} Compare rent, photos and amenities, and talk to owners directly. No brokerage.`, n);
}

export default async function SegmentPage({ params, searchParams }: P) {
  const { city, segment } = await params;
  const l = await resolveLanding(city, segment);
  const preset: Record<string, string | string[]> = { ...l.segment.filters, ...(l.locality ? { locality: [l.locality.slug] } : {}) };
  const override = await seoOverride(l.path);
  const { t, name, hi } = await getTx();
  const guide = !l.locality && hasGuide(segment) ? segment : null;
  const crumbs = [{ name: t("Home", "होम"), href: "/" }, { name: name(l.city), href: `/${city}` }, { name: l.locality ? name(l.locality) : hi ? l.segment.titleHi : l.segment.title, href: l.path }];
  return (
    <div className="container-page py-6">
      <Breadcrumbs items={crumbs} />
      <h1 className="text-2xl font-bold sm:text-3xl">{hi ? l.segment.h1Hi(l.whereHi) : l.segment.h1(l.city.name, l.locality ? l.where : undefined)}</h1>
      {override?.intro_html ? <div className="prose mt-2 max-w-3xl text-sm text-ink-700" dangerouslySetInnerHTML={{ __html: override.intro_html }} /> : guide && <SegmentIntro kind={guide} city={l.city.slug} cityName={name(l.city)} t={t} />}
      <div className="mt-6"><SearchResults city={l.city} sp={await searchParams} preset={preset} basePath={l.path} locked={[...(l.locality ? ["locality"] : []), ...(l.segment.filters.category ? ["category"] : [])]} /></div>
      {guide && <SegmentGuide kind={guide} city={l.city.slug} cityName={name(l.city)} path={l.path} t={t} />}
    </div>
  );
}
