"use client";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";

export type Field = {
  name: string; label: string; type?: "text" | "number" | "rupees" | "select" | "textarea" | "checkbox" | "file" | "date" | "datetime-local" | "multiselect";
  options?: [string, string][]; required?: boolean; placeholder?: string; defaultValue?: string | number | boolean | string[]; hint?: string; full?: boolean;
};

/** Small declarative form for admin screens. "rupees" fields are converted to paise. */
export function QuickForm({ path, method = "POST", fields, submit = "Save", done = "Saved.", reset = true, onDone }: {
  path: string; method?: string; fields: Field[]; submit?: string; done?: string; reset?: boolean; onDone?: () => void;
}) {
  const router = useRouter();
  const init = () => Object.fromEntries(fields.map((f) => [f.name, f.defaultValue ?? (f.type === "checkbox" ? false : f.type === "multiselect" ? [] : "")]));
  const [v, setV] = useState<Record<string, unknown>>(init);
  const [files, setFiles] = useState<Record<string, File | null>>({});
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const hasFile = fields.some((f) => f.type === "file");

  async function go(e: React.FormEvent) {
    e.preventDefault(); setBusy(true); setMsg(null);
    const out: Record<string, unknown> = {};
    for (const f of fields) {
      const raw = v[f.name];
      if (f.type === "file") continue;
      if (raw === "" && f.type !== "text" && f.type !== "textarea") { if (!f.required) out[f.name] = null; continue; }
      out[f.name] = f.type === "number" ? Number(raw) : f.type === "rupees" ? Math.round(Number(raw) * 100) : f.type === "datetime-local" && raw ? new Date(String(raw)).toISOString() : raw;
    }
    try {
      if (hasFile) {
        const fd = new FormData();
        for (const [k, x] of Object.entries(out)) if (x !== null && x !== undefined) fd.append(k, typeof x === "boolean" ? (x ? "1" : "0") : String(x));
        for (const [k, file] of Object.entries(files)) if (file) fd.append(k, file);
        await api(path, { method, form: fd });
      } else await api(path, { method, body: out });
      setMsg({ ok: true, t: done }); if (reset) setV(init()); onDone?.(); router.refresh();
    } catch (x) { setMsg({ ok: false, t: x instanceof ClientApiError ? x.message : "Failed." }); }
    finally { setBusy(false); }
  }

  return (
    <form onSubmit={go} className="grid gap-3 sm:grid-cols-2">
      {fields.map((f) => {
        const common = { id: `qf-${path}-${f.name}`, required: f.required, placeholder: f.placeholder };
        const val = v[f.name];
        const input =
          f.type === "select" ? <select className="input" {...common} value={String(val)} onChange={(e) => setV({ ...v, [f.name]: e.target.value })}>{f.options!.map(([a, b]) => <option key={a} value={a}>{b}</option>)}</select>
          : f.type === "multiselect" ? <div className="flex flex-wrap gap-1.5">{f.options!.map(([a, b]) => { const on = (val as string[]).includes(a); return <button key={a} type="button" aria-pressed={on} onClick={() => setV({ ...v, [f.name]: on ? (val as string[]).filter((x) => x !== a) : [...(val as string[]), a] })} className={`chip ${on ? "bg-brand-600 text-white" : ""}`}>{b}</button>; })}</div>
          : f.type === "textarea" ? <textarea className="input min-h-28 font-mono text-xs" {...common} value={String(val)} onChange={(e) => setV({ ...v, [f.name]: e.target.value })} />
          : f.type === "checkbox" ? <input type="checkbox" className="h-4 w-4 accent-brand-600" id={common.id} checked={!!val} onChange={(e) => setV({ ...v, [f.name]: e.target.checked })} />
          : f.type === "file" ? <input type="file" className="text-sm" id={common.id} required={f.required} accept="image/*" onChange={(e) => setFiles({ ...files, [f.name]: e.target.files?.[0] ?? null })} />
          : <input className="input" type={f.type === "rupees" || f.type === "number" ? "text" : f.type ?? "text"} inputMode={f.type === "rupees" || f.type === "number" ? "numeric" : undefined} {...common} value={String(val)} onChange={(e) => setV({ ...v, [f.name]: e.target.value })} />;
        return (
          <div key={f.name} className={f.full || f.type === "textarea" || f.type === "multiselect" ? "sm:col-span-2" : ""}>
            {f.type === "checkbox" ? <label htmlFor={common.id} className="flex items-center gap-2 text-sm">{input}{f.label}</label> : <><label htmlFor={common.id} className="label">{f.label}{f.type === "rupees" && " (₹)"}</label>{input}</>}
            {f.hint && <p className="mt-0.5 text-xs text-ink-500">{f.hint}</p>}
          </div>
        );
      })}
      <div className="flex items-center gap-3 sm:col-span-2">
        <button className="btn-primary" disabled={busy}>{busy ? "Saving…" : submit}</button>
        {msg && <p role={msg.ok ? "status" : "alert"} className={`text-sm ${msg.ok ? "text-brand-700" : "text-red-700"}`}>{msg.t}</p>}
      </div>
    </form>
  );
}
