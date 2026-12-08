"use client";
import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { Icon } from "./Icon";
import { Modal } from "./Modal";

export type ContactDetails = {
  owner_name: string; contact_pref: string; phone: string | null; whatsapp_url: string | null; chat_only_note: string | null;
  address: string | null; locality: string | null; city: string | null; location: { lat: number; lng: number } | null; safety_tip: string;
};
export type ContactAccess = {
  profile_complete: boolean; missing_fields: string[]; free_total: number; free_used: number; free_left: number;
  plan_credits_left: number; plans: { code: string; name: string; credits_left: number; credits_total: number; ends_at: string }[];
};
type Status = { unlocked: boolean; contact: ContactDetails | null; access: ContactAccess };

/**
 * Owner phone, WhatsApp and exact address are shown only after the tenant completes registration and unlocks
 * the listing with a free unlock or a tenant-plan credit. The server enforces all of this; this is just the UI.
 */
export function ContactUnlock({ id, path }: { id: string; path: string }) {
  const [status, setStatus] = useState<Status | null>(null);
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [needPlan, setNeedPlan] = useState(false);

  const load = useCallback(async () => {
    try { setStatus((await api<{ data: Status }>(`properties/${id}/contact`)).data); } catch { /* button still works; errors show on click */ }
  }, [id]);
  useEffect(() => { load(); }, [load]);

  async function unlock() {
    setBusy(true); setError("");
    try {
      setStatus((await api<{ data: Status }>(`properties/${id}/contact`, { method: "POST" })).data);
    } catch (e) {
      if (e instanceof ClientApiError && e.status === 402) setNeedPlan(true);
      else if (e instanceof ClientApiError && e.status === 422) await load();
      else setError(e instanceof ClientApiError ? e.message : "Something went wrong.");
    } finally { setBusy(false); }
  }

  const a = status?.access;
  const planHref = `/dashboard/plan?next=${encodeURIComponent(path)}`;

  return (
    <>
      {status?.unlocked && status.contact ? (
        <ContactCard c={status.contact} />
      ) : (
        <button className="btn-outline w-full" onClick={() => { setOpen(true); setNeedPlan(false); setError(""); }}>
          <Icon name="phone" className="h-4 w-4" />Unlock owner contact
        </button>
      )}

      {open && !status?.unlocked && (
        <Modal title="Unlock owner contact" onClose={() => setOpen(false)}>
          {!status ? <p className="text-sm text-ink-500">Loading…</p>
            : !a?.profile_complete ? <CompleteProfile missing={a?.missing_fields ?? []} onDone={load} />
            : needPlan || (a.free_left === 0 && a.plan_credits_left === 0) ? (
              <div className="space-y-3">
                <p className="text-sm text-ink-700">You have used your {a.free_total} free unlocks. Choose a tenant plan to unlock more owners.</p>
                <p className="text-sm text-ink-500">Plans start at ₹49 for 5 contacts. Listings you have already unlocked stay unlocked.</p>
                <Link href={planHref} className="btn-accent w-full">See tenant plans</Link>
              </div>
            ) : (
              <div className="space-y-3">
                <p className="text-sm text-ink-700">See the owner&apos;s phone number, WhatsApp and the exact address of this property.</p>
                <p className="rounded-lg bg-brand-50 p-3 text-sm">
                  {a.free_left > 0
                    ? <>This uses <strong>1 of your {a.free_left} free</strong> unlocks.</>
                    : <>This uses <strong>1 plan credit</strong> ({a.plan_credits_left} left).</>}
                  {" "}Once unlocked, it stays unlocked.
                </p>
                {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
                <button className="btn-primary w-full" disabled={busy} onClick={unlock}>{busy ? "Unlocking…" : "Unlock contact"}</button>
              </div>
            )}
        </Modal>
      )}
      {open && status?.unlocked && status.contact && (
        <Modal title="Owner contact" onClose={() => setOpen(false)}><ContactCard c={status.contact} /></Modal>
      )}
    </>
  );
}

/** Adds locality and city unless the owner already wrote them in the address. */
function fullAddress(c: ContactDetails): string {
  const parts = [c.address ?? ""];
  for (const x of [c.locality, c.city]) if (x && !parts.join(" ").toLowerCase().includes(x.toLowerCase())) parts.push(x);
  return parts.filter(Boolean).join(", ");
}

export function ContactCard({ c }: { c: ContactDetails }) {
  const map = c.location ? `https://www.google.com/maps?q=${c.location.lat},${c.location.lng}` : null;
  return (
    <div className="space-y-2.5 rounded-xl border border-brand-200 bg-brand-50/60 p-3">
      <p className="text-sm font-semibold">Owner: {c.owner_name}</p>
      {c.phone && <a href={`tel:${c.phone}`} className="btn-primary w-full"><Icon name="phone" className="h-4 w-4" />Call {c.phone}</a>}
      {c.whatsapp_url && <a href={c.whatsapp_url} target="_blank" rel="noopener noreferrer" className="btn-outline w-full"><Icon name="whatsapp" className="h-4 w-4" />Open WhatsApp</a>}
      {c.chat_only_note && <p className="text-sm text-ink-700">{c.chat_only_note}</p>}
      {c.address && <p className="text-sm"><strong>Address:</strong> {fullAddress(c)}</p>}
      {map && <a href={map} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline"><Icon name="pin" className="h-4 w-4" />Open exact location in Maps</a>}
      <p className="rounded-lg bg-accent-500/10 p-2 text-xs text-ink-700">{c.safety_tip}</p>
    </div>
  );
}

const LABELS: Record<string, string> = { name: "your name", gender: "gender", occupation_type: "student or working" };

/** The three registration fields needed before unlocking: name, gender, student/working. */
export function CompleteProfile({ missing, onDone }: { missing: string[]; onDone: () => void }) {
  const [name, setName] = useState("");
  const [gender, setGender] = useState("");
  const [occ, setOcc] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  async function save(e: React.FormEvent) {
    e.preventDefault(); setBusy(true); setError("");
    try {
      await api("me", { method: "PATCH", body: {
        ...(missing.includes("name") ? { name } : {}),
        tenant_profile: { ...(gender ? { gender } : {}), ...(occ ? { occupation_type: occ } : {}) },
      } });
      onDone();
    } catch (err) { setError(err instanceof ClientApiError ? err.message : "Couldn't save."); } finally { setBusy(false); }
  }

  return (
    <form onSubmit={save} className="space-y-3">
      <p className="text-sm text-ink-700">Complete your registration to unlock owner contacts. Please add {missing.map((m) => LABELS[m] ?? m).join(", ")}.</p>
      {missing.includes("name") && <label className="block"><span className="label">Full name</span><input className="input" required minLength={2} maxLength={60} value={name} onChange={(e) => setName(e.target.value)} /></label>}
      {missing.includes("gender") && (
        <label className="block"><span className="label">Gender</span>
          <select className="input" required value={gender} onChange={(e) => setGender(e.target.value)}>
            <option value="">Select</option><option value="female">Female</option><option value="male">Male</option><option value="other">Other</option>
          </select>
        </label>
      )}
      {missing.includes("occupation_type") && (
        <label className="block"><span className="label">You are</span>
          <select className="input" required value={occ} onChange={(e) => setOcc(e.target.value)}>
            <option value="">Select</option><option value="student">Student</option><option value="working">Working</option><option value="other">Other</option>
          </select>
        </label>
      )}
      {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
      <button className="btn-primary w-full" disabled={busy}>{busy ? "Saving…" : "Save and continue"}</button>
      <p className="text-xs text-ink-500">Owners see only your first name until you unlock their contact.</p>
    </form>
  );
}
