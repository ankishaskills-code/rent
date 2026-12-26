import Link from "next/link";
import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import { PageHeader, StatusBadge } from "@/components/dash/Shell";
import { Pager, Tabs } from "@/components/admin/Tabs";
import { WA_LABEL, waKind, waLink } from "@/lib/wa-message";

type U = { id: number; name: string | null; phone: string; email: string | null; status: string; roles: string[]; verification_status: string | null; last_login_at: string | null; created_at: string; same_phone_accounts?: number; listings_count?: number; drafts_count?: number; roommate?: boolean };

export default async function AdminUsers({ searchParams }: { searchParams: Promise<{ q?: string; role?: string; status?: string; page?: string; no_listings?: string }> }) {
  await requireStaff("users.view");
  const sp = await searchParams;
  const r = await apiGet<{ data: U[]; meta: { total: number; current_page: number; last_page: number } }>("admin/users", { auth: true, searchParams: { q: sp.q, role: sp.role, status: sp.status, page: sp.page, no_listings: sp.no_listings } });
  const idle = sp.no_listings === "1";
  return (
    <>
      <PageHeader title={idle ? "Owners without listings" : "Users"} sub={idle ? `${r.meta.total} owners, PG owners and dealers signed up but have not submitted a listing. Message them on WhatsApp — offer to post it for them.` : `${r.meta.total} users`} />
      <div className="mb-3 flex gap-2 text-sm">
        <Link href="/admin/users" className={`rounded-full px-3 py-1 font-semibold ${idle ? "bg-ink-100 text-ink-700" : "bg-brand-700 text-white"}`}>All users</Link>
        <Link href="/admin/users?no_listings=1" className={`rounded-full px-3 py-1 font-semibold ${idle ? "bg-brand-700 text-white" : "bg-ink-100 text-ink-700"}`}>Owners without listings</Link>
      </div>
      {!idle && <form className="mb-3 flex flex-wrap gap-2">
        <input name="q" aria-label="Search users" defaultValue={sp.q} className="input max-w-xs" placeholder="Name, email or phone" />
        <select name="role" aria-label="Filter by role" defaultValue={sp.role ?? ""} className="input w-auto"><option value="">All roles</option>{["tenant", "owner", "pg_owner", "agent", "admin", "super_admin"].map((x) => <option key={x}>{x}</option>)}</select>
        <button className="btn-outline">Search</button>
      </form>}
      {!idle && <Tabs items={[["", "All"], ["active", "Active"], ["suspended", "Suspended"], ["deletion_requested", "Deletion requested"]]} current={sp.status ?? ""} extra={sp.q ? `&q=${encodeURIComponent(sp.q)}` : ""} />}
      <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="Table">
        <table className="card w-full min-w-[900px] text-sm">
          <thead className="bg-ink-100 text-left text-xs uppercase text-ink-700"><tr><th className="p-3">User</th><th className="p-3">Phone</th><th className="p-3">Roles</th><th className="p-3">Status</th><th className="p-3">Listings</th><th className="p-3">{idle ? "Signed up" : "Last login"}</th><th className="p-3">WhatsApp</th></tr></thead>
          <tbody>
            {r.data.map((u) => (
              <tr key={u.id} className="border-t border-ink-100 hover:bg-ink-100/40">
                <td className="p-3"><Link href={`/admin/users/${u.id}`} className="font-semibold text-brand-700 hover:underline">{u.name ?? "(no name)"}</Link><span className="block text-xs text-ink-500">#{u.id}{u.email ? ` · ${u.email}` : ""}</span>{(u.same_phone_accounts ?? 0) > 0 && <span className="mt-1 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800" title="Other accounts were used on the same phone">📱 Same phone · {u.same_phone_accounts} other{u.same_phone_accounts === 1 ? "" : "s"}</span>}</td>
                <td className="p-3">+{u.phone}</td>
                <td className="p-3">{u.roles.join(", ")}{u.verification_status === "verified" && <span className="ml-1 text-brand-700">✓</span>}</td>
                <td className="p-3"><StatusBadge status={u.status} /></td>
                <td className="p-3">{u.listings_count ?? 0}{(u.drafts_count ?? 0) > 0 && <span className="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">{u.drafts_count} draft</span>}</td>
                <td className="p-3 text-ink-500">{relativeTime(idle ? u.created_at : u.last_login_at) || "—"}</td>
                <td className="p-3">{(() => {
                  const link = waLink(u); const kind = waKind(u);
                  if (!link || !kind) return <span className="text-xs text-ink-500">—</span>;
                  return (
                    <div className="flex flex-wrap items-center gap-2">
                      <a href={link} target="_blank" rel="noopener noreferrer" title={`Message for: ${WA_LABEL[kind]}`} className="inline-flex items-center gap-1 whitespace-nowrap rounded-lg bg-[#25D366] px-3 py-1.5 text-xs font-semibold text-white hover:opacity-90">WhatsApp</a>
                      {kind.startsWith("owner_") && kind !== "owner_live" && <Link href={`/admin/users/${u.id}/listing/new`} className="whitespace-nowrap rounded-lg border border-brand-700 px-3 py-1.5 text-xs font-semibold text-brand-700 hover:bg-brand-50">Post listing</Link>}
                      <span className="block w-full text-[11px] text-ink-500">{WA_LABEL[kind]}</span>
                    </div>
                  );
                })()}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <Pager page={r.meta.current_page} last={r.meta.last_page} base={idle ? "/admin/users?no_listings=1" : `/admin/users?status=${sp.status ?? ""}&q=${encodeURIComponent(sp.q ?? "")}`} />
    </>
  );
}
