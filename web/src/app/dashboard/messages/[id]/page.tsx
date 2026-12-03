import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGet, ApiError } from "@/lib/api";
import { ChatThread } from "@/components/dash/ChatThread";
import type { ConvRow } from "../page";

export default async function ThreadPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();
  const [list, first] = await Promise.all([
    apiGet<{ data: ConvRow[] }>("conversations", { auth: true }),
    apiGet<{ data: Msg[]; meta: { has_more: boolean } }>(`conversations/${id}/messages`, { auth: true }).catch((e) => { if (e instanceof ApiError && e.status === 404) notFound(); throw e; }),
  ]);
  const conv = list.data.find((c) => c.id === Number(id));
  return (
    <div className="card flex h-[calc(100vh-10rem)] min-h-[480px] flex-col overflow-hidden">
      <div className="flex items-center gap-3 border-b border-ink-100 p-3">
        <Link href="/dashboard/messages" className="btn-ghost p-2 lg:hidden" aria-label="Back to messages">←</Link>
        <div className="min-w-0 flex-1">
          <p className="truncate font-semibold">{conv?.with.display_name ?? "Conversation"}</p>
          {conv?.property && <Link href={conv.property.url_path} className="block truncate text-xs text-brand-700 hover:underline">{conv.property.title}</Link>}
        </div>
      </div>
      <ChatThread conversationId={Number(id)} initial={first.data} hasMore={first.meta.has_more} otherUserId={conv?.with.user_id ?? null} />
    </div>
  );
}

type Msg = { id: number; body: string; mine: boolean; at: string; seen: boolean };
