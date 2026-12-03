import Link from "next/link";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import { EmptyState, PageHeader } from "@/components/dash/Shell";

export type ConvRow = { id: number; context: string; with: { user_id: number | null; display_name: string | null };
  property: { id: string; title: string; url_path: string } | null; last_message: { body: string; mine: boolean; at: string } | null; unread: number };

export default async function MessagesPage() {
  const r = await apiGet<{ data: ConvRow[] }>("conversations", { auth: true });
  return (
    <>
      <PageHeader title="Messages" sub="Private chats with owners, tenants and roommates. Phone numbers are never shown here." />
      {r.data.length === 0 ? <EmptyState icon="chat" title="No conversations yet" text="Send an enquiry on a listing or accept a roommate request to start chatting." /> : (
        <ul className="card divide-y divide-ink-100">
          {r.data.map((c) => (
            <li key={c.id}>
              <Link href={`/dashboard/messages/${c.id}`} className="flex items-center gap-3 p-4 hover:bg-ink-100/50">
                <span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand-100 font-bold text-brand-700">{(c.with.display_name ?? "?").charAt(0)}</span>
                <div className="min-w-0 flex-1">
                  <div className="flex items-baseline justify-between gap-2">
                    <p className={`truncate ${c.unread ? "font-bold" : "font-semibold"}`}>{c.with.display_name}</p>
                    <span className="shrink-0 text-xs text-ink-500">{relativeTime(c.last_message?.at)}</span>
                  </div>
                  <p className="truncate text-xs text-brand-700">{c.context === "roommate" ? "Roommate connection" : c.property?.title}</p>
                  <p className={`truncate text-sm ${c.unread ? "text-ink-900" : "text-ink-500"}`}>{c.last_message ? `${c.last_message.mine ? "You: " : ""}${c.last_message.body}` : "No messages yet"}</p>
                </div>
                {c.unread > 0 && <span className="rounded-full bg-brand-600 px-2 py-0.5 text-xs font-bold text-white">{c.unread}</span>}
              </Link>
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
