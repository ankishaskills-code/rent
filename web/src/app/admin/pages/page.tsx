import Link from "next/link";
import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import { PageHeader } from "@/components/dash/Shell";
import { QuickForm } from "@/components/admin/QuickForm";

type P = { id: number; slug: string; title: string; is_published: boolean; updated_at: string };

export default async function AdminPages() {
  await requireStaff("pages.manage");
  const r = await apiGet<{ data: P[] }>("admin/pages", { auth: true });
  const missing = ["about", "terms", "privacy", "safety", "contact", "refund"].filter((s) => !r.data.some((p) => p.slug === s));
  return (
    <>
      <PageHeader title="CMS pages" sub="Footer links point to /info/about, /info/terms, /info/privacy, /info/safety and /info/contact." />
      {missing.length > 0 && <p className="mb-4 rounded-lg bg-accent-500/10 p-3 text-sm">Not created yet: {missing.join(", ")} — these footer links show “not found” until you add them. Have your legal pages reviewed by a lawyer.</p>}
      <ul className="card mb-6 divide-y divide-ink-100">
        {r.data.map((p) => <li key={p.id} className="flex items-center justify-between p-3 text-sm"><span><Link href={`/admin/pages/${p.id}`} className="font-semibold text-brand-700 hover:underline">{p.title}</Link> <span className="text-ink-500">/info/{p.slug}</span></span><span className="text-xs text-ink-500">{p.is_published ? "Published" : "Draft"} · {relativeTime(p.updated_at)}</span></li>)}
      </ul>
      <section className="card p-5"><h2 className="mb-3 font-bold">New page</h2>
        <QuickForm path="admin/pages" done="Page created." fields={[
          { name: "slug", label: "Slug", required: true, placeholder: "about", defaultValue: missing[0] ?? "" }, { name: "title", label: "Title", required: true },
          { name: "body", label: "Content (HTML: p, h2, h3, ul, ol, li, a, strong, em, table)", type: "textarea", required: true },
          { name: "is_published", label: "Publish", type: "checkbox", defaultValue: true },
        ]} />
      </section>
    </>
  );
}
