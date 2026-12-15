import Link from "next/link";
import { getTx } from "@/lib/tx";

export async function Pagination({ page, last, basePath, params }: { page: number; last: number; basePath: string; params: URLSearchParams }) {
  if (last <= 1) return null;
  const { t } = await getTx();
  const href = (n: number) => { const p = new URLSearchParams(params); n === 1 ? p.delete("page") : p.set("page", String(n)); const q = p.toString(); return q ? `${basePath}?${q}` : basePath; };
  const pages = [...new Set([1, page - 1, page, page + 1, last].filter((n) => n >= 1 && n <= last))].sort((a, b) => a - b);
  return (
    <nav className="mt-8 flex items-center justify-center gap-1" aria-label="Pagination">
      {page > 1 && <Link className="btn-outline px-3 py-2" href={href(page - 1)} rel="prev">{t("Previous", "पिछला")}</Link>}
      {pages.map((n, i) => (
        <span key={n} className="flex items-center">
          {i > 0 && n - pages[i - 1] > 1 && <span className="px-1 text-ink-500">…</span>}
          <Link href={href(n)} aria-current={n === page ? "page" : undefined} className={`grid h-10 min-w-10 place-items-center rounded-lg px-2 text-sm font-semibold ${n === page ? "bg-brand-600 text-white" : "hover:bg-ink-100"}`}>{n}</Link>
        </span>
      ))}
      {page < last && <Link className="btn-outline px-3 py-2" href={href(page + 1)} rel="next">{t("Next", "अगला")}</Link>}
    </nav>
  );
}
