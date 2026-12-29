"use client";
import { useCallback, useEffect, useState } from "react";
import { api, ClientApiError } from "@/lib/client";

type Contact = { id: number; phone: string; name: string | null; source: string | null; status: string; messaged_at: string | null; user_id?: number | null };
type ListRes = { data: Contact[]; meta: { total: number; current_page: number; last_page: number }; stats: { by_status: Record<string, number>; messaged_today: number; daily_limit: number } };
type NextRes = { data: Contact | null; remaining: number; messaged_today: number; daily_limit: number };

const STATUS: [string, string][] = [
  ["new", "Not messaged"], ["messaged", "Messaged"], ["replied", "Replied"], ["interested", "Interested"], ["listed", "Listed on site"],
  ["not_interested", "Not interested"], ["do_not_contact", "Don't contact"], ["invalid", "Not on WhatsApp"],
];
const LABEL = Object.fromEntries(STATUS);

const TEMPLATES: { key: string; label: string; text: string }[] = [
  { key: "group_owner", label: "Owner from a rental group", text: "नमस्ते {नाम}🙏 मैंने किराये वाले WhatsApp group में आपका नंबर देखा।\nमैं RentMyGhar से हूँ, यह लखीमपुर खीरी की किराये वाली वेबसाइट और app है। अगर आपके पास कोई कमरा, मकान, दुकान या PG खाली है, तो हम उसे *मुफ़्त में* लिस्ट कर देंगे। कोई कमीशन नहीं, किरायेदार सीधे आपसे बात करते हैं।\n\nबस कमरे की 4–5 फ़ोटो, किराया और पता यहीं भेज दीजिए, लिस्टिंग हम डाल देंगे।\nरुचि न हो तो बस मना कर दीजिए, दोबारा message नहीं करेंगे 🙏\n— टीम RentMyGhar\nrentmyghar.com" },
  { key: "owner", label: "Owner (general)", text: "नमस्ते {नाम}🙏 मैं RentMyGhar से हूँ, यह लखीमपुर खीरी की किराये वाली वेबसाइट और app है।\nकमरा, मकान या PG खाली हो तो यहाँ *मुफ़्त में* लिस्ट करें, बिना ब्रोकर, बिना कमीशन। फ़ोटो, किराया और पता यहीं भेज दें, लिस्टिंग हम डाल देंगे।\nरुचि न हो तो बता दीजिए, दोबारा message नहीं करेंगे 🙏\n— टीम RentMyGhar\nrentmyghar.com" },
  { key: "tenant", label: "Someone looking for a room", text: "नमस्ते {नाम}🙏 लखीमपुर खीरी में किराये का कमरा, मकान या PG ढूँढ रहे हैं?\nRentMyGhar पर बिना ब्रोकर के कमरे देखें और सीधे मकान मालिक से बात करें: rentmyghar.com/lakhimpur-kheri\nरुचि न हो तो बता दीजिए, दोबारा message नहीं करेंगे 🙏\n— टीम RentMyGhar" },
];
const STORE = "rm_outreach_msg_v2";

function fill(text: string, name: string | null) {
  return text.replace(/\{नाम\}/g, name?.trim() ? `${name.trim()} जी ` : "");
}
const pretty = (p: string) => `+${p.slice(0, 2)} ${p.slice(2, 7)} ${p.slice(7)}`;
const waWeb = (phone: string, text: string) => `https://web.whatsapp.com/send?phone=${phone}&text=${encodeURIComponent(text)}`;
const waApp = (phone: string, text: string) => `https://api.whatsapp.com/send?phone=${phone}&text=${encodeURIComponent(text)}`;
const isPhone = () => /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent) || (navigator.maxTouchPoints > 0 && Math.min(screen.width, screen.height) < 900);

