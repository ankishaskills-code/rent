"use client";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { inr } from "@/lib/format";
import type { Match, RoommateProfile } from "@/lib/roommate-types";

const LABEL: Record<string, string> = { veg: "Veg", nonveg: "Non-veg", eggetarian: "Eggetarian", early: "Early sleeper", late: "Night owl", flexible: "Flexible sleep" };

export function MatchCard({ p, match, connection }: { p: RoommateProfile; match: Match; connection: { id: number; status: string } | null }) {
  const router = useRouter();
  const [msg, setMsg] = useState("");
  const [note, setNote] = useState("");
  const [open, setOpen] = useState(false);
  const tone = match.score >= 75 ? "text-brand-700 bg-brand-50" : match.score >= 50 ? "text-accent-600 bg-accent-500/10" : "text-ink-700 bg-ink-100";

  async function connect() {
    try { await api("roommate/connections", { body: { profile_id: p.id, message: note || undefined } }); setMsg("Request sent! If they accept, you will both see each other's mobile number and can chat."); setOpen(false); router.refresh(); }
    catch (e) { setMsg(e instanceof ClientApiError ? e.message : "Couldn't send."); }
  }
  async function report() {
    const d = window.prompt("What's wrong with this profile?");
    if (!d) return;
    try { await api("reports", { body: { type: "roommate_profile", id: String(p.id), reason: "other", details: d } }); setMsg("Reported. Thank you."); }
    catch (e) { setMsg(e instanceof ClientApiError ? e.message : "Couldn't report."); }
  }

  return (
    <article className="card flex flex-col p-4">
      <div className="flex items-start gap-3">
        {p.photo_url ? /* eslint-disable-next-line @next/next/no-img-element */ <img src={p.photo_url} alt="" className="h-14 w-14 rounded-full object-cover" />
          : <span className="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-brand-100 text-xl font-bold text-brand-700">{p.display_name.charAt(0)}</span>}
        <div className="min-w-0 flex-1">
          <p className="font-bold">{p.display_name}</p>
          <p className="text-sm text-ink-500">{p.age_band} · <span className="capitalize">{p.gender}</span> · {p.occupation_type === "student" ? "Student" : p.occupation_type === "working" ? "Working" : "Other"}</p>
          <p className="text-sm text-ink-500">{inr(p.budget_min)}–{inr(p.budget_max)} · from {p.move_in_month}</p>
        </div>
        <div className={`rounded-xl px-3 py-2 text-center ${tone}`} aria-label={`Compatibility ${match.score} out of 100`}><p className="text-2xl font-extrabold leading-none">{match.score}</p><p className="text-[10px] font-semibold">/100</p></div>
      </div>
      {p.intro && <p className="mt-3 line-clamp-3 text-sm text-ink-700">{p.intro}</p>}
      <ul className="mt-3 space-y-0.5 text-sm">
        {match.reasons.slice(0, 4).map((r) => <li key={r} className="text-brand-700">✓ {r}</li>)}
        {match.cautions.slice(0, 2).map((c) => <li key={c} className="text-accent-600">! {c}</li>)}
      </ul>
      <div className="mt-3 flex flex-wrap gap-1.5">
        {p.localities.slice(0, 3).map((l) => <span key={l.id} className="chip">{l.name}</span>)}
        {p.lifestyle && [LABEL[p.lifestyle.food], p.lifestyle.smoking === "no" ? "Non-smoker" : null, LABEL[p.lifestyle.sleep_schedule]].filter(Boolean).map((x) => <span key={x} className="chip">{x}</span>)}
        {p.has_room && <span className="chip bg-accent-500/15">Has a place</span>}
      </div>
      {p.linked_listing && <Link href={p.linked_listing.url_path} className="mt-2 text-sm text-brand-700 underline">See their room: {p.linked_listing.title}</Link>}
      <div className="mt-auto pt-4">
        {connection?.status === "accepted" ? <Link href="/dashboard/roommate?tab=connected" className="btn-outline w-full">Connected — see number & chat</Link>
          : connection?.status === "pending_sent" ? <p className="text-center text-sm text-ink-500">Request sent · waiting for reply</p>
          : connection?.status === "pending_received" ? <Link href="/dashboard/roommate?tab=requests" className="btn-primary w-full">They want to connect — respond</Link>
          : open ? (
            <div className="space-y-2">
              <textarea className="input" maxLength={300} placeholder="Say hi (optional)" value={note} onChange={(e) => setNote(e.target.value)} />
              <p className="text-xs text-ink-500">Your mobile number stays hidden. It is shared only if they accept your request.</p>
              <div className="flex gap-2"><button className="btn-primary flex-1" onClick={connect}>Send request</button><button className="btn-ghost" onClick={() => setOpen(false)}>Cancel</button></div>
            </div>
          ) : <button className="btn-primary w-full" onClick={() => setOpen(true)} disabled={connection?.status === "rejected"}>{connection?.status === "rejected" ? "Not available" : "Connect"}</button>}
        {msg && <p role="status" className="mt-2 text-sm text-ink-700">{msg}</p>}
        <button className="mt-2 w-full text-center text-xs text-ink-500 hover:text-red-700" onClick={report}>Report profile</button>
      </div>
    </article>
  );
}
