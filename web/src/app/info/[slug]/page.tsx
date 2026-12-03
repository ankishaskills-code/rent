import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api";
import { dateIN } from "@/lib/format";

type Page = { slug: string; title: string; body: string; meta_title: string | null; meta_description: string | null; updated_at: string };
const load = (slug: string) => apiGetOrNull<{ data: Page }>(`pages/${slug}`, { revalidate: 600 });

export async function generateMetadata({ params }: { params: Promise<{ slug: string }> }): Promise<Metadata> {
  const r = await load((await params).slug);
  return r ? { title: r.data.meta_title ?? r.data.title, description: r.data.meta_description ?? undefined } : { title: "Page not found" };
}

/** CMS pages edited in the admin panel. HTML is sanitised server-side by the API before storage. */
export default async function InfoPage({ params }: { params: Promise<{ slug: string }> }) {
  const r = await load((await params).slug);
  if (!r) notFound();
  return (
    <article className="container-page max-w-3xl py-10">
      <h1 className="text-3xl font-bold">{r.data.title}</h1>
      <p className="mt-1 text-sm text-ink-500">Last updated {dateIN(r.data.updated_at)}</p>
      <div className="cms mt-6 space-y-4 leading-relaxed text-ink-700 [&_a]:text-brand-700 [&_a]:underline [&_h2]:mt-6 [&_h2]:text-xl [&_h2]:font-bold [&_h2]:text-ink-900 [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc"
        dangerouslySetInnerHTML={{ __html: r.data.body }} />
    </article>
  );
}
