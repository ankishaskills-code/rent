"use client";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { Icon } from "./Icon";
import { useTx } from "./LocaleProvider";

const SORTS: [string, string, string][] = [["relevance", "Recommended", "सुझाए गए"], ["latest", "Newest", "सबसे नए"], ["rent_asc", "Rent: low to high", "किराया: कम से ज़्यादा"], ["rent_desc", "Rent: high to low", "किराया: ज़्यादा से कम"], ["updated", "Recently updated", "हाल में अपडेट"]];
const VIEWS_HI: Record<string, string> = { grid: "ग्रिड", list: "सूची", map: "नक्शा" };

export function ResultsToolbar({ total }: { total: number }) {
  const { t, hi } = useTx();
  const router = useRouter();
  const pathname = usePathname();
  const sp = useSearchParams();
  const view = sp.get("view") ?? "grid";
  const go = (k: string, v: string) => { const p = new URLSearchParams(sp.toString()); p.set(k, v); p.delete("page"); router.push(`${pathname}?${p}`, { scroll: false }); };

  return (
    <div className="flex flex-wrap items-center justify-between gap-3">
      <p className="text-sm text-ink-500" aria-live="polite"><strong className="text-ink-900">{total.toLocaleString("en-IN")}</strong> {hi ? "प्रॉपर्टी" : total === 1 ? "listing" : "listings"}</p>
      <div className="flex items-center gap-2">
        <label className="sr-only" htmlFor="sort">{t("Sort", "क्रम")}</label>
        <select id="sort" className="input w-auto py-2" value={sp.get("sort") ?? "relevance"} onChange={(e) => go("sort", e.target.value)}>
          {SORTS.map(([v, l, h]) => <option key={v} value={v}>{hi ? h : l}</option>)}
        </select>
        <div className="flex rounded-lg border border-ink-300 bg-white p-0.5" role="group" aria-label={t("View", "दृश्य")}>
          {(["grid", "list", "map"] as const).map((v) => (
            <button key={v} type="button" onClick={() => go("view", v)} aria-pressed={view === v} aria-label={hi ? `${VIEWS_HI[v]} दृश्य` : `${v} view`}
              className={`rounded-md p-2 ${view === v ? "bg-brand-600 text-white" : "text-ink-700 hover:bg-ink-100"}`}><Icon name={v} className="h-4 w-4" /></button>
          ))}
        </div>
      </div>
    </div>
  );
}
