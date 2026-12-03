import Link from "next/link";

export function Tabs({ items, current, param = "status", extra = "" }: { items: [string, string][]; current: string; param?: string; extra?: string }) {
  return (
    <div className="mb-4 flex gap-1 overflow-x-auto pb-1">
      {items.map(([v, l]) => <Link key={v} href={`?${param}=${v}${extra}`} className={`chip shrink-0 px-3 py-1.5 ${current === v ? "bg-brand-600 text-white" : ""}`}>{l}</Link>)}
    </div>
  );
}

export function Pager({ page, last, base }: { page: number; last: number; base: string }) {
  if (last <= 1) return null;
  const sep = base.includes("?") ? "&" : "?";
  return (
    <div className="mt-4 flex items-center justify-center gap-2 text-sm">
      {page > 1 && <Link className="btn-outline px-3 py-1.5" href={`${base}${sep}page=${page - 1}`}>Previous</Link>}
      <span className="text-ink-500">Page {page} of {last}</span>
      {page < last && <Link className="btn-outline px-3 py-1.5" href={`${base}${sep}page=${page + 1}`}>Next</Link>}
    </div>
  );
}
