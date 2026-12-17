import Link from "next/link";
import type { PropertyCard as Card } from "@/lib/types";
import { inr, inrShort, propertyFacts, moveInTerms } from "@/lib/format";
import { Icon } from "./Icon";
import { getTx } from "@/lib/tx";

export async function PropertyCard({ p, layout = "grid" }: { p: Card; layout?: "grid" | "list" }) {
  const { t, name, hi } = await getTx();
  const isPg = !!p.beds;
  const img = p.thumbnail?.medium ?? p.thumbnail?.thumb;
  return (
    <article className={`card group overflow-hidden transition hover:shadow-md ${layout === "list" ? "flex flex-col sm:flex-row" : ""}`}>
      <Link href={p.url_path} className={`relative block bg-ink-100 ${layout === "list" ? "aspect-[4/3] sm:aspect-auto sm:w-64 sm:shrink-0" : "aspect-[4/3]"}`}>
        {img ? (
          // Variants are pre-sized WebP from the API; no extra optimisation layer needed.
          // eslint-disable-next-line @next/next/no-img-element
          <img src={img} srcSet={p.thumbnail?.thumb && p.thumbnail?.medium ? `${p.thumbnail.thumb} 400w, ${p.thumbnail.medium} 960w` : undefined}
            sizes="(max-width: 640px) 100vw, 400px" alt={p.title} loading="lazy" className="h-full w-full object-cover transition group-hover:scale-[1.02]" />
        ) : (
          <div className="grid h-full w-full place-items-center text-ink-300"><Icon name="home" className="h-10 w-10" /></div>
        )}
        <div className="absolute left-2 top-2 flex flex-wrap gap-1">
          {p.badges.featured && <span className="rounded-md bg-accent-500 px-2 py-0.5 text-[11px] font-bold text-ink-900">{t("Featured", "फ़ीचर्ड")}</span>}
          {!p.badges.featured && p.badges.premium && <span className="rounded-md bg-ink-900/80 px-2 py-0.5 text-[11px] font-bold text-white">{t("Premium", "प्रीमियम")}</span>}
          {isPg && p.beds?.status === "full" && <span className="rounded-md bg-red-600 px-2 py-0.5 text-[11px] font-bold text-white">{t("Full", "भरा हुआ")}</span>}
        </div>
        {p.photos_count ? <span className="absolute bottom-2 right-2 rounded bg-black/60 px-1.5 py-0.5 text-[11px] text-white">{p.photos_count} {t("photos", "फ़ोटो")}</span> : null}
      </Link>
      <div className="flex flex-1 flex-col p-4">
        <div className="flex items-baseline justify-between gap-2">
          <p className="text-lg font-bold text-ink-900">
            {isPg && <span className="text-xs font-medium text-ink-500">{t("from ", "शुरुआत ")}</span>}
            {p.purpose === "sale"
              ? <>{inrShort(p.rent, hi)}<span className="text-xs font-medium text-ink-500"> · {t("for sale", "बिक्री")}</span></>
              : <>{inr(p.rent)}<span className="text-xs font-medium text-ink-500">/{isPg ? t("bed", "बेड") : t("mo", "महीना")}</span></>}
          </p>
          {p.badges.verified_owner && (
            <span className="inline-flex items-center gap-1 text-xs font-semibold text-brand-700" title={t("Owner identity verified", "मालिक की पहचान सत्यापित")}><Icon name="shield" className="h-3.5 w-3.5" />{t("Verified", "सत्यापित")}</span>
          )}
        </div>
        <h3 className="mt-1 line-clamp-2 font-semibold leading-snug"><Link href={p.url_path} className="hover:text-brand-700">{p.title}</Link></h3>
        <p className="mt-1 flex items-center gap-1 text-sm text-ink-500"><Icon name="pin" className="h-3.5 w-3.5" />{name(p.locality)}, {name(p.city)}</p>
        <div className="mt-3 flex flex-wrap gap-1.5">
          {propertyFacts(p, hi).slice(0, 4).map((f) => <span key={f} className="chip">{f}</span>)}
        </div>
        {p.purpose !== "sale" && moveInTerms(p, hi) && <p className="mt-auto pt-3 text-xs text-ink-500">{moveInTerms(p, hi)}</p>}
      </div>
    </article>
  );
}
