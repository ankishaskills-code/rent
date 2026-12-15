import Link from "next/link";
import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import { PageHeader, StatusBadge } from "@/components/dash/Shell";
import { Pager, Tabs } from "@/components/admin/Tabs";

type U = { id: number; name: string | null; phone: string; email: string | null; status: string; roles: string[]; verification_status: string | null; last_login_at: string | null; created_at: string; same_phone_accounts?: number };

export default async function AdminUsers({ searchParams }: { searchParams: Promise<{ q?: string; role?: string; status?: string; page?: string }> }) {
  await requireStaff("users.view");
  const sp = await searchParams;
  const r = await apiGet<{ data: U[]; meta: { total: number; current_page: number; last_page: number } }>("admin/users", { auth: true, searchParams: { q: sp.q, role: sp.role, status: sp.status, page: sp.page } });
  return (
    <>
      <PageHeader title="Users" sub={`${r.meta.total} users`} />
      <form className="mb-3 flex flex-wrap gap-2">
        <input name="q" aria-label="Search users" defaultValue={sp.q} className="input max-w-xs" placeholder="Name, email or phone" />
        <select name="role" aria-label="Filter by role" defaultValue={sp.role ?? ""} className="input w-auto"><option value="">All roles</option>{["tenant", "owner", "pg_owner", "agent", "admin", "super_admin"].map((x) => <option key={x}>{x}</option>)}</select>
        <button className="btn-outline">Search</button>
      </form>
      <Tabs items={[["", "All"], ["active", "Active"], ["suspended", "Suspended"], ["deletion_requested", "Deletion requested"]]} current={sp.status ?? ""} extra={sp.q ? `&q=${encodeURIComponent(sp.q)}` : ""} />
      <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="Table">
        <table className="card w-full min-w-[720px] text-sm">
          <thead className="bg-ink-100 text-left text-xs uppercase text-ink-700"><tr><th className="p-3">User</th><th className="p-3">Phone</th><th className="p-3">Roles</th><th className="p-3">Status</th><th className="p-3">Last login</th></tr></thead>
          <tbody>
            {r.data.map((u) => (
              <tr key={u.id} className="border-t border-ink-100 hover:bg-ink-100/40">
                <td className="p-3"><Link href={`/admin/users/${u.id}`} className="font-semibold text-brand-700 hover:underline">{u.name ?? "(no name)"}</Link><span className="block text-xs text-ink-500">#{u.id}{u.email ? ` · ${u.email}` : ""}</span>{(u.same_phone_accounts ?? 0) > 0 && <span className="mt-1 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800" title="Other accounts were used on the same phone">📱 Same phone · {u.same_phone_accounts} other{u.same_phone_accounts === 1 ? "" : "s"}</span>}</td>
                <td className="p-3">+{u.phone}</td>
                <td className="p-3">{u.roles.join(", ")}{u.verification_status === "verified" && <span className="ml-1 text-brand-700">✓</span>}</td>
                <td className="p-3"><StatusBadge status={u.status} /></td>
                <td className="p-3 text-ink-500">{relativeTime(u.last_login_at) || "—"}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <Pager page={r.meta.current_page} last={r.meta.last_page} base={`/admin/users?status=${sp.status ?? ""}&q=${encodeURIComponent(sp.q ?? "")}`} />
    </>
  );
}
