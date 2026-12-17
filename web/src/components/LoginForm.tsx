"use client";
import { useEffect, useRef, useState } from "react";
import type { ConfirmationResult } from "firebase/auth";
import type { FirebaseWebConfig } from "@/lib/firebase-phone";
import { useTx } from "./LocaleProvider";
import { Modal } from "./Modal";
import { ROLE_INFO } from "@/lib/role-info";

type Step = "phone" | "otp" | "signup";
export type AuthConfig = { phone_provider: "server" | "firebase"; firebase: FirebaseWebConfig | null };
const ROLES: [string, string, string][] = [["tenant", "I'm looking for a place", "Rooms, flats or PGs"], ["roommate", "I'm looking for a roommate", "Find someone to share a room or flat with"], ["owner", "I give my home / rooms on rent", "List a home, flat or room"], ["pg_owner", "I run a PG / hostel", "Manage rooms and beds"], ["agent", "I'm a property dealer", "Plots, land, shops — for sale or rent"]];
const ROLES_HI: Record<string, [string, string]> = { tenant: ["मुझे रहने की जगह चाहिए", "कमरा, फ़्लैट या पीजी"], roommate: ["मुझे रूममेट चाहिए", "कमरा या फ़्लैट साझा करने के लिए साथी खोजें"], owner: ["मैं अपना घर / कमरे किराये पर देता हूँ", "मकान, फ़्लैट या कमरा किराये पर दें"], pg_owner: ["मैं पीजी / हॉस्टल चलाता हूँ", "कमरे और बेड संभालें"], agent: ["मैं प्रॉपर्टी डीलर हूँ", "प्लॉट, ज़मीन, दुकान — बिक्री या किराया"] };

async function post(action: string, body: unknown) {
  const res = await fetch(`/api/auth/${action}`, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json", "X-RM-CSRF": "1" }, body: JSON.stringify(body) });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const first = data?.errors ? (Object.values(data.errors)[0] as string[])[0] : undefined;
    throw Object.assign(new Error(first ?? data.message ?? "Something went wrong."), { retryAfter: data.retry_after as number | undefined });
  }
  return data;
}

/** Only allow same-site relative redirects after login. */
function safeNext(raw: string | null): string {
  return raw && raw.startsWith("/") && !raw.startsWith("//") && !raw.startsWith("/\\") ? raw : "/dashboard";
}

