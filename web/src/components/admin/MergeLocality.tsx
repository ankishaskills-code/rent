"use client";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";

export function MergeLocality({ id, options }: { id: number; options: { id: number; name: string }[] }) {
  const router = useRouter();
  const [into, setInto] = useState("");
  const [err, setErr] = useState("");
  return (
    <span className="inline-flex flex-wrap items-center gap-1">
      <select className="input w-auto py-1.5 text-xs" value={into} onChange={(e) => setInto(e.target.value)} aria-label="Merge into"><option value="">Merge into…</option>{options.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}</select>
      <button className="btn-outline px-3 py-1.5 text-xs" disabled={!into} onClick={async () => {
        if (!confirm("Merge? Listings and roommate preferences move to the selected locality.")) return;
        try { await api(`admin/localities/${id}/merge`, { body: { into_id: Number(into) } }); router.refresh(); } catch (x) { setErr(x instanceof ClientApiError ? x.message : "Failed"); }
      }}>Merge</button>
      {err && <span className="text-xs text-red-700">{err}</span>}
    </span>
  );
}
