"use client";
import { useEffect, useRef } from "react";
import "leaflet/dist/leaflet.css";

type Marker = { id: string; title: string; rent: number; lat: number; lng: number; url?: string };

/** Leaflet map with price pins. Pins use approximate (~110 m) coordinates from the API. */
export default function MapView({ markers, center }: { markers: Marker[]; center: [number, number] }) {
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => {
    let map: import("leaflet").Map | undefined;
    (async () => {
      const L = await import("leaflet");
      if (!ref.current) return;
      map = L.map(ref.current, { scrollWheelZoom: false }).setView(center, 13);
      L.tileLayer(process.env.NEXT_PUBLIC_MAP_TILE_URL ?? "https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
        attribution: process.env.NEXT_PUBLIC_MAP_ATTRIBUTION ?? "&copy; OpenStreetMap contributors", maxZoom: 18,
      }).addTo(map);
      const bounds: [number, number][] = [];
      for (const m of markers) {
        const icon = L.divIcon({ className: "", html: `<span style="background:#0f766e;color:#fff;font:600 12px system-ui;padding:3px 7px;border-radius:999px;box-shadow:0 1px 3px rgba(0,0,0,.3);white-space:nowrap">₹${Math.round(m.rent / 100).toLocaleString("en-IN")}</span>` });
        const pin = L.marker([m.lat, m.lng], { icon }).addTo(map);
        const a = document.createElement("a");
        a.href = m.url ?? `/property/${m.id}`;
        a.textContent = m.title;
        a.style.fontWeight = "600";
        pin.bindPopup(a);
        bounds.push([m.lat, m.lng]);
      }
      if (bounds.length > 1) map.fitBounds(bounds, { padding: [30, 30] });
    })();
    return () => { map?.remove(); };
  }, [markers, center]);
  return <div ref={ref} className="h-[520px] w-full overflow-hidden rounded-[var(--radius-card)] border border-ink-100" role="region" aria-label="Map of listings" />;
}
