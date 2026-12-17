"use client";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { AlsoTenant } from "./AlsoTenant";
import { ContactUnlock } from "./ContactUnlock";
import { Icon } from "./Icon";
import { Modal } from "./Modal";
import { useTx } from "./LocaleProvider";

type Props = { id: string; title: string; signedIn: boolean; isOwn: boolean; saved: boolean; contactPref: "chat" | "call" | "whatsapp" | "all"; path: string; freeUnlocks?: number; allFree?: boolean };

const REASONS: [string, string, string][] = [["fake", "Fake or misleading", "नकली या भ्रामक"], ["already_rented", "Already rented", "पहले ही किराये पर जा चुकी है"], ["wrong_info", "Wrong price or details", "ग़लत किराया या जानकारी"], ["duplicate", "Duplicate listing", "एक ही प्रॉपर्टी दोबारा डाली गई"], ["fraud", "Asked for advance / fraud", "पहले पैसे माँगे / धोखाधड़ी"], ["other", "Something else", "कुछ और"]];

export function ListingActions({ id, title, signedIn, isOwn, saved: savedInit, path, freeUnlocks = 3, allFree = false }: Props) {
  const { t, hi } = useTx();
  const FREE_HINT = allFree ? t("free access to owners' numbers", "मालिकों के नंबर मुफ़्त देखने की सुविधा") : freeUnlocks > 0 ? t(`${freeUnlocks} free unlocks`, `${freeUnlocks} मुफ़्त अनलॉक`) : t("access to tenant plans", "किराएदार प्लान");
  const router = useRouter();
  const [saved, setSaved] = useState(savedInit);
  const [modal, setModal] = useState<null | "enquiry" | "visit" | "report">(null);
  const [msg, setMsg] = useState(hi ? "नमस्ते, क्या यह जगह अभी खाली है? मुझे और जानकारी चाहिए।" : "Hi, is this still available? I'd like to know more.");
  const [when, setWhen] = useState("");
  const [note, setNote] = useState("");
  const [reason, setReason] = useState("fake");
  const [details, setDetails] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [done, setDone] = useState("");
  // Set when the server says this roommate-only account must first say yes to "register as a tenant too".
  const [askTenant, setAskTenant] = useState<null | (() => Promise<void>)>(null);

  const loginHref = `/login?next=${encodeURIComponent(path)}`;
  const close = () => { setModal(null); setError(""); setDone(""); };

  async function run(fn: () => Promise<void>) {
    setBusy(true); setError("");
    try { await fn(); } catch (e) {
      if (e instanceof ClientApiError && e.body?.code === "tenant_registration_needed") setAskTenant(() => fn);
      else setError(e instanceof ClientApiError ? e.message : t("Something went wrong.", "कुछ ग़लत हो गया।"));
    } finally { setBusy(false); }
  }

  if (isOwn) {
    return (
      <div className="card space-y-2 p-4">
        <p className="text-sm text-ink-700">{t("This is your listing.", "यह आपकी प्रॉपर्टी है।")}</p>
        <Link href="/owner" className="btn-primary w-full">{t("Manage in owner dashboard", "मालिक डैशबोर्ड में बदलें")}</Link>
      </div>
    );
  }

  if (!signedIn) {
    return (
      <div className="card space-y-3 p-4">
        <Link href={loginHref} className="btn-primary w-full"><Icon name="chat" className="h-4 w-4" />{t("Chat with owner", "मालिक से चैट करें")}</Link>
        <Link href={loginHref} className="btn-outline w-full"><Icon name="calendar" className="h-4 w-4" />{t("Request a visit", "देखने का समय माँगें")}</Link>
        <Link href={loginHref} className="btn-outline w-full"><Icon name="phone" className="h-4 w-4" />{t("Unlock owner contact", "मालिक का नंबर देखें")}</Link>
        <p className="text-center text-xs text-ink-500">{hi ? `मालिक का फ़ोन नंबर और सही पता सिर्फ़ रजिस्टर्ड सदस्यों को दिखता है। अपने मोबाइल नंबर से मुफ़्त जुड़ें और ${FREE_HINT} पाएँ।` : `The owner's phone number and exact address are shown to registered members. Sign up free with your mobile number and get ${FREE_HINT}.`}</p>
      </div>
    );
  }

  return (
    <div className="card space-y-2.5 p-4">
      <button className="btn-primary w-full" onClick={() => setModal("enquiry")}><Icon name="chat" className="h-4 w-4" />{t("Chat with owner", "मालिक से चैट करें")}</button>
      <button className="btn-outline w-full" onClick={() => setModal("visit")}><Icon name="calendar" className="h-4 w-4" />{t("Request a visit", "देखने का समय माँगें")}</button>
      <ContactUnlock id={id} path={path} />
      <div className="flex gap-2">
        <button className="btn-ghost flex-1" aria-pressed={saved} disabled={busy}
          onClick={() => run(async () => { await api(`favourites/${id}`, { method: saved ? "DELETE" : "PUT" }); setSaved(!saved); router.refresh(); })}>
          <Icon name="heart" className={`h-4 w-4 ${saved ? "fill-red-500 text-red-500" : ""}`} />{saved ? t("Saved", "सेव है") : t("Save", "सेव करें")}
        </button>
        <button className="btn-ghost flex-1 text-ink-500" onClick={() => setModal("report")}><Icon name="flag" className="h-4 w-4" />{t("Report", "शिकायत")}</button>
      </div>
      {error && !modal && <p role="alert" className="text-sm text-red-700">{error}</p>}

      {askTenant && (
        <Modal title={t("One more step", "बस एक कदम")} onClose={() => setAskTenant(null)}>
          <AlsoTenant onNo={() => { setAskTenant(null); close(); }} onYes={async () => { const retry = askTenant; setAskTenant(null); await run(retry); router.refresh(); }} />
        </Modal>
      )}

      {modal === "enquiry" && (
        <Modal title={t("Message the owner", "मालिक को संदेश भेजें")} onClose={close}>
          {done ? <Done text={done} href="/dashboard/messages" cta={t("Open messages", "संदेश खोलें")} /> : (
            <form onSubmit={(e) => { e.preventDefault(); run(async () => { await api(`properties/${id}/enquiries`, { body: { message: msg } }); setDone(t("Message sent. The owner will reply in your messages.", "संदेश भेज दिया गया। मालिक आपके संदेशों में जवाब देंगे।")); }); }} className="space-y-3">
              <label className="label" htmlFor="enq">{t("About", "इसके बारे में:")} “{title}”</label>
              <textarea id="enq" className="input min-h-28" maxLength={1000} minLength={5} required value={msg} onChange={(e) => setMsg(e.target.value)} />
              <p className="text-xs text-ink-500">{t("Your phone number is not shared. Phone numbers and links in chat stay hidden until you unlock the owner contact. Never pay before visiting.", "आपका फ़ोन नंबर साझा नहीं होता। मालिक का नंबर अनलॉक करने तक चैट में फ़ोन नंबर और लिंक छिपे रहते हैं। जगह देखे बिना कभी पैसे न दें।")}</p>
              {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
              <button className="btn-primary w-full" disabled={busy}>{busy ? t("Sending…", "भेजा जा रहा है…") : t("Send message", "संदेश भेजें")}</button>
            </form>
          )}
        </Modal>
      )}

      {modal === "visit" && (
        <Modal title={t("Request a visit", "देखने का समय माँगें")} onClose={close}>
          {done ? <Done text={done} href="/dashboard/visits" cta={t("My visits", "मेरी विज़िट")} /> : (
            <form onSubmit={(e) => { e.preventDefault(); run(async () => { await api(`properties/${id}/visits`, { body: { preferred_at: new Date(when).toISOString(), note: note || undefined } }); setDone(t("Visit requested. You'll be notified when the owner confirms. The exact address is shown once you unlock the owner contact.", "विज़िट का अनुरोध भेज दिया गया। मालिक के पक्का करने पर आपको सूचना मिलेगी। सही पता मालिक का नंबर अनलॉक करने पर दिखेगा।")); }); }} className="space-y-3">
              <label className="label" htmlFor="when">{t("Preferred date & time (7 AM – 9 PM)", "पसंदीदा तारीख़ और समय (सुबह 7 – रात 9 बजे)")}</label>
              <input id="when" type="datetime-local" className="input" required value={when} onChange={(e) => setWhen(e.target.value)} min={new Date(Date.now() + 3600e3).toISOString().slice(0, 16)} />
              <label className="label" htmlFor="note">{t("Note (optional)", "नोट (ज़रूरी नहीं)")}</label>
              <input id="note" className="input" maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} placeholder={t("e.g. Coming with family", "जैसे: परिवार के साथ आऊँगा")} />
              {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
              <button className="btn-primary w-full" disabled={busy}>{busy ? t("Requesting…", "भेजा जा रहा है…") : t("Request visit", "विज़िट माँगें")}</button>
            </form>
          )}
        </Modal>
      )}

      {modal === "report" && (
        <Modal title={t("Report this listing", "इस प्रॉपर्टी की शिकायत करें")} onClose={close}>
          {done ? <p className="text-sm text-ink-700">{done}</p> : (
            <form onSubmit={(e) => { e.preventDefault(); run(async () => { await api("reports", { body: { type: "property", id, reason, details: details || undefined } }); setDone(t("Thanks — our team will review this listing.", "धन्यवाद — हमारी टीम इस प्रॉपर्टी की जाँच करेगी।")); }); }} className="space-y-3">
              <fieldset className="space-y-2">
                {REASONS.map(([v, l, h]) => <label key={v} className="flex items-center gap-2 text-sm"><input type="radio" name="reason" className="accent-brand-600" checked={reason === v} onChange={() => setReason(v)} />{hi ? h : l}</label>)}
              </fieldset>
              <textarea className="input" placeholder={reason === "other" ? t("Please describe (required)", "कृपया बताएँ (ज़रूरी)") : t("Details (optional)", "जानकारी (ज़रूरी नहीं)")} required={reason === "other"} maxLength={1000} value={details} onChange={(e) => setDetails(e.target.value)} />
              {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
              <button className="btn-primary w-full" disabled={busy}>{t("Submit report", "शिकायत भेजें")}</button>
            </form>
          )}
        </Modal>
      )}
    </div>
  );
}

function Done({ text, href, cta }: { text: string; href: string; cta: string }) {
  return <div className="space-y-3"><p className="flex gap-2 text-sm text-ink-700"><Icon name="check" className="h-5 w-5 shrink-0 text-brand-600" />{text}</p><Link href={href} className="btn-primary w-full">{cta}</Link></div>;
}
