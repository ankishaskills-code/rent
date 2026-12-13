import type { Metadata } from "next";
import { apiGetOrNull } from "@/lib/api";
import type { AuthConfig } from "@/components/LoginForm";
import { AppLoginForm } from "@/components/AppLoginForm";
import { Logo } from "@/components/Logo";

export const metadata: Metadata = { title: "Log in", robots: { index: false, follow: false } };

/**
 * Login page used inside the Android app (WebView) for the "I'm not a robot" check (Google's invisible
 * check doesn't work for apps installed from the website, and times out on some Wi-Fi networks).
 * The page hands the Firebase ID token to the app; the app then logs in with its own API call.
 */
export default async function AppLoginPage({ searchParams }: { searchParams: Promise<{ phone?: string }> }) {
  const { phone } = await searchParams;
  const config = await apiGetOrNull<{ data: { auth?: AuthConfig } }>("config", { revalidate: 60 });
  const auth = config?.data.auth;
  const fb = auth?.phone_provider === "firebase" ? auth.firebase : null;
  return (
    // Covers the site header and footer: inside the app this is a plain login screen.
    <div className="fixed inset-0 z-[100] overflow-y-auto bg-canvas px-4 py-6">
      <div className="mx-auto mb-6 flex max-w-md justify-center"><Logo /></div>
      <AppLoginForm fb={fb} initialPhone={/^[6-9]\d{9}$/.test(phone ?? "") ? phone! : ""} />
    </div>
  );
}
