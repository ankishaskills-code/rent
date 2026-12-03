"use client";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import type { RoommateProfile } from "@/lib/roommate-types";
import type { City, Locality } from "@/lib/types";

export function ProfileForm({ initial, cities, localities, defaultName }: { initial: RoommateProfile | null; cities: City[]; localities: Locality[]; defaultName: string }) {
  const router = useRouter();
  const l = initial?.lifestyle;
  const [f, setF] = useState({
    display_name: initial?.display_name ?? defaultName.split(" ")[0] ?? "", age: initial?.age?.toString() ?? "", gender: initial?.gender ?? "",
    looking_for_gender: initial?.looking_for_gender ?? "any", occupation: initial?.occupation ?? "", occupation_type: initial?.occupation_type ?? "working",
    city_id: initial?.city?.id ?? cities[0]?.id ?? 0, budget_min: initial ? String(initial.budget_min / 100) : "3000", budget_max: initial ? String(initial.budget_max / 100) : "6000",
    move_in_date: initial?.move_in_date ?? new Date(Date.now() + 14 * 864e5).toISOString().slice(0, 10), sharing_pref: initial?.sharing_pref ?? "any",
    has_room: initial?.has_room ?? false, intro: initial?.intro ?? "", is_visible: initial?.is_visible ?? true,
    locality_ids: initial?.localities.map((x) => x.id) ?? ([] as number[]),
    food: l?.food ?? "any", smoking: l?.smoking ?? "no", drinking: l?.drinking ?? "no", sleep_schedule: l?.sleep_schedule ?? "flexible",
    cleanliness: l?.cleanliness ?? 3, guests: l?.guests ?? "sometimes", pets_ok: l?.pets_ok ?? false,
  });
  const set = <K extends keyof typeof f>(k: K, v: (typeof f)[K]) => setF((x) => ({ ...x, [k]: v }));
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState("");

  const radio = (k: "food" | "smoking" | "drinking" | "sleep_schedule" | "guests" | "sharing_pref" | "looking_for_gender", opts: [string, string][], label: string) => (
    <fieldset><legend className="label">{label}</legend>
      <div className="flex flex-wrap gap-1.5">{opts.map(([v, t]) => <button key={v} type="button" aria-pressed={f[k] === v} onClick={() => set(k, v)} className={`chip px-3 py-1.5 ${f[k] === v ? "bg-brand-600 text-white" : ""}`}>{t}</button>)}</div>
    </fieldset>
  );

  return (
    <form className="space-y-5" onSubmit={async (e) => {
      e.preventDefault(); setBusy(true); setErr("");
      try {
        await api("roommate/profile", { method: "PUT", body: {
          display_name: f.display_name, age: Number(f.age), gender: f.gender, looking_for_gender: f.looking_for_gender, occupation: f.occupation || null,
          occupation_type: f.occupation_type, city_id: f.city_id, budget_min: Number(f.budget_min) * 100, budget_max: Number(f.budget_max) * 100,
          move_in_date: f.move_in_date, sharing_pref: f.sharing_pref, has_room: f.has_room, intro: f.intro || null, is_visible: f.is_visible, locality_ids: f.locality_ids,
          lifestyle: { food: f.food, smoking: f.smoking, drinking: f.drinking, sleep_schedule: f.sleep_schedule, cleanliness: f.cleanliness, guests: f.guests, pets_ok: f.pets_ok },
        } });
        router.push("/dashboard/roommate"); router.refresh();
      } catch (x) { setErr(x instanceof ClientApiError ? x.message : "Couldn't save."); setBusy(false); }
    }}>
      <section className="card grid gap-4 p-5 sm:grid-cols-2">
        <h2 className="font-bold sm:col-span-2">About you</h2>
        <label><span className="label">Display name</span><input className="input" required maxLength={40} value={f.display_name} onChange={(e) => set("display_name", e.target.value)} /></label>
        <label><span className="label">Age</span><input className="input" inputMode="numeric" required value={f.age} onChange={(e) => set("age", e.target.value.replace(/\D/g, ""))} /><span className="text-xs text-ink-500">Others see an age band only (e.g. 22–25).</span></label>
        <label><span className="label">Gender</span><select className="input" required value={f.gender} onChange={(e) => set("gender", e.target.value)}><option value="">Select</option><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option></select></label>
        <label><span className="label">I am a</span><select className="input" value={f.occupation_type} onChange={(e) => set("occupation_type", e.target.value)}><option value="working">Working professional</option><option value="student">Student</option><option value="other">Other</option></select></label>
        <label className="sm:col-span-2"><span className="label">Occupation / college (optional)</span><input className="input" maxLength={100} value={f.occupation} onChange={(e) => set("occupation", e.target.value)} /></label>
        <label className="sm:col-span-2"><span className="label">Short intro</span><textarea className="input" maxLength={600} value={f.intro} onChange={(e) => set("intro", e.target.value)} placeholder="e.g. Bank employee, quiet, early riser. Looking for a clean, vegetarian flatmate." /></label>
      </section>
      <section className="card grid gap-4 p-5 sm:grid-cols-2">
        <h2 className="font-bold sm:col-span-2">What you&apos;re looking for</h2>
        <div className="sm:col-span-2">{radio("looking_for_gender", [["any", "Anyone"], ["male", "Male only"], ["female", "Female only"]], "Live with")}</div>
        <label><span className="label">City</span><select className="input" value={f.city_id} onChange={(e) => set("city_id", Number(e.target.value))}>{cities.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
        <label><span className="label">Move-in date</span><input type="date" className="input" required value={f.move_in_date} min={new Date().toISOString().slice(0, 10)} onChange={(e) => set("move_in_date", e.target.value)} /></label>
        <label><span className="label">Budget from (₹/month)</span><input className="input" inputMode="numeric" required value={f.budget_min} onChange={(e) => set("budget_min", e.target.value.replace(/\D/g, ""))} /></label>
        <label><span className="label">Budget up to (₹/month)</span><input className="input" inputMode="numeric" required value={f.budget_max} onChange={(e) => set("budget_max", e.target.value.replace(/\D/g, ""))} /></label>
        <div className="sm:col-span-2">{radio("sharing_pref", [["any", "Either"], ["shared", "Shared room OK"], ["private", "Private room only"]], "Room")}</div>
        <fieldset className="sm:col-span-2"><legend className="label">Preferred localities (up to 5 — leave empty for any)</legend>
          <div className="flex flex-wrap gap-1.5">{localities.map((x) => { const on = f.locality_ids.includes(x.id); return (
            <button key={x.id} type="button" aria-pressed={on} disabled={!on && f.locality_ids.length >= 5} onClick={() => set("locality_ids", on ? f.locality_ids.filter((i) => i !== x.id) : [...f.locality_ids, x.id])}
              className={`chip ${on ? "bg-brand-600 text-white" : ""}`}>{x.name}</button>); })}</div>
        </fieldset>
        <label className="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" className="accent-brand-600" checked={f.has_room} onChange={(e) => set("has_room", e.target.checked)} />I already have a place and need a flatmate</label>
      </section>
      <section className="card grid gap-4 p-5">
        <h2 className="font-bold">Lifestyle</h2>
        {radio("food", [["veg", "Vegetarian"], ["eggetarian", "Eggetarian"], ["nonveg", "Non-veg"], ["any", "No preference"]], "Food")}
        {radio("smoking", [["no", "Non-smoker"], ["outside", "Smoke outside only"], ["yes", "Smoker"]], "Smoking")}
        {radio("drinking", [["no", "Don't drink"], ["socially", "Socially"], ["yes", "Regularly"]], "Drinking")}
        {radio("sleep_schedule", [["early", "Early sleeper"], ["late", "Night owl"], ["flexible", "Flexible"]], "Sleep")}
        {radio("guests", [["rarely", "Rarely"], ["sometimes", "Sometimes"], ["often", "Often"]], "Guests over")}
        <label><span className="label">Cleanliness: {["", "Relaxed", "Easy-going", "Average", "Tidy", "Very tidy"][f.cleanliness]}</span>
          <input type="range" min={1} max={5} value={f.cleanliness} onChange={(e) => set("cleanliness", Number(e.target.value))} className="w-full accent-brand-600" /></label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="accent-brand-600" checked={f.pets_ok} onChange={(e) => set("pets_ok", e.target.checked)} />Okay with pets</label>
      </section>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="accent-brand-600" checked={f.is_visible} onChange={(e) => set("is_visible", e.target.checked)} />Show my profile to potential roommates</label>
      {err && <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-800">{err}</p>}
      <button className="btn-primary" disabled={busy}>{busy ? "Saving…" : "Save & see matches"}</button>
    </form>
  );
}
