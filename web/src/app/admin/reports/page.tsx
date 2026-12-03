import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import { EmptyState, PageHeader, StatusBadge } from "@/components/dash/Shell";
import { Tabs } from "@/components/admin/Tabs";
import { ResolveReport } from "@/components/admin/ResolveReport";

type Rep = { id: number; type: string; target_id: number; reason: string; details: string | null; status: string; resolution: string | null; reporter: { id: number; name: string } | null; created_at: string };
type Detail = Rep & { target: Record<string, unknown> | null; reports_on_same_target: number };

export default async function AdminReports({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  const { can } = await requireStaff("reports.view");
  const { status = "open" } = await searchParams;
  const list = await apiGet<{ data: Rep[] }>("admin/reports", { auth: true, searchParams: { status } });
  // Load each report's target (≤ 30 per page) so moderators see the content in place.
  const details = await Promise.all(list.data.map((r) => apiGet<{ data: Detail }>(`admin/reports/${r.id}`, { auth: true }).then((d) => d.data)));
  return (
    <>
      <PageHeader title="Reports & complaints" sub="Resolving a report closes all open reports on the same item." />
      <Tabs items={[["open", "Open"], ["resolved", "Resolved"], ["dismissed", "Dismissed"]]} current={status} />
      {details.length === 0 ? <EmptyState icon="check" title="No reports" /> : (
        <ul className="space-y-3">
          {details.map((r) => (
            <li key={r.id} className="card p-4">
              <div className="flex flex-wrap items-center gap-2"><StatusBadge status={r.status} /><span className="chip">{r.type}</span><span className="chip bg-red-50 text-red-800">{r.reason.replace(/_/g, " ")}</span>
                {r.reports_on_same_target > 1 && <span className="chip bg-accent-500/20">{r.reports_on_same_target} reports on this</span>}
                <span className="text-xs text-ink-500">by {r.reporter?.name ?? "user"} · {relativeTime(r.created_at)}</span></div>
              {r.details && <p className="mt-2 text-sm">“{r.details}”</p>}
              {r.target && (
                <div className="mt-2 rounded-lg bg-ink-100 p-3 text-sm">
                  {"title" in r.target && <p><strong>Listing:</strong> <a className="text-brand-700 underline" href={`/property/${r.target.id}`} target="_blank" rel="noreferrer">{String(r.target.title)}</a> ({String(r.target.status)})</p>}
                  {"body" in r.target && <p><strong>Message:</strong> “{String(r.target.body)}”</p>}
                  {"display_name" in r.target && <p><strong>Roommate profile:</strong> {String(r.target.display_name)} — {String(r.target.intro ?? "")}</p>}
                  {"name" in r.target && !("title" in r.target) && <p><strong>User:</strong> {String(r.target.name)} ({String(r.target.status)})</p>}
                </div>
              )}
              {r.resolution && <p className="mt-2 text-sm text-ink-500">Resolution: {r.resolution}</p>}
              {r.status === "open" && can("reports.resolve") && <ResolveReport id={r.id} type={r.type} />}
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
