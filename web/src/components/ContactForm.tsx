"use client";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";

type Topic = { key: string; name: string };

/** "Contact us" form. Works without login; if logged in, the message is linked to the account. */
export function ContactForm({ topics, name = "", phone = "" }: { topics: Topic[]; name?: string; phone?: string }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [sent, setSent] = useState("");

  if (sent) {
    return (
      <div className="card p-6 text-center" role="status">
        <p className="text-lg font-semibold text-brand-700">✓ Message sent</p>
        <p className="mt-1 text-ink-700">{sent}</p>
        <button type="button" className="btn-ghost mt-4" onClick={() => setSent("")}>Send another message</button>
      </div>
    );
  }

  return (
    <form className="card space-y-4 p-5" onSubmit={async (e) => {
      e.preventDefault();
      const f = new FormData(e.currentTarget);
      setBusy(true); setError("");
      try {
        const r = await api<{ message: string }>("contact", { body: Object.fromEntries(f.entries()) });
        setSent(r.message);
      } catch (err) {
        setError(err instanceof ClientApiError ? err.message : "Could not send. Please try again.");
      } finally { setBusy(false); }
    }}>
      <div className="grid gap-4 sm:grid-cols-2">
        <label className="block text-sm font-medium">Your name
          <input name="name" required minLength={2} maxLength={80} defaultValue={name} className="input mt-1 w-full" autoComplete="name" />
        </label>
        <label className="block text-sm font-medium">Mobile number
          <input name="phone" required inputMode="tel" maxLength={20} defaultValue={phone} placeholder="10-digit number" className="input mt-1 w-full" autoComplete="tel" />
        </label>
      </div>
      <label className="block text-sm font-medium">Email <span className="font-normal text-ink-500">(optional)</span>
        <input name="email" type="email" maxLength={120} className="input mt-1 w-full" autoComplete="email" />
      </label>
      <label className="block text-sm font-medium">What is it about?
        <select name="topic" required className="input mt-1 w-full" defaultValue="general">
          {topics.map((t) => <option key={t.key} value={t.key}>{t.name}</option>)}
        </select>
      </label>
      <label className="block text-sm font-medium">Your message
        <textarea name="message" required minLength={10} maxLength={2000} rows={5} className="input mt-1 w-full" placeholder="Tell us what happened or what you need. Add the listing link if it's about a listing." />
      </label>
      {/* Hidden from people; bots fill it in. */}
      <input name="website" tabIndex={-1} autoComplete="off" aria-hidden="true" className="hidden" />
      {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
      <button type="submit" className="btn-primary w-full sm:w-auto" disabled={busy}>{busy ? "Sending…" : "Send message"}</button>
    </form>
  );
}
