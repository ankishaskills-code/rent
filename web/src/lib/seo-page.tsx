import "server-only";
import type { Metadata } from "next";
import Link from "next/link";
import { apiGet, apiGetOrNull } from "./api";
import { OG_IMAGE, SEO_MIN_LISTINGS, SITE_URL } from "./config";
import type { Paginated, PropertyCard } from "./types";

/** Live-inventory count for a preset — decides whether a landing page is indexable. */
export async function inventoryCount(city: string, filters: Record<string, string | string[]>): Promise<number> {
  const r = await apiGet<Paginated<PropertyCard>>("properties", { searchParams: { ...filters, city, per_page: "1" }, revalidate: 300 });
  return r.meta.total;
}

export async function seoOverride(path: string) {
  return (await apiGetOrNull<{ data: { title: string; description: string | null; canonical: string | null; intro_html: string | null; noindex: boolean } | null }>("seo", { searchParams: { path }, revalidate: 600 }))?.data ?? null;
}

/** `evergreen` pages carry their own guide + FAQ, so they are worth indexing even before listings pile up. */
export async function landingMetadata(path: string, title: string, description: string, count: number, evergreen = false): Promise<Metadata> {
  const o = await seoOverride(path);
  const indexable = (evergreen || count >= SEO_MIN_LISTINGS) && !o?.noindex;
  return {
    title: o?.title ?? title,
    description: o?.description ?? description,
    alternates: { canonical: o?.canonical ?? `${SITE_URL}${path}` },
    robots: indexable ? { index: true, follow: true } : { index: false, follow: true },
    openGraph: { title: o?.title ?? title, description: o?.description ?? description, url: `${SITE_URL}${path}`, images: [OG_IMAGE] },
  };
}

export function Breadcrumbs({ items }: { items: { name: string; href: string }[] }) {
  const ld = { "@context": "https://schema.org", "@type": "BreadcrumbList",
    itemListElement: items.map((it, i) => ({ "@type": "ListItem", position: i + 1, name: it.name, item: `${SITE_URL}${it.href}` })) };
  return (
    <>
      <nav aria-label="Breadcrumb" className="mb-3 text-sm text-ink-500">
        <ol className="flex flex-wrap items-center gap-1">
          {items.map((it, i) => (
            <li key={it.href} className="flex items-center gap-1">
              {i > 0 && <span aria-hidden>/</span>}
              {i === items.length - 1 ? <span aria-current="page" className="text-ink-700">{it.name}</span> : <Link href={it.href} className="hover:text-brand-700">{it.name}</Link>}
            </li>
          ))}
        </ol>
      </nav>
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(ld).replace(/</g, "\\u003c") }} />
    </>
  );
}
