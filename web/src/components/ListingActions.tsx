"use client";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { ContactUnlock } from "./ContactUnlock";
import { Icon } from "./Icon";
import { Modal } from "./Modal";

type Props = { id: string; title: string; signedIn: boolean; isOwn: boolean; saved: boolean; contactPref: "chat" | "call" | "whatsapp" | "all"; path: string; freeUnlocks?: number };

const REASONS: [string, string][] = [["fake", "Fake or misleading"], ["already_rented", "Already rented"], ["wrong_info", "Wrong price or details"], ["duplicate", "Duplicate listing"], ["fraud", "Asked for advance / fraud"], ["other", "Something else"]];

export function ListingActions({ id, title, signedIn, isOwn, saved: savedInit, path, freeUnlocks = 3 }: Props) {
  const FREE_HINT = freeUnlocks > 0 ? `${freeUnlocks} free unlocks` : "access to tenant plans";
  const router = useRouter();
  const [saved, setSaved] = useState(savedInit);
  const [modal, setModal] = useState<null | "enquiry" | "visit" | "report">(null);
  const [msg, setMsg] = useState("Hi, is this still available? I'd like to know more.");
  const [when, setWhen] = useState("");
  const [note, setNote] = useState("");
  const [reason, setReason] = useState("fake");
  const [details, setDetails] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [done, setDone] = useState("");

  const loginHref = `/login?next=${encodeURIComponent(path)}`;
  const close = () => { setModal(null); setError(""); setDone(""); };

  async function run(fn: () => Promise<void>) {
    setBusy(true); setError("");
    try { await fn(); } catch (e) { setError(e instanceof ClientApiError ? e.message : "Something went wrong."); } finally { setBusy(false); }
  }

  if (isOwn) {
    return (
      <div className="card space-y-2 p-4">
        <p className="text-sm text-ink-700">This is your listing.</p>
        <Link href="/owner" className="btn-primary w-full">Manage in owner dashboard</Link>
      </div>
    );
  }

  if (!signedIn) {
    return (
      <div className="card space-y-3 p-4">
        <Link href={loginHref} className="btn-primary w-full"><Icon name="chat" className="h-4 w-4" />Chat with owner</Link>
        <Link href={loginHref} className="btn-outline w-full"><Icon name="calendar" className="h-4 w-4" />Request a visit</Link>
        <Link href={loginHref} className="btn-outline w-full"><Icon name="phone" className="h-4 w-4" />Unlock owner contact</Link>
        <p className="text-center text-xs text-ink-500">The owner&apos;s phone number and exact address are shown to registered members. Sign up free with your mobile number and get {FREE_HINT}.</p>
      </div>
    );
  }

  return (
    <div className="card space-y-2.5 p-4">
      <button className="btn-primary w-full" onClick={() => setModal("enquiry")}><Icon name="chat" className="h-4 w-4" />Chat with owner</button>
      <button className="btn-outline w-full" onClick={() => setModal("visit")}><Icon name="calendar" className="h-4 w-4" />Request a visit</button>
      <ContactUnlock id={id} path={path} />
      <div className="flex gap-2">
        <button className="btn-ghost flex-1" aria-pressed={saved} disabled={busy}
          onClick={() => run(async () => { await api(`favourites/${id}`, { method: saved ? "DELETE" : "PUT" }); setSaved(!saved); router.refresh(); })}>
          <Icon name="heart" className={`h-4 w-4 ${saved ? "fill-red-500 text-red-500" : ""}`} />{saved ? "Saved" : "Save"}
        </button>
        <button className="btn-ghost flex-1 text-ink-500" onClick={() => setModal("report")}><Icon name="flag" className="h-4 w-4" />Report</button>
      </div>
      {error && !modal && <p role="alert" className="text-sm text-red-700">{error}</p>}

      {modal === "enquiry" && (
        <Modal title="Message the owner" onClose={close}>
          {done ? <Done text={done} href="/dashboard/messages" cta="Open messages" /> : (
            <form onSubmit={(e) => { e.preventDefault(); run(async () => { await api(`properties/${id}/enquiries`, { body: { message: msg } }); setDone("Message sent. The owner will reply in your messages."); }); }} className="space-y-3">
              <label className="label" htmlFor="enq">About “{title}”</label>
              <textarea id="enq" className="input min-h-28" maxLength={1000} minLength={5} required value={msg} onChange={(e) => setMsg(e.target.value)} />
              <p className="text-xs text-ink-500">Your phone number is not shared. Phone numbers and links in chat stay hidden until you unlock the owner contact. Never pay before visiting.</p>
              {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
              <button className="btn-primary w-full" disabled={busy}>{busy ? "Sending…" : "Send message"}</button>
            </form>
          )}
        </Modal>
      )}

      {modal === "visit" && (
        <Modal title="Request a visit" onClose={close}>
          {done ? <Done text={done} href="/dashboard/visits" cta="My visits" /> : (
            <form onSubmit={(e) => { e.preventDefault(); run(async () => { await api(`properties/${id}/visits`, { body: { preferred_at: new Date(when).toISOString(), note: note || undefined } }); setDone("Visit requested. You'll be notified when the owner confirms. The exact address is shown once you unlock the owner contact."); }); }} className="space-y-3">
              <label className="label" htmlFor="when">Preferred date & time (7 AM – 9 PM)</label>
              <input id="when" type="datetime-local" className="input" required value={when} onChange={(e) => setWhen(e.target.value)} min={new Date(Date.now() + 3600e3).toISOString().slice(0, 16)} />
              <label className="label" htmlFor="note">Note (optional)</label>
              <input id="note" className="input" maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} placeholder="e.g. Coming with family" />
              {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
              <button className="btn-primary w-full" disabled={busy}>{busy ? "Requesting…" : "Request visit"}</button>
            </form>
          )}
        </Modal>
      )}

      {modal === "report" && (
        <Modal title="Report this listing" onClose={close}>
          {done ? <p className="text-sm text-ink-700">{done}</p> : (
            <form onSubmit={(e) => { e.preventDefault(); run(async () => { await api("reports", { body: { type: "property", id, reason, details: details || undefined } }); setDone("Thanks — our team will review this listing."); }); }} className="space-y-3">
              <fieldset className="space-y-2">
                {REASONS.map(([v, l]) => <label key={v} className="flex items-center gap-2 text-sm"><input type="radio" name="reason" className="accent-brand-600" checked={reason === v} onChange={() => setReason(v)} />{l}</label>)}
              </fieldset>
              <textarea className="input" placeholder={reason === "other" ? "Please describe (required)" : "Details (optional)"} required={reason === "other"} maxLength={1000} value={details} onChange={(e) => setDetails(e.target.value)} />
              {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
              <button className="btn-primary w-full" disabled={busy}>Submit report</button>
            </form>
          )}
        </Modal>
      )}
    </div>
  );
}

function Done({ text, href, cta }: { text: string; href: string; cta: string }) {
  return <div className="space-y-3"><p className="flex gap-2 text-sm text-ink-700"><Icon name="check" className="h-5 w-5 shrink-0 text-brand-600" />{text}</p><Link href={href} className="btn-primary w-full">{cta}</Link></div>;
}
