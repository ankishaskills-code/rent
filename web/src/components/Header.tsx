import Link from "next/link";
import { getMe } from "@/lib/api";
import { getAppInfo } from "@/lib/app-download";
import { DEFAULT_CITY, BRAND } from "@/lib/config";
import { getMessages } from "@/lib/i18n";
import { Icon } from "./Icon";
import { Logo } from "./Logo";
import { LanguageToggle } from "./LanguageToggle";
import { UserMenu } from "./UserMenu";

export async function Header() {
  const [me, { t, locale }, app] = await Promise.all([getMe(), getMessages(), getAppInfo()]);
  const isOwner = !!me?.roles.some((r) => ["owner", "pg_owner", "agent"].includes(r));
  const isAdmin = !!me?.permissions?.includes("dashboard.view");
  // Renters (logged in, not owner/admin) don't need "Post property" up top; they can still list from their account page.
  const showPost = !me || isOwner || isAdmin;

  return (
    <header className="sticky top-0 z-40 border-b border-ink-100 bg-white/95 backdrop-blur">
      <div className="container-page flex h-16 items-center gap-3">
        <Link href="/" className="shrink-0" aria-label={`${BRAND} home`}>
          <Logo />
        </Link>
        <Link href={`/${DEFAULT_CITY}`} className="chip hidden md:inline-flex" title={locale === "hi" ? "शहर" : "City"}>
          <Icon name="pin" className="h-3.5 w-3.5" /> {locale === "hi" ? "लखीमपुर खीरी" : "Lakhimpur Kheri"}
        </Link>
        <nav className="ml-4 hidden items-center gap-1 text-sm font-medium text-ink-700 lg:flex" aria-label="Main">
          <Link href={`/${DEFAULT_CITY}/property-for-rent`} className="rounded-md px-3 py-2 hover:bg-ink-100">{t.nav.rent}</Link>
          <Link href={`/${DEFAULT_CITY}/pg`} className="rounded-md px-3 py-2 hover:bg-ink-100">{t.nav.pg}</Link>
          <Link href="/roommates" className="rounded-md px-3 py-2 hover:bg-ink-100">{t.nav.roommates}</Link>
        </nav>
        <div className="ml-auto flex items-center gap-2">
          {app && (
            <Link href="/app" className="hidden items-center gap-1.5 rounded-md px-2 py-2 text-sm font-medium text-ink-700 hover:bg-ink-100 md:inline-flex">
              <Icon name="smartphone" className="h-4 w-4 text-brand-600" /> {t.app.nav}
            </Link>
          )}
          <LanguageToggle locale={locale} />
          {showPost && (
            <Link href={me ? "/owner/listings/new" : "/login?next=/owner/listings/new"} className="btn-accent hidden px-3 py-2 sm:inline-flex">
              <Icon name="plus" className="h-4 w-4" /> {t.nav.post}
            </Link>
          )}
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
        {showPost && <Link href={me ? "/owner/listings/new" : "/login?next=/owner/listings/new"} className="chip shrink-0 bg-accent-500 font-semibold text-ink-900 sm:hidden">+ {t.nav.post}</Link>}
        {app && <Link href="/app" className="chip shrink-0 md:hidden"><Icon name="smartphone" className="h-3.5 w-3.5" /> {t.app.nav}</Link>}
      </nav>
    </header>
  );
}
