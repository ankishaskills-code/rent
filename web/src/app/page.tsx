import type { Metadata } from "next";
import Link from "next/link";
import { apiGet } from "@/lib/api";
import { getLocalities } from "@/lib/catalog";
import { DEFAULT_CITY } from "@/lib/config";
import { getMessages } from "@/lib/i18n";
import { getAppInfo, sizeLabel } from "@/lib/app-download";
import type { Paginated, PropertyCard as Card } from "@/lib/types";
import { Icon } from "@/components/Icon";
import { PropertyCard } from "@/components/PropertyCard";
import { HeroArt } from "@/components/HeroArt";
import { LogoMark } from "@/components/Logo";
import { SearchBox } from "@/components/SearchBox";
import { SuggestionBox } from "@/components/SuggestionBox";
import { getToken } from "@/lib/session";

export const revalidate = 60;
export const metadata: Metadata = { alternates: { canonical: "/" } };

const CATEGORY_LINKS: Record<string, string> = { "home,flat,room": "homes-and-rooms", "pg,hostel": "pg-and-hostels", property: "property-and-plots", home: "homes-and-rooms", flat: "homes-and-rooms", room: "homes-and-rooms", pg: "pg", hostel: "hostels", coliving: "coliving", roommate: "rooms-with-roommates" };

/** Home page strips, one per kind of place: [category, English title, Hindi title]. Empty ones are hidden. */
const HOME_SECTIONS: [string, string, string, string][] = [
  // Three sections, matching who posts: owners (home / rooms), PG owners (PG / hostel), dealers (property / plot).
  ["home,flat,room", "Homes & rooms for rent", "किराये के घर / कमरे", "bed"],
  ["pg,hostel", "PGs & hostels", "पीजी / हॉस्टल", "building"],
  ["property", "Property / plots", "प्रॉपर्टी / प्लॉट", "map"],
];

