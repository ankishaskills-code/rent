import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { PageHeader } from "@/components/dash/Shell";
import { QuickForm } from "@/components/admin/QuickForm";

type S = { id: number; path: string; title: string; description: string | null; noindex: boolean };

export default async function AdminSeo() {
  await requireStaff("seo.manage");
  const r = await apiGet<{ data: { data: S[] } }>("admin/seo", { auth: true });
  return (
    <>
      <PageHeader title="SEO overrides" sub="Optional custom title/description/intro for landing pages. Pages with fewer than 3 live listings stay noindex automatically." />
      {r.data.data.length > 0 && <ul className="card mb-6 divide-y divide-ink-100 text-sm">{r.data.data.map((s) => <li key={s.id} className="p-3"><span className="font-mono text-xs text-brand-700">{s.path}</span><p className="font-semibold">{s.title}</p>{s.description && <p className="text-ink-500">{s.description}</p>}{s.noindex && <span className="chip">noindex</span>}</li>)}</ul>}
      <section className="card p-5"><h2 className="mb-3 font-bold">Add / update a page</h2>
        <QuickForm path="admin/seo" method="PUT" done="Saved." fields={[
          { name: "path", label: "Path", required: true, placeholder: "/lakhimpur-kheri/pg-for-girls" }, { name: "title", label: "Title (≤ 70)", required: true },
          { name: "description", label: "Description (≤ 300)", full: true }, { name: "intro_html", label: "Intro paragraph (HTML, optional)", type: "textarea" },
          { name: "noindex", label: "Hide from search engines", type: "checkbox" },
        ]} />
      </section>
    </>
  );
}
