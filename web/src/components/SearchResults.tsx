import dynamic from "next/dynamic";
import Link from "next/link";
import { apiGet, getMe } from "@/lib/api";
import { SearchBeacon } from "@/components/SearchBeacon";
import { getAmenities, getLocalities } from "@/lib/catalog";
import type { City, Paginated, PropertyCard as Card } from "@/lib/types";
import { Filters } from "./Filters";
import { Pagination } from "./Pagination";
import { PropertyCard } from "./PropertyCard";
import { ResultsToolbar } from "./ResultsToolbar";
import { Icon } from "./Icon";
import { NotifyMe } from "./NotifyMe";
import { getTx } from "@/lib/tx";

const MapView = dynamic(() => import("./MapView"), { loading: () => <div className="h-[520px] animate-pulse rounded-xl bg-ink-100" /> });

type SP = Record<string, string | string[] | undefined>;

/** Turns `locality[]=a&locality[]=b` query params into API params, merging a page's fixed preset. */
export function toApiParams(sp: SP, preset: Record<string, string | string[]>) {
  const out: Record<string, string | string[]> = {};
  for (const [k, v] of Object.entries(sp)) {
    if (v === undefined) continue;
    const key = k.endsWith("[]") ? k.slice(0, -2) : k;
    out[key] = k.endsWith("[]") ? (Array.isArray(v) ? v : [v]) : Array.isArray(v) ? v[0] : v;
  }
  return { ...out, ...preset };
}

export async function SearchResults({ city, sp, preset, basePath, locked = [] }: { city: City; sp: SP; preset: Record<string, string | string[]>; basePath: string; locked?: string[] }) {
  const { t } = await getTx();
  const params = toApiParams(sp, preset);
  const view = (params.view as string) ?? "grid";
  const [localities, amenities, me] = await Promise.all([getLocalities(city.slug), getAmenities(), getMe()]);

  const qs = new URLSearchParams();
  for (const [k, v] of Object.entries(sp)) (Array.isArray(v) ? v : v !== undefined ? [v] : []).forEach((x) => qs.append(k, x));

  // The search as an alert: drop paging/view/sort, keep the filters (incl. the page's preset, e.g. locality).
  const alertFilters: Record<string, string | string[]> = { city: city.slug };
  for (const [k, v] of Object.entries(params)) if (!["page", "view", "sort", "per_page", "bounds", "available_by"].includes(k) && v !== "" && v !== undefined) alertFilters[k] = v;
  const here = `${basePath}${qs.toString() ? `?${qs}` : ""}`;
  const notify = <NotifyMe filters={alertFilters} loggedIn={!!me} loginNext={here} />;

  let content: React.ReactNode;
  let total = 0;
  if (view === "map") {
    const res = await apiGet<{ data: { id: string; title: string; rent: number; lat: number; lng: number }[]; meta: { count: number; capped: boolean } }>(
      "properties", { searchParams: { ...params, city: city.slug, view: "map" } as never, revalidate: 60 });
    total = res.meta.count;
    content = res.data.length ? (
      <>
        <MapView markers={res.data} center={[city.lat ?? 27.95, city.lng ?? 80.78]} />
        {res.meta.capped && <p className="mt-2 text-xs text-ink-500">{t("Showing the first 300 pins — zoom in or add filters to see more.", "पहले 300 निशान दिख रहे हैं — और देखने के लिए ज़ूम करें या फ़िल्टर लगाएँ।")}</p>}
        <p className="mt-2 text-xs text-ink-500">{t("Pins show the approximate area. The exact address is shared by the owner after you connect.", "निशान लगभग इलाका दिखाते हैं। सही पता मालिक से जुड़ने के बाद मिलता है।")}</p>
      </>
    ) : <Empty basePath={basePath} notify={notify} />;
  } else {
    const res = await apiGet<Paginated<Card>>("properties", { searchParams: { ...params, city: city.slug, per_page: "18" } as never, revalidate: 60 });
    total = res.meta.total;
    content = res.data.length ? (
      <>
        <div className={view === "list" ? "space-y-4" : "grid gap-4 sm:grid-cols-2 xl:grid-cols-3"}>
          {res.data.map((p) => <PropertyCard key={p.id} p={p} layout={view === "list" ? "list" : "grid"} />)}
        </div>
        <Pagination page={res.meta.current_page} last={res.meta.last_page} basePath={basePath} params={qs} />
        {notify}
      </>
    ) : <Empty basePath={basePath} notify={notify} />;
  }

  return (
    <div className="grid gap-6 lg:grid-cols-[280px_1fr]">
      <div className="lg:sticky lg:top-20 lg:self-start"><Filters localities={localities} amenities={amenities} locked={locked} /></div>
      <div className="min-w-0 space-y-4">
        <ResultsToolbar total={total} />
        {(!params.page || params.page === "1") && <SearchBeacon filters={alertFilters} results={total} />}
        {total > 0 && <NotifyMe filters={alertFilters} loggedIn={!!me} loginNext={here} compact />}
        {content}
      </div>
    </div>
  );
}

async function Empty({ basePath, notify }: { basePath: string; notify: React.ReactNode }) {
  const { t } = await getTx();
  return (
    <>
    <div className="card grid place-items-center gap-3 p-10 text-center">
      <span className="grid h-14 w-14 place-items-center rounded-full bg-brand-50 text-brand-600"><Icon name="search" className="h-7 w-7" /></span>
      <p className="text-lg font-bold">{t("No listings match these filters", "इन फ़िल्टर से कोई प्रॉपर्टी नहीं मिली")}</p>
      <p className="max-w-md text-sm text-ink-500">{t("Try a wider budget, another locality, or fewer filters. New places are added every day.", "बजट बढ़ाकर, दूसरा मोहल्ला चुनकर या कम फ़िल्टर लगाकर देखें। हर दिन नई जगहें जुड़ती हैं।")}</p>
      <div className="flex flex-wrap justify-center gap-2">
        <Link href={basePath} className="btn-outline">{t("Clear filters", "फ़िल्टर हटाएँ")}</Link>
        <Link href="/owner/listings/new" className="btn-ghost">{t("Own a place? List it free", "आपकी प्रॉपर्टी है? मुफ़्त में डालें")}</Link>
      </div>
    </div>
    {notify}
    </>
  );
}
