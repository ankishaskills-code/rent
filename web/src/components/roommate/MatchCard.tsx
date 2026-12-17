"use client";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { inr } from "@/lib/format";
import type { Match, RoommateProfile } from "@/lib/roommate-types";
import { useTx } from "../LocaleProvider";
import { EXAMS, LANGUAGES, MOVE_IN, QUALIFICATIONS, STUDY_HOURS, label, reasonText } from "@/lib/roommate-labels";

const LABEL: Record<string, string> = { veg: "Veg", nonveg: "Non-veg", eggetarian: "Eggetarian", early: "Early sleeper", late: "Night owl", flexible: "Flexible sleep" };
const LABEL_HI: Record<string, string> = { veg: "शाकाहारी", nonveg: "मांसाहारी", eggetarian: "अंडा खाते हैं", early: "जल्दी सोते हैं", late: "देर रात तक जागते हैं", flexible: "सोने का समय तय नहीं" };
const GENDER_HI: Record<string, string> = { male: "पुरुष", female: "महिला", other: "अन्य" };

export function MatchCard({ p, match, connection }: { p: RoommateProfile; match: Match; connection: { id: number; status: string } | null }) {
  const { t, hi, name } = useTx();
  const L = hi ? LABEL_HI : LABEL;
  const router = useRouter();
  const [msg, setMsg] = useState("");
  const [note, setNote] = useState("");
  const [open, setOpen] = useState(false);
  const tone = match.score >= 75 ? "text-brand-700 bg-brand-50" : match.score >= 50 ? "text-accent-600 bg-accent-500/10" : "text-ink-700 bg-ink-100";

  async function connect() {
    try { await api("roommate/connections", { body: { profile_id: p.id, message: note || undefined } }); setMsg(t("Request sent! If they accept, you will both see each other's mobile number and can chat.", "अनुरोध भेज दिया! अगर वे स्वीकार करते हैं, तो आप दोनों एक-दूसरे का मोबाइल नंबर देख पाएँगे और चैट कर सकेंगे।")); setOpen(false); router.refresh(); }
    catch (e) {
      // A phone number / email / link in the note is refused by the server: say so in the page's language.
      setMsg(e instanceof ClientApiError && e.errors?.message
        ? t("Please remove the phone number, email or link. Your number is shared automatically once they accept.", "कृपया फ़ोन नंबर, ईमेल या लिंक हटाएँ। स्वीकार होने पर आपका नंबर अपने-आप दिख जाएगा।")
        : e instanceof ClientApiError ? e.message : t("Couldn't send.", "भेजा नहीं जा सका।"));
    }
  }
  async function report() {
    const d = window.prompt(t("What's wrong with this profile?", "इस प्रोफ़ाइल में क्या ग़लत है?"));
    if (!d) return;
    try { await api("reports", { body: { type: "roommate_profile", id: String(p.id), reason: "other", details: d } }); setMsg(t("Reported. Thank you.", "शिकायत भेज दी गई। धन्यवाद।")); }
    catch (e) { setMsg(e instanceof ClientApiError ? e.message : t("Couldn't report.", "शिकायत नहीं भेजी जा सकी।")); }
  }

  return (
    <article className="card flex flex-col p-4">
      <div className="flex items-start gap-3">
        {p.photo_url ? /* eslint-disable-next-line @next/next/no-img-element */ <img src={p.photo_url} alt="" className="h-14 w-14 rounded-full object-cover" />
          : <span className="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-brand-100 text-xl font-bold text-brand-700">{p.display_name.charAt(0)}</span>}
        <div className="min-w-0 flex-1">
          <p className="font-bold">{p.display_name}</p>
          <p className="text-sm text-ink-500">{p.age_band} · <span className="capitalize">{hi ? GENDER_HI[p.gender] ?? p.gender : p.gender}</span> · {p.occupation_type === "student" ? t("Student", "छात्र") : p.occupation_type === "working" ? t("Working", "नौकरी") : t("Other", "अन्य")}</p>
          <p className="text-sm text-ink-500">{inr(p.budget_min)}–{inr(p.budget_max)} · {t("Move in:", "शिफ़्ट:")} {p.move_in ? label(MOVE_IN, p.move_in, hi) : p.move_in_month}</p>
        </div>
        <div className={`rounded-xl px-3 py-2 text-center ${tone}`} aria-label={hi ? `मेल ${match.score} / 100` : `Compatibility ${match.score} out of 100`}><p className="text-2xl font-extrabold leading-none">{match.score}</p><p className="text-[10px] font-semibold">/100</p></div>
      </div>
      <BackgroundLines p={p} />
      {p.intro && <p className="mt-3 line-clamp-3 text-sm text-ink-700">{p.intro}</p>}
      <ul className="mt-3 space-y-0.5 text-sm">
        {match.reasons.slice(0, 4).map((r) => <li key={r} className="text-brand-700">✓ {reasonText(r, hi)}</li>)}
        {match.cautions.slice(0, 2).map((c) => <li key={c} className="text-accent-600">! {reasonText(c, hi)}</li>)}
      </ul>
      <div className="mt-3 flex flex-wrap gap-1.5">
        {p.localities.slice(0, 3).map((l) => <span key={l.id} className="chip">{name(l as { name: string; name_hi?: string | null })}</span>)}
        {p.lifestyle && [L[p.lifestyle.food], p.lifestyle.smoking === "no" ? t("Non-smoker", "धूम्रपान नहीं") : null, L[p.lifestyle.sleep_schedule],
          p.lifestyle.study_hours ? `${t("Studies/works:", "पढ़ाई/काम:")} ${label(STUDY_HOURS, p.lifestyle.study_hours, hi)}` : null,
          (p.lifestyle.languages ?? []).length ? (p.lifestyle.languages ?? []).slice(0, 3).map((x) => label(LANGUAGES, x, hi)).join(", ") : null].filter(Boolean).map((x) => <span key={x} className="chip">{x}</span>)}
        {p.has_room && <span className="chip bg-accent-500/15">{t("Has a place", "जगह है")}</span>}
      </div>
      {p.linked_listing && <Link href={p.linked_listing.url_path} className="mt-2 text-sm text-brand-700 underline">{t("See their room:", "उनका कमरा देखें:")} {p.linked_listing.title}</Link>}
      <div className="mt-auto pt-4">
        {connection?.status === "accepted" ? <Link href="/dashboard/roommate?tab=connected" className="btn-outline w-full">{t("Connected — see number & chat", "जुड़ गए — नंबर देखें और चैट करें")}</Link>
          : connection?.status === "pending_sent" ? <p className="text-center text-sm text-ink-500">{t("Request sent · waiting for reply", "अनुरोध भेजा · जवाब का इंतज़ार")}</p>
          : connection?.status === "pending_received" ? <Link href="/dashboard/roommate?tab=requests" className="btn-primary w-full">{t("They want to connect — respond", "वे जुड़ना चाहते हैं — जवाब दें")}</Link>
          : open ? (
            <div className="space-y-2">
              <textarea className="input" maxLength={300} placeholder={t("Say hi (optional)", "नमस्ते लिखें (ज़रूरी नहीं)")} value={note} onChange={(e) => setNote(e.target.value)} />
              <p className="text-xs text-ink-500">{t("Don't write your phone number here. It is shared automatically, only if they accept your request.", "यहाँ अपना फ़ोन नंबर न लिखें। वे अनुरोध स्वीकार करेंगे तभी आपका नंबर अपने-आप दिखेगा।")}</p>
              <div className="flex gap-2"><button className="btn-primary flex-1" onClick={connect}>{t("Send request", "अनुरोध भेजें")}</button><button className="btn-ghost" onClick={() => setOpen(false)}>{t("Cancel", "रद्द करें")}</button></div>
            </div>
          ) : <button className="btn-primary w-full" onClick={() => setOpen(true)} disabled={connection?.status === "rejected"}>{connection?.status === "rejected" ? t("Not available", "उपलब्ध नहीं") : t("Connect", "जुड़ें")}</button>}
        {msg && <p role="status" className="mt-2 text-sm text-ink-700">{msg}</p>}
        <button className="mt-2 w-full text-center text-xs text-ink-500 hover:text-red-700" onClick={report}>{t("Report profile", "प्रोफ़ाइल की शिकायत करें")}</button>
      </div>
    </article>
  );
}

