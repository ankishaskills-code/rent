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

/** Sends the SMS code through Firebase. An invisible reCAPTCHA protects against bots. */
export async function sendFirebaseCode(cfg: FirebaseWebConfig, phone10: string, recaptchaElementId: string): Promise<ConfirmationResult> {
  const auth = await getFirebaseAuth(cfg);
  const { RecaptchaVerifier, signInWithPhoneNumber } = await import("firebase/auth");
  verifier?.clear();
  verifier = new RecaptchaVerifier(auth, recaptchaElementId, { size: "invisible" });
  try {
    return await signInWithPhoneNumber(auth, `+91${phone10}`, verifier);
  } catch (e) {
    verifier.clear();
    verifier = null;
    throw new Error(firebaseMessage(e));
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
    "auth/captcha-check-failed": "Security check failed. Please reload the page and try again.",
    "auth/network-request-failed": "No internet connection. Please try again.",
  };
  return map[code] ?? "Something went wrong. Please try again.";
}
