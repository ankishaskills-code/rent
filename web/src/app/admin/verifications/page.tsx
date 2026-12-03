import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { dateIN, relativeTime } from "@/lib/format";
import { Action } from "@/components/dash/Action";
import { EmptyState, PageHeader, StatusBadge } from "@/components/dash/Shell";
import { Tabs } from "@/components/admin/Tabs";

type V = { id: number; type: string; document_type: string; document_last4: string | null; document_mime: string | null; has_document: boolean; status: string; rejection_reason: string | null;
  user: { id: number; name: string; phone: string } | null; property: { id: string; title: string } | null; reviewed_by: string | null; reviewed_at: string | null; expires_at: string | null; created_at: string };

export default async function AdminVerifications({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  const { can } = await requireStaff("verifications.view");
  const { status = "pending" } = await searchParams;
  const r = await apiGet<{ data: V[] }>("admin/verifications", { auth: true, searchParams: { status } });
  return (
    <>
      <PageHeader title="Verification" sub="Documents are encrypted. Opening one is recorded in the audit log." />
      <Tabs items={[["pending", "Pending"], ["verified", "Verified"], ["rejected", "Rejected"], ["expired", "Expired"]]} current={status} />
      {r.data.length === 0 ? <EmptyState icon="shield" title="Nothing to review" /> : (
        <ul className="space-y-3">
          {r.data.map((v) => (
            <li key={v.id} className="card p-4">
              <div className="flex flex-wrap items-center gap-2"><StatusBadge status={v.status} /><span className="chip capitalize">{v.type}</span><span className="text-sm capitalize">{v.document_type.replace(/_/g, " ")}{v.document_last4 ? ` ••••${v.document_last4}` : ""}</span><span className="text-xs text-ink-500">{relativeTime(v.created_at)}</span></div>
              <p className="mt-1 text-sm">{v.user?.name} · +{v.user?.phone}{v.property ? ` · listing: ${v.property.title}` : ""}</p>
              {v.rejection_reason && <p className="text-sm text-red-700">Rejected: {v.rejection_reason}</p>}
              {v.reviewed_by && <p className="text-xs text-ink-500">Reviewed by {v.reviewed_by} on {dateIN(v.reviewed_at)}{v.expires_at ? ` · valid until ${dateIN(v.expires_at)}` : ""}</p>}
              <div className="mt-3 flex flex-wrap gap-2">
                {v.has_document && can("verifications.view_documents") && <a href={`/api/proxy/v1/admin/verifications/${v.id}/document`} target="_blank" rel="noreferrer" className="btn-outline px-3 py-1.5 text-xs">Open document ({v.document_mime?.split("/")[1]})</a>}
                {v.status === "pending" && can("verifications.decide") && <>
                  <Action path={`admin/verifications/${v.id}/decide`} body={{ decision: "verified" }} label="Approve" className="btn-primary px-3 py-1.5 text-xs" />
                  <Action path={`admin/verifications/${v.id}/decide`} body={{ decision: "rejected" }} label="Reject…" prompt={{ field: "reason", question: "Reason shown to the owner (e.g. document unreadable)" }} className="btn-ghost px-3 py-1.5 text-xs text-red-700" />
                </>}
              </div>
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
