import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { Action } from "@/components/dash/Action";
import { PageHeader } from "@/components/dash/Shell";
import { QuickForm } from "@/components/admin/QuickForm";

type B = { id: number; title: string; image_url: string; link_url: string | null; placement: string; is_active: boolean };

export default async function AdminBanners() {
  await requireStaff("banners.manage");
  const r = await apiGet<{ data: B[] }>("admin/banners", { auth: true });
  return (
    <>
      <PageHeader title="Banners" sub="Homepage shows up to two active banners (3:1 images work best)." />
      <div className="mb-6 grid gap-4 sm:grid-cols-2">
        {r.data.map((b) => (
          <div key={b.id} className="card overflow-hidden">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src={b.image_url} alt={b.title} className="aspect-[3/1] w-full object-cover" />
            <div className="flex items-center justify-between gap-2 p-3 text-sm"><span><strong>{b.title}</strong> · {b.placement}{b.link_url ? ` → ${b.link_url}` : ""}</span>
              <span className="flex gap-1"><Action path={`admin/banners/${b.id}`} body={{ is_active: !b.is_active }} label={b.is_active ? "Hide" : "Show"} /><Action path={`admin/banners/${b.id}`} method="DELETE" label="Delete" confirm="Delete banner?" className="btn-ghost px-2 py-1 text-xs text-red-700" /></span></div>
          </div>
        ))}
      </div>
      <section className="card p-5"><h2 className="mb-3 font-bold">Upload banner</h2>
        <QuickForm path="admin/banners" done="Banner uploaded." fields={[
          { name: "title", label: "Title (alt text)", required: true }, { name: "image", label: "Image (JPG/PNG/WebP, max 4 MB)", type: "file", required: true },
          { name: "link_url", label: "Link (/path or https://…)" },
          { name: "placement", label: "Placement", type: "select", defaultValue: "home", options: [["home", "Website home"], ["search", "Search"], ["app_home", "App home"]] },
          { name: "ends_at", label: "Show until", type: "date" },
        ]} />
      </section>
    </>
  );
}
