import type { Metadata } from "next";
import { getLocale } from "@/lib/i18n";
import { cache } from "react";
import Link from "next/link";
import { notFound, permanentRedirect } from "next/navigation";
import { apiGetOrNull, getMe } from "@/lib/api";
import { BRAND, SITE_URL } from "@/lib/config";
import { FURNISHING, GENDER, TENANT, dateIN, inr, monthsLabel } from "@/lib/format";
import { Breadcrumbs } from "@/lib/seo-page";
import { getToken } from "@/lib/session";
import type { PropertyCard as Card, PropertyDetail } from "@/lib/types";
import { Gallery } from "@/components/Gallery";
import { Icon } from "@/components/Icon";
import { ListingActions } from "@/components/ListingActions";
import { PropertyCard } from "@/components/PropertyCard";

type P = { params: Promise<{ city: string; slug: string }> };
type Res = { data: PropertyDetail; meta: { similar: Card[]; is_public: boolean; is_saved: boolean; is_own: boolean } };

const idFrom = (slug: string) => slug.slice(-26);

const load = cache(async (slug: string) => {
  const id = idFrom(slug);
  if (!/^[0-9a-z]{26}$/i.test(id)) return null;
  // Not cached: each page view is a real view (counted once per visitor per 6 h by the API).
  return apiGetOrNull<Res>(`properties/${id}`, { auth: !!(await getToken()), revalidate: false });
});

export async function generateMetadata({ params }: P): Promise<Metadata> {
  const { slug } = await params;
  const r = await load(slug);
  if (!r) return { title: "Listing not found" };
  const p = r.data;
  const desc = `${inr(p.rent)}/month · ${p.category.name} in ${p.locality.name}, ${p.city.name}. ${(p.description ?? "").slice(0, 120)}`;
  return {
    title: `${p.title} — ${inr(p.rent)}/mo`,
    description: desc,
    alternates: { canonical: `${SITE_URL}${p.url_path}` },
    robots: r.meta.is_public ? undefined : { index: false },
    openGraph: { title: p.title, description: desc, url: `${SITE_URL}${p.url_path}`, images: p.thumbnail?.large ? [{ url: p.thumbnail.large }] : undefined },
  };
}

