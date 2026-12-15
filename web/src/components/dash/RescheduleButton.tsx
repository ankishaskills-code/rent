"use client";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { useTx } from "../LocaleProvider";

export function RescheduleButton({ id }: { id: number }) {
  const { t } = useTx();
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [when, setWhen] = useState("");
  const [err, setErr] = useState("");
  if (!open) return <button className="btn-outline px-3 py-1.5 text-xs" onClick={() => setOpen(true)}>{t("Reschedule", "समय बदलें")}</button>;
  return (
    <form className="flex flex-wrap items-center gap-2" onSubmit={async (e) => {
      e.preventDefault(); setErr("");
      try { await api(`visits/${id}`, { method: "PATCH", body: { status: "rescheduled", confirmed_at: new Date(when).toISOString() } }); setOpen(false); router.refresh(); }
      catch (x) { setErr(x instanceof ClientApiError ? x.message : t("Failed", "नहीं हो सका")); }
    }}>
      <input type="datetime-local" required className="input w-auto py-1.5 text-xs" value={when} onChange={(e) => setWhen(e.target.value)} aria-label={t("New visit time", "विज़िट का नया समय")} />
      <button className="btn-primary px-3 py-1.5 text-xs">{t("Save", "सेव करें")}</button>
      {err && <span className="text-xs text-red-700">{err}</span>}
    </form>
  );
}
