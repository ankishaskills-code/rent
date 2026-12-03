import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { inr } from "@/lib/format";
import { PageHeader } from "@/components/dash/Shell";
import { QuickForm } from "@/components/admin/QuickForm";

type Plan = { id: number; code: string; name: string; price: number; duration_days: number; max_active_listings: number | null; max_photos: number; allow_video: boolean; is_active: boolean };

export default async function AdminPlans() {
  await requireStaff("plans.manage");
  const r = await apiGet<{ data: Plan[] }>("admin/plans", { auth: true });
  return (
    <>
      <PageHeader title="Plans & prices" sub="Prices are GST-exclusive. Changes apply to new purchases only." />
      <div className="grid gap-4 lg:grid-cols-2">
        {r.data.map((p) => (
          <section key={p.id} className="card p-5">
            <h2 className="font-bold">{p.name} <span className="text-sm font-normal text-ink-500">({p.code}) · now {inr(p.price)}</span></h2>
            <div className="mt-3"><QuickForm path={`admin/plans/${p.id}`} method="PATCH" reset={false} fields={[
              { name: "price", label: "Price", type: "rupees", defaultValue: String(p.price / 100) },
              { name: "duration_days", label: "Duration (days)", type: "number", defaultValue: String(p.duration_days) },
              { name: "max_photos", label: "Max photos", type: "number", defaultValue: String(p.max_photos) },
              { name: "max_active_listings", label: "Max live listings (empty = n/a)", type: "number", defaultValue: p.max_active_listings?.toString() ?? "" },
              { name: "allow_video", label: "Video allowed", type: "checkbox", defaultValue: p.allow_video },
              { name: "is_active", label: "On sale", type: "checkbox", defaultValue: p.is_active },
            ]} /></div>
          </section>
        ))}
      </div>
    </>
  );
}
