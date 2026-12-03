"use client";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { Icon } from "./Icon";

type Suggestion = { type: "locality" | "category"; label: string; label_hi?: string | null; params: Record<string, string | string[]> };

const TYPES = [
  { value: "", label: "All types" }, { value: "home", label: "Home" }, { value: "flat", label: "Flat" },
  { value: "room", label: "Room" }, { value: "pg", label: "PG" }, { value: "hostel", label: "Hostel" }, { value: "coliving", label: "Co-living" },
];
const BUDGETS = [
  { value: "", label: "Any budget" }, { value: "3000", label: "Up to ₹3,000" }, { value: "5000", label: "Up to ₹5,000" },
  { value: "8000", label: "Up to ₹8,000" }, { value: "12000", label: "Up to ₹12,000" }, { value: "20000", label: "Up to ₹20,000" },
];

export function SearchBox({ city, compact = false }: { city: string; compact?: boolean }) {
  const router = useRouter();
  const [q, setQ] = useState("");
  const [type, setType] = useState("");
  const [budget, setBudget] = useState("");
  const [picked, setPicked] = useState<Suggestion | null>(null);
  const [sugs, setSugs] = useState<Suggestion[]>([]);
  const [open, setOpen] = useState(false);
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  useEffect(() => {
    clearTimeout(timer.current);
    if (q.trim().length < 2 || picked?.label === q) { setSugs([]); return; }
    timer.current = setTimeout(async () => {
      const r = await fetch(`/api/proxy/v1/search/suggest?city=${city}&q=${encodeURIComponent(q)}`, { headers: { Accept: "application/json" } });
      if (r.ok) { setSugs((await r.json()).data); setOpen(true); }
    }, 200);
  }, [q, city, picked]);

  function submit(e?: React.FormEvent) {
    e?.preventDefault();
    const sp = new URLSearchParams({ city });
    if (picked) {
      for (const [k, v] of Object.entries(picked.params)) (Array.isArray(v) ? v : [v]).forEach((x) => sp.append(Array.isArray(v) ? `${k}[]` : k, x));
    } else if (q.trim()) sp.set("q", q.trim());
    if (type && !sp.has("category")) sp.set("category", type);
    if (budget) sp.set("max_rent", budget);
    router.push(`/search?${sp.toString()}`);
  }

  return (
    <form onSubmit={submit} role="search" className={`card relative grid gap-2 p-2 ${compact ? "sm:grid-cols-[1fr_auto]" : "sm:grid-cols-[1.6fr_1fr_1fr_auto]"}`}>
      <div className="relative">
        <label htmlFor="q" className="sr-only">Locality or keyword</label>
        <Icon name="search" className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-500" />
        <input id="q" className="input border-0 pl-9 focus:ring-0" placeholder="Locality, e.g. Kashi Nagar" value={q} autoComplete="off"
          onChange={(e) => { setQ(e.target.value); setPicked(null); }} onFocus={() => sugs.length && setOpen(true)} onBlur={() => setTimeout(() => setOpen(false), 150)} />
        {open && sugs.length > 0 && (
          <ul className="card absolute left-0 right-0 top-full z-30 mt-1 max-h-72 overflow-auto p-1 text-sm" role="listbox">
            {sugs.map((s) => (
              <li key={s.type + s.label}>
                <button type="button" className="flex w-full items-center justify-between rounded-md px-3 py-2 text-left hover:bg-ink-100"
                  onMouseDown={() => { setPicked(s); setQ(s.label); setOpen(false); }}>
                  <span>{s.label} {s.label_hi && <span className="text-ink-500">· {s.label_hi}</span>}</span>
                  <span className="text-xs text-ink-500">{s.type === "locality" ? "Locality" : "Type"}</span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
      {!compact && (
        <>
          <select aria-label="Property type" className="input border-0 focus:ring-0 sm:border-l sm:border-ink-100" value={type} onChange={(e) => setType(e.target.value)}>
            {TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
          </select>
          <select aria-label="Budget" className="input border-0 focus:ring-0 sm:border-l sm:border-ink-100" value={budget} onChange={(e) => setBudget(e.target.value)}>
            {BUDGETS.map((b) => <option key={b.value} value={b.value}>{b.label}</option>)}
          </select>
        </>
      )}
      <button className="btn-primary px-6" type="submit"><Icon name="search" className="h-4 w-4" />Search</button>
    </form>
  );
}
