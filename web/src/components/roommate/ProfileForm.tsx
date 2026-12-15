"use client";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import type { RoommateProfile } from "@/lib/roommate-types";
import type { City, Locality } from "@/lib/types";
import { useTx } from "../LocaleProvider";
import { ACTIVITIES, DISTRICTS, EXAMS, LANGUAGES, MOVE_IN, QUALIFICATIONS, STATES, STUDY_HOURS } from "@/lib/roommate-labels";

export function ProfileForm({ initial, cities, localities, defaultName }: { initial: RoommateProfile | null; cities: City[]; localities: Locality[]; defaultName: string }) {
  const { t, hi, name } = useTx();
  const router = useRouter();
  const l = initial?.lifestyle;
  const [f, setF] = useState({
    display_name: initial?.display_name ?? defaultName.split(" ")[0] ?? "", age: initial?.age?.toString() ?? "", gender: initial?.gender ?? "",
    looking_for_gender: initial?.looking_for_gender ?? "any", occupation: initial?.occupation ?? "", occupation_type: initial?.occupation_type ?? "working",
    city_id: initial?.city?.id ?? cities[0]?.id ?? 0, budget_min: initial ? String(initial.budget_min / 100) : "3000", budget_max: initial ? String(initial.budget_max / 100) : "6000",
    move_in_when: initial?.move_in_when ?? initial?.move_in ?? "", sharing_pref: initial?.sharing_pref ?? "any",
    has_room: initial?.has_room ?? false, intro: initial?.intro ?? "", is_visible: initial?.is_visible ?? true,
    locality_ids: initial?.localities.map((x) => x.id) ?? ([] as number[]),
    food: l?.food ?? "any", smoking: l?.smoking ?? "no", drinking: l?.drinking ?? "no", sleep_schedule: l?.sleep_schedule ?? "flexible",
    cleanliness: l?.cleanliness ?? 3, guests: l?.guests ?? "sometimes", pets_ok: l?.pets_ok ?? false,
    study_hours: l?.study_hours ?? "", languages: l?.languages ?? ([] as string[]),
    qualification: initial?.qualification ?? "", qualification_subject: initial?.qualification_subject ?? "",
    activities: initial?.activities ?? ([] as string[]), course: initial?.course ?? "", college: initial?.college ?? "",
    exams: initial?.exams ?? ([] as string[]), exam_other: initial?.exam_other ?? "", coaching: initial?.coaching ?? "",
    home_state: initial?.home_state ?? "Uttar Pradesh", home_district: initial?.home_district ?? "", home_village: initial?.home_village ?? "",
  });
  const toggle = (k: "activities" | "exams" | "languages", v: string) => setF((x) => ({ ...x, [k]: x[k].includes(v) ? x[k].filter((i) => i !== v) : x[k].length >= 5 ? x[k] : [...x[k], v] }));
  const chips = (k: "activities" | "exams" | "languages", opts: [string, string, string][], label: string) => (
    <fieldset className="sm:col-span-2"><legend className="label">{label}</legend>
      <div className="flex flex-wrap gap-1.5">{opts.map(([v, en, h]) => { const on = f[k].includes(v); return <button key={v} type="button" aria-pressed={on} onClick={() => toggle(k, v)} className={`chip px-3 py-1.5 ${on ? "bg-brand-600 text-white" : ""}`}>{on ? "✓ " : ""}{hi ? h : en}</button>; })}</div>
    </fieldset>
  );
  // "I am a" follows what they ticked under "What are you doing now".
  const occupationType = f.activities.includes("working") ? "working" : f.activities.some((a) => a === "studying" || a === "preparing") ? "student" : f.activities.length ? "other" : f.occupation_type;
  const set = <K extends keyof typeof f>(k: K, v: (typeof f)[K]) => setF((x) => ({ ...x, [k]: v }));
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState("");

  const radio = (k: "food" | "smoking" | "drinking" | "sleep_schedule" | "guests" | "sharing_pref" | "looking_for_gender" | "study_hours" | "move_in_when", opts: [string, string][], label: string) => (
    <fieldset><legend className="label">{label}</legend>
      <div className="flex flex-wrap gap-1.5">{opts.map(([v, lab]) => <button key={v} type="button" aria-pressed={f[k] === v} onClick={() => set(k, v)} className={`chip px-3 py-1.5 ${f[k] === v ? "bg-brand-600 text-white" : ""}`}>{lab}</button>)}</div>
    </fieldset>
  );

  return (
    <form className="space-y-5" onSubmit={async (e) => {
      e.preventDefault(); setErr("");
      if (!f.move_in_when) { setErr(t("Please choose when you want to move in.", "कृपया चुनें कि आप कब शिफ़्ट होना चाहते हैं।")); return; }
      setBusy(true);
      const s = (v: string) => v.trim() || null;
      try {
        await api("roommate/profile", { method: "PUT", body: {
          display_name: f.display_name, age: Number(f.age), gender: f.gender, looking_for_gender: f.looking_for_gender,
          occupation: f.activities.includes("working") || !f.activities.length ? f.occupation || null : null, occupation_type: occupationType,
          qualification: f.qualification || null, qualification_subject: s(f.qualification_subject), activities: f.activities,
          course: f.activities.includes("studying") ? s(f.course) : null, college: f.activities.includes("studying") ? s(f.college) : null,
          exams: f.activities.includes("preparing") ? f.exams : [], exam_other: f.activities.includes("preparing") && f.exams.includes("other") ? s(f.exam_other) : null,
          coaching: f.activities.includes("preparing") ? s(f.coaching) : null,
          home_state: s(f.home_state), home_district: s(f.home_district), home_village: s(f.home_village), city_id: f.city_id, budget_min: Number(f.budget_min) * 100, budget_max: Number(f.budget_max) * 100,
          move_in_when: f.move_in_when, sharing_pref: f.sharing_pref, has_room: f.has_room, intro: f.intro || null, is_visible: f.is_visible, locality_ids: f.locality_ids,
          lifestyle: { food: f.food, smoking: f.smoking, drinking: f.drinking, sleep_schedule: f.sleep_schedule, cleanliness: f.cleanliness, guests: f.guests, pets_ok: f.pets_ok, study_hours: f.study_hours || null, languages: f.languages },
        } });
        router.push("/dashboard/roommate"); router.refresh();
      } catch (x) { setErr(x instanceof ClientApiError ? x.message : t("Couldn't save.", "सेव नहीं हो सका।")); setBusy(false); }
    }}>
      <section className="card grid gap-4 p-5 sm:grid-cols-2">
        <h2 className="font-bold sm:col-span-2">{t("About you", "आपके बारे में")}</h2>
        <label><span className="label">{t("Display name", "दिखने वाला नाम")}</span><input className="input" required maxLength={40} value={f.display_name} onChange={(e) => set("display_name", e.target.value)} /></label>
        <label><span className="label">{t("Age", "उम्र")}</span><input className="input" inputMode="numeric" required value={f.age} onChange={(e) => set("age", e.target.value.replace(/\D/g, ""))} /><span className="text-xs text-ink-500">{t("Others see an age band only (e.g. 22–25).", "दूसरों को सिर्फ़ उम्र का दायरा दिखता है (जैसे 22–25)।")}</span></label>
        <label><span className="label">{t("Gender", "लिंग")}</span><select className="input" required value={f.gender} onChange={(e) => set("gender", e.target.value)}><option value="">{t("Select", "चुनें")}</option><option value="male">{t("Male", "पुरुष")}</option><option value="female">{t("Female", "महिला")}</option><option value="other">{t("Other", "अन्य")}</option></select></label>
        <label className="sm:col-span-2"><span className="label">{t("Short intro", "छोटा परिचय")}</span><textarea className="input" maxLength={600} value={f.intro} onChange={(e) => set("intro", e.target.value)} placeholder={t("e.g. Bank employee, quiet, early riser. Looking for a clean, vegetarian flatmate.", "जैसे: बैंक कर्मचारी, शांत स्वभाव, सुबह जल्दी उठता हूँ। साफ़-सुथरा, शाकाहारी साथी चाहिए।")} /></label>
      </section>
      <section className="card grid gap-4 p-5 sm:grid-cols-2">
        <h2 className="font-bold sm:col-span-2">{t("Studies & work", "पढ़ाई और काम")} <span className="text-sm font-normal text-ink-500">{t("(optional)", "(ज़रूरी नहीं)")}</span></h2>
        <label><span className="label">{t("Highest qualification", "सबसे ऊँची पढ़ाई")}</span><select className="input" value={f.qualification} onChange={(e) => set("qualification", e.target.value)}><option value="">{t("Select", "चुनें")}</option>{QUALIFICATIONS.map(([v, en, h]) => <option key={v} value={v}>{hi ? h : en}</option>)}</select></label>
        <label><span className="label">{t("Subject / stream", "विषय / स्ट्रीम")}</span><input className="input" maxLength={80} value={f.qualification_subject} onChange={(e) => set("qualification_subject", e.target.value)} placeholder={t("e.g. BSc Maths", "जैसे: BSc गणित")} /></label>
        {chips("activities", ACTIVITIES, t("What are you doing now? (tick all that apply)", "अभी क्या कर रहे हैं? (जितने लागू हों, सब चुनें)"))}
        {f.activities.includes("studying") && <>
          <label><span className="label">{t("Course", "कोर्स")}</span><input className="input" maxLength={80} value={f.course} onChange={(e) => set("course", e.target.value)} placeholder={t("e.g. BA 2nd year", "जैसे: BA द्वितीय वर्ष")} /></label>
          <label><span className="label">{t("College", "कॉलेज")}</span><input className="input" maxLength={120} value={f.college} onChange={(e) => set("college", e.target.value)} /></label>
        </>}
        {f.activities.includes("preparing") && <>
          {chips("exams", EXAMS, t("Which exam? (up to 5)", "कौन सी परीक्षा? (5 तक)"))}
          {f.exams.includes("other") && <label><span className="label">{t("Other exam", "अन्य परीक्षा")}</span><input className="input" maxLength={60} value={f.exam_other} onChange={(e) => set("exam_other", e.target.value)} /></label>}
          <label><span className="label">{t("Coaching (optional)", "कोचिंग (ज़रूरी नहीं)")}</span><input className="input" maxLength={120} value={f.coaching} onChange={(e) => set("coaching", e.target.value)} /></label>
        </>}
        {(f.activities.includes("working") || !f.activities.length) && <label className="sm:col-span-2"><span className="label">{t("Job / business (optional)", "नौकरी / व्यवसाय (ज़रूरी नहीं)")}</span><input className="input" maxLength={100} value={f.occupation} onChange={(e) => set("occupation", e.target.value)} placeholder={t("e.g. Bank clerk, shop owner", "जैसे: बैंक क्लर्क, दुकानदार")} /></label>}
      </section>
      <section className="card grid gap-4 p-5 sm:grid-cols-2">
        <h2 className="font-bold sm:col-span-2">{t("Home town", "आप कहाँ के रहने वाले हैं")} <span className="text-sm font-normal text-ink-500">{t("(optional)", "(ज़रूरी नहीं)")}</span></h2>
        <label><span className="label">{t("State", "राज्य")}</span><input className="input" list="rm-states" maxLength={60} value={f.home_state} onChange={(e) => set("home_state", e.target.value)} /><datalist id="rm-states">{STATES.map((x) => <option key={x} value={x} />)}</datalist></label>
        <label><span className="label">{t("District", "ज़िला")}</span><input className="input" list="rm-districts" maxLength={80} value={f.home_district} onChange={(e) => set("home_district", e.target.value)} placeholder={t("e.g. Sitapur", "जैसे: सीतापुर")} /><datalist id="rm-districts">{DISTRICTS.map((x) => <option key={x} value={x} />)}</datalist></label>
        <label className="sm:col-span-2"><span className="label">{t("Village / town", "गाँव / कस्बा")}</span><input className="input" maxLength={80} value={f.home_village} onChange={(e) => set("home_village", e.target.value)} />
          <span className="text-xs text-ink-500">🔒 {t("Others see only your district and state. Your village is shown only after you both accept the connection.", "दूसरों को सिर्फ़ आपका ज़िला और राज्य दिखेगा। गाँव का नाम तभी दिखेगा जब आप दोनों जुड़ना स्वीकार कर लें।")}</span></label>
      </section>
      <section className="card grid gap-4 p-5 sm:grid-cols-2">
        <h2 className="font-bold sm:col-span-2">{t("What you're looking for", "आपको क्या चाहिए")}</h2>
        <div className="sm:col-span-2">{radio("looking_for_gender", [["any", t("Anyone", "कोई भी")], ["male", t("Male only", "सिर्फ़ पुरुष")], ["female", t("Female only", "सिर्फ़ महिला")]], t("Live with", "किसके साथ रहना है"))}</div>
        <label><span className="label">{t("City", "शहर")}</span><select className="input" value={f.city_id} onChange={(e) => set("city_id", Number(e.target.value))}>{cities.map((c) => <option key={c.id} value={c.id}>{name(c)}</option>)}</select></label>
        <div className="sm:col-span-2">{radio("move_in_when", MOVE_IN.map(([v, en, h]) => [v, hi ? h : en]), t("When do you want to move in?", "कब शिफ़्ट होना है?"))}</div>
        <label><span className="label">{t("Budget from (₹/month)", "बजट कम से कम (₹/महीना)")}</span><input className="input" inputMode="numeric" required value={f.budget_min} onChange={(e) => set("budget_min", e.target.value.replace(/\D/g, ""))} /></label>
        <label><span className="label">{t("Budget up to (₹/month)", "बजट ज़्यादा से ज़्यादा (₹/महीना)")}</span><input className="input" inputMode="numeric" required value={f.budget_max} onChange={(e) => set("budget_max", e.target.value.replace(/\D/g, ""))} /></label>
        <div className="sm:col-span-2">{radio("sharing_pref", [["any", t("Either", "कोई भी")], ["shared", t("Shared room OK", "साझा कमरा चलेगा")], ["private", t("Private room only", "सिर्फ़ अलग कमरा")]], t("Room", "कमरा"))}</div>
        <fieldset className="sm:col-span-2"><legend className="label">{t("Preferred localities (up to 5 — leave empty for any)", "पसंदीदा मोहल्ले (5 तक — कोई भी चलेगा तो खाली छोड़ें)")}</legend>
          <div className="flex flex-wrap gap-1.5">{localities.map((x) => { const on = f.locality_ids.includes(x.id); return (
            <button key={x.id} type="button" aria-pressed={on} disabled={!on && f.locality_ids.length >= 5} onClick={() => set("locality_ids", on ? f.locality_ids.filter((i) => i !== x.id) : [...f.locality_ids, x.id])}
              className={`chip ${on ? "bg-brand-600 text-white" : ""}`}>{name(x)}</button>); })}</div>
        </fieldset>
        <label className="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" className="accent-brand-600" checked={f.has_room} onChange={(e) => set("has_room", e.target.checked)} />{t("I already have a place and need a flatmate", "मेरे पास जगह है, मुझे साथी चाहिए")}</label>
      </section>
      <section className="card grid gap-4 p-5">
        <h2 className="font-bold">{t("Lifestyle", "रहन-सहन")}</h2>
        {radio("food", [["veg", t("Vegetarian", "शाकाहारी")], ["eggetarian", t("Eggetarian", "अंडा खाते हैं")], ["nonveg", t("Non-veg", "मांसाहारी")], ["any", t("No preference", "कोई पसंद नहीं")]], t("Food", "खाना"))}
        {radio("smoking", [["no", t("Non-smoker", "धूम्रपान नहीं")], ["outside", t("Smoke outside only", "सिर्फ़ बाहर धूम्रपान")], ["yes", t("Smoker", "धूम्रपान करते हैं")]], t("Smoking", "धूम्रपान"))}
        {radio("drinking", [["no", t("Don't drink", "शराब नहीं")], ["socially", t("Socially", "कभी-कभार")], ["yes", t("Regularly", "नियमित")]], t("Drinking", "शराब"))}
        {radio("sleep_schedule", [["early", t("Early sleeper", "जल्दी सोते हैं")], ["late", t("Night owl", "देर रात तक जागते हैं")], ["flexible", t("Flexible", "तय नहीं")]], t("Sleep", "सोने का समय"))}
        {radio("study_hours", STUDY_HOURS.map(([v, en, h]) => [v, hi ? h : en]), t("Study / work hours", "पढ़ाई / काम का समय"))}
        {radio("guests", [["rarely", t("Rarely", "कभी-कभार")], ["sometimes", t("Sometimes", "कभी-कभी")], ["often", t("Often", "अक्सर")]], t("Guests over", "मेहमान आना"))}
        <label><span className="label">{t("Cleanliness:", "साफ़-सफ़ाई:")} {[["", ""], ["Relaxed", "बेफ़िक्र"], ["Easy-going", "आराम से"], ["Average", "सामान्य"], ["Tidy", "साफ़-सुथरा"], ["Very tidy", "बहुत साफ़-सुथरा"]].map(([e, h]) => t(e, h))[f.cleanliness]}</span>
          <input type="range" min={1} max={5} value={f.cleanliness} onChange={(e) => set("cleanliness", Number(e.target.value))} className="w-full accent-brand-600" /></label>
        {chips("languages", LANGUAGES, t("Languages you speak", "आप कौन सी भाषाएँ बोलते हैं"))}
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="accent-brand-600" checked={f.pets_ok} onChange={(e) => set("pets_ok", e.target.checked)} />{t("Okay with pets", "पालतू जानवर चलेंगे")}</label>
      </section>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="accent-brand-600" checked={f.is_visible} onChange={(e) => set("is_visible", e.target.checked)} />{t("Show my profile to potential roommates", "मेरी प्रोफ़ाइल संभावित रूममेट को दिखाएँ")}</label>
      {err && <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-800">{err}</p>}
      <button className="btn-primary" disabled={busy}>{busy ? t("Saving…", "सेव हो रहा है…") : t("Save & see matches", "सेव करें और मिलान देखें")}</button>
    </form>
  );
}