export default async function HomePage() {
  const city = DEFAULT_CITY;
  // Degrade gracefully: if the API is briefly unavailable, still render the page shell and search.
  const settle = async <T,>(p: Promise<T>, fallback: T): Promise<[T, boolean]> => { try { return [await p, true]; } catch { return [fallback, false]; } };
  const empty = { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 0 } } as Paginated<Card>;
  const [{ t, locale }, app] = await Promise.all([getMessages(), getAppInfo()]);
  const [[localities], [featured, ok1], [latest, ok2], [sections], [banners], [config]] = await Promise.all([
    settle(getLocalities(city), []),
    settle(apiGet<Paginated<Card>>("properties", { searchParams: { city, sort: "featured", per_page: "8" } }), empty),
    settle(apiGet<Paginated<Card>>("properties", { searchParams: { city, sort: "latest", per_page: "1" } }), empty),
    // One strip per kind of place (room, PG, hostel, house…), so they are never mixed together.
    settle(Promise.all(HOME_SECTIONS.map(([category]) => apiGet<Paginated<Card>>("properties", { searchParams: { city, category, sort: "latest", per_page: "8" } }).catch(() => empty))), [] as Paginated<Card>[]),
    settle(apiGet<{ data: { id: number; title: string; image_url: string; link_url: string | null }[] }>("banners", { searchParams: { placement: "home" } }), { data: [] }),
    settle(apiGet<{ data: { settings: Record<string, unknown> } }>("config", { revalidate: 600 }), { data: { settings: {} } }),
  ]);
  const hi = locale === "hi";
  const tt = (en: string, h: string) => (hi ? h : en);
  const freeUnlocks = Number(config.data.settings.free_contact_unlocks ?? 3);
  const cityName = locale === "hi" ? "लखीमपुर खीरी" : "Lakhimpur Kheri";
  // Only real numbers: shown when there is something to count.
  const stats = [
    latest.meta.total > 0 ? [latest.meta.total.toLocaleString("en-IN"), t.home.statListings] : null,
    localities.length > 0 ? [String(localities.length), t.home.statLocalities] : null,
    ["₹0", t.home.statBrokerage],
  ].filter(Boolean) as [string, string][];
  const apiDown = !ok1 && !ok2;
  const featuredOnly = featured.data.filter((p) => p.badges.featured);
  const popular = localities.filter((l) => l.is_popular);

  return (
    <>
      <section className="relative overflow-hidden bg-brand-900 text-white">
        {/* soft glows and a faint dot grid for depth */}
        <div aria-hidden="true" className="pointer-events-none absolute -left-32 -top-32 h-[28rem] w-[28rem] rounded-full bg-brand-500/40 blur-3xl" />
        <div aria-hidden="true" className="pointer-events-none absolute -bottom-40 right-0 h-[30rem] w-[30rem] rounded-full bg-accent-500/20 blur-3xl" />
        <div aria-hidden="true" className="pointer-events-none absolute inset-0 opacity-[0.07] [background-image:radial-gradient(#fff_1px,transparent_1px)] [background-size:22px_22px]" />

        <div className="container-page relative grid items-center gap-10 pb-20 pt-10 sm:pt-14 lg:grid-cols-[1.3fr_1fr] lg:pb-24 lg:pt-16">
          <div>
            <p className="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1.5 text-sm font-medium text-brand-100 ring-1 ring-white/15">
              <span className="relative flex h-2 w-2"><span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-accent-500 opacity-75 motion-reduce:hidden" /><span className="relative inline-flex h-2 w-2 rounded-full bg-accent-500" /></span>
              {t.home.heroEyebrow} {cityName}
            </p>
            <h1 className="mt-5 text-4xl font-extrabold leading-[1.05] tracking-tight sm:text-5xl lg:text-6xl">
              {t.home.heroTitle}{" "}
              <span className="relative whitespace-nowrap text-accent-500">
                {cityName}
                <svg aria-hidden="true" viewBox="0 0 300 14" preserveAspectRatio="none" className="absolute -bottom-2 left-0 h-3 w-full text-accent-500/60"><path d="M2 10 C 80 2, 220 2, 298 9" fill="none" stroke="currentColor" strokeWidth="4" strokeLinecap="round" /></svg>
              </span>
            </h1>
            <p className="mt-5 max-w-xl text-base text-brand-100 sm:text-lg">{t.home.heroSub}</p>

            <div className="mt-7">
              <SearchBox city={city} tabs={{ rent: t.home.tabRent, pg: t.home.tabPg, roommate: t.home.tabRoommate, roommateText: t.home.roommateTabText, roommateCta: t.home.roommateCta }} />
            </div>

            {popular.length > 0 && (
              <div className="mt-4 flex flex-wrap items-center gap-2 text-sm">
                <span className="text-brand-200">{t.home.popular}</span>
                {popular.slice(0, 4).map((l) => (
                  <Link key={l.slug} href={`/${city}/${l.slug}`} className="rounded-full bg-white/10 px-3 py-1 text-white ring-1 ring-white/15 transition hover:bg-white/20">
                    {locale === "hi" && l.name_hi ? l.name_hi : l.name}
                  </Link>
                ))}
              </div>
            )}

            <div className="mt-8 flex flex-wrap gap-x-8 gap-y-4 border-t border-white/10 pt-6">
              <dl className="flex flex-wrap gap-x-8 gap-y-4">
                {stats.map(([n, label]) => (
                  <div key={label} className="flex flex-col-reverse"><dt className="text-sm text-brand-200">{label}</dt><dd className="text-2xl font-extrabold">{n}</dd></div>
                ))}
              </dl>
              <ul className="flex flex-col justify-center gap-1.5 text-sm text-brand-100">
                {[t.home.trustPrivate, t.home.trustVerified].map((x) => (
                  <li key={x} className="flex items-center gap-1.5"><Icon name="check" className="h-4 w-4 text-accent-500" />{x}</li>
                ))}
              </ul>
            </div>
          </div>

          <div className="hidden lg:block">
            <HeroArt freeUnlocks={freeUnlocks} labels={{ verified: t.home.artVerified, verifiedSub: t.home.artVerifiedSub, unlock: t.home.artUnlock, unlockSub: config.data.settings.paid_plans_enabled === true ? t.home.artUnlockSub : t.home.artUnlockSubFree, chat: t.home.artChat, chatSub: t.home.artChatSub }} />
          </div>
        </div>

        {/* curved edge into the page */}
        <svg aria-hidden="true" viewBox="0 0 1440 60" preserveAspectRatio="none" className="absolute inset-x-0 bottom-0 block h-10 w-full text-canvas sm:h-14"><path d="M0 60 L0 30 C 360 70, 1080 -10, 1440 30 L1440 60 Z" fill="currentColor" /></svg>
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
        {/* The same three kinds as the sections below and the three kinds of accounts that post. */}
        <div className="mt-4 grid grid-cols-3 gap-3">
          {HOME_SECTIONS.map(([category, en, h, icon]) => (
            <Link key={category} href={`/${city}/${CATEGORY_LINKS[category] ?? category}`} className="card flex flex-col items-center gap-2 p-4 text-center text-sm font-semibold transition hover:border-brand-200 hover:bg-brand-50">
              <span className="grid h-11 w-11 place-items-center rounded-full bg-brand-50 text-brand-600"><Icon name={icon} /></span>
              {tt(en, h)}
            </Link>
          ))}
        </div>
      </section>

      {featuredOnly.length > 0 && <Strip title={t.home.featured} items={featuredOnly} href={`/${city}/property-for-rent?sort=featured`} more={t.home.viewAll} />}
      {apiDown && (
        <section className="container-page mt-10"><div role="status" className="card p-6 text-center text-ink-700">{tt("Listings couldn't be loaded right now. Please refresh in a minute — search still works.", "अभी प्रॉपर्टी लोड नहीं हो सकीं। एक मिनट बाद पेज रीफ़्रेश करें — खोज अभी भी काम कर रही है।")}</div></section>
      )}
      {apiDown ? null : latest.meta.total > 0 ? (
        HOME_SECTIONS.map(([category, en, h], i) => (sections[i]?.data.length ?? 0) > 0 && (
          <Strip key={category} title={tt(en, h)} items={sections[i].data} href={`/${city}/${CATEGORY_LINKS[category] ?? category}`} more={t.home.viewAll} />
        ))
      ) : (
        <section className="container-page mt-10"><div className="card p-8 text-center text-ink-700">{t.home.empty} <Link href="/owner/listings/new" className="font-semibold text-brand-700 underline">{t.home.listCta}</Link></div></section>
      )}

      <section className="container-page mt-12">
        <div className="card grid items-center gap-6 bg-brand-900 p-6 text-white sm:p-10 md:grid-cols-[1.4fr_1fr]">
          <div>
            <h2 className="text-2xl font-bold">{t.home.roommateTitle}</h2>
            <p className="mt-2 text-brand-100">{t.home.roommateSub}</p>
            <Link href="/roommates" className="btn-accent mt-5"><Icon name="user-plus" className="h-4 w-4" />{t.home.roommateCta}</Link>
          </div>
          <div className="rounded-xl bg-white/10 p-4 text-sm">
            <p className="font-semibold">{tt("Rohit · 22–25 · student", "रोहित · 22–25 · छात्र")}</p>
            <p className="mt-1 text-2xl font-extrabold text-accent-500">99<span className="text-sm text-brand-100">/100</span></p>
            <ul className="mt-2 space-y-1 text-brand-100">
              <li>✓ {tt("Budgets overlap", "बजट मेल खाता है")}</li><li>✓ {tt("Both prefer Kashi Nagar", "दोनों को काशी नगर पसंद है")}</li><li>✓ {tt("Both vegetarian, non-smokers", "दोनों शाकाहारी, धूम्रपान नहीं करते")}</li>
            </ul>
            <p className="mt-2 text-[11px] text-brand-200">{tt("Example of how matches are explained.", "मैच कैसे समझाया जाता है, इसका उदाहरण।")}</p>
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

      {app && (
        <section className="container-page mt-12" aria-labelledby="app-h">
          <div className="flex flex-col gap-6 overflow-hidden rounded-2xl bg-brand-900 p-6 text-white sm:p-8 md:flex-row md:items-center md:justify-between">
            <div className="flex gap-4">
              <LogoMark className="h-14 w-14 shrink-0 rounded-2xl shadow-lg" />
              <div>
                <h2 id="app-h" className="text-xl font-bold">{t.app.homeTitle}</h2>
                <p className="mt-1 text-brand-100">{t.app.homeSub}</p>
                <ul className="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-sm text-brand-100">
                  {[t.app.f1, t.app.f2, t.app.f3].map((f) => <li key={f} className="flex items-center gap-1.5"><Icon name="check" className="h-4 w-4 text-accent-500" />{f}</li>)}
                </ul>
              </div>
            </div>
            <div className="shrink-0">
              <Link href="/app" className="btn-accent w-full px-5 py-3 md:w-auto"><Icon name="download" className="h-5 w-5" /> {t.app.cta}</Link>
              <p className="mt-2 text-center text-xs text-brand-100">{t.app.version} {app.version} · {sizeLabel(app.size)} · {t.app.free}</p>
            </div>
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
            {(hi ? [["search", "खोजें", "मोहल्ला, बजट, BHK, खाना, लड़के/लड़कियाँ और बहुत कुछ से फ़िल्टर करें।"], ["chat", "निजी चैट", "ऐप में सवाल पूछें। आपका नंबर तभी जाता है जब आप चाहें।"], ["calendar", "पहले देखें, फिर तय करें", "विज़िट बुक करें। मालिक के पक्का करने पर सही पता मिलता है।"]] : [["search", "Search", "Filter by locality, budget, BHK, food, gender and more."], ["chat", "Chat privately", "Ask questions in-app. Your number is shared only if you choose."], ["calendar", "Visit, then decide", "Book a visit. The exact address is shared once the owner confirms."]]).map(([icon, h, d], i) => (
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
            {hi ? (<>
            <li>• <strong>जगह देखे और मालिक से मिले बिना</strong> कभी टोकन मनी या डिपॉज़िट न दें।</li>
            <li>• <strong>सत्यापित</strong> बैज का मतलब है कि हमने मालिक की पहचान जाँची है — इससे हर जानकारी की गारंटी नहीं मिलती।</li>
            <li>• नकली प्रॉपर्टी या संदिग्ध संदेश की शिकायत एक टैप में करें — हमारी टीम हर शिकायत देखती है।</li>
            <li>• रूममेट स्कोर सिर्फ़ बताई गई पसंद की तुलना करता है। पहली मुलाक़ात किसी सार्वजनिक जगह पर करें।</li>
            </>) : (<>
            <li>• <strong>Never pay a token or deposit before visiting</strong> and meeting the owner.</li>
            <li>• A <strong>Verified</strong> badge means we checked the owner&apos;s identity — it doesn&apos;t guarantee every listing detail.</li>
            <li>• Report fake listings or suspicious messages with one tap — our team reviews every report.</li>
            <li>• Roommate scores compare stated preferences only. Meet in a public place first.</li>
            </>)}
          </ul>
          <Link href="/info/safety" className="mt-4 inline-flex text-sm font-semibold text-brand-700 hover:underline">{tt("Read safety tips →", "सुरक्षा सलाह पढ़ें →")}</Link>
        </div>
      </section>

      <section className="container-page mt-12 max-w-2xl" id="suggestions">
        <SuggestionBox source="web_home" signedIn={!!(await getToken())} />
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
