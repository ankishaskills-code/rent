"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState } from "react";
import { LogoMark } from "./Logo";

const KEY = "rm_app_banner_closed";
const HIDE_FOR_MS = 30 * 24 * 60 * 60 * 1000;

/** A small "Get the app" bar for visitors on Android phones. Closing it hides it for 30 days. */
export function AppBanner({ labels }: { labels: { title: string; sub: string; cta: string; close: string } }) {
  const pathname = usePathname();
  const [show, setShow] = useState(false);

  useEffect(() => {
    const m = navigator.userAgent.match(/Android (\d+)/i);
    if (!m || Number(m[1]) < 7) return; // only phones that can install the app (Android 7+)
    let closedAt = 0;
    try { closedAt = Number(localStorage.getItem(KEY) ?? 0); } catch { /* storage blocked */ }
    if (Date.now() - closedAt > HIDE_FOR_MS) setShow(true);
  }, []);

  if (!show || pathname.startsWith("/app") || pathname.startsWith("/admin") || pathname.startsWith("/login")) return null;

  const close = () => {
    setShow(false);
    try { localStorage.setItem(KEY, String(Date.now())); } catch { /* storage blocked */ }
  };

  return (
    <div className="fixed inset-x-0 bottom-0 z-50 border-t border-ink-100 bg-white/95 px-3 py-2.5 shadow-[0_-4px_16px_rgba(0,0,0,0.08)] backdrop-blur" role="region" aria-label={labels.title}>
      <div className="mx-auto flex max-w-xl items-center gap-3">
        <button type="button" onClick={close} className="grid h-8 w-8 shrink-0 place-items-center rounded-full text-ink-500 hover:bg-ink-100" aria-label={labels.close}>
          <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
        </button>
        <LogoMark className="h-10 w-10 shrink-0 rounded-xl" />
        <div className="min-w-0 flex-1">
          <p className="truncate text-sm font-bold text-ink-900">{labels.title}</p>
          <p className="truncate text-xs text-ink-500">{labels.sub}</p>
        </div>
        <Link href="/app" className="btn-accent shrink-0 px-4 py-2 text-sm">{labels.cta}</Link>
      </div>
    </div>
  );
}
