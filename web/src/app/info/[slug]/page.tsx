import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api";
import { dateIN } from "@/lib/format";
import { BRAND, OG_IMAGE, SITE_URL } from "@/lib/config";
import { getTx } from "@/lib/tx";

type Page = {
  slug: string; title: string; body: string; meta_title: string | null; meta_description: string | null; updated_at: string;
  title_hi: string | null; body_hi: string | null; meta_title_hi: string | null; meta_description_hi: string | null;
};

/** The whole page in the visitor's language; Hindi falls back to English only if no Hindi version exists. */
function inLanguage(p: Page, hi: boolean) {
  if (hi && p.title_hi && p.body_hi) {
    return { title: p.title_hi, body: p.body_hi, metaTitle: p.meta_title_hi, metaDescription: p.meta_description_hi, hi: true };
  }
  return { title: p.title, body: p.body, metaTitle: p.meta_title, metaDescription: p.meta_description, hi: false };
}
const load = (slug: string) => apiGetOrNull<{ data: Page }>(`pages/${slug}`, { revalidate: 600 });

export async function generateMetadata({ params }: { params: Promise<{ slug: string }> }): Promise<Metadata> {
  const r = await load((await params).slug);
  if (!r) return { title: "Page not found", robots: { index: false } };
  const p = r.data;
  const v = inLanguage(p, (await getTx()).hi);
  const title = v.metaTitle ?? v.title;
  return {
    // The SEO title is already a full title ("… – RentMyGhar"), so skip the site-wide template.
    title: v.metaTitle ? { absolute: v.metaTitle } : v.title,
    description: v.metaDescription ?? undefined,
    alternates: { canonical: `/info/${p.slug}` },
    openGraph: { title, description: v.metaDescription ?? undefined, url: `/info/${p.slug}`, type: "article", images: [OG_IMAGE] },
  };
}

/** CMS pages edited in the admin panel. HTML is sanitised server-side by the API before storage. */
export default async function InfoPage({ params }: { params: Promise<{ slug: string }> }) {
  const r = await load((await params).slug);
  if (!r) notFound();
  const { t, hi } = await getTx();
  const p = r.data;
  const v = inLanguage(p, hi);
  const ld = {
    "@context": "https://schema.org",
    "@graph": [
      { "@type": p.slug === "about" ? "AboutPage" : "WebPage", name: v.title, url: `${SITE_URL}/info/${p.slug}`, inLanguage: v.hi ? "hi-IN" : "en-IN", dateModified: p.updated_at, description: v.metaDescription ?? undefined, publisher: { "@type": "Organization", name: BRAND, url: SITE_URL } },
      { "@type": "BreadcrumbList", itemListElement: [
        { "@type": "ListItem", position: 1, name: BRAND, item: SITE_URL },
        { "@type": "ListItem", position: 2, name: v.title, item: `${SITE_URL}/info/${p.slug}` },
      ] },
    ],
  };
  return (
    <article className="container-page max-w-3xl py-10">
      <nav aria-label="Breadcrumb" className="text-sm text-ink-500"><Link href="/" className="hover:text-brand-700">{t("Home", "होम")}</Link> / <span>{v.title}</span></nav>
      <h1 className="mt-2 text-3xl font-bold">{v.title}</h1>
      <p className="mt-1 text-sm text-ink-500">{t("Last updated", "आख़िरी बदलाव")}: {dateIN(p.updated_at, false, v.hi)}</p>
      <div className="cms mt-6 space-y-4 leading-relaxed text-ink-700 [&_a]:text-brand-700 [&_a]:underline [&_h2]:mt-6 [&_h2]:text-xl [&_h2]:font-bold [&_h2]:text-ink-900 [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc"
        lang={v.hi ? "hi" : "en"} dangerouslySetInnerHTML={{ __html: v.body }} />
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(ld).replace(/</g, "\\u003c") }} />
    </article>
  );
}
