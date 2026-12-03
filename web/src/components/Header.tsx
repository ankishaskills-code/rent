import Link from "next/link";
import { getMe } from "@/lib/api";
import { DEFAULT_CITY, BRAND } from "@/lib/config";
import { getMessages } from "@/lib/i18n";
import { Icon } from "./Icon";
import { LanguageToggle } from "./LanguageToggle";
import { UserMenu } from "./UserMenu";

export async function Header() {
  const [me, { t, locale }] = await Promise.all([getMe(), getMessages()]);
  const isOwner = !!me?.roles.some((r) => ["owner", "pg_owner", "agent"].includes(r));
  const isAdmin = !!me?.permissions?.includes("dashboard.view");

  return (
    <header className="sticky top-0 z-40 border-b border-ink-100 bg-white/95 backdrop-blur">
      <div className="container-page flex h-16 items-center gap-3">
        <Link href="/" className="flex items-center gap-2 font-extrabold tracking-tight text-brand-700" aria-label={`${BRAND} home`}>
          <span className="grid h-8 w-8 place-items-center rounded-lg bg-brand-600 text-white"><Icon name="home" className="h-5 w-5" /></span>
          <span className="text-lg">{BRAND}</span>
        </Link>
        <Link href={`/${DEFAULT_CITY}`} className="chip hidden md:inline-flex" title="City">
          <Icon name="pin" className="h-3.5 w-3.5" /> Lakhimpur Kheri
        </Link>
        <nav className="ml-4 hidden items-center gap-1 text-sm font-medium text-ink-700 lg:flex" aria-label="Main">
          <Link href={`/${DEFAULT_CITY}/property-for-rent`} className="rounded-md px-3 py-2 hover:bg-ink-100">{t.nav.rent}</Link>
          <Link href={`/${DEFAULT_CITY}/pg`} className="rounded-md px-3 py-2 hover:bg-ink-100">{t.nav.pg}</Link>
          <Link href="/roommates" className="rounded-md px-3 py-2 hover:bg-ink-100">{t.nav.roommates}</Link>
        </nav>
        <div className="ml-auto flex items-center gap-2">
          <LanguageToggle locale={locale} />
          <Link href={me ? "/owner/listings/new" : "/login?next=/owner/listings/new"} className="btn-accent hidden px-3 py-2 sm:inline-flex">
            <Icon name="plus" className="h-4 w-4" /> {t.nav.post}
          </Link>
          {me ? (
            <UserMenu name={me.name ?? ""} isOwner={isOwner} isAdmin={isAdmin} labels={{ dashboard: t.nav.dashboard, logout: t.nav.logout }} />
          ) : (
            <Link href="/login" className="btn-primary px-3 py-2">{t.nav.login}</Link>
          )}
        </div>
      </div>
      {/* Mobile quick nav */}
      <nav className="container-page flex gap-2 overflow-x-auto pb-2 text-sm lg:hidden" aria-label="Quick links">
        <Link href={`/${DEFAULT_CITY}/property-for-rent`} className="chip shrink-0">{t.nav.rent}</Link>
        <Link href={`/${DEFAULT_CITY}/pg`} className="chip shrink-0">{t.nav.pg}</Link>
        <Link href="/roommates" className="chip shrink-0">{t.nav.roommates}</Link>
        <Link href={me ? "/owner/listings/new" : "/login?next=/owner/listings/new"} className="chip shrink-0 bg-accent-500 font-semibold text-ink-900 sm:hidden">+ {t.nav.post}</Link>
      </nav>
    </header>
  );
}
