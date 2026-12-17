"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState } from "react";
import { LogoMark } from "./Logo";

const BAR_KEY = "rm_app_banner_closed";
const POPUP_KEY = "rm_app_popup_seen";
const HIDE_FOR_MS = 30 * 24 * 60 * 60 * 1000;

type Labels = {
  title: string; sub: string; cta: string; close: string;
  popTitle: string; popSub: string; popCta: string; popLater: string; popStarted: string;
  more: string; f1: string; f2: string; f3: string;
};

function read(key: string): number {
  try { return Number(localStorage.getItem(key) ?? 0); } catch { return 0; }
}
function save(key: string) {
  try { localStorage.setItem(key, String(Date.now())); } catch { /* storage blocked */ }
}

/**
 * On Android phones (7+), the first visit shows a popup that asks the visitor to download the app.
 * After that only a small "Get the app" bar stays at the bottom; closing the bar hides it for 30 days.
 */
export function AppBanner({ labels, size }: { labels: Labels; size: string }) {
  const pathname = usePathname();
  const [mode, setMode] = useState<"none" | "popup" | "bar">("none");
  const [started, setStarted] = useState(false);

  useEffect(() => {
    const m = navigator.userAgent.match(/Android (\d+)/i);
    if (!m || Number(m[1]) < 7) return; // only phones that can install the app
    if (!read(POPUP_KEY)) setMode("popup");
    else if (Date.now() - read(BAR_KEY) > HIDE_FOR_MS) setMode("bar");
  }, []);

  useEffect(() => {
    if (mode !== "popup") return;
    const esc = (e: KeyboardEvent) => e.key === "Escape" && later();
    document.addEventListener("keydown", esc);
    return () => document.removeEventListener("keydown", esc);
  });

  if (mode === "none" || pathname.startsWith("/app") || pathname.startsWith("/admin") || pathname.startsWith("/login")) return null;

  function later() {
    save(POPUP_KEY);
    setMode(Date.now() - read(BAR_KEY) > HIDE_FOR_MS ? "bar" : "none");
  }

  if (mode === "popup") {
    return (
      <div className="fixed inset-0 z-[60] grid place-items-end bg-black/50 sm:place-items-center" onClick={later}>
        <div role="dialog" aria-modal="true" aria-label={labels.popTitle} className="w-full max-w-md rounded-t-2xl bg-white p-5 pb-6 sm:rounded-2xl" onClick={(e) => e.stopPropagation()}>
          <div className="flex items-start gap-3">
            <LogoMark className="h-14 w-14 shrink-0 rounded-2xl" />
            <div className="min-w-0 flex-1">
              <h2 className="text-lg font-bold text-ink-900">{labels.popTitle}</h2>
              <p className="mt-1 text-sm text-ink-700">{labels.popSub}</p>
            </div>
            <button type="button" onClick={later} className="grid h-8 w-8 shrink-0 place-items-center rounded-full text-ink-500 hover:bg-ink-100" aria-label={labels.close}>
              <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
            </button>
          </div>
          <ul className="mt-4 space-y-2 text-sm text-ink-700">
            {[labels.f1, labels.f2, labels.f3].map((f) => (
              <li key={f} className="flex items-center gap-2">
                <svg viewBox="0 0 24 24" className="h-4 w-4 shrink-0 text-brand-600" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg>
                {f}
              </li>
            ))}
          </ul>
          {started ? (
            <p role="status" className="mt-5 rounded-lg bg-brand-50 p-3 text-sm font-semibold text-brand-900">{labels.popStarted}</p>
          ) : (
            <a href="/app/download" download onClick={() => { save(POPUP_KEY); setStarted(true); }} className="btn-accent mt-5 flex w-full justify-center py-3 text-base">
              {labels.popCta} · {size}
            </a>
          )}
          <div className="mt-3 flex items-center justify-between gap-3 text-sm">
            <button type="button" onClick={later} className="font-semibold text-ink-700 hover:text-ink-900">{labels.popLater}</button>
            <Link href="/app#install" onClick={() => save(POPUP_KEY)} className="font-semibold text-brand-700 hover:underline">{labels.more}</Link>
          </div>
        </div>
      </div>
    );
  }

  const close = () => { setMode("none"); save(BAR_KEY); };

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
