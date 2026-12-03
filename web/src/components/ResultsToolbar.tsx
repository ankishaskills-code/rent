"use client";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { Icon } from "./Icon";

const SORTS: [string, string][] = [["relevance", "Recommended"], ["latest", "Newest"], ["rent_asc", "Rent: low to high"], ["rent_desc", "Rent: high to low"], ["updated", "Recently updated"]];

export function ResultsToolbar({ total }: { total: number }) {
  const router = useRouter();
  const pathname = usePathname();
  const sp = useSearchParams();
  const view = sp.get("view") ?? "grid";
  const go = (k: string, v: string) => { const p = new URLSearchParams(sp.toString()); p.set(k, v); p.delete("page"); router.push(`${pathname}?${p}`, { scroll: false }); };

  return (
    <div className="flex flex-wrap items-center justify-between gap-3">
      <p className="text-sm text-ink-500" aria-live="polite"><strong className="text-ink-900">{total.toLocaleString("en-IN")}</strong> {total === 1 ? "listing" : "listings"}</p>
      <div className="flex items-center gap-2">
        <label className="sr-only" htmlFor="sort">Sort</label>
        <select id="sort" className="input w-auto py-2" value={sp.get("sort") ?? "relevance"} onChange={(e) => go("sort", e.target.value)}>
          {SORTS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
        </select>
        <div className="flex rounded-lg border border-ink-300 bg-white p-0.5" role="group" aria-label="View">
          {(["grid", "list", "map"] as const).map((v) => (
            <button key={v} type="button" onClick={() => go("view", v)} aria-pressed={view === v} aria-label={`${v} view`}
              className={`rounded-md p-2 ${view === v ? "bg-brand-600 text-white" : "text-ink-700 hover:bg-ink-100"}`}><Icon name={v} className="h-4 w-4" /></button>
          ))}
        </div>
      </div>
    </div>
  );
}
