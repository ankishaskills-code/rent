import Link from "next/link";
import { Icon } from "../Icon";
import { NavLink } from "./NavLink";
import { getTx } from "@/lib/tx";

export type NavItem = { href: string; label: string; icon: string; badge?: number };

/** Sidebar layout shared by the tenant, owner and admin areas. */
export function Shell({ title, nav, children, footer }: { title: string; nav: NavItem[]; children: React.ReactNode; footer?: React.ReactNode }) {
  return (
    <div className="container-page grid grid-cols-[minmax(0,1fr)] gap-6 py-6 lg:grid-cols-[230px_minmax(0,1fr)]">
      <aside className="min-w-0 lg:sticky lg:top-20 lg:self-start">
        <p className="mb-2 hidden text-xs font-bold uppercase tracking-wide text-ink-500 lg:block">{title}</p>
        <nav aria-label={title} className="-mx-4 flex gap-1 overflow-x-auto px-4 pb-2 lg:mx-0 lg:flex-col lg:overflow-visible lg:px-0">
          {nav.map((n) => <NavLink key={n.href} {...n} />)}
        </nav>
        {footer && <div className="mt-4 hidden lg:block">{footer}</div>}
      </aside>
      <div className="min-w-0">{children}</div>
    </div>
  );
}

export function PageHeader({ title, sub, action }: { title: string; sub?: string; action?: React.ReactNode }) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
      <div><h1 className="text-2xl font-bold">{title}</h1>{sub && <p className="mt-1 text-sm text-ink-500">{sub}</p>}</div>
      {action}
    </div>
  );
}

export function Stat({ label, value, href, hint }: { label: string; value: React.ReactNode; href?: string; hint?: string }) {
  const body = (<><p className="text-sm text-ink-500">{label}</p><p className="mt-1 text-2xl font-bold">{value}</p>{hint && <p className="mt-0.5 text-xs text-ink-500">{hint}</p>}</>);
  return href ? <Link href={href} className="card block p-4 transition hover:border-brand-200">{body}</Link> : <div className="card p-4">{body}</div>;
}

export function EmptyState({ icon = "search", title, text, action }: { icon?: string; title: string; text?: string; action?: React.ReactNode }) {
  return (
    <div className="card grid place-items-center gap-2 p-10 text-center">
      <span className="grid h-12 w-12 place-items-center rounded-full bg-brand-50 text-brand-600"><Icon name={icon} className="h-6 w-6" /></span>
      <p className="font-bold">{title}</p>
      {text && <p className="max-w-md text-sm text-ink-500">{text}</p>}
      {action}
    </div>
  );
}

const STATUS_STYLE: Record<string, string> = {
  active: "bg-green-100 text-green-800", confirmed: "bg-green-100 text-green-800", captured: "bg-green-100 text-green-800", accepted: "bg-green-100 text-green-800", verified: "bg-green-100 text-green-800", responded: "bg-green-100 text-green-800", ready: "bg-green-100 text-green-800", completed: "bg-green-100 text-green-800",
  pending: "bg-amber-100 text-amber-800", requested: "bg-amber-100 text-amber-800", new: "bg-amber-100 text-amber-800", rescheduled: "bg-amber-100 text-amber-800", processing: "bg-amber-100 text-amber-800", created: "bg-amber-100 text-amber-800", open: "bg-amber-100 text-amber-800", draft: "bg-ink-100 text-ink-700",
  rejected: "bg-red-100 text-red-800", suspended: "bg-red-100 text-red-800", failed: "bg-red-100 text-red-800", spam: "bg-red-100 text-red-800", cancelled: "bg-red-100 text-red-800", expired: "bg-red-100 text-red-800",
};
const STATUS_HI: Record<string, string> = {
  active: "सक्रिय", confirmed: "पक्का", captured: "भुगतान हुआ", accepted: "स्वीकार", verified: "सत्यापित", responded: "जवाब मिला", ready: "तैयार", completed: "पूरा",
  pending: "बाकी", requested: "अनुरोध भेजा", new: "नया", rescheduled: "समय बदला", processing: "प्रक्रिया में", created: "बनाया गया", open: "खुला", draft: "ड्राफ़्ट",
  rejected: "अस्वीकार", suspended: "निलंबित", failed: "असफल", spam: "स्पैम", cancelled: "रद्द", expired: "समाप्त",
  paused: "रुका हुआ", rented: "किराये पर गई", closed: "बंद", declined: "मना किया", sold_out: "भरा हुआ",
};
export async function StatusBadge({ status }: { status: string }) {
  const { hi } = await getTx();
  return <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-semibold capitalize ${STATUS_STYLE[status] ?? "bg-ink-100 text-ink-700"}`}>{hi && STATUS_HI[status] ? STATUS_HI[status] : status.replace(/_/g, " ")}</span>;
}
