"use client";
import Link from "next/link";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { Icon } from "./Icon";
import { useTx } from "./LocaleProvider";

/** "Notify me about new listings like these" — saves the current search as an alert (needs login). */
export function NotifyMe({ filters, loggedIn, loginNext, compact = false }: {
  filters: Record<string, string | string[]>; loggedIn: boolean; loginNext: string; compact?: boolean;
}) {
  const { t, hi } = useTx();
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState<string | null>(null);
  const [error, setError] = useState("");

  const box = compact ? "flex flex-wrap items-center gap-2" : "card flex flex-wrap items-center gap-3 border-brand-100 bg-brand-50/60 p-4";
  if (done) {
    return (
      <div className={box} role="status">
        <Icon name="check" className="h-5 w-5 text-brand-700" />
        <span className="text-sm text-ink-700">{done}</span>
        <Link href="/dashboard/alerts" className="text-sm font-semibold text-brand-700 underline">{t("My alerts", "मेरे अलर्ट")}</Link>
      </div>
    );
  }
  return (
    <div className={box}>
      {!compact && (
        <div className="min-w-0 flex-1">
          <p className="font-semibold">{t("Get notified about new listings like these", "ऐसी नई प्रॉपर्टी आते ही सूचना पाएँ")}</p>
          <p className="text-sm text-ink-500">{t("We'll send you a notification as soon as a matching place goes live.", "मिलती-जुलती जगह लाइव होते ही हम आपको सूचना भेजेंगे।")}</p>
        </div>
      )}
      {loggedIn ? (
        <button type="button" className="btn-primary" disabled={busy} onClick={async () => {
          setBusy(true); setError("");
          try {
            const r = await api<{ message: string }>("me/alerts", { body: filters });
            setDone(hi ? "अलर्ट सेव हो गया। नई मिलती-जुलती प्रॉपर्टी आते ही हम आपको बताएँगे।" : r.message);
          } catch (e) {
            setError(e instanceof ClientApiError ? e.message : t("Could not save. Please try again.", "सेव नहीं हो सका। दोबारा कोशिश करें।"));
          } finally { setBusy(false); }
        }}>
          <Icon name="star" className="h-4 w-4" /> {busy ? t("Saving…", "सेव हो रहा है…") : t("Notify me", "मुझे बताएँ")}
        </button>
      ) : (
        <Link href={`/login?next=${encodeURIComponent(loginNext)}`} className="btn-primary"><Icon name="star" className="h-4 w-4" /> {t("Log in to get alerts", "अलर्ट के लिए लॉग इन करें")}</Link>
      )}
      {error && <p role="alert" className="w-full text-sm text-red-700">{error}</p>}
    </div>
  );
}
