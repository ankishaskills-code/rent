"use client";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { relativeTime } from "@/lib/format";
import type { Me } from "@/lib/types";
import { Action } from "./Action";
import { useTx } from "../LocaleProvider";

type Session = { id: number; device_name: string; last_used_at: string | null; is_current: boolean };
type Blocked = { user_id: number; display_name: string | null };

function useSubmit() {
  const { t } = useTx();
  const router = useRouter();
  const [state, setState] = useState<{ busy: boolean; msg: string; err: boolean }>({ busy: false, msg: "", err: false });
  const run = async (fn: () => Promise<unknown>, ok: string) => {
    setState({ busy: true, msg: "", err: false });
    try { await fn(); setState({ busy: false, msg: ok, err: false }); router.refresh(); }
    catch (e) { setState({ busy: false, msg: e instanceof ClientApiError ? e.message : t("Failed.", "नहीं हो सका।"), err: true }); }
  };
  return { ...state, run };
}

function Msg({ s }: { s: { msg: string; err: boolean } }) {
  return s.msg ? <p role={s.err ? "alert" : "status"} className={`text-sm ${s.err ? "text-red-700" : "text-brand-700"}`}>{s.msg}</p> : null;
}

export function ProfileForms({ me, sessions, blocks }: { me: Me; sessions: Session[]; blocks: Blocked[] }) {
  const { t, hi } = useTx();
  const p = useSubmit(), pw = useSubmit(), av = useSubmit();
  const [name, setName] = useState(me.name ?? "");
  const [email, setEmail] = useState(me.email ?? "");
  const [locale, setLocale] = useState(me.locale);
  const [occ, setOcc] = useState(me.tenant_profile?.occupation_type ?? "");
  const [gender, setGender] = useState(me.tenant_profile?.gender ?? "");
  const [cur, setCur] = useState(""); const [np, setNp] = useState(""); const [np2, setNp2] = useState("");
  const isOwner = me.roles.some((r) => ["owner", "pg_owner", "agent"].includes(r));
  const [biz, setBiz] = useState(me.owner_profile?.business_name ?? "");
  const [gstin, setGstin] = useState(me.owner_profile?.gstin ?? "");

  return (
    <div className="space-y-6">
      <form className="card space-y-4 p-5" onSubmit={(e) => { e.preventDefault(); p.run(() => api("me", { method: "PATCH", body: {
        name, email: email || null, locale,
        tenant_profile: { occupation_type: occ || null, gender: gender || null },
        ...(isOwner ? { owner_profile: { business_name: biz || null, gstin: gstin || null } } : {}),
      } }), t("Profile saved.", "प्रोफ़ाइल सेव हो गई।")); }}>
        <h2 className="font-bold">{t("Personal details", "निजी जानकारी")}</h2>
        <div className="grid gap-4 sm:grid-cols-2">
          <label><span className="label">{t("Name", "नाम")}</span><input className="input" required minLength={2} value={name} onChange={(e) => setName(e.target.value)} /></label>
          <label><span className="label">{t("Mobile", "मोबाइल")}</span><input className="input bg-ink-100" value={`+${me.phone}`} disabled /></label>
          <label><span className="label">{t("Email (for invoices)", "ईमेल (रसीद के लिए)")}</span><input className="input" type="email" value={email} onChange={(e) => setEmail(e.target.value)} /></label>
          <label><span className="label">{t("Language", "भाषा")}</span><select className="input" value={locale} onChange={(e) => setLocale(e.target.value)}><option value="en">English</option><option value="hi">हिन्दी</option></select></label>
          <label><span className="label">{t("I am", "मैं हूँ")}</span><select className="input" value={occ} onChange={(e) => setOcc(e.target.value)}><option value="">—</option><option value="student">{t("Student", "छात्र")}</option><option value="working">{t("Working professional", "नौकरी करता/करती हूँ")}</option><option value="other">{t("Other", "अन्य")}</option></select></label>
          <label><span className="label">{t("Gender", "लिंग")}</span><select className="input" value={gender} onChange={(e) => setGender(e.target.value)}><option value="">{t("Prefer not to say", "नहीं बताना")}</option><option value="male">{t("Male", "पुरुष")}</option><option value="female">{t("Female", "महिला")}</option><option value="other">{t("Other", "अन्य")}</option></select></label>
          {isOwner && <>
            <label><span className="label">{t("Business / PG name", "व्यवसाय / पीजी का नाम")}</span><input className="input" value={biz} onChange={(e) => setBiz(e.target.value)} /></label>
            <label><span className="label">{t("GSTIN (optional, for GST invoices)", "GSTIN (ज़रूरी नहीं, GST रसीद के लिए)")}</span><input className="input uppercase" maxLength={15} value={gstin} onChange={(e) => setGstin(e.target.value.toUpperCase())} /></label>
          </>}
        </div>
        <Msg s={p} />
        <button className="btn-primary" disabled={p.busy}>{t("Save", "सेव करें")}</button>
      </form>

      <div className="card space-y-3 p-5">
        <h2 className="font-bold">{t("Profile photo", "प्रोफ़ाइल फ़ोटो")}</h2>
        <input type="file" accept="image/jpeg,image/png,image/webp" className="text-sm" aria-label={t("Upload profile photo", "प्रोफ़ाइल फ़ोटो अपलोड करें")}
          onChange={(e) => { const f = e.target.files?.[0]; if (!f) return; const fd = new FormData(); fd.append("avatar", f); av.run(() => api("me/avatar", { form: fd }), t("Photo updated.", "फ़ोटो बदल गई।")); }} />
        <Msg s={av} />
      </div>

      {!isOwner && (
        <div className="card flex flex-wrap items-center justify-between gap-3 p-5">
          <div><h2 className="font-bold">{t("Want to list a property?", "प्रॉपर्टी किराये पर देनी है?")}</h2><p className="text-sm text-ink-500">{t("Add an owner profile to your account — you keep your tenant features too.", "अपने खाते में मालिक प्रोफ़ाइल जोड़ें — किराएदार वाली सुविधाएँ भी बनी रहेंगी।")}</p></div>
          <div className="flex flex-wrap gap-2">
            <Action path="me/roles" body={{ role: "owner" }} label={t("Home / rooms", "घर / कमरे")} className="btn-primary px-3 py-2 text-sm" />
            <Action path="me/roles" body={{ role: "pg_owner" }} label={t("PG / hostel", "पीजी / हॉस्टल")} className="btn-outline px-3 py-2 text-sm" />
            <Action path="me/roles" body={{ role: "agent" }} label={t("Property dealer", "प्रॉपर्टी डीलर")} className="btn-outline px-3 py-2 text-sm" />
          </div>
        </div>
      )}

      <form className="card space-y-4 p-5" onSubmit={(e) => { e.preventDefault(); if (np !== np2) return; pw.run(() => api("me/password", { method: "PUT", body: { current_password: cur || undefined, password: np, password_confirmation: np2 } }), t("Password updated. Other devices were signed out.", "पासवर्ड बदल गया। बाकी डिवाइस से लॉग आउट कर दिया गया।")); }}>
        <h2 className="font-bold">{me.has_password ? t("Change password", "पासवर्ड बदलें") : t("Set a password (optional)", "पासवर्ड बनाएँ (ज़रूरी नहीं)")}</h2>
        <p className="text-sm text-ink-500">{t("You can always log in with an OTP. A password is a backup if SMS is slow.", "आप हमेशा OTP से लॉग इन कर सकते हैं। SMS देर से आए तो पासवर्ड काम आता है।")}</p>
        <div className="grid gap-4 sm:grid-cols-3">
          {me.has_password && <label><span className="label">{t("Current", "मौजूदा")}</span><input className="input" type="password" autoComplete="current-password" value={cur} onChange={(e) => setCur(e.target.value)} required /></label>}
          <label><span className="label">{t("New (8+ letters & numbers)", "नया (8+ अक्षर और अंक)")}</span><input className="input" type="password" autoComplete="new-password" minLength={8} value={np} onChange={(e) => setNp(e.target.value)} required /></label>
          <label><span className="label">{t("Confirm", "दोबारा लिखें")}</span><input className="input" type="password" autoComplete="new-password" value={np2} onChange={(e) => setNp2(e.target.value)} required /></label>
        </div>
        {np2 && np !== np2 && <p className="text-sm text-red-700">{t("Passwords don't match.", "पासवर्ड मेल नहीं खाते।")}</p>}
        <Msg s={pw} />
        <button className="btn-primary" disabled={pw.busy}>{t("Save password", "पासवर्ड सेव करें")}</button>
      </form>

      <div className="card p-5">
        <h2 className="font-bold">{t("Logged-in devices", "लॉग इन डिवाइस")}</h2>
        <ul className="mt-3 divide-y divide-ink-100 text-sm">
          {sessions.map((s) => (
            <li key={s.id} className="flex items-center justify-between gap-3 py-2">
              <span>{s.device_name} {s.is_current && <span className="chip ml-1">{t("This device", "यह डिवाइस")}</span>}<span className="block text-xs text-ink-500">{t("Last active", "आख़िरी बार")} {relativeTime(s.last_used_at, hi) || "—"}</span></span>
              {!s.is_current && <Action path={`auth/sessions/${s.id}`} method="DELETE" label={t("Sign out", "लॉग आउट करें")} />}
            </li>
          ))}
        </ul>
      </div>

      {blocks.length > 0 && (
        <div className="card p-5">
          <h2 className="font-bold">{t("Blocked users", "ब्लॉक किए गए लोग")}</h2>
          <ul className="mt-3 divide-y divide-ink-100 text-sm">
            {blocks.map((b) => <li key={b.user_id} className="flex items-center justify-between py-2">{b.display_name}<Action path={`blocks/${b.user_id}`} method="DELETE" label={t("Unblock", "अनब्लॉक करें")} /></li>)}
          </ul>
        </div>
      )}

      <HideProfile hidden={!!me.profile_hidden} />

      <div className="card border-red-200 p-5">
        <h2 className="font-bold text-red-800">{t("Delete account", "खाता हटाएँ")}</h2>
        <p className="mt-1 text-sm text-ink-700">{t("Your listings are hidden immediately and your data is permanently removed after 30 days. Log in again before then to cancel.", "आपकी प्रॉपर्टी तुरंत छिप जाएँगी और 30 दिन बाद आपका डेटा हमेशा के लिए हट जाएगा। रद्द करने के लिए उससे पहले दोबारा लॉग इन करें।")}</p>
        <button className="btn mt-3 bg-red-600 text-white hover:bg-red-700" onClick={async () => {
          if (!window.confirm(t("Delete your account? You can cancel by logging in within 30 days.", "अपना खाता हटाएँ? 30 दिन के अंदर लॉग इन करके इसे रद्द कर सकते हैं।"))) return;
          await api("me", { method: "DELETE", body: {} });
          await fetch("/api/auth/logout", { method: "POST", headers: { "X-RM-CSRF": "1" } });
          window.location.href = "/";
        }}>{t("Request account deletion", "खाता हटाने का अनुरोध करें")}</button>
      </div>
    </div>
  );
}