export function OutreachTool() {
  // ---- Add numbers
  const [numbers, setNumbers] = useState("");
  const [source, setSource] = useState("");
  const [importMsg, setImportMsg] = useState("");
  // ---- Message
  const [tpl, setTpl] = useState(TEMPLATES[0].key);
  const [text, setText] = useState(TEMPLATES[0].text);
  // ---- One by one
  const [next, setNext] = useState<NextRes | null>(null);
  const [name, setName] = useState("");
  const [opened, setOpened] = useState(false);
  const [err, setErr] = useState("");
  const [busy, setBusy] = useState(false);
  // ---- List
  const [filter, setFilter] = useState("");
  const [page, setPage] = useState(1);
  const [list, setList] = useState<ListRes | null>(null);

  useEffect(() => {
    try { const s = JSON.parse(localStorage.getItem(STORE) ?? "null"); if (s?.tpl && s?.text) { setTpl(s.tpl); setText(s.text); } } catch { /* ignore */ }
  }, []);
  useEffect(() => { try { localStorage.setItem(STORE, JSON.stringify({ tpl, text })); } catch { /* ignore */ } }, [tpl, text]);

  const loadNext = useCallback(async () => {
    const r = await api<NextRes>("admin/outreach/next");
    setNext(r); setName(r.data?.name ?? ""); setOpened(false); setErr("");
  }, []);
  const loadList = useCallback(async () => {
    const qs = new URLSearchParams({ page: String(page), ...(filter ? { status: filter } : {}) });
    setList(await api<ListRes>(`admin/outreach?${qs}`));
  }, [filter, page]);
  useEffect(() => { void loadNext(); }, [loadNext]);
  useEffect(() => { void loadList(); }, [loadList]);

  const message = fill(text, name);
  const cur = next?.data ?? null;
  const limitHit = !!next && next.messaged_today >= next.daily_limit;

  async function importNumbers() {
    setBusy(true); setImportMsg("");
    try {
      const r = await api<{ added: number; already_in_list: number; already_users: number; invalid: number }>("admin/outreach/import", { body: { numbers, source: source.trim() || null } });
      setImportMsg(`Added ${r.added} new number${r.added === 1 ? "" : "s"}.` + (r.already_in_list ? ` ${r.already_in_list} already in the list.` : "") + (r.already_users ? ` ${r.already_users} already have an account (message them from Users).` : "") + (r.invalid ? ` ${r.invalid} not valid mobile numbers.` : ""));
      if (r.added) setNumbers("");
      await Promise.all([loadNext(), loadList()]);
    } catch (e) { setImportMsg(e instanceof ClientApiError ? e.message : "Could not add the numbers."); }
    setBusy(false);
  }

  async function openChat(how: "auto" | "web" | "app") {
    if (!cur) return;
    setErr("");
    // Open the tab first (inside the click, so the browser allows it), then record it.
    const useApp = how === "app" || (how === "auto" && isPhone());
    const url = useApp ? waApp(cur.phone, message) : waWeb(cur.phone, message);
    const w = useApp && isPhone() ? null : window.open("about:blank", "_blank");
    try {
      if (name.trim() !== (cur.name ?? "")) await api(`admin/outreach/${cur.id}`, { method: "PATCH", body: { name: name.trim() || null } });
      const r = await api<{ messaged_today: number }>(`admin/outreach/${cur.id}/messaged`, { method: "POST" });
      setNext((n) => (n ? { ...n, messaged_today: r.messaged_today } : n));
      void loadList();
      if (w) w.location.href = url; else window.location.href = url;
      setOpened(true);
    } catch (e) {
      w?.close();
      setErr(e instanceof ClientApiError ? e.message : "Something went wrong.");
    }
  }

  async function setStatus(c: Contact, status: string, advance = false) {
    await api(`admin/outreach/${c.id}`, { method: "PATCH", body: { status } });
    if (advance) await loadNext();
    await loadList();
  }

  const s = list?.stats;
  return (
    <div className="space-y-6">
      {/* Stats */}
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
        <Stat label="Messaged today" value={next ? `${next.messaged_today} / ${next.daily_limit}` : "—"} warn={limitHit} />
        <Stat label="Waiting" value={s?.by_status.new ?? 0} />
        <Stat label="Messaged" value={(s?.by_status.messaged ?? 0) + (s?.by_status.replied ?? 0)} />
        <Stat label="Interested" value={s?.by_status.interested ?? 0} />
        <Stat label="Listed" value={s?.by_status.listed ?? 0} />
      </div>

      <div className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
        <strong>Keep your WhatsApp number safe:</strong> message at most {next?.daily_limit ?? 25} new people a day, mention where you found them, and never message again someone who said no or did not reply. If several people report you, WhatsApp blocks the number.
      </div>

      {/* 1. Add numbers */}
      <section className="card space-y-3 p-5">
        <h2 className="font-bold">1. Add numbers</h2>
        <textarea className="input min-h-[120px] font-mono text-sm" value={numbers} onChange={(e) => setNumbers(e.target.value)}
          placeholder={"Paste numbers, one per line or mixed with names, e.g.\n+91 98390 12345\n9839012346 Ramesh"} />
        <div className="flex flex-wrap items-center gap-2">
          <input className="input max-w-xs" value={source} onChange={(e) => setSource(e.target.value)} maxLength={80} placeholder="Where from? e.g. Lakhimpur Rent group" />
          <button type="button" className="btn-primary" disabled={busy || !numbers.trim()} onClick={importNumbers}>{busy ? "Adding…" : "Add numbers"}</button>
        </div>
        {importMsg && <p role="status" className="text-sm text-ink-700">{importMsg}</p>}
        <p className="text-xs text-ink-500">Each number is added once. Numbers that already have an account, or said no before, are skipped.</p>
      </section>

      {/* 2. Message */}
      <section className="card space-y-3 p-5">
        <h2 className="font-bold">2. Message</h2>
        <div className="flex flex-wrap gap-2">
          {TEMPLATES.map((t) => (
            <button key={t.key} type="button" onClick={() => { setTpl(t.key); setText(t.text); }}
              className={`rounded-full px-3 py-1 text-sm font-semibold ${tpl === t.key ? "bg-brand-700 text-white" : "bg-ink-100 text-ink-700"}`}>{t.label}</button>
          ))}
        </div>
        <textarea className="input min-h-[170px] text-sm" value={text} onChange={(e) => setText(e.target.value)} maxLength={1500} />
        <p className="text-xs text-ink-500"><code>{"{नाम}"}</code> becomes the person&apos;s name + &quot;जी&quot; (left out if you don&apos;t know it). Your changes are kept on this browser.</p>
      </section>

      {/* 3. One by one */}
      <section className="card space-y-4 p-5">
        <h2 className="font-bold">3. Message one by one {next && <span className="ml-2 text-sm font-normal text-ink-500">{next.remaining} waiting</span>}</h2>
        {!cur ? <p className="text-sm text-ink-700">No numbers waiting. Add numbers above.</p> : (
          <>
            <div className="flex flex-wrap items-end gap-3">
              <div><p className="text-xs text-ink-500">Number</p><p className="text-lg font-bold">{pretty(cur.phone)}</p>{cur.source && <p className="text-xs text-ink-500">from {cur.source}</p>}</div>
              <label className="block"><span className="text-xs text-ink-500">Name (optional)</span>
                <input className="input w-52" value={name} onChange={(e) => setName(e.target.value)} maxLength={80} placeholder="e.g. Ramesh" /></label>
            </div>
            <pre className="whitespace-pre-wrap rounded-lg bg-ink-100/60 p-3 font-sans text-sm">{message}</pre>
            {err && <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-800">{err}</p>}
            {!opened ? (
              <div className="flex flex-wrap items-center gap-2">
                <button type="button" className="btn bg-[#25D366] text-white hover:opacity-90" disabled={limitHit} onClick={() => openChat("auto")}>Open in WhatsApp</button>
                <button type="button" className="text-sm font-semibold text-ink-500 underline" disabled={limitHit} onClick={() => openChat("web")}>WhatsApp Web</button>
                <button type="button" className="text-sm font-semibold text-ink-500 underline" disabled={limitHit} onClick={() => openChat("app")}>WhatsApp app</button>
                <span className="mx-1 text-ink-300">|</span>
                <button type="button" className="text-sm font-semibold text-ink-500 underline" onClick={() => setStatus(cur, "invalid", true)}>Not on WhatsApp</button>
                <button type="button" className="text-sm font-semibold text-ink-500 underline" onClick={() => setStatus(cur, "do_not_contact", true)}>Don&apos;t message</button>
              </div>
            ) : (
              <div className="flex flex-wrap items-center gap-3 rounded-lg bg-brand-50 p-3 text-sm">
                <span>Opened in WhatsApp. Check the message, tap <strong>Send</strong> there, then come back.</span>
                <button type="button" className="btn-primary" onClick={() => { void loadNext(); void loadList(); }}>Next number →</button>
                <button type="button" className="text-ink-500 underline" onClick={() => setStatus(cur, "invalid", true)}>It said &quot;not on WhatsApp&quot;</button>
              </div>
            )}
            {limitHit && <p className="text-sm font-semibold text-amber-800">Today&apos;s limit is reached. Continue tomorrow to keep your WhatsApp number safe.</p>}
          </>
        )}
      </section>

      {/* 4. Follow up */}
      <section className="card p-5">
        <h2 className="mb-3 font-bold">4. Follow up</h2>
        <div className="mb-3 flex flex-wrap gap-2 text-sm">
          {[["", "All"], ...STATUS].map(([k, l]) => (
            <button key={k} type="button" onClick={() => { setFilter(k); setPage(1); }}
              className={`rounded-full px-3 py-1 font-semibold ${filter === k ? "bg-brand-700 text-white" : "bg-ink-100 text-ink-700"}`}>{l}{k && s?.by_status[k] ? ` · ${s.by_status[k]}` : ""}</button>
          ))}
        </div>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[640px] text-sm">
            <thead className="bg-ink-100 text-left text-xs uppercase text-ink-700"><tr><th className="p-2">Number</th><th className="p-2">Name</th><th className="p-2">From</th><th className="p-2">Messaged</th><th className="p-2">Status</th><th className="p-2"></th></tr></thead>
            <tbody>
              {list?.data.map((c) => (
                <tr key={c.id} className="border-t border-ink-100">
                  <td className="p-2 font-medium">{pretty(c.phone)}{c.user_id && <a href={`/admin/users/${c.user_id}`} className="ml-2 rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700">joined</a>}</td>
                  <td className="p-2">{c.name ?? "—"}</td>
                  <td className="p-2 text-ink-500">{c.source ?? "—"}</td>
                  <td className="p-2 text-ink-500">{c.messaged_at ? new Date(c.messaged_at).toLocaleDateString("en-IN") : "—"}</td>
                  <td className="p-2">
                    <select aria-label={`Status of ${c.phone}`} className="input py-1 text-sm" value={c.status} onChange={(e) => void setStatus(c, e.target.value)}>
                      {STATUS.map(([k, l]) => <option key={k} value={k}>{l}</option>)}
                    </select>
                  </td>
                  <td className="p-2">{["replied", "interested"].includes(c.status) && (
                    <a className="text-sm font-semibold text-brand-700 underline" target="_blank" rel="noopener noreferrer" href={`https://web.whatsapp.com/send?phone=${c.phone}`}>Open chat</a>
                  )}</td>
                </tr>
              ))}
              {list && list.data.length === 0 && <tr><td colSpan={6} className="p-4 text-center text-ink-500">Nothing here yet.</td></tr>}
            </tbody>
          </table>
        </div>
        {list && list.meta.last_page > 1 && (
          <div className="mt-3 flex items-center justify-center gap-2 text-sm">
            <button type="button" className="btn-outline px-3 py-1" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button>
            <span className="text-ink-500">Page {list.meta.current_page} of {list.meta.last_page}</span>
            <button type="button" className="btn-outline px-3 py-1" disabled={page >= list.meta.last_page} onClick={() => setPage(page + 1)}>Next</button>
          </div>
        )}
        <p className="mt-3 text-xs text-ink-500">When someone replies, set them to Replied or Interested. When their listing is up, set Listed. {LABEL.do_not_contact} and {LABEL.not_interested} are never offered again.</p>
      </section>
    </div>
  );
}

function Stat({ label, value, warn }: { label: string; value: number | string; warn?: boolean }) {
  return (
    <div className={`card p-3 ${warn ? "border-amber-300 bg-amber-50" : ""}`}>
      <p className="text-xs text-ink-500">{label}</p>
      <p className="text-xl font-bold">{value}</p>
    </div>
  );
}
