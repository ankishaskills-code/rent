import type { Metadata } from "next";
import { getTx } from "@/lib/tx";
import { cache } from "react";
import Link from "next/link";
import { notFound, permanentRedirect } from "next/navigation";
import { apiGetOrNull, getMe } from "@/lib/api";
import { BRAND, OG_IMAGE, SITE_URL } from "@/lib/config";
import { dateIN, furnishingLabel, genderLabel, inr, monthsLabel, tenantLabel, inrShort } from "@/lib/format";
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
  const price = p.purpose === "sale" ? `${inrShort(p.rent)} (for sale)` : `${inr(p.rent)}/month`;
  const desc = `${price} · ${p.category.name} in ${p.locality.name}, ${p.city.name}. ${(p.description ?? "").slice(0, 120)}`;
  return {
    title: `${p.title} — ${p.purpose === "sale" ? inrShort(p.rent) : `${inr(p.rent)}/mo`}`,
    description: desc,
    alternates: { canonical: `${SITE_URL}${p.url_path}` },
    robots: r.meta.is_public ? undefined : { index: false },
    openGraph: { title: p.title, description: desc, url: `${SITE_URL}${p.url_path}`, images: p.thumbnail?.large ? [{ url: p.thumbnail.large }] : [OG_IMAGE] },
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

  const { t, name, hi } = await getTx();
  const isPg = !!p.rooms?.length;
  const advance = p.advance_months ?? 0;
  const moveIn = p.rent * advance + p.deposit; // one-time amount at move-in (advance rent + refundable deposit)
  const facts: [string, string][] = [
    [t("Type", "प्रकार"), name(p.category)],
    ...(p.bedrooms ? [[t("Bedrooms", "बेडरूम"), String(p.bedrooms)] as [string, string]] : []),
    ...(p.bathrooms ? [[t("Bathrooms", "बाथरूम"), String(p.bathrooms)] as [string, string]] : []),
    ...(p.furnishing ? [[t("Furnishing", "फ़र्नीचर"), furnishingLabel(p.furnishing, hi)] as [string, string]] : []),
    ...(p.floor !== null ? [[t("Floor", "मंज़िल"), (p.floor === 0 ? t("Ground", "भूतल") : p.floor < 0 ? t("Basement", "तहख़ाना") : String(p.floor)) + (p.total_floors ? t(` of ${p.total_floors}`, ` (कुल ${p.total_floors} मंज़िल)`) : "")] as [string, string]] : []),
    ...(p.area_sqft ? [[t("Area", "क्षेत्रफल"), t(`${p.area_sqft} sq ft`, `${p.area_sqft} वर्ग फ़ुट`)] as [string, string]] : []),
    [t("Available for", "किसके लिए"), genderLabel(p.gender_pref, hi)],
    [t("Preferred tenants", "पसंदीदा किराएदार"), tenantLabel(p.tenant_pref, hi)],
    [t("Available from", "कब से उपलब्ध"), p.available_from ? dateIN(p.available_from, false, hi) : t("Immediately", "तुरंत")],
    ...(p.parking ? [[t("Parking", "पार्किंग"), (hi ? { none: "पार्किंग नहीं", bike: "बाइक", car: "कार", both: "कार और बाइक" } : { none: "No parking", bike: "Bike", car: "Car", both: "Car & bike" } as Record<string, string>)[p.parking] ?? p.parking] as [string, string]] : []),
    ...(p.water_supply ? [[t("Water", "पानी"), p.water_supply === "24x7" ? t("24×7", "24 घंटे") : p.water_supply] as [string, string]] : []),
    [t("Power backup", "बिजली बैकअप"), p.power_backup ? t("Yes", "हाँ") : t("No", "नहीं")],
    [t("Food", "खाना"), p.food_available ? t("Available", "उपलब्ध") : t("Not included", "शामिल नहीं")],
  ];

  const ld = {
    "@context": "https://schema.org", "@type": "RealEstateListing", name: p.title, url: `${SITE_URL}${p.url_path}`,
    datePosted: p.published_at, image: p.media.filter((m) => m.type === "image").map((m) => m.urls.large).filter(Boolean).slice(0, 5),
    offers: { "@type": "Offer", price: p.rent / 100, priceCurrency: "INR", availability: "https://schema.org/InStock" },
    address: { "@type": "PostalAddress", addressLocality: p.locality.name, addressRegion: p.city.name, addressCountry: "IN" },
  };

  return (
    <div className="container-page py-6">
      <Breadcrumbs items={[{ name: t("Home", "होम"), href: "/" }, { name: name(p.city), href: `/${p.city.slug}` }, { name: name(p.locality), href: `/${p.city.slug}/${p.locality.slug}` }, { name: p.title, href: p.url_path }]} />
      {!r.meta.is_public && <p className="mb-4 rounded-lg bg-accent-500/10 p-3 text-sm">{t("Preview — this listing isn't public right now.", "प्रीव्यू — यह प्रॉपर्टी अभी सबको नहीं दिख रही है।")}</p>}
      <div className="grid gap-6 lg:grid-cols-[1fr_340px]">
        <div className="min-w-0 space-y-6">
          <Gallery items={p.media} title={p.title} hindi={hi} />
          <div>
            <div className="flex flex-wrap items-center gap-2">
              {p.badges.featured && <span className="rounded-md bg-accent-500 px-2 py-0.5 text-xs font-bold">{t("Featured", "फ़ीचर्ड")}</span>}
              {p.badges.premium && <span className="rounded-md bg-ink-900 px-2 py-0.5 text-xs font-bold text-white">{t("Premium", "प्रीमियम")}</span>}
              <span className="chip">{name(p.category)}</span>
            </div>
            <h1 className="mt-2 text-2xl font-bold sm:text-3xl">{p.title}</h1>
            <p className="mt-1 flex items-center gap-1 text-ink-500"><Icon name="pin" className="h-4 w-4" />{name(p.locality)}, {name(p.city)} <span className="text-xs">{t("(exact address shared after the owner confirms a visit)", "(सही पता मालिक के विज़िट पक्का करने के बाद मिलेगा)")}</span></p>
          </div>

          {p.purpose === "sale" ? (
            <section className="card grid grid-cols-2 divide-x divide-ink-100 overflow-hidden text-center sm:grid-cols-3">
              <div className="p-4"><p className="text-xs text-ink-500">{t("Price", "कीमत")}</p><p className="text-xl font-bold">{inrShort(p.rent, hi)}</p><p className="text-xs text-ink-500">{inr(p.rent)}</p></div>
              {p.area_sqft ? <div className="p-4"><p className="text-xs text-ink-500">{t("Per sq ft", "प्रति वर्ग फ़ुट")}</p><p className="text-xl font-bold">{inr(Math.round(p.rent / p.area_sqft))}</p><p className="text-xs text-ink-500">{p.area_sqft} {t("sq ft", "वर्ग फ़ुट")}</p></div> : null}
              <div className="p-4"><p className="text-xs text-ink-500">{t("For", "किसलिए")}</p><p className="text-xl font-bold">{t("Sale", "बिक्री")}</p></div>
            </section>
          ) : (
          <section className="card overflow-hidden">
            <div className="grid grid-cols-2 divide-ink-100 text-center sm:grid-cols-4 sm:divide-x [&>div]:border-ink-100 max-sm:[&>div:nth-child(odd)]:border-r max-sm:[&>div:nth-child(-n+2)]:border-b">
              <div className="p-4"><p className="text-xs text-ink-500">{isPg ? t("Rent from", "किराया शुरुआत") : t("Rent", "किराया")}</p><p className="text-xl font-bold">{inr(p.rent)}</p><p className="text-xs text-ink-500">{isPg ? t("per bed / month", "प्रति बेड / महीना") : t("per month", "प्रति महीना")}</p></div>
              <div className="p-4"><p className="text-xs text-ink-500">{t("Advance rent", "एडवांस किराया")}</p><p className="text-xl font-bold">{advance ? monthsLabel(advance, hi) : t("None", "नहीं")}</p>{advance > 0 && <p className="text-xs text-ink-500">{inr(p.rent * advance)}</p>}</div>
              <div className="p-4"><p className="text-xs text-ink-500">{t("Security deposit", "सिक्योरिटी डिपॉज़िट")}</p><p className="text-xl font-bold">{p.deposit ? inr(p.deposit) : t("None", "नहीं")}</p>{p.deposit > 0 && <p className="text-xs text-ink-500">{t("refundable", "वापस मिलेगा")}</p>}</div>
              <div className="p-4"><p className="text-xs text-ink-500">{t("Maintenance", "मेंटेनेंस")}</p><p className="text-xl font-bold">{p.maintenance ? inr(p.maintenance) : t("Included", "शामिल")}</p></div>
            </div>
            {moveIn > 0 && (
              <p className="border-t border-ink-100 bg-canvas px-4 py-2.5 text-sm">
                <span className="font-semibold">{t("To move in:", "शिफ़्ट होने पर कुल:")} {inr(moveIn)}</span>{" "}
                <span className="text-ink-500">({[advance > 0 && (hi ? `${monthsLabel(advance, true)} का एडवांस ${inr(p.rent * advance)}` : `${monthsLabel(advance)} advance ${inr(p.rent * advance)}`), p.deposit > 0 && (hi ? `डिपॉज़िट ${inr(p.deposit)}` : `deposit ${inr(p.deposit)}`)].filter(Boolean).join(" + ")})</span>
              </p>
            )}
          </section>
          )}

          {isPg && (
            <section aria-labelledby="rooms-h">
              <h2 id="rooms-h" className="text-lg font-bold">{t("Rooms & beds", "कमरे और बेड")}</h2>
              <div className="mt-3 overflow-x-auto" tabIndex={0} role="region" aria-labelledby="rooms-h">
                <table className="card w-full min-w-[520px] text-sm">
                  <thead className="bg-ink-100 text-left text-xs uppercase text-ink-700"><tr><th className="p-3">{t("Room", "कमरा")}</th><th className="p-3">{t("Sharing", "शेयरिंग")}</th><th className="p-3">{t("Rent / bed", "किराया / बेड")}</th><th className="p-3">{t("Food", "खाना")}</th><th className="p-3">{t("Availability", "उपलब्धता")}</th></tr></thead>
                  <tbody>
                    {p.rooms!.map((room) => (
                      <tr key={room.id} className="border-t border-ink-100">
                        <td className="p-3 font-medium">{room.label}<span className="block text-xs text-ink-500">{[room.ac && t("AC", "एसी"), room.attached_bathroom && t("Attached bath", "अटैच बाथरूम")].filter(Boolean).join(" · ")}</span></td>
                        <td className="p-3">{room.sharing === 1 ? t("Single", "सिंगल") : t(`${room.sharing} sharing`, `${room.sharing} शेयरिंग`)}</td>
                        <td className="p-3 font-semibold">{inr(room.rent_per_bed)}</td>
                        <td className="p-3">{room.food_charges ? `+${inr(room.food_charges)}` : "—"}</td>
                        <td className="p-3">{room.available_beds > 0 ? <span className="font-semibold text-brand-700">{hi ? `${room.available_beds} बेड खाली` : `${room.available_beds} bed${room.available_beds > 1 ? "s" : ""} free`}</span> : <span className="font-semibold text-red-700">{t("Full", "भरा हुआ")}</span>}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>
          )}

          <section aria-labelledby="facts-h">
            <h2 id="facts-h" className="text-lg font-bold">{t("Details", "जानकारी")}</h2>
            <dl className="mt-3 grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
              {facts.map(([k, v]) => <div key={k}><dt className="text-ink-500">{k}</dt><dd className="font-medium">{v}</dd></div>)}
            </dl>
          </section>

          {p.description && <section><h2 className="text-lg font-bold">{t("About this place", "इस जगह के बारे में")}</h2><p className="mt-2 whitespace-pre-line text-ink-700">{p.description}</p></section>}

          {((p.furnishing_items?.length ?? 0) > 0 || p.furnishing_other) && (
            <section><h2 className="text-lg font-bold">{t("Furnishing details", "फ़र्नीचर की जानकारी")}</h2>
              <p className="mt-1 text-sm text-ink-500">{p.furnishing === "full" ? t("Fully furnished.", "पूरा फ़र्नीचर।") : t("Semi-furnished.", "आंशिक फ़र्नीचर।")} {t("The owner provides:", "मालिक की ओर से मिलेगा:")}</p>
              <ul className="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">
                {(p.furnishing_items ?? []).map((it) => (
                  <li key={it.key} className="flex items-center gap-2 rounded-lg border border-ink-100 bg-white px-3 py-2">
                    <Icon name="check" className="h-4 w-4 shrink-0 text-brand-600" />
                    <span>{hi && it.name_hi ? it.name_hi : it.name}{it.count > 1 && <span className="ml-1 font-semibold text-ink-900">× {it.count}</span>}</span>
                  </li>
                ))}
              </ul>
              {p.furnishing_other && <p className="mt-2 text-sm text-ink-700"><span className="font-semibold">{t("Also included:", "यह भी शामिल:")}</span> {p.furnishing_other}</p>}
            </section>
          )}

          {p.amenities.length > 0 && (
            <section><h2 className="text-lg font-bold">{t("Amenities", "सुविधाएँ")}</h2>
              <ul className="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">{p.amenities.map((a) => <li key={a.slug} className="flex items-center gap-2"><Icon name="check" className="h-4 w-4 text-brand-600" />{name(a)}</li>)}</ul>
            </section>
          )}
          {p.rules && <section><h2 className="text-lg font-bold">{t("House rules", "घर के नियम")}</h2><p className="mt-2 whitespace-pre-line text-sm text-ink-700">{p.rules}</p></section>}
        </div>

        <aside className="space-y-4 lg:sticky lg:top-20 lg:self-start">
          <div className="card p-4">
            <div className="flex items-center gap-3">
              <span className="grid h-11 w-11 place-items-center rounded-full bg-brand-100 font-bold text-brand-700">{p.owner.display_name.charAt(0)}</span>
              <div>
                <p className="font-semibold">{p.owner.business_name ?? p.owner.display_name}</p>
                <p className="text-xs text-ink-500">{p.owner.type === "agent" ? t("Property dealer", "प्रॉपर्टी डीलर") : p.owner.type === "pg_owner" ? t("PG owner", "पीजी मालिक") : t("Owner", "मालिक")} · {t("member since", "सदस्य")} {dateIN(p.owner.member_since, false, hi)} {t("", "से")}</p>
              </div>
            </div>
            {p.owner.verified && (
              <p className="mt-3 flex gap-2 rounded-lg bg-brand-50 p-3 text-xs text-brand-900"><Icon name="shield" className="h-4 w-4 shrink-0 text-brand-600" /><span><strong>{t("Verified owner.", "सत्यापित मालिक।")}</strong> {hi ? "सत्यापित बैज का मतलब है कि मालिक की पहचान जाँची गई है। इससे हर जानकारी की गारंटी नहीं मिलती — पैसे देने से पहले जगह ज़रूर देखें।" : p.verification_note}</span></p>
            )}
          </div>
          <ListingActions id={p.id} title={p.title} signedIn={!!me} isOwn={r.meta.is_own} saved={r.meta.is_saved} contactPref={p.contact_pref} path={p.url_path} freeUnlocks={freeUnlocks} allFree={cfg?.data.settings.paid_plans_enabled !== true} />
          <p className="px-1 text-xs text-ink-500">{t("Listed", "पोस्ट की गई")} {dateIN(p.published_at, false, hi)} · ID {p.id.slice(-8).toUpperCase()} · {hi ? `${BRAND} किराएदारों से कोई ब्रोकरेज नहीं लेता।` : `${BRAND} does not charge tenants brokerage.`}</p>
        </aside>
      </div>

      {r.meta.similar.length > 0 && (
        <section className="mt-12"><h2 className="text-xl font-bold">{t("Similar places nearby", "आस-पास की मिलती-जुलती जगहें")}</h2>
          <div className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{r.meta.similar.slice(0, 3).map((s) => <PropertyCard key={s.id} p={s} />)}</div>
          <Link href={`/${p.city.slug}/${p.locality.slug}`} className="mt-4 inline-block text-sm font-semibold text-brand-700 hover:underline">{hi ? `${name(p.locality)} में और देखें →` : `More in ${p.locality.name} →`}</Link>
        </section>
      )}
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(ld).replace(/</g, "\\u003c") }} />
    </div>
  );
}