/** Studies, exam preparation and home town — one short line each, only what they filled in. */
export function BackgroundLines({ p }: { p: RoommateProfile }) {
  const { t, hi } = useTx();
  const acts = p.activities ?? [];
  const study = [p.qualification ? label(QUALIFICATIONS, p.qualification, hi).replace(/ \(.*\)$/, "") : null, p.qualification_subject].filter(Boolean).join(" · ");
  const exams = (p.exams ?? []).map((e) => (e === "other" ? p.exam_other || label(EXAMS, e, hi) : label(EXAMS, e, hi))).join(", ");
  const now = [
    acts.includes("studying") ? [p.course, p.college].filter(Boolean).join(", ") || t("Studying in college", "कॉलेज में पढ़ाई") : null,
    acts.includes("preparing") ? (exams ? `${t("Preparing for", "तैयारी:")} ${exams}` : t("Preparing for a competitive exam", "प्रतियोगी परीक्षा की तैयारी")) : null,
    acts.includes("working") ? p.occupation || t("Working", "नौकरी / व्यवसाय") : null,
    acts.includes("job_seeking") ? t("Looking for a job", "नौकरी की तलाश") : null,
  ].filter(Boolean).join(" · ");
  const home = [p.home_village, p.home_district, p.home_state].filter(Boolean).join(", ");
  if (!study && !now && !home) return null;
  return (
    <ul className="mt-3 space-y-0.5 text-sm text-ink-700">
      {study && <li>🎓 {study}</li>}
      {now && <li>📚 {now}</li>}
      {home && <li>🏠 {t("From:", "रहने वाले:")} {home}</li>}
    </ul>
  );
}
