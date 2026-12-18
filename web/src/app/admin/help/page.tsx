import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import { EmptyState, PageHeader } from "@/components/dash/Shell";
import { Tabs } from "@/components/admin/Tabs";
import { Action } from "@/components/dash/Action";
import { whatsappLink } from "@/lib/catalog";

type Msg = { id: number; name: string | null; phone: string | null; rating: number | null; source_name: string | null; email: string | null; topic: string; topic_name: string; message: string; status: string;
  reply_note: string | null; user: { id: number; name: string } | null; handled_by: string | null; handled_at: string | null; created_at: string };

/** Messages from the "Contact us" form. */
export default async function AdminHelp({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  const { can } = await requireStaff("reports.view");
  const { status = "new" } = await searchParams;
  const list = await apiGet<{ data: Msg[]; meta: { total: number } }>("admin/contact-messages", { auth: true, searchParams: { status: status === "done" ? "done" : "new" } });
  return (
    <>
      <PageHeader title="Help & suggestions" sub="Contact us messages and suggestion-box ideas. Reply on WhatsApp or by phone, then mark as done." />
      <Tabs items={[["new", "New"], ["done", "Done"]]} current={status} />
      {list.data.length === 0 ? <EmptyState icon="check" title={status === "done" ? "Nothing here yet" : "No new messages"} /> : (
        <ul className="space-y-3">
          {list.data.map((m) => (
            <li key={m.id} className="card p-4">
              <div className="flex flex-wrap items-center gap-2">
                <span className="chip">{m.topic_name}</span>
                {m.rating && <span className="text-sm text-amber-500" aria-label={`${m.rating} of 5`}>{"★".repeat(m.rating)}<span className="text-ink-300">{"★".repeat(5 - m.rating)}</span></span>}
                <span className="font-semibold">{m.name ?? "Visitor"}</span>
                {m.source_name && <span className="text-xs text-ink-500">from {m.source_name}</span>}
                {m.user && <a className="text-xs text-brand-700 underline" href={`/admin/users/${m.user.id}`}>account</a>}
                <span className="text-xs text-ink-500">{relativeTime(m.created_at)}</span>
              </div>
              <p className="mt-2 whitespace-pre-line text-sm">{m.message}</p>
              <div className="mt-3 flex flex-wrap items-center gap-2 text-sm">
                {m.phone ? (<>
                  <a className="btn-outline px-3 py-1.5 text-xs" href={whatsappLink(m.phone, `Hi ${m.name ?? ""}, this is RentMyGhar support about your message: `)} target="_blank" rel="noopener noreferrer">WhatsApp +{m.phone}</a>
                  <a className="btn-outline px-3 py-1.5 text-xs" href={`tel:+${m.phone}`}>Call</a>
                </>) : <span className="text-xs text-ink-500">No phone number left</span>}
                {m.email && <a className="btn-outline px-3 py-1.5 text-xs" href={`mailto:${m.email}`}>Email</a>}
                {m.status === "new" && can("reports.resolve") && (
                  <Action path={`admin/contact-messages/${m.id}/done`} label="Mark as done" className="btn-primary px-3 py-1.5 text-xs"
                    prompt={{ field: "reply_note", question: "What did you do? (short note for the team)" }} />
                )}
              </div>
              {m.status === "done" && <p className="mt-2 text-xs text-ink-500">Done by {m.handled_by ?? "staff"}{m.handled_at ? ` · ${relativeTime(m.handled_at)}` : ""}{m.reply_note ? ` — ${m.reply_note}` : ""}</p>}
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