export default async function ListingPage({ params }: P) {
  const { slug, city } = await params;
  const [r, me, cfg] = await Promise.all([load(slug), getMe(), apiGetOrNull<{ data: { settings: Record<string, unknown> } }>("config", { revalidate: 600 })]);
  const freeUnlocks = Number(cfg?.data.settings.free_contact_unlocks ?? 3);
  if (!r) notFound();
  const p = r.data;
  // Canonicalise old/renamed slugs to the current URL.
  if (`/${city}/property/${slug}` !== p.url_path) permanentRedirect(p.url_path);

  const isPg = !!p.rooms?.length;
  const advance = p.advance_months ?? 0;
  const moveIn = p.rent * advance + p.deposit; // one-time amount at move-in (advance rent + refundable deposit)
  const facts: [string, string][] = [
    ["Type", p.category.name],
    ...(p.bedrooms ? [["Bedrooms", String(p.bedrooms)] as [string, string]] : []),
    ...(p.bathrooms ? [["Bathrooms", String(p.bathrooms)] as [string, string]] : []),
    ...(p.furnishing ? [["Furnishing", FURNISHING[p.furnishing]] as [string, string]] : []),
    ...(p.floor !== null ? [["Floor", (p.floor === 0 ? "Ground" : p.floor < 0 ? "Basement" : String(p.floor)) + (p.total_floors ? ` of ${p.total_floors}` : "")] as [string, string]] : []),
    ...(p.area_sqft ? [["Area", `${p.area_sqft} sq ft`] as [string, string]] : []),
    ["Available for", GENDER[p.gender_pref]],
    ["Preferred tenants", TENANT[p.tenant_pref]],
    ["Available from", p.available_from ? dateIN(p.available_from) : "Immediately"],
    ...(p.parking ? [["Parking", { none: "No parking", bike: "Bike", car: "Car", both: "Car & bike" }[p.parking] ?? p.parking] as [string, string]] : []),
    ...(p.water_supply ? [["Water", p.water_supply === "24x7" ? "24×7" : p.water_supply] as [string, string]] : []),
    ["Power backup", p.power_backup ? "Yes" : "No"],
    ["Food", p.food_available ? "Available" : "Not included"],
  ];

  const ld = {
    "@context": "https://schema.org", "@type": "RealEstateListing", name: p.title, url: `${SITE_URL}${p.url_path}`,
    datePosted: p.published_at, image: p.media.filter((m) => m.type === "image").map((m) => m.urls.large).filter(Boolean).slice(0, 5),
    offers: { "@type": "Offer", price: p.rent / 100, priceCurrency: "INR", availability: "https://schema.org/InStock" },
    address: { "@type": "PostalAddress", addressLocality: p.locality.name, addressRegion: p.city.name, addressCountry: "IN" },
  };

  return (
    <div className="container-page py-6">
      <Breadcrumbs items={[{ name: "Home", href: "/" }, { name: p.city.name, href: `/${p.city.slug}` }, { name: p.locality.name, href: `/${p.city.slug}/${p.locality.slug}` }, { name: p.title, href: p.url_path }]} />
      {!r.meta.is_public && <p className="mb-4 rounded-lg bg-accent-500/10 p-3 text-sm">Preview — this listing isn&apos;t public right now.</p>}
      <div className="grid gap-6 lg:grid-cols-[1fr_340px]">
        <div className="min-w-0 space-y-6">
          <Gallery items={p.media} title={p.title} hindi={(await getLocale()) === "hi"} />
          <div>
            <div className="flex flex-wrap items-center gap-2">
              {p.badges.featured && <span className="rounded-md bg-accent-500 px-2 py-0.5 text-xs font-bold">Featured</span>}
              {p.badges.premium && <span className="rounded-md bg-ink-900 px-2 py-0.5 text-xs font-bold text-white">Premium</span>}
              <span className="chip">{p.category.name}</span>
            </div>
            <h1 className="mt-2 text-2xl font-bold sm:text-3xl">{p.title}</h1>
            <p className="mt-1 flex items-center gap-1 text-ink-500"><Icon name="pin" className="h-4 w-4" />{p.locality.name}, {p.city.name} <span className="text-xs">(exact address shared after the owner confirms a visit)</span></p>
          </div>

          <section className="card overflow-hidden">
            <div className="grid grid-cols-2 divide-ink-100 text-center sm:grid-cols-4 sm:divide-x [&>div]:border-ink-100 max-sm:[&>div:nth-child(odd)]:border-r max-sm:[&>div:nth-child(-n+2)]:border-b">
              <div className="p-4"><p className="text-xs text-ink-500">{isPg ? "Rent from" : "Rent"}</p><p className="text-xl font-bold">{inr(p.rent)}</p><p className="text-xs text-ink-500">{isPg ? "per bed / month" : "per month"}</p></div>
              <div className="p-4"><p className="text-xs text-ink-500">Advance rent</p><p className="text-xl font-bold">{advance ? monthsLabel(advance) : "None"}</p>{advance > 0 && <p className="text-xs text-ink-500">{inr(p.rent * advance)}</p>}</div>
              <div className="p-4"><p className="text-xs text-ink-500">Security deposit</p><p className="text-xl font-bold">{p.deposit ? inr(p.deposit) : "None"}</p>{p.deposit > 0 && <p className="text-xs text-ink-500">refundable</p>}</div>
              <div className="p-4"><p className="text-xs text-ink-500">Maintenance</p><p className="text-xl font-bold">{p.maintenance ? inr(p.maintenance) : "Included"}</p></div>
            </div>
            {moveIn > 0 && (
              <p className="border-t border-ink-100 bg-canvas px-4 py-2.5 text-sm">
                <span className="font-semibold">To move in: {inr(moveIn)}</span>{" "}
                <span className="text-ink-500">({[advance > 0 && `${monthsLabel(advance)} advance ${inr(p.rent * advance)}`, p.deposit > 0 && `deposit ${inr(p.deposit)}`].filter(Boolean).join(" + ")})</span>
              </p>
            )}
          </section>

          {isPg && (
            <section aria-labelledby="rooms-h">
              <h2 id="rooms-h" className="text-lg font-bold">Rooms & beds</h2>
              <div className="mt-3 overflow-x-auto" tabIndex={0} role="region" aria-labelledby="rooms-h">
                <table className="card w-full min-w-[520px] text-sm">
                  <thead className="bg-ink-100 text-left text-xs uppercase text-ink-700"><tr><th className="p-3">Room</th><th className="p-3">Sharing</th><th className="p-3">Rent / bed</th><th className="p-3">Food</th><th className="p-3">Availability</th></tr></thead>
                  <tbody>
                    {p.rooms!.map((room) => (
                      <tr key={room.id} className="border-t border-ink-100">
                        <td className="p-3 font-medium">{room.label}<span className="block text-xs text-ink-500">{[room.ac && "AC", room.attached_bathroom && "Attached bath"].filter(Boolean).join(" · ")}</span></td>
                        <td className="p-3">{room.sharing === 1 ? "Single" : `${room.sharing} sharing`}</td>
                        <td className="p-3 font-semibold">{inr(room.rent_per_bed)}</td>
                        <td className="p-3">{room.food_charges ? `+${inr(room.food_charges)}` : "—"}</td>
                        <td className="p-3">{room.available_beds > 0 ? <span className="font-semibold text-brand-700">{room.available_beds} bed{room.available_beds > 1 ? "s" : ""} free</span> : <span className="font-semibold text-red-700">Full</span>}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>
          )}

          <section aria-labelledby="facts-h">
            <h2 id="facts-h" className="text-lg font-bold">Details</h2>
            <dl className="mt-3 grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
              {facts.map(([k, v]) => <div key={k}><dt className="text-ink-500">{k}</dt><dd className="font-medium">{v}</dd></div>)}
            </dl>
          </section>

          {p.description && <section><h2 className="text-lg font-bold">About this place</h2><p className="mt-2 whitespace-pre-line text-ink-700">{p.description}</p></section>}

          {((p.furnishing_items?.length ?? 0) > 0 || p.furnishing_other) && (
            <section><h2 className="text-lg font-bold">Furnishing details</h2>
              <p className="mt-1 text-sm text-ink-500">{p.furnishing === "full" ? "Fully furnished." : "Semi-furnished."} The owner provides:</p>
              <ul className="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">
                {(p.furnishing_items ?? []).map((it) => (
                  <li key={it.key} className="flex items-center gap-2 rounded-lg border border-ink-100 bg-white px-3 py-2">
                    <Icon name="check" className="h-4 w-4 shrink-0 text-brand-600" />
                    <span>{it.name}{it.count > 1 && <span className="ml-1 font-semibold text-ink-900">× {it.count}</span>}</span>
                  </li>
                ))}
              </ul>
              {p.furnishing_other && <p className="mt-2 text-sm text-ink-700"><span className="font-semibold">Also included:</span> {p.furnishing_other}</p>}
            </section>
          )}

          {p.amenities.length > 0 && (
            <section><h2 className="text-lg font-bold">Amenities</h2>
              <ul className="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">{p.amenities.map((a) => <li key={a.slug} className="flex items-center gap-2"><Icon name="check" className="h-4 w-4 text-brand-600" />{a.name}</li>)}</ul>
            </section>
          )}
          {p.rules && <section><h2 className="text-lg font-bold">House rules</h2><p className="mt-2 whitespace-pre-line text-sm text-ink-700">{p.rules}</p></section>}
        </div>

        <aside className="space-y-4 lg:sticky lg:top-20 lg:self-start">
          <div className="card p-4">
            <div className="flex items-center gap-3">
              <span className="grid h-11 w-11 place-items-center rounded-full bg-brand-100 font-bold text-brand-700">{p.owner.display_name.charAt(0)}</span>
              <div>
                <p className="font-semibold">{p.owner.business_name ?? p.owner.display_name}</p>
                <p className="text-xs text-ink-500">{p.owner.type === "agent" ? "Agent" : p.owner.type === "pg_owner" ? "PG owner" : "Owner"} · member since {dateIN(p.owner.member_since)}</p>
              </div>
            </div>
            {p.owner.verified && (
              <p className="mt-3 flex gap-2 rounded-lg bg-brand-50 p-3 text-xs text-brand-900"><Icon name="shield" className="h-4 w-4 shrink-0 text-brand-600" /><span><strong>Verified owner.</strong> {p.verification_note}</span></p>
            )}
          </div>
          <ListingActions id={p.id} title={p.title} signedIn={!!me} isOwn={r.meta.is_own} saved={r.meta.is_saved} contactPref={p.contact_pref} path={p.url_path} freeUnlocks={freeUnlocks} />
          <p className="px-1 text-xs text-ink-500">Listed {dateIN(p.published_at)} · ID {p.id.slice(-8).toUpperCase()} · {BRAND} does not charge tenants brokerage.</p>
        </aside>
      </div>

      {r.meta.similar.length > 0 && (
        <section className="mt-12"><h2 className="text-xl font-bold">Similar places nearby</h2>
          <div className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{r.meta.similar.slice(0, 3).map((s) => <PropertyCard key={s.id} p={s} />)}</div>
          <Link href={`/${p.city.slug}/${p.locality.slug}`} className="mt-4 inline-block text-sm font-semibold text-brand-700 hover:underline">More in {p.locality.name} →</Link>
        </section>
      )}
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(ld).replace(/</g, "\\u003c") }} />
    </div>
  );
}
