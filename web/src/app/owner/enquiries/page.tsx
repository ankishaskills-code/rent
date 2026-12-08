import Link from "next/link";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import { Action } from "@/components/dash/Action";
import { EmptyState, PageHeader, StatusBadge } from "@/components/dash/Shell";
import type { EnquiryRow } from "@/app/dashboard/enquiries/page";

const TABS = ["", "new", "responded", "closed", "spam"];

export default async function OwnerEnquiries({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  const { status = "" } = await searchParams;
  const r = await apiGet<{ data: EnquiryRow[] }>("owner/enquiries", { auth: true, searchParams: { status: TABS.includes(status) ? status : "" } });
  return (
    <>
      <PageHeader title="Enquiries" sub="Replying in chat marks an enquiry as responded." />
      <div className="mb-4 flex gap-1 overflow-x-auto">{TABS.map((t) => <Link key={t} href={t ? `?status=${t}` : "?"} className={`chip shrink-0 capitalize ${status === t ? "bg-brand-600 text-white" : ""}`}>{t || "All"}</Link>)}</div>
      {r.data.length === 0 ? <EmptyState title="No enquiries" text="When tenants message you about a listing, they'll show up here." /> : (
        <ul className="space-y-3">
          {r.data.map((e) => (
            <li key={e.id} className="card p-4">
              <div className="flex flex-wrap items-center gap-2"><StatusBadge status={e.status} /><span className="font-semibold">{e.with.display_name}</span><span className="text-xs text-ink-500">{relativeTime(e.created_at)}</span></div>
              {e.property && <Link href={e.property.url_path} className="mt-1 block truncate text-sm text-brand-700 hover:underline">{e.property.title}</Link>}
              <p className="mt-1 text-sm text-ink-700">“{e.message}”</p>
              {e.with.phone
                ? <p className="mt-2 text-sm">Tenant phone: <a href={`tel:${e.with.phone}`} className="font-semibold text-brand-700 hover:underline">{e.with.phone}</a></p>
                : <p className="mt-2 text-xs text-ink-500">The tenant&apos;s phone number is shared once they unlock your contact. Until then, numbers in chat are hidden on both sides.</p>}
              <div className="mt-3 flex flex-wrap gap-2">
                {e.conversation_id && <Link href={`/dashboard/messages/${e.conversation_id}`} className="btn-primary px-3 py-1.5 text-xs">Reply in chat</Link>}
                {e.status !== "closed" && <Action path={`owner/enquiries/${e.id}`} method="PATCH" body={{ status: "closed" }} label="Close" />}
                {e.status !== "spam" && <Action path={`owner/enquiries/${e.id}`} method="PATCH" body={{ status: "spam" }} label="Mark spam" confirm="Mark as spam? The chat will become read-only." className="btn-ghost px-3 py-1.5 text-xs text-red-700" />}
              </div>
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
