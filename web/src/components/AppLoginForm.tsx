"use client";
import { useEffect, useRef, useState } from "react";
import type { ConfirmationResult } from "firebase/auth";
import type { FirebaseWebConfig } from "@/lib/firebase-phone";

type AppBridge = { postMessage: (message: string) => void };
const bridge = (): AppBridge | undefined => (window as unknown as { RMApp?: AppBridge }).RMApp;
/** Sends a step to the app's "Copy error details" log (no phone numbers). */
const log = (msg: string) => { try { bridge()?.postMessage(JSON.stringify({ type: "log", msg })); } catch { /* not in the app */ } };

/** Phone login for the Android app's fallback screen. On success the Firebase ID token goes to the app. */
export function AppLoginForm({ fb, initialPhone }: { fb: FirebaseWebConfig | null; initialPhone: string }) {
  const [phone, setPhone] = useState(initialPhone);
  const [step, setStep] = useState<"phone" | "otp" | "done">("phone");
  const [code, setCode] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [robotOk, setRobotOk] = useState(false);
  const [robotKey, setRobotKey] = useState(0);
  const [inApp, setInApp] = useState(true);
  const [waited, setWaited] = useState(0);
  const box = useRef<HTMLDivElement | null>(null);
  const confirmation = useRef<ConfirmationResult | null>(null);

  useEffect(() => {
    setInApp(!!bridge());
    log("page opened");
    const onErr = (e: ErrorEvent) => log(`page error: ${e.message}`);
    const onRej = (e: PromiseRejectionEvent) => log(`page error: ${String((e.reason as { code?: string; message?: string })?.code ?? (e.reason as Error)?.message ?? e.reason)}`);
    window.addEventListener("error", onErr);
    window.addEventListener("unhandledrejection", onRej);
    return () => { window.removeEventListener("error", onErr); window.removeEventListener("unhandledrejection", onRej); };
  }, []);

  // Seconds counter while sending, so the screen never looks frozen.
  useEffect(() => {
    if (!busy) { setWaited(0); return; }
    const t = setInterval(() => setWaited((w) => w + 1), 1000);
    return () => clearInterval(t);
  }, [busy]);

  useEffect(() => {
    if (!fb || step !== "phone" || !box.current) return;
    let alive = true;
    setRobotOk(false);
    import("@/lib/firebase-phone")
      .then(({ renderRobotCheck }) => renderRobotCheck(fb, box.current!, (ok) => {
        log(ok ? "robot box ticked" : "robot tick expired or failed");
        if (!alive) return;
        setRobotOk(ok);
        if (!ok) setError("The tick expired. Please tick \"I'm not a robot\" again.");
        else setError("");
      }))
      .then(() => log("robot box shown"))
      .catch((e) => { log(`robot box failed: ${(e as Error)?.message ?? e}`); if (alive) setError("The security check couldn't load. Please check your internet and try again."); });
    return () => { alive = false; };
  }, [fb, step, robotKey]);

  async function send(e: React.FormEvent) {
    e.preventDefault();
    if (!fb) return;
    setBusy(true); setError("");
    try {
      const { sendFirebaseCode } = await import("@/lib/firebase-phone");
      log("send code: asking Firebase");
      confirmation.current = await sendFirebaseCode(fb, phone, 45_000);
      log("send code: SMS requested");
      setStep("otp");
    } catch (err) {
      log(`send code failed: ${(err as Error).message}`);
      setError((err as Error).message);
      setRobotKey((k) => k + 1);
    } finally { setBusy(false); }
  }

  async function verify(value: string) {
    if (!fb || !confirmation.current || busy) return;
    setBusy(true); setError("");
    try {
      const { confirmFirebaseCode } = await import("@/lib/firebase-phone");
      const token = await confirmFirebaseCode(fb, confirmation.current, value);
      log("code accepted");
      setStep("done");
      bridge()?.postMessage(JSON.stringify({ type: "firebase_token", token }));
    } catch (err) {
      log(`code check failed: ${(err as Error).message}`);
      setError((err as Error).message);
      setBusy(false);
    }
  }

  if (!fb) return <Card><p className="text-sm text-ink-700">Phone login is not available right now. Please try again later.</p></Card>;
  if (!inApp) return <Card><p className="text-sm text-ink-700">This page is used by the RentMyGhar app. To log in on the website, go to <a className="font-semibold text-brand-700 underline" href="/login">rentmyghar.com/login</a>.</p></Card>;

  return (
    <Card>
      {step === "phone" && (
        <form onSubmit={send} className="space-y-4">
          <div>
            <label className="label" htmlFor="phone">Mobile number</label>
            <div className="flex">
              <span className="inline-flex items-center rounded-l-lg border border-r-0 border-ink-300 bg-ink-100 px-3 text-sm text-ink-700">+91</span>
              <input id="phone" className="input rounded-l-none text-base" inputMode="numeric" autoComplete="tel-national" maxLength={10} pattern="[6-9][0-9]{9}" required
                value={phone} onChange={(e) => setPhone(e.target.value.replace(/\D/g, ""))} />
            </div>
            <p className="mt-1 text-xs text-ink-500">We&apos;ll send a 6-digit code by SMS. Your number is never shown publicly.</p>
          </div>
          <div>
            <div ref={box} className="min-h-[78px] origin-left max-[350px]:scale-90" />
            {!robotOk && <p className="mt-1 text-xs text-ink-500">Tick &quot;I&apos;m not a robot&quot; to get your code.</p>}
          </div>
          {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
          <button className="btn-primary w-full" disabled={busy || phone.length !== 10 || !robotOk}>{busy ? `Sending… ${waited}s` : "Send code"}</button>
        </form>
      )}
      {step === "otp" && (
        <form onSubmit={(e) => { e.preventDefault(); void verify(code); }} className="space-y-4">
          <p className="text-sm text-ink-700">Code sent to +91 {phone}.</p>
          <div>
            <label className="label" htmlFor="code">6-digit code</label>
            <input id="code" className="input text-center text-lg tracking-[0.5em]" inputMode="numeric" autoComplete="one-time-code" maxLength={6} required autoFocus
              value={code} onChange={(e) => {
                const v = e.target.value.replace(/\D/g, "").slice(0, 6);
                setCode(v);
                if (v.length === 6 && v !== code) void verify(v);
              }} />
          </div>
          {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
          <button className="btn-primary w-full" disabled={busy || code.length !== 6}>{busy ? `Checking… ${waited}s` : "Continue"}</button>
          <button type="button" className="btn-ghost w-full" disabled={busy} onClick={() => { setStep("phone"); setCode(""); setError(""); }}>Change number or resend</button>
        </form>
      )}
      {step === "done" && <p role="status" className="text-sm text-ink-700">Number verified. Returning to the app…</p>}
    </Card>
  );
}

function Card({ children }: { children: React.ReactNode }) {
  return (
    <div className="card mx-auto w-full max-w-md p-6 sm:p-8">
      <h1 className="mb-5 text-2xl font-bold">Log in or sign up</h1>
      {children}
    </div>
  );
}
