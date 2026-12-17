import Link from "next/link";
import { BRAND, DEFAULT_CITY } from "@/lib/config";
import { Logo } from "./Logo";
import { getMessages } from "@/lib/i18n";
import { getAppInfo } from "@/lib/app-download";

export async function Footer() {
  const [{ t, locale }, app] = await Promise.all([getMessages(), getAppInfo()]);
  const tt = (en: string, h: string) => (locale === "hi" ? h : en);
  const c = DEFAULT_CITY;
  return (
    <footer className="mt-16 border-t border-ink-100 bg-white">
      <div className="container-page grid gap-8 py-10 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div>
          <Logo />
          <p className="mt-2 text-ink-500">{t.footer.tagline}</p>
        </div>
        <div>
          <p className="font-semibold">{tt("Lakhimpur Kheri", "लखीमपुर खीरी")}</p>
          <ul className="mt-3 space-y-2 text-ink-700">
            <li><Link href={`/${c}/homes-and-rooms`} className="hover:text-brand-700">{tt("Rooms & flats for rent", "किराये पर कमरे / फ़्लैट")}</Link></li>
            <li><Link href={`/${c}/pg-and-hostels`} className="hover:text-brand-700">{tt("PG & hostels", "पीजी / हॉस्टल")}</Link></li>
            <li><Link href={`/${c}/property-and-plots`} className="hover:text-brand-700">{tt("Property & plots", "प्रॉपर्टी / प्लॉट")}</Link></li>
            <li><Link href="/roommates" className="hover:text-brand-700">{tt("Find a roommate", "रूममेट खोजें")}</Link></li>
          </ul>
        </div>
        <div>
          <p className="font-semibold">{t.footer.company}</p>
          <ul className="mt-3 space-y-2 text-ink-700">
            <li><Link href="/info/about" className="hover:text-brand-700">{tt("About", "हमारे बारे में")}</Link></li>
            <li><Link href="/info/terms" className="hover:text-brand-700">{tt("Terms", "नियम और शर्तें")}</Link></li>
            <li><Link href="/info/privacy" className="hover:text-brand-700">{tt("Privacy", "गोपनीयता")}</Link></li>
            <li><Link href="/info/refund" className="hover:text-brand-700">{tt("Refund policy", "रिफ़ंड नीति")}</Link></li>
          </ul>
        </div>
        <div>
          <p className="font-semibold">{t.footer.help}</p>
          <ul className="mt-3 space-y-2 text-ink-700">
            <li><Link href="/faq" className="hover:text-brand-700">{tt("FAQ", "सवाल-जवाब (FAQ)")}</Link></li>
            <li><Link href="/info/safety" className="hover:text-brand-700">{tt("Safety tips", "सुरक्षा सलाह")}</Link></li>
            <li><Link href="/owner/listings/new" className="hover:text-brand-700">{tt("List your property", "अपनी प्रॉपर्टी डालें")}</Link></li>
            <li><Link href="/contact" className="hover:text-brand-700">{tt("Contact us", "संपर्क करें")}</Link></li>
            {app && <li><Link href="/app" className="hover:text-brand-700">{t.footer.app}</Link></li>}
          </ul>
        </div>
      </div>
      <div className="border-t border-ink-100 py-4 text-center text-xs text-ink-500">© {new Date().getFullYear()} {BRAND}. {t.footer.rights}</div>
    </footer>
  );
}
