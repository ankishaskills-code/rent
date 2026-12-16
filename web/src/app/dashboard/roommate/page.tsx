import Link from "next/link";
import { Icon } from "@/components/Icon";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import type { Connection, Match, RoommateProfile } from "@/lib/roommate-types";
import { Action } from "@/components/dash/Action";
import { EmptyState, PageHeader } from "@/components/dash/Shell";
import { MatchCard } from "@/components/roommate/MatchCard";
import { getTx } from "@/lib/tx";

type MatchRow = RoommateProfile & { match: Match; connection: { id: number; status: string } | null };

export default async function RoommatePage({ searchParams }: { searchParams: Promise<{ tab?: string; min?: string; page?: string; exam?: string }> }) {
  const { tab = "matches", min = "0", page = "1" } = await searchParams;
  const exam = (await searchParams).exam === "1";
  const { t: tx, hi, name } = await getTx();
  const res = await apiGet<{ data: RoommateProfile | null; meta?: { allowed?: boolean } }>("roommate/profile", { auth: true });
  const mine = res.data;
  if (res.meta?.allowed === false) {
    const T = tx;
    return (
      <>
        <PageHeader title={T("Find a roommate", "रूममेट खोजें")} />
        <EmptyState icon="user-plus" title={T("Not for property owners", "प्रॉपर्टी मालिकों के लिए नहीं")} text={T("Roommate matching is only for people looking for a place to stay. Owners, PG owners and agents can't use it — tenants contact you through your listing.", "रूममेट खोज सिर्फ़ उनके लिए है जिन्हें रहने की जगह चाहिए। मालिक, पीजी मालिक और एजेंट इसका इस्तेमाल नहीं कर सकते — किरायेदार आपसे आपकी लिस्टिंग के ज़रिए संपर्क करेंगे।")} />
      </>
    );
  }
  if (!mine) {
    return (
      <>
        <PageHeader title={tx("Find a roommate", "रूममेट खोजें")} />
        <EmptyState icon="user-plus" title={tx("Create your roommate profile", "अपनी रूममेट प्रोफ़ाइल बनाएँ")} text={tx("Tell us your budget, preferred mohallas, move-in time and habits. We'll show compatible people with the reasons behind each score.", "अपना बजट, पसंदीदा मोहल्ले, शिफ़्ट होने का समय और आदतें बताएँ। हम मेल खाते लोग और हर स्कोर की वजह दिखाएँगे।")}
          action={<Link href="/dashboard/roommate/edit" className="btn-primary mt-2">{tx("Create profile", "प्रोफ़ाइल बनाएँ")}</Link>} />
      </>
    );
  }
  const [received, sent, accepted] = await Promise.all(["received", "sent", "accepted"].map((t) => apiGet<{ data: Connection[] }>("roommate/connections", { auth: true, searchParams: { type: t } }).then((r) => r.data)));
  const tabs: [string, string, number?][] = [["matches", tx("Matches", "मिलान")], ["requests", tx("Requests", "अनुरोध"), received.length], ["sent", tx("Sent", "भेजे गए"), sent.length], ["connected", tx("Connected", "जुड़े हुए"), accepted.length]];

  let body: React.ReactNode;
  if (tab === "matches") {
    const m = await apiGet<{ data: MatchRow[]; meta: { total: number; current_page: number; last_page: number; disclaimer: string } }>("roommate/matches", { auth: true, searchParams: { min_score: min, page, ...(exam ? { same_exam: "1" } : {}) } });
    body = (
      <>
        <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
          <p className="text-sm text-ink-500">{hi ? `${name(mine.city)} में ${m.meta.total} मेल खाते लोग` : `${m.meta.total} compatible ${m.meta.total === 1 ? "person" : "people"} in ${mine.city?.name}`}</p>
          <div className="flex flex-wrap gap-1 text-sm">{[["0", tx("All", "सभी")], ["50", "50+"], ["75", "75+"]].map(([v, l]) => <Link key={v} href={`?tab=matches&min=${v}${exam ? "&exam=1" : ""}`} className={`chip ${min === v ? "bg-brand-600 text-white" : ""}`}>{l}</Link>)}
            {(mine.exams ?? []).length > 0 && <Link href={`?tab=matches&min=${min}${exam ? "" : "&exam=1"}`} aria-pressed={exam} className={`chip ${exam ? "bg-brand-600 text-white" : ""}`}>📚 {tx("Same exam preparation", "एक ही परीक्षा की तैयारी")}</Link>}</div>
        </div>
        {m.data.length === 0 ? <EmptyState icon="users" title={tx("No matches yet", "अभी कोई मिलान नहीं")} text={tx("Try widening your budget, move-in time or localities. New people join every day.", "बजट, शिफ़्ट होने का समय या मोहल्ले बढ़ाकर देखें। हर दिन नए लोग जुड़ते हैं।")} action={<Link href="/dashboard/roommate/edit" className="btn-outline mt-2">{tx("Edit preferences", "पसंद बदलें")}</Link>} /> : (
          <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{m.data.map((row) => <MatchCard key={row.id} p={row} match={row.match} connection={row.connection} />)}</div>
        )}
        {m.meta.last_page > 1 && <div className="mt-6 flex justify-center gap-2">{m.meta.current_page > 1 && <Link className="btn-outline" href={`?tab=matches&min=${min}${exam ? "&exam=1" : ""}&page=${m.meta.current_page - 1}`}>{tx("Previous", "पिछला")}</Link>}{m.meta.current_page < m.meta.last_page && <Link className="btn-outline" href={`?tab=matches&min=${min}${exam ? "&exam=1" : ""}&page=${m.meta.current_page + 1}`}>{tx("Next", "अगला")}</Link>}</div>}
        <p className="mt-6 rounded-lg bg-accent-500/10 p-3 text-xs text-ink-700">{hi ? "स्कोर सिर्फ़ बताई गई पसंद की तुलना करता है। यह मेल या सुरक्षा की गारंटी नहीं है — पहली मुलाक़ात सार्वजनिक जगह पर करें।" : m.meta.disclaimer}</p>
      </>
    );
  } else {
    const rows = tab === "requests" ? received : tab === "sent" ? sent : accepted;
    body = rows.length === 0 ? <EmptyState icon="users" title={tx("Nothing here yet", "अभी यहाँ कुछ नहीं")} /> : (
      <ul className="space-y-3">
        {rows.map((c) => (
          <li key={c.id} className="card flex flex-wrap items-center gap-3 p-4">
            <span className="grid h-10 w-10 place-items-center rounded-full bg-brand-100 font-bold text-brand-700">{c.with.display_name.charAt(0)}</span>
            <div className="min-w-0 flex-1"><p className="font-semibold">{c.with.display_name}</p>{c.message && <p className="text-sm text-ink-500">“{c.message}”</p>}{tab === "connected" && c.with.home && <p className="text-sm text-ink-700">🏠 {c.with.home}</p>}<p className="text-xs text-ink-500">{relativeTime(c.created_at, hi)}</p></div>
            {tab === "requests" && <><Action path={`roommate/connections/${c.id}`} method="PATCH" body={{ action: "accept" }} label={tx("Accept", "स्वीकार करें")} className="btn-primary px-3 py-1.5 text-sm"
              confirm={hi ? `${c.with.display_name} का अनुरोध स्वीकार करें? आप दोनों एक-दूसरे का मोबाइल नंबर देख पाएँगे और चैट कर सकेंगे।` : `Accept ${c.with.display_name}'s request? You will both see each other's mobile number and can chat.`} /><Action path={`roommate/connections/${c.id}`} method="PATCH" body={{ action: "reject" }} label={tx("Decline", "मना करें")} /></>}
            {tab === "sent" && <Action path={`roommate/connections/${c.id}`} method="PATCH" body={{ action: "cancel" }} label={tx("Cancel request", "अनुरोध रद्द करें")} />}
            {tab === "connected" && c.with.phone && <>
              <a href={`tel:${c.with.phone}`} className="btn-outline px-3 py-1.5 text-sm"><Icon name="phone" className="h-4 w-4" /> {c.with.phone}</a>
              {c.with.whatsapp_url && <a href={c.with.whatsapp_url} target="_blank" rel="noopener noreferrer" className="btn-outline px-3 py-1.5 text-sm"><Icon name="whatsapp" className="h-4 w-4" /> WhatsApp</a>}
            </>}
            {tab === "connected" && c.conversation_id && <Link href={`/dashboard/messages/${c.conversation_id}`} className="btn-primary px-3 py-1.5 text-sm">{tx("Chat", "चैट")}</Link>}
          </li>
        ))}
      </ul>
    );
  }

  return (
    <>
      <PageHeader title={tx("Roommates", "रूममेट")} sub={`${tx("Your profile", "आपकी प्रोफ़ाइल")}: ${mine.display_name} · ${mine.is_visible ? tx("visible", "दिख रही है") : tx("hidden", "छिपी है")} · ${tx("budget", "बजट")} ₹${(mine.budget_min / 100).toLocaleString("en-IN")}–₹${(mine.budget_max / 100).toLocaleString("en-IN")}`} action={<Link href="/dashboard/roommate/edit" className="btn-outline">{tx("Edit profile", "प्रोफ़ाइल बदलें")}</Link>} />
      <div className="mb-5 flex gap-1 overflow-x-auto">{tabs.map(([k, l, n]) => <Link key={k} href={`?tab=${k}`} className={`chip shrink-0 px-3 py-1.5 ${tab === k ? "bg-brand-600 text-white" : ""}`}>{l}{n ? ` (${n})` : ""}</Link>)}</div>
      {body}
    </>
  );
}
