"use client";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";

const ACTIONS: Record<string, [string, string][]> = {
  Property: [["none", "No action"], ["suspend_listing", "Suspend listing"], ["suspend_user", "Suspend owner"]],
  User: [["none", "No action"], ["suspend_user", "Suspend user"]],
  RoommateProfile: [["none", "No action"], ["hide_roommate_profile", "Hide profile"], ["suspend_user", "Suspend user"]],
  Message: [["none", "No action"], ["delete_message", "Delete message"], ["suspend_user", "Suspend sender"]],
};

export function ResolveReport({ id, type }: { id: number; type: string }) {
  const router = useRouter();
  const [status, setStatus] = useState("resolved");
  const [action, setAction] = useState("none");
  const [resolution, setResolution] = useState("");
  const [err, setErr] = useState("");
  return (
    <form className="mt-3 grid gap-2 sm:grid-cols-[auto_auto_1fr_auto]" onSubmit={async (e) => {
      e.preventDefault(); setErr("");
      try { await api(`admin/reports/${id}/resolve`, { body: { status, action, resolution } }); router.refresh(); }
      catch (x) { setErr(x instanceof ClientApiError ? x.message : "Failed"); }
    }}>
      <select className="input w-auto" value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Outcome"><option value="resolved">Resolve</option><option value="dismissed">Dismiss</option></select>
      <select className="input w-auto" value={action} onChange={(e) => setAction(e.target.value)} aria-label="Action">{(ACTIONS[type] ?? ACTIONS.User).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>
      <input className="input" required minLength={3} placeholder="Resolution note (audit log)" value={resolution} onChange={(e) => setResolution(e.target.value)} />
      <button className="btn-primary">Apply</button>
      {err && <p className="text-sm text-red-700 sm:col-span-4">{err}</p>}
    </form>
  );
}
