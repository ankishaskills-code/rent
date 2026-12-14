"use client";
import { useState } from "react";
import type { MediaUrls } from "@/lib/types";
import { Icon } from "./Icon";

type GalleryItem = { id: number; type: string; urls: MediaUrls; room_type?: string | null; label?: string | null; label_hi?: string | null };

/** Room filter names: "Bedroom 2" → "Bedroom". */
const groupName = (label: string) => label.replace(/\s+\d+$/, "");

export function Gallery({ items, title, hindi = false }: { items: GalleryItem[]; title: string; hindi?: boolean }) {
  const all = items.filter((m) => m.type === "image");
  const video = items.find((m) => m.type === "video");
  const [room, setRoom] = useState<string | null>(null);
  const [i, setI] = useState(0);
  const [full, setFull] = useState(false);
  const labelOf = (m: GalleryItem) => (hindi ? m.label_hi : m.label) ?? m.label ?? null;
  // Filter row: one chip per room type that has photos (only when the owner labelled at least two kinds of room).
  const groups: { key: string; name: string; count: number }[] = [];
  for (const m of all) {
    if (!m.room_type) continue;
    const key = m.room_type === "other" ? `other:${m.label}` : m.room_type;
    const g = groups.find((x) => x.key === key);
    if (g) g.count++; else groups.push({ key, name: groupName(labelOf(m) ?? ""), count: 1 });
  }
  const images = room ? all.filter((m) => (m.room_type === "other" ? `other:${m.label}` : m.room_type) === room) : all;
  if (!all.length) return <div className="grid aspect-[16/9] place-items-center rounded-[var(--radius-card)] bg-ink-100 text-ink-500"><Icon name="home" className="h-12 w-12" /></div>;
  const cur = images[Math.min(i, images.length - 1)];
  const curLabel = labelOf(cur);
  const go = (d: number) => setI((x) => (x + d + images.length) % images.length);
  return (
    <div>
      {groups.length > 1 && (
        <div className="mb-2 flex gap-1.5 overflow-x-auto pb-1" role="group" aria-label="Show photos of">
          <button type="button" className={`chip shrink-0 ${room === null ? "border-brand-600 bg-brand-600 text-white" : ""}`} aria-pressed={room === null} onClick={() => { setRoom(null); setI(0); }}>
            {hindi ? "सभी" : "All"} ({all.length})
          </button>
          {groups.map((g) => (
            <button key={g.key} type="button" className={`chip shrink-0 ${room === g.key ? "border-brand-600 bg-brand-600 text-white" : ""}`} aria-pressed={room === g.key}
              onClick={() => { setRoom(g.key); setI(0); }}>{g.name} ({g.count})</button>
          ))}
        </div>
      )}
      <div className="relative overflow-hidden rounded-[var(--radius-card)] bg-ink-900">
        <button type="button" className="block w-full" onClick={() => setFull(true)} aria-label="Open photo in full screen">
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img src={cur.urls.large ?? cur.urls.medium} alt={`${title} — ${curLabel ? `${curLabel}, ` : ""}photo ${i + 1} of ${images.length}`} className="aspect-[16/10] w-full object-contain" />
        </button>
        {curLabel && <span className="pointer-events-none absolute bottom-2 left-2 rounded bg-black/60 px-2 py-0.5 text-xs font-semibold text-white">{curLabel}</span>}
        {images.length > 1 && (
          <>
            <button type="button" onClick={() => go(-1)} className="absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-2 shadow" aria-label="Previous photo"><Icon name="chevron" className="h-5 w-5 rotate-180" /></button>
            <button type="button" onClick={() => go(1)} className="absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-2 shadow" aria-label="Next photo"><Icon name="chevron" className="h-5 w-5" /></button>
            <span className="absolute bottom-2 right-2 rounded bg-black/60 px-2 py-0.5 text-xs text-white">{i + 1} / {images.length}</span>
          </>
        )}
      </div>
      {images.length > 1 && (
        <div className="mt-2 flex gap-2 overflow-x-auto pb-1">
          {images.map((m, k) => (
            <button key={m.id} type="button" onClick={() => setI(k)} aria-label={`Photo ${k + 1}`} aria-current={k === i}
              className={`shrink-0 overflow-hidden rounded-lg border-2 ${k === i ? "border-brand-600" : "border-transparent"}`}>
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src={m.urls.thumb} alt={labelOf(m) ?? ""} className="h-16 w-24 object-cover" loading="lazy" />
            </button>
          ))}
        </div>
      )}
      {video?.urls.video && (
        <video controls preload="none" className="mt-3 w-full rounded-[var(--radius-card)] bg-black" aria-label="Property video tour"><source src={video.urls.video} /></video>
      )}
      {full && (
        <div className="fixed inset-0 z-50 grid place-items-center bg-black/90 p-4" role="dialog" aria-label="Photo viewer" onClick={() => setFull(false)}>
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img src={cur.urls.large} alt={curLabel ?? ""} className="max-h-full max-w-full object-contain" />
          {curLabel && <span className="absolute bottom-6 left-1/2 -translate-x-1/2 rounded bg-black/70 px-3 py-1 text-sm font-semibold text-white">{curLabel}</span>}
          <button className="absolute right-4 top-4 rounded-full bg-white p-2" aria-label="Close"><Icon name="x" /></button>
        </div>
      )}
    </div>
  );
}
