"use client";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { relativeTime } from "@/lib/format";
import type { Me } from "@/lib/types";
import { Action } from "./Action";

type Session = { id: number; device_name: string; last_used_at: string | null; is_current: boolean };
type Blocked = { user_id: number; display_name: string | null };

function useSubmit() {
  const router = useRouter();
  const [state, setState] = useState<{ busy: boolean; msg: string; err: boolean }>({ busy: false, msg: "", err: false });
  const run = async (fn: () => Promise<unknown>, ok: string) => {
    setState({ busy: true, msg: "", err: false });
    try { await fn(); setState({ busy: false, msg: ok, err: false }); router.refresh(); }
    catch (e) { setState({ busy: false, msg: e instanceof ClientApiError ? e.message : "Failed.", err: true }); }
  };
  return { ...state, run };
}

function Msg({ s }: { s: { msg: string; err: boolean } }) {
  return s.msg ? <p role={s.err ? "alert" : "status"} className={`text-sm ${s.err ? "text-red-700" : "text-brand-700"}`}>{s.msg}</p> : null;
}

export function ProfileForms({ me, sessions, blocks }: { me: Me; sessions: Session[]; blocks: Blocked[] }) {
  const p = useSubmit(), pw = useSubmit(), av = useSubmit();
  const [name, setName] = useState(me.name ?? "");
  const [email, setEmail] = useState(me.email ?? "");
  const [locale, setLocale] = useState(me.locale);
  const [occ, setOcc] = useState(me.tenant_profile?.occupation_type ?? "");
  const [gender, setGender] = useState(me.tenant_profile?.gender ?? "");
  const [cur, setCur] = useState(""); const [np, setNp] = useState(""); const [np2, setNp2] = useState("");
  const isOwner = me.roles.some((r) => ["owner", "pg_owner", "agent"].includes(r));
  const [biz, setBiz] = useState(me.owner_profile?.business_name ?? "");
  const [gstin, setGstin] = useState(me.owner_profile?.gstin ?? "");

  return (
    <div className="space-y-6">
      <form className="card space-y-4 p-5" onSubmit={(e) => { e.preventDefault(); p.run(() => api("me", { method: "PATCH", body: {
        name, email: email || null, locale,
        tenant_profile: { occupation_type: occ || null, gender: gender || null },
        ...(isOwner ? { owner_profile: { business_name: biz || null, gstin: gstin || null } } : {}),
      } }), "Profile saved."); }}>
        <h2 className="font-bold">Personal details</h2>
        <div className="grid gap-4 sm:grid-cols-2">
          <label><span className="label">Name</span><input className="input" required minLength={2} value={name} onChange={(e) => setName(e.target.value)} /></label>
          <label><span className="label">Mobile</span><input className="input bg-ink-100" value={`+${me.phone}`} disabled /></label>
          <label><span className="label">Email (for invoices)</span><input className="input" type="email" value={email} onChange={(e) => setEmail(e.target.value)} /></label>
          <label><span className="label">Language</span><select className="input" value={locale} onChange={(e) => setLocale(e.target.value)}><option value="en">English</option><option value="hi">हिन्दी</option></select></label>
          <label><span className="label">I am</span><select className="input" value={occ} onChange={(e) => setOcc(e.target.value)}><option value="">—</option><option value="student">Student</option><option value="working">Working professional</option><option value="other">Other</option></select></label>
          <label><span className="label">Gender</span><select className="input" value={gender} onChange={(e) => setGender(e.target.value)}><option value="">Prefer not to say</option><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option></select></label>
          {isOwner && <>
            <label><span className="label">Business / PG name</span><input className="input" value={biz} onChange={(e) => setBiz(e.target.value)} /></label>
            <label><span className="label">GSTIN (optional, for GST invoices)</span><input className="input uppercase" maxLength={15} value={gstin} onChange={(e) => setGstin(e.target.value.toUpperCase())} /></label>
          </>}
        </div>
        <Msg s={p} />
        <button className="btn-primary" disabled={p.busy}>Save</button>
      </form>

      <div className="card space-y-3 p-5">
        <h2 className="font-bold">Profile photo</h2>
        <input type="file" accept="image/jpeg,image/png,image/webp" className="text-sm" aria-label="Upload profile photo"
          onChange={(e) => { const f = e.target.files?.[0]; if (!f) return; const fd = new FormData(); fd.append("avatar", f); av.run(() => api("me/avatar", { form: fd }), "Photo updated."); }} />
        <Msg s={av} />
      </div>

      {!isOwner && (
        <div className="card flex flex-wrap items-center justify-between gap-3 p-5">
          <div><h2 className="font-bold">Want to list a property?</h2><p className="text-sm text-ink-500">Add an owner profile to your account — you keep your tenant features too.</p></div>
          <div className="flex gap-2">
            <Action path="me/roles" body={{ role: "owner" }} label="I'm an owner" className="btn-primary px-3 py-2 text-sm" />
            <Action path="me/roles" body={{ role: "pg_owner" }} label="I run a PG" className="btn-outline px-3 py-2 text-sm" />
          </div>
        </div>
      )}

      <form className="card space-y-4 p-5" onSubmit={(e) => { e.preventDefault(); if (np !== np2) return; pw.run(() => api("me/password", { method: "PUT", body: { current_password: cur || undefined, password: np, password_confirmation: np2 } }), "Password updated. Other devices were signed out."); }}>
        <h2 className="font-bold">{me.has_password ? "Change password" : "Set a password (optional)"}</h2>
        <p className="text-sm text-ink-500">You can always log in with an OTP. A password is a backup if SMS is slow.</p>
        <div className="grid gap-4 sm:grid-cols-3">
          {me.has_password && <label><span className="label">Current</span><input className="input" type="password" autoComplete="current-password" value={cur} onChange={(e) => setCur(e.target.value)} required /></label>}
          <label><span className="label">New (8+ letters & numbers)</span><input className="input" type="password" autoComplete="new-password" minLength={8} value={np} onChange={(e) => setNp(e.target.value)} required /></label>
          <label><span className="label">Confirm</span><input className="input" type="password" autoComplete="new-password" value={np2} onChange={(e) => setNp2(e.target.value)} required /></label>
        </div>
        {np2 && np !== np2 && <p className="text-sm text-red-700">Passwords don&apos;t match.</p>}
        <Msg s={pw} />
        <button className="btn-primary" disabled={pw.busy}>Save password</button>
      </form>

      <div className="card p-5">
        <h2 className="font-bold">Logged-in devices</h2>
        <ul className="mt-3 divide-y divide-ink-100 text-sm">
          {sessions.map((s) => (
            <li key={s.id} className="flex items-center justify-between gap-3 py-2">
              <span>{s.device_name} {s.is_current && <span className="chip ml-1">This device</span>}<span className="block text-xs text-ink-500">Last active {relativeTime(s.last_used_at) || "—"}</span></span>
              {!s.is_current && <Action path={`auth/sessions/${s.id}`} method="DELETE" label="Sign out" />}
            </li>
          ))}
        </ul>
      </div>

      {blocks.length > 0 && (
        <div className="card p-5">
          <h2 className="font-bold">Blocked users</h2>
          <ul className="mt-3 divide-y divide-ink-100 text-sm">
            {blocks.map((b) => <li key={b.user_id} className="flex items-center justify-between py-2">{b.display_name}<Action path={`blocks/${b.user_id}`} method="DELETE" label="Unblock" /></li>)}
          </ul>
        </div>
      )}

      <div className="card border-red-200 p-5">
        <h2 className="font-bold text-red-800">Delete account</h2>
        <p className="mt-1 text-sm text-ink-700">Your listings are hidden immediately and your data is permanently removed after 30 days. Log in again before then to cancel.</p>
        <button className="btn mt-3 bg-red-600 text-white hover:bg-red-700" onClick={async () => {
          if (!window.confirm("Delete your account? You can cancel by logging in within 30 days.")) return;
          await api("me", { method: "DELETE", body: {} });
          await fetch("/api/auth/logout", { method: "POST", headers: { "X-RM-CSRF": "1" } });
          window.location.href = "/";
        }}>Request account deletion</button>
      </div>
    </div>
  );
}
