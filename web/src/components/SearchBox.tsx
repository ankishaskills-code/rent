"use client";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { Icon } from "./Icon";
import { useTx } from "./LocaleProvider";

type Suggestion = { type: "locality" | "category"; label: string; label_hi?: string | null; params: Record<string, string | string[]> };

const TYPES = [
  { value: "", label: "All types", hi: "सभी प्रकार" }, { value: "home", label: "Home", hi: "मकान" }, { value: "flat", label: "Flat", hi: "फ़्लैट" },
  { value: "room", label: "Room", hi: "कमरा" }, { value: "pg", label: "PG", hi: "पीजी" }, { value: "hostel", label: "Hostel", hi: "हॉस्टल" }, { value: "property", label: "Property / Plot", hi: "प्रॉपर्टी / प्लॉट" },
];
const BUDGETS = [
  { value: "", label: "Any budget", hi: "कोई भी बजट" }, { value: "3000", label: "Up to ₹3,000", hi: "₹3,000 तक" }, { value: "5000", label: "Up to ₹5,000", hi: "₹5,000 तक" },
  { value: "8000", label: "Up to ₹8,000", hi: "₹8,000 तक" }, { value: "12000", label: "Up to ₹12,000", hi: "₹12,000 तक" }, { value: "20000", label: "Up to ₹20,000", hi: "₹20,000 तक" },
];

export type SearchTabs = { rent: string; pg: string; roommate: string; roommateText: string; roommateCta: string };

export function SearchBox({ city, compact = false, tabs }: { city: string; compact?: boolean; tabs?: SearchTabs }) {
  const { t: tx, hi } = useTx();
  const router = useRouter();
  const [tab, setTab] = useState<"rent" | "pg" | "roommate">("rent");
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

  const form = (
    <form onSubmit={submit} role="search" className={`card relative grid gap-2 p-2 ${compact ? "sm:grid-cols-[1fr_auto]" : tabs ? "shadow-xl shadow-black/15 sm:grid-cols-[1fr_1fr_auto] xl:grid-cols-[minmax(0,1.8fr)_1fr_1fr_auto]" : "sm:grid-cols-[1.6fr_1fr_1fr_auto]"}`}>
      <div className={`relative ${tabs ? "sm:col-span-3 sm:border-b sm:border-ink-100 xl:col-span-1 xl:border-0" : ""}`}>
        <label htmlFor="q" className="sr-only">{tx("Locality or keyword", "मोहल्ला या शब्द")}</label>
        <Icon name="search" className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-500" />
        <input id="q" className="input border-0 pl-9 focus:ring-0" placeholder={tx("Area, e.g. Kashi Nagar", "इलाका, जैसे काशी नगर")} value={q} autoComplete="off"
          onChange={(e) => { setQ(e.target.value); setPicked(null); }} onFocus={() => sugs.length && setOpen(true)} onBlur={() => setTimeout(() => setOpen(false), 150)} />
        {open && sugs.length > 0 && (
          <ul className="card absolute left-0 right-0 top-full z-30 mt-1 max-h-72 overflow-auto p-1 text-sm" role="listbox">
            {sugs.map((s) => (
              <li key={s.type + s.label}>
                <button type="button" className="flex w-full items-center justify-between rounded-md px-3 py-2 text-left hover:bg-ink-100"
                  onMouseDown={() => { setPicked(s); setQ(s.label); setOpen(false); }}>
                  <span>{hi && s.label_hi ? s.label_hi : s.label} {s.label_hi && <span className="text-ink-500">· {hi ? s.label : s.label_hi}</span>}</span>
                  <span className="text-xs text-ink-500">{s.type === "locality" ? tx("Locality", "मोहल्ला") : tx("Type", "प्रकार")}</span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
      {!compact && (
        <>
          <select aria-label={tx("Property type", "प्रॉपर्टी का प्रकार")} className={`input border-0 focus:ring-0 sm:border-l sm:border-ink-100 ${tabs ? "sm:border-l-0 xl:border-l" : ""}`} value={type} onChange={(e) => setType(e.target.value)}>
            {TYPES.map((t) => <option key={t.value} value={t.value}>{hi ? t.hi : t.label}</option>)}
          </select>
          <select aria-label={tx("Budget", "बजट")} className="input border-0 focus:ring-0 sm:border-l sm:border-ink-100" value={budget} onChange={(e) => setBudget(e.target.value)}>
            {BUDGETS.map((b) => <option key={b.value} value={b.value}>{hi ? b.hi : b.label}</option>)}
          </select>
        </>
      )}
      <button className="btn-primary px-6" type="submit"><Icon name="search" className="h-4 w-4" />{tx("Search", "खोजें")}</button>
    </form>
  );
  if (!tabs) return form;

  const pick = (t: typeof tab) => { setTab(t); if (t !== "roommate") setType(t === "pg" ? "pg" : ""); };
  return (
    <div>
      <div className="mb-3 flex flex-wrap gap-1.5 sm:gap-2" role="group" aria-label={tx("What are you looking for?", "आप क्या ढूँढ रहे हैं?")}>
        {([["rent", tabs.rent, "home"], ["pg", tabs.pg, "bed"], ["roommate", tabs.roommate, "users"]] as const).map(([v, label, icon]) => (
          <button key={v} type="button" aria-pressed={tab === v} onClick={() => pick(v)}
            className={`inline-flex items-center gap-1.5 rounded-full px-3.5 py-2 text-[13px] font-semibold transition sm:px-4 sm:text-sm ${tab === v ? "bg-white text-brand-700 shadow" : "bg-white/10 text-white hover:bg-white/20"}`}>
            <Icon name={icon} className="hidden h-4 w-4 sm:block" />{label}
          </button>
        ))}
      </div>
      {tab === "roommate" ? (
        <div className="card flex flex-col gap-3 p-4 shadow-xl shadow-black/15 sm:flex-row sm:items-center sm:justify-between">
          <p className="text-ink-700">{tabs.roommateText}</p>
          <Link href="/roommates" className="btn-primary shrink-0 px-6"><Icon name="user-plus" className="h-4 w-4" />{tabs.roommateCta}</Link>
        </div>
      ) : form}
    </div>
  );
}
