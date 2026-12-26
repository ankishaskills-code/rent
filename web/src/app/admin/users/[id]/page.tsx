import { notFound } from "next/navigation";
import { requireStaff } from "@/lib/admin";
import { apiGetOrNull } from "@/lib/api";
import { dateIN } from "@/lib/format";
import { Action } from "@/components/dash/Action";
import { PageHeader, Stat, StatusBadge } from "@/components/dash/Shell";
import Link from "next/link";
import { QuickForm } from "@/components/admin/QuickForm";
import { WA_LABEL, waMessage } from "@/lib/wa-message";
import { WaButton } from "@/components/admin/WaButton";

type U = { id: number; name: string | null; phone: string; email: string | null; status: string; profile_hidden?: boolean; suspension_reason: string | null; roles: string[]; roommate?: boolean; listings_count?: number; drafts_count?: number; created_at: string; last_login_at: string | null;
  same_phone: { id: number; name: string | null; phone: string; status: string; created_at: string }[];
  owner_profile: { type: string; business_name: string | null; verification_status: string } | null; drafts?: { id: string; title: string; updated_at: string }[]; counts: { properties: number; active_properties: number; enquiries_sent: number; reports_against: number } };

export default async function AdminUser({ params }: { params: Promise<{ id: string }> }) {
  const { me, can } = await requireStaff("users.view");
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();
  const r = await apiGetOrNull<{ data: U }>(`admin/users/${id}`, { auth: true });
  if (!r) notFound();
  const u = r.data;
  return (
    <>
      <PageHeader title={u.name ?? `User #${u.id}`} sub={`+${u.phone}${u.email ? ` · ${u.email}` : ""} · joined ${dateIN(u.created_at)}`} />
      <div className="mb-4 flex flex-wrap items-center gap-2"><StatusBadge status={u.status} />{u.profile_hidden && <span className="chip bg-amber-100 text-amber-900">hidden by user</span>}{u.roles.map((x) => <span key={x} className="chip">{x}</span>)}{u.owner_profile && <span className="chip">verification: {u.owner_profile.verification_status}</span>}</div>
      {u.same_phone.length > 0 && (
        <section className="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm">
          <p className="font-bold text-amber-900">📱 Same phone: {u.same_phone.length} other account{u.same_phone.length === 1 ? "" : "s"} used this phone</p>
          <p className="mt-1 text-amber-900">Free listings are already counted together for these accounts. Family members can share a phone, so check before suspending.</p>
          <ul className="mt-2 space-y-1">
            {u.same_phone.map((o) => (
              <li key={o.id} className="flex flex-wrap items-center gap-2">
                <Link href={`/admin/users/${o.id}`} className="font-semibold text-brand-700 hover:underline">{o.name ?? `User #${o.id}`}</Link>
                <span className="text-ink-700">+{o.phone}</span><StatusBadge status={o.status} /><span className="text-xs text-ink-500">joined {dateIN(o.created_at)}</span>
              </li>
            ))}
          </ul>
        </section>
      )}
      {u.suspension_reason && <p className="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">Suspended: {u.suspension_reason}</p>}
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        <Stat label="Listings" value={u.counts.properties} href={`/admin/listings?q=`} /><Stat label="Live listings" value={u.counts.active_properties} />
        <Stat label="Enquiries sent" value={u.counts.enquiries_sent} /><Stat label="Reports against" value={u.counts.reports_against} />
      </div>
      {(() => {
        const m = waMessage(u);
        return m ? (
          <section className="card mt-6 flex flex-wrap items-center justify-between gap-3 p-5">
            <div>
              <h2 className="font-bold">Message on WhatsApp</h2>
              <p className="text-sm text-ink-500">A Hindi message written for: <strong>{WA_LABEL[m.kind]}</strong>. On a phone it opens the chat in the WhatsApp app. On a computer tap “Continue to chat”, then WhatsApp Desktop or “use WhatsApp Web”. Check the message and tap Send.</p>
            </div>
            <WaButton phone={m.phone} text={m.text} className="btn bg-[#25D366] text-white hover:opacity-90" />
          </section>
        ) : null;
      })()}
      {can("listings.manage") && u.status === "active" && u.roles.some((x) => ["owner", "pg_owner", "agent"].includes(x)) && (
        <section className="card mt-6 p-5">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 className="font-bold">Post a listing for this owner</h2>
              <p className="text-sm text-ink-500">Use the photos and details they sent on WhatsApp. The listing belongs to them; after you submit it, only they can edit it.</p>
            </div>
            <Link href={`/admin/users/${u.id}/listing/new`} className="btn-primary">+ Post listing</Link>
          </div>
          {(u.drafts?.length ?? 0) > 0 && (
            <ul className="mt-3 divide-y divide-ink-100 border-t border-ink-100 text-sm">
              {u.drafts!.map((d) => (
                <li key={d.id} className="flex items-center justify-between gap-3 py-2">
                  <span><span className="chip mr-2 bg-amber-100 text-amber-900">draft</span>{d.title}<span className="ml-2 text-xs text-ink-500">{dateIN(d.updated_at)}</span></span>
                  <Link href={`/admin/users/${u.id}/listing/${d.id}`} className="font-semibold text-brand-700 hover:underline">Continue</Link>
                </li>
              ))}
            </ul>
          )}
        </section>
      )}
      {u.id !== me.id && can("users.suspend") && (
        <div className="card mt-6 flex flex-wrap gap-2 p-5">
          {u.status === "suspended"
            ? <Action path={`admin/users/${u.id}/unsuspend`} label="Unsuspend" className="btn-primary" />
            : <Action path={`admin/users/${u.id}/suspend`} label="Suspend…" prompt={{ field: "reason", question: "Reason for suspension (kept in the audit log)", min: 5 }} className="btn bg-red-600 text-white hover:bg-red-700" />}
          {me.roles.includes("super_admin") && <Action path={`admin/users/${u.id}`} method="DELETE" label="Anonymise & delete" confirm="Permanently anonymise this account? This cannot be undone." className="btn-ghost text-red-700" />}
        </div>
      )}
      {can("roles.manage") && u.id !== me.id && (
        <section className="card mt-6 p-5">
          <h2 className="mb-3 font-bold">Roles</h2>
          <QuickForm path={`admin/users/${u.id}/roles`} method="PUT" reset={false} done="Roles updated. The user must log in again."
            fields={[{ name: "roles", label: "Roles", type: "multiselect", defaultValue: u.roles, options: ["tenant", "owner", "pg_owner", "agent", "admin", "super_admin"].map((x) => [x, x]) }]} />
        </section>
      )}
    </>
  );
}
