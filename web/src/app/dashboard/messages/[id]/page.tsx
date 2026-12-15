import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGet, ApiError } from "@/lib/api";
import { ChatThread } from "@/components/dash/ChatThread";
import type { ConvRow } from "../page";
import { getTx } from "@/lib/tx";

export default async function ThreadPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();
  const [list, first] = await Promise.all([
    apiGet<{ data: ConvRow[] }>("conversations", { auth: true }),
    apiGet<{ data: Msg[]; meta: { has_more: boolean; contact_unlocked?: boolean; masking_note?: string | null } }>(`conversations/${id}/messages`, { auth: true }).catch((e) => { if (e instanceof ApiError && e.status === 404) notFound(); throw e; }),
  ]);
  const conv = list.data.find((c) => c.id === Number(id));
  const { t, hi } = await getTx();
  return (
    <div className="card flex h-[calc(100vh-10rem)] min-h-[480px] flex-col overflow-hidden">
      <div className="flex items-center gap-3 border-b border-ink-100 p-3">
        <Link href="/dashboard/messages" className="btn-ghost p-2 lg:hidden" aria-label={t("Back to messages", "संदेशों पर वापस")}>←</Link>
        <div className="min-w-0 flex-1">
          <p className="truncate font-semibold">{conv?.with.display_name ?? t("Conversation", "बातचीत")}</p>
          {conv?.property && <Link href={conv.property.url_path} className="block truncate text-xs text-brand-700 hover:underline">{conv.property.title}</Link>}
        </div>
      </div>
      {first.meta.masking_note && (
        <p className="border-b border-ink-100 bg-accent-500/10 px-3 py-2 text-xs text-ink-700">
          {hi ? "मालिक का नंबर अनलॉक होने तक चैट में फ़ोन नंबर और लिंक छिपे रहते हैं।" : first.meta.masking_note}{" "}
          {conv?.property && <Link href={conv.property.url_path} className="font-semibold text-brand-700 hover:underline">{t("Unlock on the listing page", "प्रॉपर्टी पेज पर अनलॉक करें")}</Link>}
        </p>
      )}
      <ChatThread conversationId={Number(id)} initial={first.data} hasMore={first.meta.has_more} otherUserId={conv?.with.user_id ?? null} />
    </div>
  );
}

type Msg = { id: number; body: string; mine: boolean; at: string; seen: boolean };