/** "Hide my profile": listings and roommate profile go off the site; nothing is deleted and it can be undone any time. */
function HideProfile({ hidden }: { hidden: boolean }) {
  const { t } = useTx();
  const s = useSubmit();
  return (
    <div className={`card p-5 ${hidden ? "border-amber-300 bg-amber-50" : ""}`}>
      <h2 className="font-bold">{t("Hide my profile", "मेरी प्रोफ़ाइल छिपाएँ")}</h2>
      <p className="mt-1 text-sm text-ink-700">{hidden
        ? t("Your profile is hidden: your listings and roommate profile are not shown to anyone. Nothing is deleted.", "आपकी प्रोफ़ाइल छिपी हुई है: आपकी लिस्टिंग और रूममेट प्रोफ़ाइल किसी को नहीं दिख रही। कुछ भी डिलीट नहीं हुआ।")
        : t("Take your listings and roommate profile off the site without deleting anything. You can still log in, chat and edit, and show them again any time.", "कुछ भी डिलीट किए बिना अपनी लिस्टिंग और रूममेट प्रोफ़ाइल साइट से हटा दें। आप लॉग इन, चैट और बदलाव कर सकते हैं, और जब चाहें फिर से दिखा सकते हैं।")}</p>
      <button type="button" disabled={s.busy} className={`mt-3 ${hidden ? "btn-primary" : "btn-outline"}`} onClick={() => {
        if (!hidden && !window.confirm(t("Hide your profile? Your listings and roommate profile will not be shown to anyone.", "अपनी प्रोफ़ाइल छिपाएँ? आपकी लिस्टिंग और रूममेट प्रोफ़ाइल किसी को नहीं दिखेगी।"))) return;
        s.run(() => api("me", { method: "PATCH", body: { profile_hidden: !hidden } }),
          hidden ? t("Your profile is visible again.", "आपकी प्रोफ़ाइल फिर से दिख रही है।") : t("Your profile is hidden.", "आपकी प्रोफ़ाइल छिप गई है।"));
      }}>{hidden ? t("Show my profile again", "प्रोफ़ाइल फिर से दिखाएँ") : t("Hide my profile", "प्रोफ़ाइल छिपाएँ")}</button>
      {s.msg && <p role={s.err ? "alert" : "status"} className={`mt-2 text-sm ${s.err ? "text-red-700" : "text-brand-700"}`}>{s.msg}</p>}
    </div>
  );
}
