"use client";
import { useCallback, useEffect, useRef, useState } from "react";
import { api, ClientApiError } from "@/lib/client";

type Msg = { id: number; body: string; mine: boolean; at: string; seen: boolean };

/** Chat thread with 6-second polling (real-time sockets can replace polling later without UI changes). */
export function ChatThread({ conversationId, initial, hasMore: hasMoreInit, otherUserId }: { conversationId: number; initial: Msg[]; hasMore: boolean; otherUserId: number | null }) {
  const [msgs, setMsgs] = useState<Msg[]>(initial);
  const [hasMore, setHasMore] = useState(hasMoreInit);
  const [text, setText] = useState("");
  const [sending, setSending] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const bottom = useRef<HTMLDivElement>(null);
  const base = `conversations/${conversationId}/messages`;

  const refresh = useCallback(async () => {
    try {
      const r = await api<{ data: Msg[] }>(base);
      setMsgs((cur) => {
        const older = cur.filter((m) => r.data.length && m.id < r.data[0].id);
        return [...older, ...r.data];
      });
    } catch { /* keep current view; next poll retries */ }
  }, [base]);

  useEffect(() => {
    const t = setInterval(() => document.visibilityState === "visible" && refresh(), 6000);
    return () => clearInterval(t);
  }, [refresh]);
  useEffect(() => { bottom.current?.scrollIntoView({ block: "end" }); }, [msgs.length]);

  async function send(e: React.FormEvent) {
    e.preventDefault();
    if (!text.trim()) return;
    setSending(true); setError("");
    try {
      const r = await api<{ data: Msg }>(base, { body: { body: text } });
      setMsgs((m) => [...m, r.data]);
      setText("");
    } catch (x) { setError(x instanceof ClientApiError ? x.message : "Couldn't send."); }
    finally { setSending(false); }
  }

  async function loadOlder() {
    const r = await api<{ data: Msg[]; meta: { has_more: boolean } }>(`${base}?before=${msgs[0]?.id}`);
    setMsgs((m) => [...r.data, ...m]);
    setHasMore(r.meta.has_more);
  }

  async function report(id: number) {
    const reason = window.prompt("Why are you reporting this message? (e.g. asked for advance payment, abusive)");
    if (!reason) return;
    try { await api("reports", { body: { type: "message", id: String(id), reason: "other", details: reason } }); setNotice("Thanks — our team will review this message."); }
    catch (x) { setNotice(x instanceof ClientApiError ? x.message : "Couldn't report."); }
  }

  async function block() {
    if (!otherUserId || !window.confirm("Block this user? They won't be able to message or contact you.")) return;
    try { await api("blocks", { body: { user_id: otherUserId } }); setNotice("User blocked. You can unblock them from Profile & settings."); }
    catch (x) { setNotice(x instanceof ClientApiError ? x.message : "Couldn't block."); }
  }

  return (
    <>
      <div className="flex-1 space-y-2 overflow-y-auto bg-canvas p-4" aria-live="polite">
        {hasMore && <button className="btn-ghost mx-auto block text-xs" onClick={loadOlder}>Load earlier messages</button>}
        <p className="mx-auto max-w-sm rounded-lg bg-accent-500/10 p-2 text-center text-xs text-ink-700">For your safety, never pay a token or deposit before visiting the property.</p>
        {msgs.map((m) => (
          <div key={m.id} className={`group flex ${m.mine ? "justify-end" : "justify-start"}`}>
            <div className={`max-w-[80%] rounded-2xl px-3 py-2 text-sm shadow-sm ${m.mine ? "rounded-br-sm bg-brand-600 text-white" : "rounded-bl-sm bg-white"}`}>
              <p className="whitespace-pre-wrap break-words">{m.body}</p>
              <p className={`mt-0.5 text-[10px] ${m.mine ? "text-brand-100" : "text-ink-500"}`}>
                {new Date(m.at).toLocaleTimeString("en-IN", { hour: "numeric", minute: "2-digit", timeZone: "Asia/Kolkata" })}
                {m.mine && (m.seen ? " · Seen" : " · Sent")}
                {!m.mine && <button className="ml-2 underline opacity-0 group-hover:opacity-100 focus:opacity-100" onClick={() => report(m.id)}>Report</button>}
              </p>
            </div>
          </div>
        ))}
        <div ref={bottom} />
      </div>
      {notice && <p role="status" className="border-t border-ink-100 bg-brand-50 px-4 py-2 text-xs">{notice}</p>}
      <form onSubmit={send} className="flex items-end gap-2 border-t border-ink-100 p-3">
        <label htmlFor="msg" className="sr-only">Message</label>
        <textarea id="msg" rows={1} maxLength={2000} className="input max-h-32 min-h-11 flex-1 resize-y" placeholder="Type a message…" value={text}
          onChange={(e) => setText(e.target.value)} onKeyDown={(e) => { if (e.key === "Enter" && !e.shiftKey) { e.preventDefault(); send(e); } }} />
        <button className="btn-primary" disabled={sending || !text.trim()}>{sending ? "…" : "Send"}</button>
      </form>
      {error && <p role="alert" className="px-4 pb-2 text-xs text-red-700">{error}</p>}
      {otherUserId && <button onClick={block} className="pb-2 text-center text-xs text-ink-500 hover:text-red-700">Block this user</button>}
    </>
  );
}
