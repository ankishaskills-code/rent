import type { Metadata, Viewport } from "next";
import { Plus_Jakarta_Sans } from "next/font/google";
import "./globals.css";
import { Header } from "@/components/Header";
import { Footer } from "@/components/Footer";
import { BRAND, OG_IMAGE, SITE_URL } from "@/lib/config";
import { getMessages } from "@/lib/i18n";
import { getAppInfo, sizeLabel } from "@/lib/app-download";
import { AppBanner } from "@/components/AppBanner";
import { VisitBeacon } from "@/components/VisitBeacon";
import { WhatsAppHelp } from "@/components/WhatsAppHelp";
import { LocaleProvider } from "@/components/LocaleProvider";
import { getSupport, whatsappLink } from "@/lib/catalog";

const jakarta = Plus_Jakarta_Sans({ subsets: ["latin"], variable: "--font-jakarta", display: "swap" });

export const metadata: Metadata = {
  metadataBase: new URL(SITE_URL),
  title: { default: `${BRAND} — Rooms, PGs, flats & roommates in Lakhimpur Kheri`, template: `%s | ${BRAND}` },
  description: "Find rooms, flats, PGs, hostels and compatible roommates in Lakhimpur Kheri. Verified owners, no brokerage, private chat.",
  openGraph: { type: "website", siteName: BRAND, locale: "en_IN", images: [OG_IMAGE] },
  twitter: { card: "summary_large_image", images: [OG_IMAGE.url] },
  // Google Search Console "HTML tag" check: set GOOGLE_SITE_VERIFICATION in the website's .env (optional; DNS check also works).
  ...(process.env.GOOGLE_SITE_VERIFICATION ? { verification: { google: process.env.GOOGLE_SITE_VERIFICATION } } : {}),
};

/** Tells Google the site's name, logo and search box (shown in search results). */
const SITE_LD = JSON.stringify({
  "@context": "https://schema.org",
  "@graph": [
    { "@type": "Organization", "@id": `${SITE_URL}/#org`, name: BRAND, url: SITE_URL, logo: `${SITE_URL}/icon.svg`, areaServed: "Lakhimpur Kheri, Uttar Pradesh, India" },
    { "@type": "WebSite", "@id": `${SITE_URL}/#site`, name: BRAND, url: SITE_URL, publisher: { "@id": `${SITE_URL}/#org` }, inLanguage: ["en-IN", "hi-IN"] },
  ],
}).replace(/</g, "\\u003c");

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
        <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: SITE_LD }} />
        {support.whatsapp && <WhatsAppHelp href={whatsappLink(support.whatsapp)} />}
        <VisitBeacon />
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
