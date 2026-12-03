import { apiGet, getMe } from "@/lib/api";
import { dateIN } from "@/lib/format";
import type { OwnerProperty } from "@/lib/owner-types";
import { PageHeader, StatusBadge } from "@/components/dash/Shell";
import { VerificationForm } from "@/components/owner/VerificationForm";

type V = { id: number; type: string; document_type: string; document_last4: string | null; status: string; rejection_reason: string | null; expires_at: string | null; created_at: string };

export default async function VerificationPage() {
  const [me, vs, props] = await Promise.all([getMe(), apiGet<{ data: V[] }>("owner/verifications", { auth: true }), apiGet<{ data: OwnerProperty[] }>("owner/properties", { auth: true })]);
  const status = me?.owner_profile?.verification_status ?? "not_submitted";
  return (
    <>
      <PageHeader title="Verification" sub="Verified owners get a badge on every listing and more tenant trust." />
      <div className="card mb-6 flex flex-wrap items-center justify-between gap-3 p-5">
        <div><p className="text-sm text-ink-500">Your badge status</p><p className="mt-1"><StatusBadge status={status} /></p></div>
        <p className="max-w-md text-xs text-ink-500">A verified badge confirms identity only — it does not guarantee every listing detail. Badges are valid for one year.</p>
      </div>
      <VerificationForm listings={props.data.map((p) => ({ id: p.id, title: p.title }))} />
      {vs.data.length > 0 && (
        <section className="mt-6"><h2 className="mb-2 font-bold">Your submissions</h2>
          <ul className="card divide-y divide-ink-100 text-sm">
            {vs.data.map((v) => (
              <li key={v.id} className="flex flex-wrap items-center justify-between gap-2 p-4">
                <span className="capitalize">{v.type} · {v.document_type.replace(/_/g, " ")}{v.document_last4 ? ` ••••${v.document_last4}` : ""}<span className="block text-xs text-ink-500">Submitted {dateIN(v.created_at)}{v.expires_at ? ` · valid until ${dateIN(v.expires_at)}` : ""}</span></span>
                <span className="text-right"><StatusBadge status={v.status} />{v.rejection_reason && <span className="block text-xs text-red-700">{v.rejection_reason}</span>}</span>
              </li>
            ))}
          </ul>
        </section>
      )}
    </>
  );
}
