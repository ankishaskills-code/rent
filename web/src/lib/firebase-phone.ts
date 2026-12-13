"use client";
import type { Auth, ConfirmationResult, RecaptchaVerifier } from "firebase/auth";

export type FirebaseWebConfig = { apiKey: string; authDomain: string; projectId: string; appId: string; emulator?: string | null };

let authPromise: Promise<Auth> | null = null;
let verifier: RecaptchaVerifier | null = null;

/** Loads Firebase only on the login screen (keeps it out of every other page's bundle). */
function getFirebaseAuth(cfg: FirebaseWebConfig): Promise<Auth> {
  authPromise ??= (async () => {
    const [{ initializeApp, getApps }, { getAuth, connectAuthEmulator, useDeviceLanguage: setDeviceLanguage }] = await Promise.all([import("firebase/app"), import("firebase/auth")]);
    const app = getApps()[0] ?? initializeApp({ apiKey: cfg.apiKey, authDomain: cfg.authDomain, projectId: cfg.projectId, appId: cfg.appId });
    const auth = getAuth(app);
    setDeviceLanguage(auth);
    if (cfg.emulator) connectAuthEmulator(auth, `http://${cfg.emulator}`, { disableWarnings: true });
    return auth;
  })();
  return authPromise;
}

/**
 * Shows Google's "I'm not a robot" tick box inside [host]. [onChange] says whether it is ticked (it un-ticks
 * itself when the tick expires after about 2 minutes). Every call replaces the previous box, because a tick
 * can be used for one SMS only.
 */
export async function renderRobotCheck(cfg: FirebaseWebConfig, host: HTMLElement, onChange: (solved: boolean) => void): Promise<void> {
  const auth = await getFirebaseAuth(cfg);
  const { RecaptchaVerifier } = await import("firebase/auth");
  try { verifier?.clear(); } catch { /* already gone */ }
  verifier = null;
  host.replaceChildren();
  const el = document.createElement("div");
  host.appendChild(el);
  verifier = new RecaptchaVerifier(auth, el, {
    size: "normal",
    callback: () => onChange(true),
    "expired-callback": () => onChange(false),
    "error-callback": () => onChange(false),
  });
  await verifier.render();
}

/** Sends the SMS code through Firebase, using the tick box shown by [renderRobotCheck]. */
export async function sendFirebaseCode(cfg: FirebaseWebConfig, phone10: string, timeoutMs = 120_000): Promise<ConfirmationResult> {
  const auth = await getFirebaseAuth(cfg);
  const { signInWithPhoneNumber } = await import("firebase/auth");
  if (!verifier) throw new Error("Please tick \"I'm not a robot\" first.");
  // If Google never answers, stop (default 2 minutes) so the page never sits on "Sending…" with no message.
  let timer: ReturnType<typeof setTimeout> | undefined;
  const giveUp = new Promise<never>((_, reject) => {
    timer = setTimeout(() => reject({ code: "rm/captcha-timeout" }), timeoutMs);
  });
  try {
    return await Promise.race([signInWithPhoneNumber(auth, `+91${phone10}`, verifier), giveUp]);
  } catch (e) {
    console.error("Firebase phone sign-in failed", e);
    throw new Error(firebaseMessage(e));
  } finally {
    clearTimeout(timer);
  }
}

/** Confirms the code and returns a Firebase ID token for our server to verify. */
export async function confirmFirebaseCode(cfg: FirebaseWebConfig, confirmation: ConfirmationResult, code: string): Promise<string> {
  try {
    const cred = await confirmation.confirm(code);
    const token = await cred.user.getIdToken();
    // We keep our own session (HttpOnly cookie); the Firebase browser session is not needed.
    await (await getFirebaseAuth(cfg)).signOut();
    return token;
  } catch (e) {
    console.error("Firebase code check failed", e);
    throw new Error(firebaseMessage(e));
  }
}

function firebaseMessage(e: unknown): string {
  const code = (e as { code?: string })?.code ?? "";
  const map: Record<string, string> = {
    "auth/invalid-verification-code": "That code is not correct. Please check and try again.",
    "auth/code-expired": "This code has expired. Please ask for a new one.",
    "auth/invalid-phone-number": "Enter a valid 10-digit mobile number.",
    "auth/too-many-requests": "Too many tries from this device. Please try again later.",
    "auth/quota-exceeded": "We can't send SMS right now. Please try again in a while.",
    "auth/captcha-check-failed": "The security check failed. Please tick \"I'm not a robot\" again.",
    "auth/network-request-failed": "No internet connection. Please try again.",
    "rm/captcha-timeout": "No answer from the security check. Please tick \"I'm not a robot\" again and tap Send code.",
    "auth/missing-verification-code": "Enter the 6-digit code.",
    "auth/invalid-verification-id": "This code request has expired. Tap Resend code.",
    "auth/session-expired": "This code has expired. Please ask for a new one.",
    "auth/billing-not-enabled": "SMS login is not active yet (site setup pending). Please try again later.",
    "auth/operation-not-allowed": "Phone login is not turned on yet (site setup pending).",
    "auth/unauthorized-domain": "This website is not yet allowed for login (site setup pending).",
    "auth/invalid-app-credential": "Security check failed. Please reload the page and try again.",
    "auth/missing-app-credential": "Security check failed. Please reload the page and try again.",
    "auth/user-disabled": "This number has been blocked. Contact support.",
  };
  if (map[code]) return map[code];
  // Unknown problem: show the code so it can be reported and fixed.
  return code ? `Something went wrong (${code}). Please try again.` : "Something went wrong. Please try again.";
}
