import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { dateIN, inr } from "@/lib/format";
import { Action } from "@/components/dash/Action";
import { PageHeader } from "@/components/dash/Shell";
import { QuickForm } from "@/components/admin/QuickForm";

type C = { id: number; code: string; type: string; value: number; max_discount: number | null; plan_codes: string[] | null; max_uses: number | null; per_user_limit: number; used_count: number; valid_until: string | null; is_active: boolean };

export default async function AdminCoupons() {
  await requireStaff("coupons.manage");
  const r = await apiGet<{ data: C[] }>("admin/coupons", { auth: true });
  return (
    <>
      <PageHeader title="Coupons" />
      <section className="card mb-6 p-5"><h2 className="mb-3 font-bold">Create coupon</h2>
        <QuickForm path="admin/coupons" done="Coupon created." fields={[
          { name: "code", label: "Code", required: true, placeholder: "DIWALI20" },
          { name: "type", label: "Type", type: "select", defaultValue: "percent", options: [["percent", "Percent off"], ["flat", "Flat ₹ off (enter paise in value)"]] },
          { name: "value", label: "Value (percent, or paise for flat)", type: "number", required: true },
          { name: "max_uses", label: "Total uses (empty = unlimited)", type: "number" },
          { name: "per_user_limit", label: "Uses per user", type: "number", defaultValue: "1" },
          { name: "valid_until", label: "Valid until", type: "date" },
          { name: "plan_codes", label: "Only for plans (none = all)", type: "multiselect", options: [["premium_listing", "Premium"], ["featured_listing", "Featured"], ["business", "Business"]] },
        ]} />
      </section>
      <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="Table"><table className="card w-full min-w-[640px] text-sm">
        <thead className="bg-ink-100 text-left text-xs uppercase text-ink-700"><tr><th className="p-3">Code</th><th className="p-3">Discount</th><th className="p-3">Plans</th><th className="p-3">Used</th><th className="p-3">Valid until</th><th className="p-3"></th></tr></thead>
        <tbody>{r.data.map((c) => (
          <tr key={c.id} className="border-t border-ink-100">
            <td className="p-3 font-mono font-semibold">{c.code}{!c.is_active && <span className="ml-1 text-xs text-red-700">(off)</span>}</td>
            <td className="p-3">{c.type === "percent" ? `${c.value}%` : inr(c.value)}</td>
            <td className="p-3">{c.plan_codes?.join(", ") ?? "All"}</td>
            <td className="p-3">{c.used_count}{c.max_uses ? ` / ${c.max_uses}` : ""}</td>
            <td className="p-3">{c.valid_until ? dateIN(c.valid_until) : "—"}</td>
            <td className="p-3"><Action path={`admin/coupons/${c.id}`} method="PATCH" body={{ is_active: !c.is_active }} label={c.is_active ? "Disable" : "Enable"} /></td>
          </tr>
        ))}</tbody>
      </table></div>
    </>
  );
}
