"use client";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { useTx } from "./LocaleProvider";

type Topic = { key: string; name: string };
const TOPICS_HI: Record<string, string> = { general: "सामान्य सवाल", listing: "प्रॉपर्टी में समस्या", account: "खाता या लॉग इन", payment: "भुगतान / प्लान", fraud: "धोखाधड़ी या नकली प्रॉपर्टी की शिकायत", feedback: "सुझाव या राय" };

/** "Contact us" form. Works without login; if logged in, the message is linked to the account. */
export function ContactForm({ topics, name = "", phone = "" }: { topics: Topic[]; name?: string; phone?: string }) {
  const { t: tx, hi } = useTx();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [sent, setSent] = useState("");

  if (sent) {
    return (
      <div className="card p-6 text-center" role="status">
        <p className="text-lg font-semibold text-brand-700">✓ {tx("Message sent", "संदेश भेज दिया गया")}</p>
        <p className="mt-1 text-ink-700">{sent}</p>
        <button type="button" className="btn-ghost mt-4" onClick={() => setSent("")}>{tx("Send another message", "एक और संदेश भेजें")}</button>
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
        setSent(hi ? "धन्यवाद! हम 1 कामकाजी दिन में आपसे संपर्क करेंगे।" : r.message);
      } catch (err) {
        setError(err instanceof ClientApiError ? err.message : tx("Could not send. Please try again.", "भेजा नहीं जा सका। दोबारा कोशिश करें।"));
      } finally { setBusy(false); }
    }}>
      <div className="grid gap-4 sm:grid-cols-2">
        <label className="block text-sm font-medium">{tx("Your name", "आपका नाम")}
          <input name="name" required minLength={2} maxLength={80} defaultValue={name} className="input mt-1 w-full" autoComplete="name" />
        </label>
        <label className="block text-sm font-medium">{tx("Mobile number", "मोबाइल नंबर")}
          <input name="phone" required inputMode="tel" maxLength={20} defaultValue={phone} placeholder={tx("10-digit number", "10 अंकों का नंबर")} className="input mt-1 w-full" autoComplete="tel" />
        </label>
      </div>
      <label className="block text-sm font-medium">{tx("Email", "ईमेल")} <span className="font-normal text-ink-500">{tx("(optional)", "(ज़रूरी नहीं)")}</span>
        <input name="email" type="email" maxLength={120} className="input mt-1 w-full" autoComplete="email" />
      </label>
      <label className="block text-sm font-medium">{tx("What is it about?", "किस बारे में है?")}
        <select name="topic" required className="input mt-1 w-full" defaultValue="general">
          {topics.map((t) => <option key={t.key} value={t.key}>{hi ? TOPICS_HI[t.key] ?? t.name : t.name}</option>)}
        </select>
      </label>
      <label className="block text-sm font-medium">{tx("Your message", "आपका संदेश")}
        <textarea name="message" required minLength={10} maxLength={2000} rows={5} className="input mt-1 w-full" placeholder={tx("Tell us what happened or what you need. Add the listing link if it's about a listing.", "बताइए क्या हुआ या आपको क्या चाहिए। किसी प्रॉपर्टी के बारे में है तो उसका लिंक भी डालें।")} />
      </label>
      {/* Hidden from people; bots fill it in. */}
      <input name="website" tabIndex={-1} autoComplete="off" aria-hidden="true" className="hidden" />
      {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
      <button type="submit" className="btn-primary w-full sm:w-auto" disabled={busy}>{busy ? tx("Sending…", "भेजा जा रहा है…") : tx("Send message", "संदेश भेजें")}</button>
    </form>
  );
}
