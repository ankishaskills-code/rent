import Link from "next/link";
import { apiGet } from "@/lib/api";
import { getCategories, getLocalities } from "@/lib/catalog";
import { DEFAULT_CITY } from "@/lib/config";
import { getMessages } from "@/lib/i18n";
import type { Paginated, PropertyCard as Card } from "@/lib/types";
import { Icon } from "@/components/Icon";
import { PropertyCard } from "@/components/PropertyCard";
import { SearchBox } from "@/components/SearchBox";

export const revalidate = 60;

const CATEGORY_LINKS: Record<string, string> = { home: "homes-for-rent", flat: "flats-for-rent", room: "rooms-for-rent", pg: "pg", hostel: "hostels", coliving: "coliving", roommate: "rooms-with-roommates" };

export default async function HomePage() {
  const city = DEFAULT_CITY;
  // Degrade gracefully: if the API is briefly unavailable, still render the page shell and search.
  const settle = async <T,>(p: Promise<T>, fallback: T): Promise<[T, boolean]> => { try { return [await p, true]; } catch { return [fallback, false]; } };
  const empty = { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 0 } } as Paginated<Card>;
  const { t, locale } = await getMessages();
  const [[cats], [localities], [featured, ok1], [latest, ok2], [pgs], [banners]] = await Promise.all([
    settle(getCategories(), []),
    settle(getLocalities(city), []),
    settle(apiGet<Paginated<Card>>("properties", { searchParams: { city, sort: "featured", per_page: "8" } }), empty),
    settle(apiGet<Paginated<Card>>("properties", { searchParams: { city, sort: "latest", per_page: "8" } }), empty),
    settle(apiGet<Paginated<Card>>("properties", { searchParams: { city, category: "pg", beds_available: "1", per_page: "4" } }), empty),
    settle(apiGet<{ data: { id: number; title: string; image_url: string; link_url: string | null }[] }>("banners", { searchParams: { placement: "home" } }), { data: [] }),
  ]);
  const apiDown = !ok1 && !ok2;
  const featuredOnly = featured.data.filter((p) => p.badges.featured);
  const popular = localities.filter((l) => l.is_popular);

  return (
    <>
      <section className="relative overflow-hidden bg-gradient-to-b from-brand-50 to-canvas">
        <div className="container-page py-12 sm:py-16">
          <h1 className="max-w-3xl text-3xl font-extrabold leading-tight tracking-tight sm:text-5xl">
            {t.home.heroTitle} <span className="text-brand-600">{locale === "hi" ? "लखीमपुर खीरी" : "Lakhimpur Kheri"}</span>
          </h1>
          <p className="mt-3 max-w-2xl text-ink-700 sm:text-lg">{t.home.heroSub}</p>
          <div className="mt-6 max-w-4xl"><SearchBox city={city} /></div>
          <ul className="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-sm text-ink-700">
            {["Zero brokerage", "Phone number stays private", "Owner verification"].map((x) => (
              <li key={x} className="flex items-center gap-1.5"><Icon name="check" className="h-4 w-4 text-brand-600" />{x}</li>
            ))}
          </ul>
        </div>
      </section>

      {banners.data.length > 0 && (
        <section className="container-page mt-8 grid gap-4 sm:grid-cols-2">
          {banners.data.slice(0, 2).map((b) => (
            <Link key={b.id} href={b.link_url ?? "#"} className="card block overflow-hidden">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src={b.image_url} alt={b.title} className="aspect-[3/1] w-full object-cover" loading="lazy" />
            </Link>
          ))}
        </section>
      )}

      <section className="container-page mt-10" aria-labelledby="cat-h">
        <h2 id="cat-h" className="text-xl font-bold">{t.home.categories}</h2>
        <div className="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-7">
          {cats.map((c) => (
            <Link key={c.slug} href={`/${city}/${CATEGORY_LINKS[c.slug] ?? c.slug}`} className="card flex flex-col items-center gap-2 p-4 text-center text-sm font-semibold transition hover:border-brand-200 hover:bg-brand-50">
              <span className="grid h-11 w-11 place-items-center rounded-full bg-brand-50 text-brand-600"><Icon name={c.icon ?? "home"} /></span>
              {locale === "hi" && c.name_hi ? c.name_hi : c.name}
            </Link>
          ))}
        </div>
      </section>

      {featuredOnly.length > 0 && <Strip title={t.home.featured} items={featuredOnly} href={`/${city}/property-for-rent?sort=featured`} more={t.home.viewAll} />}
      {apiDown && (
        <section className="container-page mt-10"><div role="status" className="card p-6 text-center text-ink-700">Listings couldn&apos;t be loaded right now. Please refresh in a minute — search still works.</div></section>
      )}
      {apiDown ? null : latest.data.length > 0 ? (
        <Strip title={t.home.latest} items={latest.data} href={`/${city}/property-for-rent?sort=latest`} more={t.home.viewAll} />
      ) : (
        <section className="container-page mt-10"><div className="card p-8 text-center text-ink-700">{t.home.empty} <Link href="/owner/listings/new" className="font-semibold text-brand-700 underline">{t.home.listCta}</Link></div></section>
      )}
      {pgs.data.length > 0 && <Strip title={t.home.pg} items={pgs.data} href={`/${city}/pg?beds_available=1`} more={t.home.viewAll} />}

      <section className="container-page mt-12">
        <div className="card grid items-center gap-6 bg-brand-900 p-6 text-white sm:p-10 md:grid-cols-[1.4fr_1fr]">
          <div>
            <h2 className="text-2xl font-bold">{t.home.roommateTitle}</h2>
            <p className="mt-2 text-brand-100">{t.home.roommateSub}</p>
            <Link href="/roommates" className="btn-accent mt-5"><Icon name="user-plus" className="h-4 w-4" />{t.home.roommateCta}</Link>
          </div>
          <div className="rounded-xl bg-white/10 p-4 text-sm">
            <p className="font-semibold">Rohit · 22–25 · student</p>
            <p className="mt-1 text-2xl font-extrabold text-accent-500">99<span className="text-sm text-brand-100">/100</span></p>
            <ul className="mt-2 space-y-1 text-brand-100">
              <li>✓ Budgets overlap</li><li>✓ Both prefer Kashi Nagar</li><li>✓ Both vegetarian, non-smokers</li>
            </ul>
            <p className="mt-2 text-[11px] text-brand-200">Example of how matches are explained.</p>
          </div>
        </div>
      </section>

      {popular.length > 0 && (
        <section className="container-page mt-12" aria-labelledby="loc-h">
          <h2 id="loc-h" className="text-xl font-bold">{t.home.localities}</h2>
          <div className="mt-4 flex flex-wrap gap-2">
            {popular.map((l) => (
              <Link key={l.slug} href={`/${city}/${l.slug}`} className="chip px-3 py-2 text-sm hover:bg-brand-50 hover:text-brand-700">
                <Icon name="pin" className="h-3.5 w-3.5" />{locale === "hi" && l.name_hi ? l.name_hi : l.name}
              </Link>
            ))}
          </div>
        </section>
      )}

      <section className="container-page mt-12">
        <div className="card flex flex-col items-start gap-4 p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8">
          <div><h2 className="text-xl font-bold">{t.home.listTitle}</h2><p className="mt-1 text-ink-700">{t.home.listSub}</p></div>
          <Link href="/owner/listings/new" className="btn-accent shrink-0">{t.home.listCta}</Link>
        </div>
      </section>

      <section className="container-page mt-12 grid gap-6 md:grid-cols-2">
        <div>
          <h2 className="text-xl font-bold">{t.home.howTitle}</h2>
          <ol className="mt-4 space-y-4">
            {[["search", "Search", "Filter by locality, budget, BHK, food, gender and more."], ["chat", "Chat privately", "Ask questions in-app. Your number is shared only if you choose."], ["calendar", "Visit, then decide", "Book a visit. The exact address is shared once the owner confirms."]].map(([icon, h, d], i) => (
              <li key={h} className="flex gap-3">
                <span className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-brand-600 text-sm font-bold text-white">{i + 1}</span>
                <div><p className="flex items-center gap-1.5 font-semibold"><Icon name={icon} className="h-4 w-4 text-brand-600" />{h}</p><p className="text-sm text-ink-700">{d}</p></div>
              </li>
            ))}
          </ol>
        </div>
        <div className="card p-6">
          <h2 className="flex items-center gap-2 text-xl font-bold"><Icon name="shield" className="h-6 w-6 text-brand-600" />{t.home.safetyTitle}</h2>
          <ul className="mt-4 space-y-3 text-sm text-ink-700">
            <li>• <strong>Never pay a token or deposit before visiting</strong> and meeting the owner.</li>
            <li>• A <strong>Verified</strong> badge means we checked the owner&apos;s identity — it doesn&apos;t guarantee every listing detail.</li>
            <li>• Report fake listings or suspicious messages with one tap — our team reviews every report.</li>
            <li>• Roommate scores compare stated preferences only. Meet in a public place first.</li>
          </ul>
          <Link href="/info/safety" className="mt-4 inline-flex text-sm font-semibold text-brand-700 hover:underline">Read safety tips →</Link>
        </div>
      </section>
    </>
  );
}

function Strip({ title, items, href, more }: { title: string; items: Card[]; href: string; more: string }) {
  return (
    <section className="container-page mt-12">
      <div className="flex items-end justify-between gap-4">
        <h2 className="text-xl font-bold">{title}</h2>
        <Link href={href} className="text-sm font-semibold text-brand-700 hover:underline">{more} →</Link>
      </div>
      <div className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {items.slice(0, 4).map((p) => <PropertyCard key={p.id} p={p} />)}
      </div>
    </section>
  );
}
