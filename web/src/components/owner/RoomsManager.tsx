"use client";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { inr } from "@/lib/format";

type Room = { id: number; label: string; sharing: number; total_rooms: number; total_beds: number; occupied_beds: number; rent_per_bed: number; food_charges: number; ac: boolean; attached_bathroom: boolean; is_active: boolean; available_beds: number };
type Meta = { beds_total: number | null; beds_available: number | null; rent_from: number | null };

const blank = { label: "", sharing: "2", total_rooms: "1", occupied_beds: "0", rent: "", food: "", ac: false, attached_bathroom: false };

export function RoomsManager({ propertyId, initial, initialMeta }: { propertyId: string; initial: Room[]; initialMeta: Meta }) {
  const [rooms, setRooms] = useState(initial);
  const [meta, setMeta] = useState(initialMeta);
  const [f, setF] = useState(blank);
  const [err, setErr] = useState("");
  const base = `owner/properties/${propertyId}/rooms`;

  const apply = (r: { data?: Room; meta: Meta }, replace?: number) => {
    setMeta(r.meta);
    if (r.data) setRooms((rs) => replace !== undefined ? rs.map((x) => (x.id === replace ? r.data! : x)) : [...rs, r.data!].sort((a, b) => a.rent_per_bed - b.rent_per_bed));
  };

  async function add(e: React.FormEvent) {
    e.preventDefault(); setErr("");
    try {
      const r = await api<{ data: Room; meta: Meta }>(base, { body: {
        label: f.label, sharing: Number(f.sharing), total_rooms: Number(f.total_rooms), occupied_beds: Number(f.occupied_beds || 0),
        rent_per_bed: Math.round(Number(f.rent) * 100), food_charges: Math.round(Number(f.food || 0) * 100), ac: f.ac, attached_bathroom: f.attached_bathroom,
      } });
      apply(r); setF(blank);
    } catch (x) { setErr(x instanceof ClientApiError ? x.message : "Failed"); }
  }
  async function occupancy(room: Room, change: number) {
    setErr("");
    try { apply(await api<{ data: Room; meta: Meta }>(`${base}/${room.id}/occupancy`, { body: { change } }), room.id); }
    catch (x) { setErr(x instanceof ClientApiError ? x.message : "Failed"); }
  }
  async function remove(room: Room) {
    if (!confirm(`Remove “${room.label}”?`)) return;
    const r = await api<{ meta: Meta }>(`${base}/${room.id}`, { method: "DELETE" });
    setMeta(r.meta); setRooms((rs) => rs.filter((x) => x.id !== room.id));
  }

  return (
    <div className="space-y-5">
      <div className="grid grid-cols-3 gap-3">
        <div className="card p-4"><p className="text-sm text-ink-500">Total beds</p><p className="text-2xl font-bold">{meta.beds_total ?? 0}</p></div>
        <div className="card p-4"><p className="text-sm text-ink-500">Free beds</p><p className={`text-2xl font-bold ${meta.beds_available ? "text-brand-700" : "text-red-700"}`}>{meta.beds_available ?? 0}</p></div>
        <div className="card p-4"><p className="text-sm text-ink-500">Rent from</p><p className="text-2xl font-bold">{meta.rent_from ? inr(meta.rent_from) : "—"}</p></div>
      </div>
      {err && <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-800">{err}</p>}
      {rooms.length > 0 && (
        <ul className="space-y-3">
          {rooms.map((r) => (
            <li key={r.id} className="card flex flex-wrap items-center gap-4 p-4">
              <div className="min-w-40 flex-1">
                <p className="font-semibold">{r.label}</p>
                <p className="text-sm text-ink-500">{r.sharing === 1 ? "Single" : `${r.sharing} sharing`} · {r.total_rooms} room(s) · {inr(r.rent_per_bed)}/bed{r.food_charges ? ` + ${inr(r.food_charges)} food` : ""}{r.ac ? " · AC" : ""}{r.attached_bathroom ? " · attached bath" : ""}</p>
              </div>
              <div className="flex items-center gap-2" aria-label={`Occupancy for ${r.label}`}>
                <button className="btn-outline h-9 w-9 p-0" onClick={() => occupancy(r, -1)} disabled={r.occupied_beds === 0} aria-label="Bed vacated">−</button>
                <span className="w-28 text-center text-sm"><strong>{r.occupied_beds}</strong>/{r.total_beds} occupied<br /><span className={r.available_beds ? "text-brand-700" : "text-red-700"}>{r.available_beds ? `${r.available_beds} free` : "Full"}</span></span>
                <button className="btn-outline h-9 w-9 p-0" onClick={() => occupancy(r, 1)} disabled={r.available_beds === 0} aria-label="Bed filled">+</button>
              </div>
              <button className="btn-ghost text-xs text-red-700" onClick={() => remove(r)}>Remove</button>
            </li>
          ))}
        </ul>
      )}
      <form onSubmit={add} className="card space-y-4 p-5">
        <h2 className="font-bold">Add a room type</h2>
        <div className="grid gap-3 sm:grid-cols-3">
          <label className="sm:col-span-3"><span className="label">Name</span><input className="input" required maxLength={50} placeholder="e.g. Double sharing AC" value={f.label} onChange={(e) => setF({ ...f, label: e.target.value })} /></label>
          <label><span className="label">Beds per room</span><select className="input" value={f.sharing} onChange={(e) => setF({ ...f, sharing: e.target.value })}>{[1, 2, 3, 4, 5, 6].map((n) => <option key={n} value={n}>{n === 1 ? "Single" : `${n} sharing`}</option>)}</select></label>
          <label><span className="label">Number of such rooms</span><input className="input" inputMode="numeric" required value={f.total_rooms} onChange={(e) => setF({ ...f, total_rooms: e.target.value.replace(/\D/g, "") })} /></label>
          <label><span className="label">Beds occupied now</span><input className="input" inputMode="numeric" value={f.occupied_beds} onChange={(e) => setF({ ...f, occupied_beds: e.target.value.replace(/\D/g, "") })} /></label>
          <label><span className="label">Rent per bed (₹/month)</span><input className="input" inputMode="numeric" required value={f.rent} onChange={(e) => setF({ ...f, rent: e.target.value.replace(/\D/g, "") })} /></label>
          <label><span className="label">Food charges (₹/month)</span><input className="input" inputMode="numeric" value={f.food} onChange={(e) => setF({ ...f, food: e.target.value.replace(/\D/g, "") })} placeholder="0 if included / none" /></label>
          <div className="flex items-end gap-4 text-sm">
            <label className="flex items-center gap-2"><input type="checkbox" className="accent-brand-600" checked={f.ac} onChange={(e) => setF({ ...f, ac: e.target.checked })} />AC</label>
            <label className="flex items-center gap-2"><input type="checkbox" className="accent-brand-600" checked={f.attached_bathroom} onChange={(e) => setF({ ...f, attached_bathroom: e.target.checked })} />Attached bath</label>
          </div>
        </div>
        <p className="text-xs text-ink-500">Total beds = beds per room × rooms ({Number(f.sharing) * Number(f.total_rooms || 0)}).</p>
        <button className="btn-primary">Add room type</button>
      </form>
    </div>
  );
}
