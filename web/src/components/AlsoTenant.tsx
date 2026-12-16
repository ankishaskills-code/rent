"use client";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { useTx } from "./LocaleProvider";

/**
 * Someone who signed up only to find a roommate is asked, before contacting an owner, whether to register as a
 * tenant too. "Yes" adds it to the same account (same free unlocks, nothing else changes); the server enforces it.
 */
export function AlsoTenant({ onYes, onNo }: { onYes: () => void | Promise<void>; onNo: () => void }) {
  const { t } = useTx();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  async function yes() {
    setBusy(true); setError("");
    try { await api("me/roles", { body: { role: "tenant" } }); await onYes(); }
    catch (e) { setError(e instanceof ClientApiError ? e.message : t("Something went wrong.", "कुछ ग़लत हो गया।")); }
    finally { setBusy(false); }
  }
  return (
    <div className="space-y-3">
      <p className="font-semibold">{t("Register as a tenant too?", "क्या आप किरायेदार के रूप में भी रजिस्टर करना चाहते हैं?")}</p>
      <p className="text-sm text-ink-700">{t("You signed up to find a roommate. To chat with owners, ask for a visit or see their number, your same account will also be registered as a tenant. You get the same free contact unlocks — nothing else changes.", "आपने रूममेट खोजने के लिए रजिस्टर किया है। मालिक से चैट करने, विज़िट माँगने या नंबर देखने के लिए आपका यही खाता किरायेदार के रूप में भी रजिस्टर हो जाएगा। मुफ़्त संपर्क वही रहेंगे — और कुछ नहीं बदलेगा।")}</p>
      {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
      <div className="flex gap-2">
        <button type="button" className="btn-ghost flex-1" onClick={onNo} disabled={busy}>{t("No", "नहीं")}</button>
        <button type="button" className="btn-primary flex-1" onClick={yes} disabled={busy}>{busy ? t("Please wait…", "रुकिए…") : t("Yes, register", "हाँ, रजिस्टर करें")}</button>
      </div>
    </div>
  );
}
