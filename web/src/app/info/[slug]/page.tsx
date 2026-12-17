import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api";
import { dateIN } from "@/lib/format";
import { BRAND, SITE_URL } from "@/lib/config";
import { getTx } from "@/lib/tx";

type Page = { slug: string; title: string; body: string; meta_title: string | null; meta_description: string | null; updated_at: string };
const load = (slug: string) => apiGetOrNull<{ data: Page }>(`pages/${slug}`, { revalidate: 600 });

export async function generateMetadata({ params }: { params: Promise<{ slug: string }> }): Promise<Metadata> {
  const r = await load((await params).slug);
  if (!r) return { title: "Page not found", robots: { index: false } };
  const p = r.data;
  const title = p.meta_title ?? p.title;
  return {
    // meta_title is already a full title ("… – RentMyGhar"), so skip the site-wide template.
    title: p.meta_title ? { absolute: p.meta_title } : p.title,
    description: p.meta_description ?? undefined,
    alternates: { canonical: `/info/${p.slug}` },
    openGraph: { title, description: p.meta_description ?? undefined, url: `/info/${p.slug}`, type: "article" },
  };
}

/** CMS pages edited in the admin panel. HTML is sanitised server-side by the API before storage. */
export default async function InfoPage({ params }: { params: Promise<{ slug: string }> }) {
  const r = await load((await params).slug);
  if (!r) notFound();
  const { t } = await getTx();
  const p = r.data;
  const ld = {
    "@context": "https://schema.org",
    "@graph": [
      { "@type": p.slug === "about" ? "AboutPage" : "WebPage", name: p.title, url: `${SITE_URL}/info/${p.slug}`, dateModified: p.updated_at, description: p.meta_description ?? undefined, publisher: { "@type": "Organization", name: BRAND, url: SITE_URL } },
      { "@type": "BreadcrumbList", itemListElement: [
        { "@type": "ListItem", position: 1, name: BRAND, item: SITE_URL },
        { "@type": "ListItem", position: 2, name: p.title, item: `${SITE_URL}/info/${p.slug}` },
      ] },
    ],
  };
  return (
    <article className="container-page max-w-3xl py-10">
      <nav aria-label="Breadcrumb" className="text-sm text-ink-500"><Link href="/" className="hover:text-brand-700">{t("Home", "होम")}</Link> / <span>{p.title}</span></nav>
      <h1 className="mt-2 text-3xl font-bold">{p.title}</h1>
      <p className="mt-1 text-sm text-ink-500">{t("Last updated", "आख़िरी बदलाव")} {dateIN(p.updated_at)}</p>
      <div className="cms mt-6 space-y-4 leading-relaxed text-ink-700 [&_a]:text-brand-700 [&_a]:underline [&_h2]:mt-6 [&_h2]:text-xl [&_h2]:font-bold [&_h2]:text-ink-900 [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc [&_p[lang=hi]]:rounded-lg [&_p[lang=hi]]:bg-brand-50 [&_p[lang=hi]]:p-4 [&_p[lang=hi]]:text-ink-900"
        dangerouslySetInnerHTML={{ __html: p.body }} />
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(ld).replace(/</g, "\\u003c") }} />
    </article>
  );
}
