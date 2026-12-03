"use client";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { Icon } from "../Icon";

export function NavLink({ href, label, icon, badge }: { href: string; label: string; icon: string; badge?: number }) {
  const path = usePathname();
  const active = path === href || (href.split("/").length > 2 && path.startsWith(href + "/"));
  return (
    <Link href={href} aria-current={active ? "page" : undefined}
      className={`flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium ${active ? "bg-brand-600 text-white" : "text-ink-700 hover:bg-ink-100"}`}>
      <Icon name={icon} className="h-4 w-4" />{label}
      {!!badge && <span className={`ml-auto rounded-full px-1.5 text-xs font-bold ${active ? "bg-white text-brand-700" : "bg-accent-500 text-ink-900"}`}>{badge}</span>}
    </Link>
  );
}