export function LoginForm({ next, auth }: { next: string | null; auth?: AuthConfig | null }) {
  const { t: tx, hi } = useTx();
  const fb = auth?.phone_provider === "firebase" ? auth.firebase : null;
  const confirmation = useRef<ConfirmationResult | null>(null);
  const [idToken, setIdToken] = useState("");
  const [step, setStep] = useState<Step>("phone");
  const [phone, setPhone] = useState("");
  const [code, setCode] = useState("");
  const [name, setName] = useState("");
  const [role, setRole] = useState(next?.startsWith("/owner") ? "owner" : "tenant");
  const [isNew, setIsNew] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [cooldown, setCooldown] = useState(0);
  // New accounts: one confirmation of the chosen account type before it is created.
  const [confirming, setConfirming] = useState(false);
  // Firebase: Google's "I'm not a robot" tick box. A tick works for one SMS, so it is drawn again for each send.
  const robotBox = useRef<HTMLDivElement | null>(null);
  const [robotOk, setRobotOk] = useState(false);
  const [robotKey, setRobotKey] = useState(0);
  const showRobot = !!fb && (step === "phone" || (step === "otp" && cooldown <= 0 && !idToken));

  useEffect(() => {
    if (!fb || !showRobot || !robotBox.current) return;
    let alive = true;
    setRobotOk(false);
    import("@/lib/firebase-phone")
      .then(({ renderRobotCheck }) => renderRobotCheck(fb, robotBox.current!, (ok) => { if (alive) setRobotOk(ok); }))
      .catch((e) => { console.error("reCAPTCHA failed to load", e); if (alive) setError(tx("The security check couldn't load. Please check your internet and reload the page.", "सुरक्षा जाँच लोड नहीं हो सकी। इंटरनेट देखें और पेज दोबारा खोलें।")); });
    return () => { alive = false; };
  }, [fb, showRobot, robotKey]);

  useEffect(() => {
    if (cooldown <= 0) return;
    const t = setTimeout(() => setCooldown((c) => c - 1), 1000);
    return () => clearTimeout(t);
  }, [cooldown]);

  async function send(e?: React.FormEvent) {
    e?.preventDefault();
    setBusy(true); setError("");
    try {
      if (fb) {
        const { sendFirebaseCode } = await import("@/lib/firebase-phone");
        try {
          confirmation.current = await sendFirebaseCode(fb, phone);
        } finally {
          setRobotOk(false); // the tick is used up either way
          setRobotKey((k) => k + 1); // fresh box for a retry or a resend
        }
        setIsNew(false); // Firebase doesn't say; the server asks for a name after the code if needed
        setStep("otp");
        setCooldown(60);
        return;
      }
      const r = await post("otp-send", { phone });
      setIsNew(r.is_registered === false);
      setStep("otp");
      setCooldown(r.resend_in ?? 60);
    } catch (err) {
      setError((err as Error).message);
      const ra = (err as { retryAfter?: number }).retryAfter;
      if (ra) setCooldown(ra);
    } finally { setBusy(false); }
  }

  // "Looking for a roommate" is a tenant account; the choice only decides where we go after sign-up.
  const serverRole = role === "roommate" ? "tenant" : role;

  async function verify(e?: React.FormEvent, codeOverride?: string) {
    e?.preventDefault();
    setBusy(true); setError("");
    try {
      if (fb) {
        let token = idToken;
        if (!token) {
          if (!confirmation.current) throw new Error(tx("Please ask for a new code.", "कृपया नया कोड मँगाएँ।"));
          const { confirmFirebaseCode } = await import("@/lib/firebase-phone");
          token = await confirmFirebaseCode(fb, confirmation.current, codeOverride ?? code);
          setIdToken(token);
        }
        const r = await post("firebase", { id_token: token, ...(step === "signup" ? { name, role: serverRole, ...(role === "roommate" ? { signup_as: "roommate" } : {}) } : {}), device_name: "Web browser" });
        if (r.needs_signup) { setIsNew(true); setStep("signup"); setBusy(false); return; }
      } else {
        await post("otp-verify", { phone, code: codeOverride ?? code, ...(isNew ? { name, role: serverRole, ...(role === "roommate" ? { signup_as: "roommate" } : {}) } : {}), device_name: "Web browser" });
      }
      // A new "looking for a roommate" account goes straight to the roommate profile form.
      window.location.href = isNew && role === "roommate" && !next ? "/dashboard/roommate/edit" : safeNext(next);
    } catch (err) { setError((err as Error).message); setBusy(false); }
  }

  return (
    <div className="card mx-auto w-full max-w-md p-6 sm:p-8">
      <h1 className="text-2xl font-bold">{step === "phone" ? tx("Log in or sign up", "लॉग इन या साइन अप करें") : step === "signup" || isNew ? tx("Create your account", "अपना खाता बनाएँ") : tx("Enter the code", "कोड डालें")}</h1>
      {step === "phone" ? (
        <form onSubmit={send} className="mt-6 space-y-4">
          <div>
            <label className="label" htmlFor="phone">{tx("Mobile number", "मोबाइल नंबर")}</label>
            <div className="flex">
              <span className="inline-flex items-center rounded-l-lg border border-r-0 border-ink-300 bg-ink-100 px-3 text-sm text-ink-700">+91</span>
              <input id="phone" className="input rounded-l-none" inputMode="numeric" autoComplete="tel-national" maxLength={10} pattern="[6-9][0-9]{9}" required
                placeholder="98765 43210" value={phone} onChange={(e) => setPhone(e.target.value.replace(/\D/g, ""))} />
            </div>
            <p className="mt-1 text-xs text-ink-500">{tx("We'll send a 6-digit code by SMS. Your number is never shown publicly.", "हम SMS से 6 अंकों का कोड भेजेंगे। आपका नंबर कभी सबको नहीं दिखाया जाता।")}</p>
          </div>
          {fb && <RobotBox boxRef={robotBox} ok={robotOk} />}
          {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
          <button className="btn-primary w-full" disabled={busy || phone.length !== 10 || cooldown > 0 || (!!fb && !robotOk)}>{busy ? tx("Sending…", "भेजा जा रहा है…") : cooldown > 0 ? tx(`Try again in ${cooldown}s`, `${cooldown} सेकंड बाद दोबारा कोशिश करें`) : tx("Send code", "कोड भेजें")}</button>
        </form>
      ) : (
        <form onSubmit={(e) => { if (isNew) { e.preventDefault(); setConfirming(true); return; } verify(e); }} className="mt-6 space-y-4">
          {step === "signup" ? (
            <p className="text-sm text-ink-700">{hi ? `+91 ${phone} सत्यापित हो गया। अपने बारे में थोड़ा बताएँ।` : `+91 ${phone} is verified. Tell us a little about you.`}</p>
          ) : (<>
          <p className="text-sm text-ink-700">{hi ? `कोड +91 ${phone} पर भेजा गया।` : `Code sent to +91 ${phone}.`} <button type="button" className="font-semibold text-brand-700" onClick={() => { setStep("phone"); setCode(""); setIdToken(""); }}>{tx("Change", "बदलें")}</button></p>
          <div>
            <label className="label" htmlFor="code">{tx("6-digit code", "6 अंकों का कोड")}</label>
            <input id="code" className="input text-center text-lg tracking-[0.5em]" inputMode="numeric" autoComplete="one-time-code" maxLength={6} required
              value={code} autoFocus onChange={(e) => {
                const v = e.target.value.replace(/\D/g, "").slice(0, 6);
                setCode(v);
                // Code typed, pasted or picked from the keyboard's SMS suggestion: log in straight away.
                if (v.length === 6 && v !== code && !busy && !isNew) void verify(undefined, v);
              }} />
          </div>
          </>)}
          {isNew && (
            <>
              <div><label className="label" htmlFor="name">{tx("Your name", "आपका नाम")}</label><input id="name" className="input" required minLength={2} maxLength={80} value={name} onChange={(e) => setName(e.target.value)} autoComplete="name" /></div>
              <fieldset><legend className="label">{tx("What brings you here?", "आप किसलिए आए हैं?")}</legend>
                <div className="grid gap-2">
                  {ROLES.map(([v, t, d]) => (
                    <label key={v} className={`flex cursor-pointer gap-3 rounded-lg border p-3 ${role === v ? "border-brand-600 bg-brand-50" : "border-ink-300"}`}>
                      <input type="radio" name="role" className="mt-1 accent-brand-600" checked={role === v} onChange={() => setRole(v)} />
                      <span><span className="block text-sm font-semibold">{hi ? ROLES_HI[v][0] : t}</span><span className="text-xs text-ink-500">{hi ? ROLES_HI[v][1] : d}</span></span>
                    </label>
                  ))}
                </div>
              </fieldset>
            </>
          )}
          {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
          <button className="btn-primary w-full" disabled={busy || (step === "otp" && code.length !== 6) || (step === "signup" && name.trim().length < 2)}>{busy ? tx("Verifying…", "जाँच हो रही है…") : isNew ? tx("Create account", "खाता बनाएँ") : tx("Log in", "लॉग इन करें")}</button>
          {step === "otp" && showRobot && <RobotBox boxRef={robotBox} ok={robotOk} />}
          {step === "otp" && <button type="button" className="btn-ghost w-full" disabled={cooldown > 0 || busy || (!!fb && !robotOk)} onClick={() => send()}>{cooldown > 0 ? tx(`Resend code in ${cooldown}s`, `${cooldown} सेकंड में दोबारा कोड भेजें`) : tx("Resend code", "कोड दोबारा भेजें")}</button>}
          <p className="text-center text-xs text-ink-500">{hi ? <>आगे बढ़कर आप हमारे <a href="/info/terms" className="underline">नियम और शर्तें</a> और <a href="/info/privacy" className="underline">गोपनीयता नीति</a> से सहमत होते हैं।</> : <>By continuing you agree to our <a href="/info/terms" className="underline">Terms</a> and <a href="/info/privacy" className="underline">Privacy policy</a>.</>}</p>
        </form>
      )}
      {confirming && ROLE_INFO[role] && (
        <Modal title={tx("Please check before you continue", "आगे बढ़ने से पहले जाँच लें")} onClose={() => setConfirming(false)}>
          <div className="space-y-4 text-sm">
            <section>
              <p className="font-bold text-brand-700">{ROLE_INFO[role].title}</p>
              <ul className="mt-1 list-disc space-y-1 pl-5 text-ink-700">{ROLE_INFO[role].points.map((x) => <li key={x}>{x}</li>)}</ul>
            </section>
            <section lang="hi" className="rounded-lg bg-brand-50 p-3">
              <p className="font-bold text-brand-700">{ROLE_INFO[role].titleHi}</p>
              <ul className="mt-1 list-disc space-y-1 pl-5 text-ink-700">{ROLE_INFO[role].pointsHi.map((x) => <li key={x}>{x}</li>)}</ul>
            </section>
            <div className="flex flex-col gap-2 sm:flex-row-reverse">
              <button type="button" className="btn-primary flex-1" disabled={busy} onClick={() => { setConfirming(false); void verify(); }}>
                {tx("Yes, create this account", "हाँ, यही खाता बनाएँ")}
              </button>
              <button type="button" className="btn-outline flex-1" onClick={() => setConfirming(false)}>{tx("Change my choice", "विकल्प बदलें")}</button>
            </div>
          </div>
        </Modal>
      )}
    </div>
  );
}

/** Holder for Google's tick box (304 px wide; scaled down on very narrow phones). */
function RobotBox({ boxRef, ok }: { boxRef: React.RefObject<HTMLDivElement | null>; ok: boolean }) {
  const { t } = useTx();
  return (
    <div>
      <div ref={boxRef} className="min-h-[78px] origin-left max-[350px]:scale-90" />
      {!ok && <p className="mt-1 text-xs text-ink-500">{t("Tick \"I'm not a robot\" to get your code.", "कोड पाने के लिए \"I'm not a robot\" पर टिक करें।")}</p>}
    </div>
  );
}
