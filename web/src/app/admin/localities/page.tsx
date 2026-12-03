import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { getCities } from "@/lib/catalog";
import { Action } from "@/components/dash/Action";
import { EmptyState, PageHeader } from "@/components/dash/Shell";
import { QuickForm } from "@/components/admin/QuickForm";
import { Tabs } from "@/components/admin/Tabs";
import { MergeLocality } from "@/components/admin/MergeLocality";

type L = { id: number; city_id: number; name: string; name_hi: string | null; slug: string; pincode: string | null; is_active: boolean; is_popular: boolean; source: string; city: { id: number; name: string }; properties_count: number };

export default async function AdminLocalities({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  await requireStaff("locations.manage");
  const { status = "pending" } = await searchParams;
  const [list, active, cities] = await Promise.all([
    apiGet<{ data: { data: L[] } }>("admin/localities", { auth: true, searchParams: { status } }),
    apiGet<{ data: { data: L[] } }>("admin/localities", { auth: true, searchParams: { status: "active" } }),
    getCities(),
  ]);
  const options = active.data.data.map((l) => ({ id: l.id, name: `${l.name} (${l.city.name})` }));
  return (
    <>
      <PageHeader title="Cities & localities" sub="Approve mohallas suggested by owners, or merge misspellings into the right one." />
      <Tabs items={[["pending", "Owner suggestions"], ["active", "Active"], ["inactive", "Inactive"]]} current={status} />
      {list.data.data.length === 0 ? <EmptyState icon="pin" title="Nothing here" /> : (
        <ul className="card divide-y divide-ink-100">
          {list.data.data.map((l) => (
            <li key={l.id} className="flex flex-wrap items-center gap-3 p-3 text-sm">
              <div className="min-w-40 flex-1"><p className="font-semibold">{l.name}{l.name_hi && <span className="font-normal text-ink-500"> · {l.name_hi}</span>}</p><p className="text-xs text-ink-500">{l.city.name} · {l.properties_count} listing(s){l.is_popular ? " · popular" : ""}{l.source === "user" ? " · suggested by owner" : ""}</p></div>
              {status === "pending" && <><Action path={`admin/localities/${l.id}/approve`} label="Approve" className="btn-primary px-3 py-1.5 text-xs" /><MergeLocality id={l.id} options={options} /></>}
              {status === "active" && <><Action path={`admin/localities/${l.id}`} method="PATCH" body={{ is_popular: !l.is_popular }} label={l.is_popular ? "Unmark popular" : "Mark popular"} /><Action path={`admin/localities/${l.id}`} method="PATCH" body={{ is_active: false }} label="Deactivate" className="btn-ghost px-3 py-1.5 text-xs text-red-700" /></>}
              {status === "inactive" && <Action path={`admin/localities/${l.id}`} method="PATCH" body={{ is_active: true }} label="Activate" />}
            </li>
          ))}
        </ul>
      )}
      <div className="mt-6 grid gap-6 lg:grid-cols-2">
        <section className="card p-5"><h2 className="mb-3 font-bold">Add a locality</h2>
          <QuickForm path="admin/localities" done="Locality added." fields={[
            { name: "city_id", label: "City", type: "select", required: true, defaultValue: String(cities[0]?.id ?? ""), options: cities.map((c) => [String(c.id), c.name]) },
            { name: "name", label: "Name", required: true }, { name: "name_hi", label: "Hindi name" }, { name: "pincode", label: "Pincode" },
            { name: "is_popular", label: "Popular", type: "checkbox" },
          ]} />
        </section>
        <section className="card p-5"><h2 className="mb-3 font-bold">Add a city</h2>
          <p className="mb-3 text-sm text-ink-500">Launched cities: {cities.filter((c) => c.is_launched).map((c) => c.name).join(", ")}</p>
          <QuickForm path="admin/cities" done="City added." fields={[
            { name: "name", label: "City", required: true }, { name: "state", label: "State", required: true, defaultValue: "Uttar Pradesh" },
            { name: "name_hi", label: "Hindi name" }, { name: "is_launched", label: "Launch now (show on the website)", type: "checkbox" },
          ]} />
        </section>
      </div>
    </>
  );
}
