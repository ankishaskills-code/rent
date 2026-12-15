"use client";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { useTx } from "../LocaleProvider";

/** A button that calls the API, optionally confirms or asks for a reason first, then refreshes server data. */
export function Action({ path, method = "POST", body, label, confirm, className = "btn-outline px-3 py-1.5 text-xs", done, prompt }: {
  path: string; method?: string; body?: Record<string, unknown>; label: string; confirm?: string; className?: string; done?: string;
  prompt?: { field: string; question: string; min?: number };
}) {
  const { t } = useTx();
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState("");
  return (
    <span className="inline-flex flex-col items-start">
      <button type="button" className={className} disabled={busy} onClick={async () => {
        if (confirm && !window.confirm(confirm)) return;
        let payload = body;
        if (prompt) {
          const v = window.prompt(prompt.question)?.trim();
          if (!v) return;
          if (prompt.min && v.length < prompt.min) { setMsg(t(`Please write at least ${prompt.min} characters.`, `कम से कम ${prompt.min} अक्षर लिखें।`)); return; }
          payload = { ...(body ?? {}), [prompt.field]: v };
        }
        setBusy(true); setMsg("");
        try { await api(path, { method, body: payload ?? {} }); if (done) setMsg(done); router.refresh(); }
        catch (e) { setMsg(e instanceof ClientApiError ? e.message : t("Failed.", "नहीं हो सका।")); }
        finally { setBusy(false); }
      }}>{busy ? "…" : label}</button>
      {msg && <span role="status" className="mt-1 max-w-56 text-xs text-ink-700">{msg}</span>}
    </span>
  );
}
