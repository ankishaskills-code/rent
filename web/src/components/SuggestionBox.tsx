"use client";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { useTx } from "./LocaleProvider";

/**
 * Suggestion box on the home page and the account dashboards. Anyone can send one; a visitor who is
 * not logged in may add a mobile number if they want a reply. Messages reach Admin → Help messages.
 */
export function SuggestionBox({ source, signedIn = false, className = "" }: { source: "web_home" | "web_account"; signedIn?: boolean; className?: string }) {
  const { t } = useTx();
  const [rating, setRating] = useState(0);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [sent, setSent] = useState(false);
  const faces = [t("Poor", "ख़राब"), t("Okay", "ठीक-ठाक"), t("Good", "अच्छा"), t("Very good", "बहुत अच्छा"), t("Excellent", "शानदार")];

  if (sent) {
    return (
      <div className={`card p-5 text-center ${className}`} role="status">
        <p className="text-lg font-semibold text-brand-700">✓ {t("Thank you!", "धन्यवाद!")}</p>
        <p className="mt-1 text-sm text-ink-700">{t("Your suggestion helps us make RentMyGhar better.", "आपके सुझाव से हम RentMyGhar को और बेहतर बनाएँगे।")}</p>
        <button type="button" className="btn-ghost mt-3" onClick={() => { setSent(false); setRating(0); }}>{t("Send another suggestion", "एक और सुझाव भेजें")}</button>
      </div>
    );
  }

  return (
    <form className={`card space-y-3 p-5 ${className}`} onSubmit={async (e) => {
      e.preventDefault();
      const form = e.currentTarget;
      const f = Object.fromEntries(new FormData(form).entries());
      setBusy(true); setError("");
      try {
        await api("suggestions", { body: { ...f, source, rating: rating || null } });
        form.reset();
        setSent(true);
      } catch (err) {
        setError(err instanceof ClientApiError ? err.message : t("Could not send. Please try again.", "भेजा नहीं जा सका। दोबारा कोशिश करें।"));
      } finally { setBusy(false); }
    }}>
      <div>
        <h2 className="text-lg font-bold">{t("Suggestion box", "सुझाव पेटी")}</h2>
        <p className="text-sm text-ink-500">{t("How was your experience? Tell us what we should improve.", "आपका अनुभव कैसा रहा? बताइए हम क्या बेहतर करें।")}</p>
      </div>
      <div role="radiogroup" aria-label={t("Your rating (optional)", "आपकी रेटिंग (ज़रूरी नहीं)")} className="flex items-center gap-1">
        {[1, 2, 3, 4, 5].map((n) => (
          <button key={n} type="button" role="radio" aria-checked={rating === n} aria-label={`${n} – ${faces[n - 1]}`} title={faces[n - 1]}
            onClick={() => setRating(rating === n ? 0 : n)}
            className={`text-2xl leading-none transition ${n <= rating ? "text-amber-500" : "text-ink-300 hover:text-amber-400"}`}>★</button>
        ))}
        {rating > 0 && <span className="ml-2 text-sm text-ink-700">{faces[rating - 1]}</span>}
      </div>
      <label className="block text-sm font-medium">
        <span className="sr-only">{t("Your suggestion", "आपका सुझाव")}</span>
        <textarea name="message" required minLength={5} maxLength={1000} rows={3} className="input w-full"
          placeholder={t("Write your suggestion or problem here…", "अपना सुझाव या समस्या यहाँ लिखें…")} />
      </label>
      {!signedIn && (
        <label className="block text-sm font-medium">{t("Mobile number", "मोबाइल नंबर")} <span className="font-normal text-ink-500">{t("(optional, if you want a reply)", "(ज़रूरी नहीं, जवाब चाहिए तो)")}</span>
          <input name="phone" inputMode="tel" maxLength={20} className="input mt-1 w-full" autoComplete="tel" placeholder={t("10-digit number", "10 अंकों का नंबर")} />
        </label>
      )}
      <input name="website" tabIndex={-1} autoComplete="off" aria-hidden="true" className="hidden" />
      {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
      <button type="submit" className="btn-primary w-full sm:w-auto" disabled={busy}>{busy ? t("Sending…", "भेजा जा रहा है…") : t("Send suggestion", "सुझाव भेजें")}</button>
    </form>
  );
}
