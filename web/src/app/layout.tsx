import type { Metadata, Viewport } from "next";
import { Plus_Jakarta_Sans } from "next/font/google";
import "./globals.css";
import { Header } from "@/components/Header";
import { Footer } from "@/components/Footer";
import { BRAND, SITE_URL } from "@/lib/config";
import { getMessages } from "@/lib/i18n";
import { getAppInfo, sizeLabel } from "@/lib/app-download";
import { AppBanner } from "@/components/AppBanner";
import { WhatsAppHelp } from "@/components/WhatsAppHelp";
import { LocaleProvider } from "@/components/LocaleProvider";
import { getSupport, whatsappLink } from "@/lib/catalog";

const jakarta = Plus_Jakarta_Sans({ subsets: ["latin"], variable: "--font-jakarta", display: "swap" });

export const metadata: Metadata = {
  metadataBase: new URL(SITE_URL),
  title: { default: `${BRAND} — Rooms, PGs, flats & roommates in Lakhimpur Kheri`, template: `%s | ${BRAND}` },
  description: "Find rooms, flats, PGs, hostels and compatible roommates in Lakhimpur Kheri. Verified owners, no brokerage, private chat.",
  openGraph: { type: "website", siteName: BRAND, locale: "en_IN" },
  twitter: { card: "summary_large_image" },
};

export const viewport: Viewport = { themeColor: "#0f766e", width: "device-width", initialScale: 1 };

export default async function RootLayout({ children }: { children: React.ReactNode }) {
  const [{ locale, t }, app, support] = await Promise.all([getMessages(), getAppInfo(), getSupport()]);
  return (
    <html lang={locale === "hi" ? "hi-IN" : "en-IN"} className={jakarta.variable}>
      <body className="min-h-screen font-sans antialiased">
        <LocaleProvider locale={locale}>
        <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2">Skip to content</a>
        <Header />
        <main id="main">{children}</main>
        <Footer />
        {support.whatsapp && <WhatsAppHelp href={whatsappLink(support.whatsapp)} />}
        {app && (
          <AppBanner
            size={sizeLabel(app.size)}
            labels={{ title: t.app.bannerTitle, sub: t.app.bannerSub, cta: t.app.bannerCta, close: t.app.close,
              popTitle: t.app.popTitle, popSub: t.app.popSub, popCta: t.app.popCta, popLater: t.app.popLater, popStarted: t.app.popStarted,
              more: t.app.more, f1: t.app.f1, f2: t.app.f2, f3: t.app.f3 }}
          />
        )}
        </LocaleProvider>
      </body>
    </html>
  );
}
