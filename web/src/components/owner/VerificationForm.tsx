"use client";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";

const DOCS: Record<string, [string, string][]> = {
  identity: [["aadhaar", "Aadhaar"], ["pan", "PAN card"], ["passport", "Passport"], ["voter_id", "Voter ID"], ["driving_licence", "Driving licence"]],
  ownership: [["electricity_bill", "Electricity bill"], ["property_tax_receipt", "Property tax receipt"], ["sale_deed", "Sale deed"]],
  authorisation: [["authorisation_letter", "Owner's authorisation letter"], ["rent_agreement", "Rent / lease agreement"]],
};

export function VerificationForm({ listings }: { listings: { id: string; title: string }[] }) {
  const router = useRouter();
  const [type, setType] = useState("identity");
  const [doc, setDoc] = useState("aadhaar");
  const [last4, setLast4] = useState("");
  const [listing, setListing] = useState(listings[0]?.id ?? "");
  const [file, setFile] = useState<File | null>(null);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);
  const [busy, setBusy] = useState(false);

  return (
    <form className="card space-y-4 p-5" onSubmit={async (e) => {
      e.preventDefault(); if (!file) return;
      setBusy(true); setMsg(null);
      const fd = new FormData();
      fd.append("type", type); fd.append("document_type", doc); fd.append("file", file);
      if (last4) fd.append("document_last4", last4);
      if (type !== "identity" && listing) fd.append("property_id", listing);
      try { const r = await api<{ message: string }>("owner/verifications", { form: fd }); setMsg({ ok: true, text: r.message }); setFile(null); router.refresh(); }
      catch (x) { setMsg({ ok: false, text: x instanceof ClientApiError ? x.message : "Upload failed." }); }
      finally { setBusy(false); }
    }}>
      <h2 className="font-bold">Submit a document</h2>
      <div className="grid gap-3 sm:grid-cols-2">
        <label><span className="label">What to verify</span><select className="input" value={type} onChange={(e) => { setType(e.target.value); setDoc(DOCS[e.target.value][0][0]); }}>
          <option value="identity">My identity (verified badge)</option><option value="ownership">I own a listing</option><option value="authorisation">I'm authorised to rent a listing</option></select></label>
        <label><span className="label">Document</span><select className="input" value={doc} onChange={(e) => setDoc(e.target.value)}>{DOCS[type].map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        {type !== "identity" && <label className="sm:col-span-2"><span className="label">Listing</span><select className="input" value={listing} onChange={(e) => setListing(e.target.value)} required>{listings.map((l) => <option key={l.id} value={l.id}>{l.title}</option>)}</select></label>}
        <label><span className="label">Last 4 characters of the ID number (optional)</span><input className="input" maxLength={4} value={last4} onChange={(e) => setLast4(e.target.value.replace(/[^A-Za-z0-9]/g, ""))} /></label>
        <label><span className="label">File (PDF, JPG or PNG, max 5 MB)</span><input type="file" required accept="application/pdf,image/jpeg,image/png" className="text-sm" onChange={(e) => setFile(e.target.files?.[0] ?? null)} /></label>
      </div>
      <p className="text-xs text-ink-500">🔒 Documents are encrypted and seen only by our verification team. Every view is logged. For Aadhaar, you may mask the first 8 digits. Never share OTPs with anyone.</p>
      {msg && <p role="status" className={`text-sm ${msg.ok ? "text-brand-700" : "text-red-700"}`}>{msg.text}</p>}
      <button className="btn-primary" disabled={busy || !file}>{busy ? "Uploading…" : "Submit for verification"}</button>
    </form>
  );
}
