import Link from "next/link";
import { Icon } from "@/components/Icon";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import type { Connection, Match, RoommateProfile } from "@/lib/roommate-types";
import { Action } from "@/components/dash/Action";
import { EmptyState, PageHeader } from "@/components/dash/Shell";
import { MatchCard } from "@/components/roommate/MatchCard";

type MatchRow = RoommateProfile & { match: Match; connection: { id: number; status: string } | null };

export default async function RoommatePage({ searchParams }: { searchParams: Promise<{ tab?: string; min?: string; page?: string }> }) {
  const { tab = "matches", min = "0", page = "1" } = await searchParams;
  const mine = (await apiGet<{ data: RoommateProfile | null }>("roommate/profile", { auth: true })).data;
  if (!mine) {
    return (
      <>
        <PageHeader title="Find a roommate" />
        <EmptyState icon="user-plus" title="Create your roommate profile" text="Tell us your budget, preferred mohallas, move-in date and habits. We'll show compatible people with the reasons behind each score."
          action={<Link href="/dashboard/roommate/edit" className="btn-primary mt-2">Create profile</Link>} />
      </>
    );
  }
  const [received, sent, accepted] = await Promise.all(["received", "sent", "accepted"].map((t) => apiGet<{ data: Connection[] }>("roommate/connections", { auth: true, searchParams: { type: t } }).then((r) => r.data)));
  const tabs: [string, string, number?][] = [["matches", "Matches"], ["requests", "Requests", received.length], ["sent", "Sent", sent.length], ["connected", "Connected", accepted.length]];

  let body: React.ReactNode;
  if (tab === "matches") {
    const m = await apiGet<{ data: MatchRow[]; meta: { total: number; current_page: number; last_page: number; disclaimer: string } }>("roommate/matches", { auth: true, searchParams: { min_score: min, page } });
    body = (
      <>
        <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
          <p className="text-sm text-ink-500">{m.meta.total} compatible {m.meta.total === 1 ? "person" : "people"} in {mine.city?.name}</p>
          <div className="flex gap-1 text-sm">{[["0", "All"], ["50", "50+"], ["75", "75+"]].map(([v, l]) => <Link key={v} href={`?tab=matches&min=${v}`} className={`chip ${min === v ? "bg-brand-600 text-white" : ""}`}>{l}</Link>)}</div>
        </div>
        {m.data.length === 0 ? <EmptyState icon="users" title="No matches yet" text="Try widening your budget, move-in date or localities. New people join every day." action={<Link href="/dashboard/roommate/edit" className="btn-outline mt-2">Edit preferences</Link>} /> : (
          <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{m.data.map((row) => <MatchCard key={row.id} p={row} match={row.match} connection={row.connection} />)}</div>
        )}
        {m.meta.last_page > 1 && <div className="mt-6 flex justify-center gap-2">{m.meta.current_page > 1 && <Link className="btn-outline" href={`?tab=matches&min=${min}&page=${m.meta.current_page - 1}`}>Previous</Link>}{m.meta.current_page < m.meta.last_page && <Link className="btn-outline" href={`?tab=matches&min=${min}&page=${m.meta.current_page + 1}`}>Next</Link>}</div>}
        <p className="mt-6 rounded-lg bg-accent-500/10 p-3 text-xs text-ink-700">{m.meta.disclaimer}</p>
      </>
    );
  } else {
    const rows = tab === "requests" ? received : tab === "sent" ? sent : accepted;
    body = rows.length === 0 ? <EmptyState icon="users" title="Nothing here yet" /> : (
      <ul className="space-y-3">
        {rows.map((c) => (
          <li key={c.id} className="card flex flex-wrap items-center gap-3 p-4">
            <span className="grid h-10 w-10 place-items-center rounded-full bg-brand-100 font-bold text-brand-700">{c.with.display_name.charAt(0)}</span>
            <div className="min-w-0 flex-1"><p className="font-semibold">{c.with.display_name}</p>{c.message && <p className="text-sm text-ink-500">“{c.message}”</p>}<p className="text-xs text-ink-500">{relativeTime(c.created_at)}</p></div>
            {tab === "requests" && <><Action path={`roommate/connections/${c.id}`} method="PATCH" body={{ action: "accept" }} label="Accept" className="btn-primary px-3 py-1.5 text-sm"
              confirm={`Accept ${c.with.display_name}'s request? You will both see each other's mobile number and can chat.`} /><Action path={`roommate/connections/${c.id}`} method="PATCH" body={{ action: "reject" }} label="Decline" /></>}
            {tab === "sent" && <Action path={`roommate/connections/${c.id}`} method="PATCH" body={{ action: "cancel" }} label="Cancel request" />}
            {tab === "connected" && c.with.phone && <>
              <a href={`tel:${c.with.phone}`} className="btn-outline px-3 py-1.5 text-sm"><Icon name="phone" className="h-4 w-4" /> {c.with.phone}</a>
              {c.with.whatsapp_url && <a href={c.with.whatsapp_url} target="_blank" rel="noopener noreferrer" className="btn-outline px-3 py-1.5 text-sm"><Icon name="whatsapp" className="h-4 w-4" /> WhatsApp</a>}
            </>}
            {tab === "connected" && c.conversation_id && <Link href={`/dashboard/messages/${c.conversation_id}`} className="btn-primary px-3 py-1.5 text-sm">Chat</Link>}
          </li>
        ))}
      </ul>
    );
  }

  return (
    <>
      <PageHeader title="Roommates" sub={`Your profile: ${mine.display_name} · ${mine.is_visible ? "visible" : "hidden"} · budget ₹${(mine.budget_min / 100).toLocaleString("en-IN")}–₹${(mine.budget_max / 100).toLocaleString("en-IN")}`} action={<Link href="/dashboard/roommate/edit" className="btn-outline">Edit profile</Link>} />
      <div className="mb-5 flex gap-1 overflow-x-auto">{tabs.map(([k, l, n]) => <Link key={k} href={`?tab=${k}`} className={`chip shrink-0 px-3 py-1.5 ${tab === k ? "bg-brand-600 text-white" : ""}`}>{l}{n ? ` (${n})` : ""}</Link>)}</div>
      {body}
    </>
  );
}
