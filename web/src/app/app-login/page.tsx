import type { Metadata } from "next";
import { apiGetOrNull } from "@/lib/api";
import type { AuthConfig } from "@/components/LoginForm";
import { AppLoginForm } from "@/components/AppLoginForm";

export const metadata: Metadata = { title: "Log in", robots: { index: false, follow: false } };

/**
 * Login page used inside the Android app (WebView) when Firebase's native check can't reach Google, which
 * happens on some Wi-Fi networks. The browser engine gets through where the native code times out.
 * The page hands the Firebase ID token to the app; the app then logs in with its own API call.
 */
export default async function AppLoginPage({ searchParams }: { searchParams: Promise<{ phone?: string }> }) {
  const { phone } = await searchParams;
  const config = await apiGetOrNull<{ data: { auth?: AuthConfig } }>("config", { revalidate: 60 });
  const auth = config?.data.auth;
  const fb = auth?.phone_provider === "firebase" ? auth.firebase : null;
  return (
    // Covers the site header and footer: inside the app this is a plain login screen.
    <div className="fixed inset-0 z-[100] overflow-y-auto bg-canvas px-4 py-8">
      <AppLoginForm fb={fb} initialPhone={/^[6-9]\d{9}$/.test(phone ?? "") ? phone! : ""} />
    </div>
  );
}
