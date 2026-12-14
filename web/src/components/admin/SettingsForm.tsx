"use client";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";

type S = { key: string; value: unknown; is_public: boolean };

const HELP: Record<string, string> = {
  seller_gstin: "Set only if GST-registered — GST is added to plan prices once this is filled.",
  require_approval: "Turn off to publish all listings without review.",
  support_whatsapp: "WhatsApp number for help, with country code and no spaces, e.g. 919839099630. Shown on Contact us and the green help button. Leave empty to hide.",
  listings_without_approval: "Each owner's first this-many listings go live without review; later ones wait for approval (needs Require approval on). 0 = review all.",
  listing_validity_days: "How long a listing stays live before it must be renewed.",
  maintenance_mode: "Shows a maintenance notice in the app.",
};

export function SettingsForm({ groups }: { groups: Record<string, S[]> }) {
  const router = useRouter();
  const [vals, setVals] = useState<Record<string, unknown>>(() => Object.fromEntries(Object.values(groups).flat().map((s) => [s.key, s.value])));
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null);
  const original = Object.fromEntries(Object.values(groups).flat().map((s) => [s.key, s.value]));
  return (
    <form className="space-y-5" onSubmit={async (e) => {
      e.preventDefault(); setMsg(null);
      const changed = Object.fromEntries(Object.entries(vals).filter(([k, v]) => v !== original[k]));
      if (!Object.keys(changed).length) { setMsg({ ok: true, t: "No changes." }); return; }
      try { await api("admin/settings", { method: "PATCH", body: { settings: changed } }); setMsg({ ok: true, t: `Saved ${Object.keys(changed).length} setting(s).` }); router.refresh(); }
      catch (x) { setMsg({ ok: false, t: x instanceof ClientApiError ? x.message : "Failed." }); }
    }}>
      {Object.entries(groups).map(([g, items]) => (
        <section key={g} className="card grid gap-4 p-5 sm:grid-cols-2">
          <h2 className="font-bold capitalize sm:col-span-2">{g}</h2>
          {items.map((s) => {
            const v = vals[s.key];
            const kind = typeof original[s.key];
            return (
              <div key={s.key}>
                {kind === "boolean" ? (
                  <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="h-4 w-4 accent-brand-600" checked={!!v} onChange={(e) => setVals({ ...vals, [s.key]: e.target.checked })} />{s.key.replace(/_/g, " ")}</label>
                ) : (
                  <label className="block"><span className="label">{s.key.replace(/_/g, " ")}{s.is_public && <span className="ml-1 text-xs font-normal text-ink-500">(public)</span>}</span>
                    <input className="input" inputMode={kind === "number" ? "numeric" : undefined} value={v === null || v === undefined ? "" : String(v)}
                      onChange={(e) => setVals({ ...vals, [s.key]: kind === "number" ? (e.target.value === "" ? "" : Number(e.target.value)) : e.target.value || null })} /></label>
                )}
                {HELP[s.key] && <p className="mt-0.5 text-xs text-ink-500">{HELP[s.key]}</p>}
              </div>
            );
          })}
        </section>
      ))}
      <div className="flex items-center gap-3"><button className="btn-primary">Save changes</button>{msg && <p role="status" className={`text-sm ${msg.ok ? "text-brand-700" : "text-red-700"}`}>{msg.t}</p>}</div>
    </form>
  );
}
