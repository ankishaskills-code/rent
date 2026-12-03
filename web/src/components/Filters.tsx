"use client";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import type { Amenity, Locality } from "@/lib/types";
import { Icon } from "./Icon";

/** URL-driven filters: every change rewrites the query string, so results are shareable and SEO pages keep their preset. */
export function Filters({ localities, amenities, locked = [] }: { localities: Locality[]; amenities: Amenity[]; locked?: string[] }) {
  const router = useRouter();
  const pathname = usePathname();
  const sp = useSearchParams();
  const [open, setOpen] = useState(false);

  const list = (k: string) => sp.getAll(`${k}[]`);
  function update(mut: (p: URLSearchParams) => void) {
    const p = new URLSearchParams(sp.toString());
    mut(p);
    p.delete("page");
    router.push(`${pathname}?${p.toString()}`, { scroll: false });
  }
  const set = (k: string, v: string) => update((p) => (v ? p.set(k, v) : p.delete(k)));
  const toggle = (k: string, v: string) => update((p) => {
    const cur = p.getAll(`${k}[]`);
    p.delete(`${k}[]`);
    (cur.includes(v) ? cur.filter((x) => x !== v) : [...cur, v]).forEach((x) => p.append(`${k}[]`, x));
  });

  const count = [...sp.keys()].filter((k) => !["page", "sort", "view", "city"].includes(k)).length;

  const body = (
    <div className="space-y-6 text-sm">
      {!locked.includes("locality") && localities.length > 0 && (
        <fieldset>
          <legend className="label">Locality</legend>
          <div className="flex max-h-48 flex-wrap gap-1.5 overflow-auto">
            {localities.map((l) => (
              <button key={l.slug} type="button" onClick={() => toggle("locality", l.slug)} aria-pressed={list("locality").includes(l.slug)}
                className={`chip ${list("locality").includes(l.slug) ? "bg-brand-600 text-white" : "hover:bg-ink-300/50"}`}>{l.name}</button>
            ))}
          </div>
        </fieldset>
      )}
      <fieldset>
        <legend className="label">Monthly rent (₹)</legend>
        <div className="grid grid-cols-2 gap-2">
          <input className="input" inputMode="numeric" placeholder="Min" defaultValue={sp.get("min_rent") ?? ""} aria-label="Minimum rent"
            onBlur={(e) => set("min_rent", e.target.value.replace(/\D/g, ""))} />
          <input className="input" inputMode="numeric" placeholder="Max" defaultValue={sp.get("max_rent") ?? ""} aria-label="Maximum rent"
            onBlur={(e) => set("max_rent", e.target.value.replace(/\D/g, ""))} />
        </div>
      </fieldset>
      {!locked.includes("category") && (
        <fieldset>
          <legend className="label">BHK</legend>
          <div className="flex gap-1.5">
            {["1", "2", "3", "4"].map((b) => (
              <button key={b} type="button" onClick={() => toggle("bhk", b)} aria-pressed={list("bhk").includes(b)}
                className={`chip ${list("bhk").includes(b) ? "bg-brand-600 text-white" : ""}`}>{b === "4" ? "4+" : b} BHK</button>
            ))}
          </div>
        </fieldset>
      )}
      <fieldset>
        <legend className="label">Furnishing</legend>
        <div className="flex flex-wrap gap-1.5">
          {[["unfurnished", "Unfurnished"], ["semi", "Semi"], ["full", "Full"]].map(([v, l]) => (
            <button key={v} type="button" onClick={() => toggle("furnishing", v)} aria-pressed={list("furnishing").includes(v)}
              className={`chip ${list("furnishing").includes(v) ? "bg-brand-600 text-white" : ""}`}>{l}</button>
          ))}
        </div>
      </fieldset>
      {!locked.includes("gender") && (
        <label className="block"><span className="label">For</span>
          <select className="input" value={sp.get("gender") ?? ""} onChange={(e) => set("gender", e.target.value)}>
            <option value="">Anyone</option><option value="male">Boys / men</option><option value="female">Girls / women</option>
          </select>
        </label>
      )}
      <label className="block"><span className="label">Tenant type</span>
        <select className="input" value={sp.get("tenant") ?? ""} onChange={(e) => set("tenant", e.target.value)}>
          <option value="">Any</option><option value="family">Family</option><option value="bachelor">Bachelor</option>
        </select>
      </label>
      <div className="space-y-2">
        {[["beds_available", "Beds available (PG/hostel)"], ["food", "Food included"], ["verified", "Verified owners only"]].map(([k, l]) => (
          <label key={k} className="flex items-center gap-2"><input type="checkbox" className="h-4 w-4 accent-brand-600" checked={sp.get(k) === "1"} onChange={(e) => set(k, e.target.checked ? "1" : "")} />{l}</label>
        ))}
      </div>
      <fieldset>
        <legend className="label">Amenities</legend>
        <div className="flex max-h-40 flex-wrap gap-1.5 overflow-auto">
          {amenities.map((a) => (
            <button key={a.slug} type="button" onClick={() => toggle("amenities", a.slug)} aria-pressed={list("amenities").includes(a.slug)}
              className={`chip ${list("amenities").includes(a.slug) ? "bg-brand-600 text-white" : ""}`}>{a.name}</button>
          ))}
        </div>
      </fieldset>
      {count > 0 && <button type="button" className="btn-ghost w-full" onClick={() => router.push(pathname)}>Clear all filters</button>}
    </div>
  );

  return (
    <>
      <button type="button" className="btn-outline w-full lg:hidden" onClick={() => setOpen(true)}><Icon name="filter" className="h-4 w-4" />Filters{count ? ` (${count})` : ""}</button>
      <aside className="card hidden p-5 lg:block" aria-label="Filters">{body}</aside>
      {open && (
        <div className="fixed inset-0 z-50 bg-black/40 lg:hidden" onClick={() => setOpen(false)}>
          <div className="absolute inset-x-0 bottom-0 max-h-[85vh] overflow-auto rounded-t-2xl bg-white p-5" onClick={(e) => e.stopPropagation()} role="dialog" aria-label="Filters">
            <div className="mb-4 flex items-center justify-between"><p className="font-bold">Filters</p><button className="btn-ghost p-2" onClick={() => setOpen(false)} aria-label="Close"><Icon name="x" /></button></div>
            {body}
            <button className="btn-primary mt-6 w-full" onClick={() => setOpen(false)}>Show results</button>
          </div>
        </div>
      )}
    </>
  );
}
