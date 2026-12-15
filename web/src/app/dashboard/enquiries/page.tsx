import Link from "next/link";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import { EmptyState, PageHeader, StatusBadge } from "@/components/dash/Shell";
import { getTx } from "@/lib/tx";

export type EnquiryRow = { id: number; status: string; message: string; conversation_id: number | null; contact_unlocked?: boolean; with: { display_name: string; role: string; phone?: string | null };
  property: { id: string; title: string; url_path: string; thumbnail: string | null } | null; created_at: string };

export default async function MyEnquiries() {
  const r = await apiGet<{ data: EnquiryRow[] }>("enquiries", { auth: true });
  const { t, hi } = await getTx();
  return (
    <>
      <PageHeader title={t("My enquiries", "मेरी पूछताछ")} />
      {r.data.length === 0 ? <EmptyState title={t("No enquiries yet", "अभी कोई पूछताछ नहीं")} text={t("Use “Chat with owner” on a listing to ask a question.", "सवाल पूछने के लिए किसी प्रॉपर्टी पर “मालिक से चैट करें” दबाएँ।")} /> : (
        <ul className="space-y-3">
          {r.data.map((e) => (
            <li key={e.id} className="card flex gap-4 p-4">
              {e.property?.thumbnail ? /* eslint-disable-next-line @next/next/no-img-element */ <img src={e.property.thumbnail} alt="" className="h-16 w-20 shrink-0 rounded-lg object-cover" /> : null}
              <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-2"><StatusBadge status={e.status} /><span className="text-xs text-ink-500">{relativeTime(e.created_at, hi)}</span></div>
                {e.property && <Link href={e.property.url_path} className="mt-1 block truncate font-semibold hover:text-brand-700">{e.property.title}</Link>}
                <p className="truncate text-sm text-ink-500">“{e.message}”</p>
              </div>
              {e.conversation_id && <Link href={`/dashboard/messages/${e.conversation_id}`} className="btn-outline self-center px-3 py-1.5 text-xs">{t("Open chat", "चैट खोलें")}</Link>}
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
