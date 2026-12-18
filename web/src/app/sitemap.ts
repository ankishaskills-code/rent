import type { MetadataRoute } from "next";
import { apiGet } from "@/lib/api";
import { getCities, getLocalities } from "@/lib/catalog";
import { SEO_MIN_LISTINGS, SITE_URL } from "@/lib/config";
import { SEGMENTS } from "@/lib/segments";
import { hasGuide } from "@/components/SegmentGuide";
import { getAppInfo } from "@/lib/app-download";
import type { Paginated, PropertyCard } from "@/lib/types";

// Rendered on request (cached via fetch revalidation) so builds don't need a running API.
export const dynamic = "force-dynamic";

/** Only pages backed by real inventory are listed — no thin, empty locality pages. */
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const out: MetadataRoute.Sitemap = [{ url: SITE_URL, changeFrequency: "daily", priority: 1 }, { url: `${SITE_URL}/roommates`, priority: 0.7 }];
  for (const [path, priority] of [["/faq", 0.6], ["/info/about", 0.5], ["/contact", 0.5], ["/info/safety", 0.4], ["/info/terms", 0.3], ["/info/privacy", 0.3], ["/info/refund", 0.3]] as const) {
    out.push({ url: `${SITE_URL}${path}`, changeFrequency: "yearly", priority });
  }
  if (await getAppInfo()) out.push({ url: `${SITE_URL}/app`, changeFrequency: "monthly", priority: 0.6 });

  for (const city of (await getCities()).filter((c) => c.is_launched)) {
    // All live listings in the city (paged).
    const listings: PropertyCard[] = [];
    for (let page = 1; page <= 50; page++) {
      const r = await apiGet<Paginated<PropertyCard>>("properties", { searchParams: { city: city.slug, per_page: "50", page: String(page), sort: "latest" }, revalidate: 3600 });
      listings.push(...r.data);
      if (page >= r.meta.last_page) break;
    }
    out.push({ url: `${SITE_URL}/${city.slug}`, changeFrequency: "daily", priority: 0.9 });
    for (const p of listings) out.push({ url: `${SITE_URL}${p.url_path}`, lastModified: p.updated_at, changeFrequency: "weekly", priority: 0.6 });

    const count = (pred: (p: PropertyCard) => boolean) => listings.filter(pred).length;
    const inCat = (slugs: string) => (p: PropertyCard) => slugs.split(",").some((slug) => p.category.slug === slug || p.category.group === slug);
    for (const [seg, def] of Object.entries(SEGMENTS)) {
      const cat = def.filters.category;
      if (hasGuide(seg) || (cat ? count(inCat(cat)) : listings.length) >= SEO_MIN_LISTINGS) out.push({ url: `${SITE_URL}/${city.slug}/${seg}`, changeFrequency: "daily", priority: 0.8 });
    }
    for (const l of await getLocalities(city.slug)) {
      const here = listings.filter((p) => p.locality.slug === l.slug);
      if (here.length < SEO_MIN_LISTINGS) continue;
      out.push({ url: `${SITE_URL}/${city.slug}/${l.slug}`, changeFrequency: "daily", priority: 0.7 });
      const cats = new Map<string, number>();
      here.forEach((p) => cats.set(p.category.slug, (cats.get(p.category.slug) ?? 0) + 1));
      for (const [slug, n] of cats) if (n >= SEO_MIN_LISTINGS) out.push({ url: `${SITE_URL}/${city.slug}/${l.slug}/${slug}`, priority: 0.6 });
    }
  }
  return out;
}
