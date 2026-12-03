import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import { PageHeader, StatusBadge } from "@/components/dash/Shell";
import { Tabs } from "@/components/admin/Tabs";

type E = { id: number; status: string; property: { id: string; title: string } | null; tenant: { id: number; name: string } | null; owner: { id: number; name: string } | null; created_at: string; responded_at: string | null };

export default async function AdminEnquiries({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  await requireStaff("enquiries.view");
  const { status = "" } = await searchParams;
  const r = await apiGet<{ data: E[]; meta: { total: number } }>("admin/enquiries", { auth: true, searchParams: { status } });
  return (
    <>
      <PageHeader title="Enquiries" sub={`${r.meta.total} enquiries · chat contents are private and only visible through reports`} />
      <Tabs items={[["", "All"], ["new", "Unanswered"], ["responded", "Responded"], ["spam", "Marked spam"]]} current={status} />
      <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="Table"><table className="card w-full min-w-[640px] text-sm">
        <thead className="bg-ink-100 text-left text-xs uppercase text-ink-700"><tr><th className="p-3">Listing</th><th className="p-3">Tenant</th><th className="p-3">Owner</th><th className="p-3">Status</th><th className="p-3">When</th></tr></thead>
        <tbody>{r.data.map((e) => <tr key={e.id} className="border-t border-ink-100"><td className="p-3">{e.property?.title}</td><td className="p-3">{e.tenant?.name}</td><td className="p-3">{e.owner?.name}</td><td className="p-3"><StatusBadge status={e.status} /></td><td className="p-3 text-ink-500">{relativeTime(e.created_at)}</td></tr>)}</tbody>
      </table></div>
    </>
  );
}
