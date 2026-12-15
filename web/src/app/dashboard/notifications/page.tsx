import Link from "next/link";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import { Action } from "@/components/dash/Action";
import { EmptyState, PageHeader } from "@/components/dash/Shell";
import { getTx } from "@/lib/tx";

type N = { id: string; read: boolean; at: string; data: { event: string; title: string; body: string; conversation_id?: number; property_id?: string; link?: string | null } };

function linkFor(n: N["data"]): string | null {
  if (n.conversation_id) return `/dashboard/messages/${n.conversation_id}`;
  if (n.event.startsWith("visit")) return "/dashboard/visits";
  if (n.event === "new_enquiry") return "/owner/enquiries";
  if (n.event.startsWith("connection")) return "/dashboard/roommate";
  if (n.event.startsWith("subscription")) return "/owner/payments";
  if (n.property_id) return `/property/${n.property_id}`;
  return n.link ?? null;
}

export default async function NotificationsPage() {
  const r = await apiGet<{ data: N[]; meta: { unread: number } }>("notifications", { auth: true });
  const { t, hi } = await getTx();
  return (
    <>
      <PageHeader title={t("Notifications", "सूचनाएँ")} sub={hi ? `${r.meta.unread} बिना पढ़ी` : `${r.meta.unread} unread`} action={r.meta.unread > 0 ? <Action path="notifications/read" label={t("Mark all as read", "सब पढ़ी हुई करें")} /> : null} />
      {r.data.length === 0 ? <EmptyState icon="star" title={t("You're all caught up", "कोई नई सूचना नहीं")} /> : (
        <ul className="card divide-y divide-ink-100">
          {r.data.map((n) => {
            const href = linkFor(n.data);
            const body = (<><p className={`text-sm ${n.read ? "" : "font-semibold"}`}>{n.data.title}</p><p className="text-sm text-ink-500">{n.data.body}</p><p className="mt-0.5 text-xs text-ink-500">{relativeTime(n.at, hi)}</p></>);
            return (
              <li key={n.id} className={`flex gap-3 p-4 ${n.read ? "" : "bg-brand-50/50"}`}>
                <span className={`mt-1.5 h-2 w-2 shrink-0 rounded-full ${n.read ? "bg-transparent" : "bg-brand-600"}`} aria-hidden />
                {href ? <Link href={href} className="min-w-0 flex-1 hover:text-brand-700">{body}</Link> : <div className="min-w-0 flex-1">{body}</div>}
              </li>
            );
          })}
        </ul>
      )}
    </>
  );
}
