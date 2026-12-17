"use client";
import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { Icon } from "./Icon";
import { Modal } from "./Modal";
import { AlsoTenant } from "./AlsoTenant";
import { useTx } from "./LocaleProvider";

export type ContactDetails = {
  owner_name: string; contact_pref: string; phone: string | null; whatsapp_url: string | null; chat_only_note: string | null;
  address: string | null; locality: string | null; city: string | null; location: { lat: number; lng: number } | null; safety_tip: string;
};
export type ContactAccess = {
  all_free?: boolean; tenant_registered?: boolean; profile_complete: boolean; missing_fields: string[]; free_total: number; free_used: number; free_left: number;
  plan_credits_left: number; plans: { code: string; name: string; credits_left: number; credits_total: number; ends_at: string }[];
};
type Status = { unlocked: boolean; contact: ContactDetails | null; access: ContactAccess };

/**
 * Owner phone, WhatsApp and exact address are shown only after the tenant completes registration and unlocks
 * the listing with a free unlock or a tenant-plan credit. The server enforces all of this; this is just the UI.
 */
export function ContactUnlock({ id, path }: { id: string; path: string }) {
  const { t, hi } = useTx();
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
      else setError(e instanceof ClientApiError ? e.message : t("Something went wrong.", "कुछ ग़लत हो गया।"));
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
          <Icon name="phone" className="h-4 w-4" />{t("Unlock owner contact", "मालिक का नंबर देखें")}
        </button>
      )}

      {open && !status?.unlocked && (
        <Modal title={t("Unlock owner contact", "मालिक का नंबर देखें")} onClose={() => setOpen(false)}>
          {!status ? <p className="text-sm text-ink-500">{t("Loading…", "लोड हो रहा है…")}</p>
            : a?.tenant_registered === false ? <AlsoTenant onYes={load} onNo={() => setOpen(false)} />
            : !a?.profile_complete ? <CompleteProfile missing={a?.missing_fields ?? []} onDone={load} />
            : !a.all_free && (needPlan || (a.free_left === 0 && a.plan_credits_left === 0)) ? (
              <div className="space-y-3">
                <p className="text-sm text-ink-700">{hi ? `आपके ${a.free_total} मुफ़्त अनलॉक इस्तेमाल हो चुके हैं। और मालिकों के नंबर देखने के लिए किराएदार प्लान चुनें।` : `You have used your ${a.free_total} free unlocks. Choose a tenant plan to unlock more owners.`}</p>
                <p className="text-sm text-ink-500">{t("Plans start at ₹49 for 5 contacts. Listings you have already unlocked stay unlocked.", "प्लान ₹49 में 5 नंबर से शुरू होते हैं। जो प्रॉपर्टी आप पहले अनलॉक कर चुके हैं, वे खुली रहेंगी।")}</p>
                <Link href={planHref} className="btn-accent w-full">{t("See tenant plans", "किराएदार प्लान देखें")}</Link>
              </div>
            ) : (
              <div className="space-y-3">
                <p className="text-sm text-ink-700">{t("See the owner's phone number, WhatsApp and the exact address of this property.", "मालिक का फ़ोन नंबर, व्हाट्सऐप और इस प्रॉपर्टी का सही पता देखें।")}</p>
                <p className="rounded-lg bg-brand-50 p-3 text-sm">
                  {a.all_free ? t("This is free.", "यह मुफ़्त है।") : hi ? (a.free_left > 0
                    ? <>इसमें आपके <strong>{a.free_left} मुफ़्त अनलॉक में से 1</strong> लगेगा।</>
                    : <>इसमें <strong>1 प्लान क्रेडिट</strong> लगेगा ({a.plan_credits_left} बाकी)।</>) : (a.free_left > 0
                    ? <>This uses <strong>1 of your {a.free_left} free</strong> unlocks.</>
                    : <>This uses <strong>1 plan credit</strong> ({a.plan_credits_left} left).</>)}
                  {" "}{t("Once unlocked, it stays unlocked.", "एक बार अनलॉक होने पर यह खुला ही रहेगा।")}
                </p>
                {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
                <button className="btn-primary w-full" disabled={busy} onClick={unlock}>{busy ? t("Unlocking…", "अनलॉक हो रहा है…") : t("Unlock contact", "नंबर अनलॉक करें")}</button>
              </div>
            )}
        </Modal>
      )}
      {open && status?.unlocked && status.contact && (
        <Modal title={t("Owner contact", "मालिक का संपर्क")} onClose={() => setOpen(false)}><ContactCard c={status.contact} /></Modal>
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
  const { t, hi } = useTx();
  const map = c.location ? `https://www.google.com/maps?q=${c.location.lat},${c.location.lng}` : null;
  return (
    <div className="space-y-2.5 rounded-xl border border-brand-200 bg-brand-50/60 p-3">
      <p className="text-sm font-semibold">{t("Owner:", "मालिक:")} {c.owner_name}</p>
      {c.phone && <a href={`tel:${c.phone}`} className="btn-primary w-full"><Icon name="phone" className="h-4 w-4" />{t("Call", "कॉल करें")} {c.phone}</a>}
      {c.whatsapp_url && <a href={c.whatsapp_url} target="_blank" rel="noopener noreferrer" className="btn-outline w-full"><Icon name="whatsapp" className="h-4 w-4" />{t("Open WhatsApp", "व्हाट्सऐप खोलें")}</a>}
      {c.chat_only_note && <p className="text-sm text-ink-700">{hi ? "यह मालिक ऐप के अंदर चैट पसंद करते हैं। चैट में साझा किए गए नंबर अब आपको दिखेंगे।" : c.chat_only_note}</p>}
      {c.address && <p className="text-sm"><strong>{t("Address:", "पता:")}</strong> {fullAddress(c)}</p>}
      {map && <a href={map} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline"><Icon name="pin" className="h-4 w-4" />{t("Open exact location in Maps", "मैप में सही लोकेशन खोलें")}</a>}
      <p className="rounded-lg bg-accent-500/10 p-2 text-xs text-ink-700">{hi ? "प्रॉपर्टी देखे और मालिक से मिले बिना कभी टोकन मनी या डिपॉज़िट न दें।" : c.safety_tip}</p>
    </div>
  );
}

const LABELS: Record<string, string> = { name: "your name", gender: "gender", occupation_type: "student or working" };
const LABELS_HI: Record<string, string> = { name: "अपना नाम", gender: "लिंग", occupation_type: "छात्र या नौकरी" };

/** The three registration fields needed before unlocking: name, gender, student/working. */
export function CompleteProfile({ missing, onDone }: { missing: string[]; onDone: () => void }) {
  const { t, hi } = useTx();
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
    } catch (err) { setError(err instanceof ClientApiError ? err.message : t("Couldn't save.", "सेव नहीं हो सका।")); } finally { setBusy(false); }
  }

  return (
    <form onSubmit={save} className="space-y-3">
      <p className="text-sm text-ink-700">{hi ? `मालिक का नंबर देखने के लिए अपना रजिस्ट्रेशन पूरा करें। कृपया यह भरें: ${missing.map((m) => LABELS_HI[m] ?? m).join(", ")}।` : `Complete your registration to unlock owner contacts. Please add ${missing.map((m) => LABELS[m] ?? m).join(", ")}.`}</p>
      {missing.includes("name") && <label className="block"><span className="label">{t("Full name", "पूरा नाम")}</span><input className="input" required minLength={2} maxLength={60} value={name} onChange={(e) => setName(e.target.value)} /></label>}
      {missing.includes("gender") && (
        <label className="block"><span className="label">{t("Gender", "लिंग")}</span>
          <select className="input" required value={gender} onChange={(e) => setGender(e.target.value)}>
            <option value="">{t("Select", "चुनें")}</option><option value="female">{t("Female", "महिला")}</option><option value="male">{t("Male", "पुरुष")}</option><option value="other">{t("Other", "अन्य")}</option>
          </select>
        </label>
      )}
      {missing.includes("occupation_type") && (
        <label className="block"><span className="label">{t("You are", "आप हैं")}</span>
          <select className="input" required value={occ} onChange={(e) => setOcc(e.target.value)}>
            <option value="">{t("Select", "चुनें")}</option><option value="student">{t("Student", "छात्र")}</option><option value="working">{t("Working", "नौकरी करते हैं")}</option><option value="other">{t("Other", "अन्य")}</option>
          </select>
        </label>
      )}
      {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
      <button className="btn-primary w-full" disabled={busy}>{busy ? t("Saving…", "सेव हो रहा है…") : t("Save and continue", "सेव करें और आगे बढ़ें")}</button>
      <p className="text-xs text-ink-500">{t("Owners see only your first name until you unlock their contact.", "जब तक आप मालिक का नंबर अनलॉक नहीं करते, उन्हें सिर्फ़ आपका पहला नाम दिखता है।")}</p>
    </form>
  );
}
