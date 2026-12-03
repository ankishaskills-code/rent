import dynamic from "next/dynamic";
import Link from "next/link";
import { apiGet } from "@/lib/api";
import { getAmenities, getLocalities } from "@/lib/catalog";
import type { City, Paginated, PropertyCard as Card } from "@/lib/types";
import { Filters } from "./Filters";
import { Pagination } from "./Pagination";
import { PropertyCard } from "./PropertyCard";
import { ResultsToolbar } from "./ResultsToolbar";
import { Icon } from "./Icon";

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
  const params = toApiParams(sp, preset);
  const view = (params.view as string) ?? "grid";
  const [localities, amenities] = await Promise.all([getLocalities(city.slug), getAmenities()]);

  const qs = new URLSearchParams();
  for (const [k, v] of Object.entries(sp)) (Array.isArray(v) ? v : v !== undefined ? [v] : []).forEach((x) => qs.append(k, x));

  let content: React.ReactNode;
  let total = 0;
  if (view === "map") {
    const res = await apiGet<{ data: { id: string; title: string; rent: number; lat: number; lng: number }[]; meta: { count: number; capped: boolean } }>(
      "properties", { searchParams: { ...params, city: city.slug, view: "map" } as never, revalidate: 60 });
    total = res.meta.count;
    content = res.data.length ? (
      <>
        <MapView markers={res.data} center={[city.lat ?? 27.95, city.lng ?? 80.78]} />
        {res.meta.capped && <p className="mt-2 text-xs text-ink-500">Showing the first 300 pins — zoom in or add filters to see more.</p>}
        <p className="mt-2 text-xs text-ink-500">Pins show the approximate area. The exact address is shared by the owner after you connect.</p>
      </>
    ) : <Empty basePath={basePath} />;
  } else {
    const res = await apiGet<Paginated<Card>>("properties", { searchParams: { ...params, city: city.slug, per_page: "18" } as never, revalidate: 60 });
    total = res.meta.total;
    content = res.data.length ? (
      <>
        <div className={view === "list" ? "space-y-4" : "grid gap-4 sm:grid-cols-2 xl:grid-cols-3"}>
          {res.data.map((p) => <PropertyCard key={p.id} p={p} layout={view === "list" ? "list" : "grid"} />)}
        </div>
        <Pagination page={res.meta.current_page} last={res.meta.last_page} basePath={basePath} params={qs} />
      </>
    ) : <Empty basePath={basePath} />;
  }

  return (
    <div className="grid gap-6 lg:grid-cols-[280px_1fr]">
      <div className="lg:sticky lg:top-20 lg:self-start"><Filters localities={localities} amenities={amenities} locked={locked} /></div>
      <div className="min-w-0 space-y-4">
        <ResultsToolbar total={total} />
        {content}
      </div>
    </div>
  );
}

function Empty({ basePath }: { basePath: string }) {
  return (
    <div className="card grid place-items-center gap-3 p-10 text-center">
      <span className="grid h-14 w-14 place-items-center rounded-full bg-brand-50 text-brand-600"><Icon name="search" className="h-7 w-7" /></span>
      <p className="text-lg font-bold">No listings match these filters</p>
      <p className="max-w-md text-sm text-ink-500">Try a wider budget, another locality, or fewer filters. New places are added every day.</p>
      <div className="flex flex-wrap justify-center gap-2">
        <Link href={basePath} className="btn-outline">Clear filters</Link>
        <Link href="/owner/listings/new" className="btn-ghost">Own a place? List it free</Link>
      </div>
    </div>
  );
}
