"use client";
import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { Icon } from "./Icon";

export function UserMenu({ name, isOwner, isAdmin, labels }: { name: string; isOwner: boolean; isAdmin: boolean; labels: { dashboard: string; logout: string } }) {
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const close = (e: MouseEvent) => ref.current && !ref.current.contains(e.target as Node) && setOpen(false);
    document.addEventListener("click", close);
    return () => document.removeEventListener("click", close);
  }, []);

  async function logout() {
    await fetch("/api/auth/logout", { method: "POST", headers: { "X-RM-CSRF": "1" } });
    window.location.href = "/";
  }

  return (
    <div className="relative" ref={ref}>
      <button type="button" className="btn-outline px-3 py-2" aria-expanded={open} aria-haspopup="menu" onClick={() => setOpen((o) => !o)}>
        <span className="grid h-6 w-6 place-items-center rounded-full bg-brand-100 text-xs font-bold text-brand-700">{(name || "U").charAt(0).toUpperCase()}</span>
        <span className="hidden max-w-28 truncate sm:inline">{name || "Account"}</span>
      </button>
      {open && (
        <div role="menu" className="card absolute right-0 z-50 mt-2 w-56 p-1.5 text-sm">
          <Link role="menuitem" href="/dashboard" className="block rounded-md px-3 py-2 hover:bg-ink-100">{labels.dashboard}</Link>
          <Link role="menuitem" href="/dashboard/messages" className="block rounded-md px-3 py-2 hover:bg-ink-100">Messages</Link>
          <Link role="menuitem" href="/dashboard/saved" className="block rounded-md px-3 py-2 hover:bg-ink-100">Saved</Link>
          {isOwner && <Link role="menuitem" href="/owner" className="block rounded-md px-3 py-2 hover:bg-ink-100">Owner dashboard</Link>}
          {isAdmin && <Link role="menuitem" href="/admin" className="block rounded-md px-3 py-2 hover:bg-ink-100">Admin panel</Link>}
          <button role="menuitem" type="button" onClick={logout} className="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-red-700 hover:bg-red-50">
            <Icon name="logout" className="h-4 w-4" /> {labels.logout}
          </button>
        </div>
      )}
    </div>
  );
}
