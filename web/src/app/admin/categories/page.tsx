import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { Action } from "@/components/dash/Action";
import { PageHeader } from "@/components/dash/Shell";
import { QuickForm } from "@/components/admin/QuickForm";

type Cat = { id: number; name: string; name_hi: string | null; slug: string; group: string; is_active: boolean; listings_count?: number; children: Cat[] };
type Am = { id: number; name: string; group: string; is_active: boolean };

export default async function AdminCategories() {
  const { can } = await requireStaff("categories.manage");
  const [cats, ams] = await Promise.all([apiGet<{ data: Cat[] }>("admin/categories", { auth: true }), can("amenities.manage") ? apiGet<{ data: Am[] }>("admin/amenities", { auth: true }) : Promise.resolve({ data: [] as Am[] })]);
  return (
    <>
      <PageHeader title="Categories & amenities" sub="Categories in use can be deactivated, not deleted." />
      <div className="grid gap-4 md:grid-cols-2">
        {cats.data.map((g) => (
          <section key={g.id} className="card p-4">
            <h2 className="font-bold">{g.name} <span className="text-xs font-normal text-ink-500">{g.listings_count} listings</span></h2>
            <ul className="mt-2 space-y-1 text-sm">
              {g.children.map((c) => (
                <li key={c.id} className="flex items-center justify-between gap-2"><span className={c.is_active ? "" : "text-ink-500 line-through"}>{c.name}{c.name_hi ? ` · ${c.name_hi}` : ""}</span>
                  <Action path={`admin/categories/${c.id}`} method="PATCH" body={{ is_active: !c.is_active }} label={c.is_active ? "Deactivate" : "Activate"} className="btn-ghost px-2 py-1 text-xs" /></li>
              ))}
            </ul>
          </section>
        ))}
      </div>
      <section className="card mt-6 p-5"><h2 className="mb-3 font-bold">Add a sub-category</h2>
        <QuickForm path="admin/categories" done="Category added." fields={[
          { name: "parent_id", label: "Under", type: "select", defaultValue: String(cats.data[0]?.id ?? ""), options: cats.data.map((g) => [String(g.id), g.name]) },
          { name: "name", label: "Name", required: true, placeholder: "e.g. Senior Citizen PG" }, { name: "name_hi", label: "Hindi name" },
        ]} />
      </section>
      {can("amenities.manage") && (
        <section className="card mt-6 p-5"><h2 className="mb-3 font-bold">Amenities</h2>
          <div className="mb-4 flex flex-wrap gap-1.5">{ams.data.map((a) => <span key={a.id} className={`chip ${a.is_active ? "" : "line-through opacity-60"}`}>{a.name}</span>)}</div>
          <QuickForm path="admin/amenities" done="Amenity added." fields={[
            { name: "name", label: "New amenity", required: true },
            { name: "group", label: "Group", type: "select", defaultValue: "general", options: [["general", "General"], ["room", "Room"], ["kitchen", "Kitchen"], ["building", "Building"], ["safety", "Safety"]] },
          ]} />
        </section>
      )}
    </>
  );
}
