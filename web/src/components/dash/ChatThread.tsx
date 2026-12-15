"use client";
import { useCallback, useEffect, useRef, useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { useTx } from "../LocaleProvider";

type Msg = { id: number; body: string; mine: boolean; at: string; seen: boolean };

/** Chat thread with 6-second polling (real-time sockets can replace polling later without UI changes). */
export function ChatThread({ conversationId, initial, hasMore: hasMoreInit, otherUserId }: { conversationId: number; initial: Msg[]; hasMore: boolean; otherUserId: number | null }) {
  const { t: tx, hi } = useTx();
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
    } catch (x) { setError(x instanceof ClientApiError ? x.message : tx("Couldn't send.", "भेजा नहीं जा सका।")); }
    finally { setSending(false); }
  }

  async function loadOlder() {
    const r = await api<{ data: Msg[]; meta: { has_more: boolean } }>(`${base}?before=${msgs[0]?.id}`);
    setMsgs((m) => [...r.data, ...m]);
    setHasMore(r.meta.has_more);
  }

  async function report(id: number) {
    const reason = window.prompt(tx("Why are you reporting this message? (e.g. asked for advance payment, abusive)", "आप इस संदेश की शिकायत क्यों कर रहे हैं? (जैसे: पहले पैसे माँगे, गाली-गलौज)"));
    if (!reason) return;
    try { await api("reports", { body: { type: "message", id: String(id), reason: "other", details: reason } }); setNotice(tx("Thanks — our team will review this message.", "धन्यवाद — हमारी टीम इस संदेश की जाँच करेगी।")); }
    catch (x) { setNotice(x instanceof ClientApiError ? x.message : tx("Couldn't report.", "शिकायत नहीं भेजी जा सकी।")); }
  }

  async function block() {
    if (!otherUserId || !window.confirm(tx("Block this user? They won't be able to message or contact you.", "इस व्यक्ति को ब्लॉक करें? वे आपको संदेश या संपर्क नहीं कर पाएँगे।"))) return;
    try { await api("blocks", { body: { user_id: otherUserId } }); setNotice(tx("User blocked. You can unblock them from Profile & settings.", "ब्लॉक कर दिया गया। आप प्रोफ़ाइल और सेटिंग से अनब्लॉक कर सकते हैं।")); }
    catch (x) { setNotice(x instanceof ClientApiError ? x.message : tx("Couldn't block.", "ब्लॉक नहीं हो सका।")); }
  }

  return (
    <>
      <div className="flex-1 space-y-2 overflow-y-auto bg-canvas p-4" aria-live="polite">
        {hasMore && <button className="btn-ghost mx-auto block text-xs" onClick={loadOlder}>{tx("Load earlier messages", "पुराने संदेश देखें")}</button>}
        <p className="mx-auto max-w-sm rounded-lg bg-accent-500/10 p-2 text-center text-xs text-ink-700">{tx("For your safety, never pay a token or deposit before visiting the property.", "अपनी सुरक्षा के लिए, प्रॉपर्टी देखे बिना कभी टोकन मनी या डिपॉज़िट न दें।")}</p>
        {msgs.map((m) => (
          <div key={m.id} className={`group flex ${m.mine ? "justify-end" : "justify-start"}`}>
            <div className={`max-w-[80%] rounded-2xl px-3 py-2 text-sm shadow-sm ${m.mine ? "rounded-br-sm bg-brand-600 text-white" : "rounded-bl-sm bg-white"}`}>
              <p className="whitespace-pre-wrap break-words">{m.body}</p>
              <p className={`mt-0.5 text-[10px] ${m.mine ? "text-brand-100" : "text-ink-500"}`}>
                {new Date(m.at).toLocaleTimeString(hi ? "hi-IN" : "en-IN", { hour: "numeric", minute: "2-digit", timeZone: "Asia/Kolkata" })}
                {m.mine && (m.seen ? " · Seen" : " · Sent")}
                {!m.mine && <button className="ml-2 underline opacity-0 group-hover:opacity-100 focus:opacity-100" onClick={() => report(m.id)}>{tx("Report", "शिकायत")}</button>}
              </p>
            </div>
          </div>
        ))}
        <div ref={bottom} />
      </div>
      {notice && <p role="status" className="border-t border-ink-100 bg-brand-50 px-4 py-2 text-xs">{notice}</p>}
      <form onSubmit={send} className="flex items-end gap-2 border-t border-ink-100 p-3">
        <label htmlFor="msg" className="sr-only">{tx("Message", "संदेश")}</label>
        <textarea id="msg" rows={1} maxLength={2000} className="input max-h-32 min-h-11 flex-1 resize-y" placeholder={tx("Type a message…", "संदेश लिखें…")} value={text}
          onChange={(e) => setText(e.target.value)} onKeyDown={(e) => { if (e.key === "Enter" && !e.shiftKey) { e.preventDefault(); send(e); } }} />
        <button className="btn-primary" disabled={sending || !text.trim()}>{sending ? "…" : tx("Send", "भेजें")}</button>
      </form>
      {error && <p role="alert" className="px-4 pb-2 text-xs text-red-700">{error}</p>}
      {otherUserId && <button onClick={block} className="pb-2 text-center text-xs text-ink-500 hover:text-red-700">{tx("Block this user", "इस व्यक्ति को ब्लॉक करें")}</button>}
    </>
  );
}
