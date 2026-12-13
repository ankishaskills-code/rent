import Link from "next/link";
import { BRAND, DEFAULT_CITY } from "@/lib/config";
import { Logo } from "./Logo";
import { getMessages } from "@/lib/i18n";
import { getAppInfo } from "@/lib/app-download";

export async function Footer() {
  const [{ t }, app] = await Promise.all([getMessages(), getAppInfo()]);
  const c = DEFAULT_CITY;
  return (
    <footer className="mt-16 border-t border-ink-100 bg-white">
      <div className="container-page grid gap-8 py-10 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div>
          <Logo />
          <p className="mt-2 text-ink-500">{t.footer.tagline}</p>
        </div>
        <div>
          <p className="font-semibold">Lakhimpur Kheri</p>
          <ul className="mt-3 space-y-2 text-ink-700">
            <li><Link href={`/${c}/rooms-for-rent`} className="hover:text-brand-700">Rooms for rent</Link></li>
            <li><Link href={`/${c}/pg-for-boys`} className="hover:text-brand-700">PG for boys</Link></li>
            <li><Link href={`/${c}/pg-for-girls`} className="hover:text-brand-700">PG for girls</Link></li>
            <li><Link href={`/${c}/flats-for-rent`} className="hover:text-brand-700">Flats for rent</Link></li>
          </ul>
        </div>
        <div>
          <p className="font-semibold">{t.footer.company}</p>
          <ul className="mt-3 space-y-2 text-ink-700">
            <li><Link href="/info/about" className="hover:text-brand-700">About</Link></li>
            <li><Link href="/info/terms" className="hover:text-brand-700">Terms</Link></li>
            <li><Link href="/info/privacy" className="hover:text-brand-700">Privacy</Link></li>
          </ul>
        </div>
        <div>
          <p className="font-semibold">{t.footer.help}</p>
          <ul className="mt-3 space-y-2 text-ink-700">
            <li><Link href="/info/safety" className="hover:text-brand-700">Safety tips</Link></li>
            <li><Link href="/owner/listings/new" className="hover:text-brand-700">List your property</Link></li>
            <li><Link href="/info/contact" className="hover:text-brand-700">Contact us</Link></li>
            {app && <li><Link href="/app" className="hover:text-brand-700">{t.footer.app}</Link></li>}
          </ul>
        </div>
      </div>
      <div className="border-t border-ink-100 py-4 text-center text-xs text-ink-500">© {new Date().getFullYear()} {BRAND}. {t.footer.rights}</div>
    </footer>
  );
}
