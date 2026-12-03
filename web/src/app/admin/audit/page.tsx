import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { dateIN } from "@/lib/format";
import { PageHeader } from "@/components/dash/Shell";
import { Pager } from "@/components/admin/Tabs";

type A = { id: number; action: string; actor: { id: number; name: string } | null; subject_type: string | null; subject_id: number | null; after: Record<string, unknown> | null; ip: string | null; created_at: string };

export default async function AdminAudit({ searchParams }: { searchParams: Promise<{ action?: string; page?: string }> }) {
  await requireStaff("audit.view");
  const { action, page } = await searchParams;
  const r = await apiGet<{ data: A[]; meta: { current_page: number; last_page: number; total: number } }>("admin/audit-logs", { auth: true, searchParams: { action, page } });
  return (
    <>
      <PageHeader title="Audit log" sub={`${r.meta.total} entries`} />
      <form className="mb-4 flex gap-2"><input name="action" aria-label="Search" defaultValue={action} className="input max-w-xs" placeholder="Action, e.g. listing. or user.suspended" /><button className="btn-outline">Filter</button></form>
      <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="Table"><table className="card w-full min-w-[720px] text-sm">
        <thead className="bg-ink-100 text-left text-xs uppercase text-ink-700"><tr><th className="p-3">When</th><th className="p-3">Who</th><th className="p-3">Action</th><th className="p-3">Subject</th><th className="p-3">Details</th></tr></thead>
        <tbody>{r.data.map((a) => (
          <tr key={a.id} className="border-t border-ink-100 align-top">
            <td className="whitespace-nowrap p-3">{dateIN(a.created_at, true)}</td><td className="p-3">{a.actor?.name ?? "system"}<span className="block text-xs text-ink-500">{a.ip}</span></td>
            <td className="p-3 font-mono text-xs">{a.action}</td><td className="p-3 text-xs">{a.subject_type?.split("\\").pop()} #{a.subject_id}</td>
            <td className="max-w-xs truncate p-3 font-mono text-xs text-ink-500" title={JSON.stringify(a.after)}>{a.after ? JSON.stringify(a.after) : ""}</td>
          </tr>
        ))}</tbody>
      </table></div>
      <Pager page={r.meta.current_page} last={r.meta.last_page} base={`/admin/audit?action=${encodeURIComponent(action ?? "")}`} />
    </>
  );
}
