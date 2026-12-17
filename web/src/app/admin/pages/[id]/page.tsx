import { notFound } from "next/navigation";
import { requireStaff } from "@/lib/admin";
import { apiGetOrNull } from "@/lib/api";
import { PageHeader } from "@/components/dash/Shell";
import { QuickForm } from "@/components/admin/QuickForm";

type P = { id: number; slug: string; title: string; body: string; meta_title: string | null; meta_description: string | null; is_published: boolean;
  title_hi: string | null; body_hi: string | null; meta_title_hi: string | null; meta_description_hi: string | null };

export default async function EditPage({ params }: { params: Promise<{ id: string }> }) {
  await requireStaff("pages.manage");
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();
  const r = await apiGetOrNull<{ data: P }>(`admin/pages/${id}`, { auth: true });
  if (!r) notFound();
  const p = r.data;
  return (
    <>
      <PageHeader title={`Edit: ${p.title}`} sub={`/info/${p.slug} · scripts, styles and event handlers are stripped automatically`} action={<a href={`/info/${p.slug}`} target="_blank" className="btn-outline" rel="noreferrer">View</a>} />
      <section className="card p-5"><QuickForm path={`admin/pages/${p.id}`} method="PATCH" reset={false} fields={[
        { name: "title", label: "Title", defaultValue: p.title, required: true }, { name: "meta_title", label: "SEO title", defaultValue: p.meta_title ?? "" },
        { name: "meta_description", label: "SEO description", defaultValue: p.meta_description ?? "", full: true },
        { name: "body", label: "Content (HTML)", type: "textarea", defaultValue: p.body, required: true },
        { name: "title_hi", label: "Hindi title", defaultValue: p.title_hi ?? "" }, { name: "meta_title_hi", label: "Hindi SEO title", defaultValue: p.meta_title_hi ?? "" },
        { name: "meta_description_hi", label: "Hindi SEO description", defaultValue: p.meta_description_hi ?? "", full: true },
        { name: "body_hi", label: "Hindi content (HTML) — shown when the site is in Hindi", type: "textarea", defaultValue: p.body_hi ?? "" },
        { name: "is_published", label: "Published", type: "checkbox", defaultValue: p.is_published },
      ]} /></section>
    </>
  );
}
