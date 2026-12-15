"use client";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import { inr } from "@/lib/format";
import type { Plan } from "@/lib/types";
import { useTx } from "../LocaleProvider";

type Listing = { id: string; title: string; status: string; is_premium: boolean; is_featured: boolean };
type Quote = { subtotal: number; discount: number; gst_percent: number; tax: number; total: number; coupon: string | null };
declare global { interface Window { Razorpay?: new (opts: Record<string, unknown>) => { open: () => void; on: (e: string, cb: (r: unknown) => void) => void } } }

function loadRazorpay(): Promise<boolean> {
  if (window.Razorpay) return Promise.resolve(true);
  return new Promise((resolve) => {
    const s = document.createElement("script");
    s.src = process.env.NEXT_PUBLIC_RAZORPAY_CHECKOUT_URL ?? "https://checkout.razorpay.com/v1/checkout.js";
    s.onload = () => resolve(true); s.onerror = () => resolve(false);
    document.body.appendChild(s);
  });
}

export function Checkout({ plans, listings, preselect, next }: { plans: Plan[]; listings: Listing[]; preselect?: string; next?: string }) {
  const { t, hi } = useTx();
  const router = useRouter();
  const paid = plans.filter((p) => p.price > 0);
  const [plan, setPlan] = useState(paid[0]?.code ?? "");
  const [listing, setListing] = useState(preselect && listings.some((l) => l.id === preselect) ? preselect : listings[0]?.id ?? "");
  const [coupon, setCoupon] = useState("");
  const [applied, setApplied] = useState("");
  const [quote, setQuote] = useState<Quote | null>(null);
  const [status, setStatus] = useState<{ kind: "idle" | "busy" | "ok" | "err" | "wait"; msg?: string }>({ kind: "idle" });
  const sel = paid.find((p) => p.code === plan);

  useEffect(() => {
    if (!plan) return;
    api<{ data: Quote }>("billing/quote", { body: { plan_code: plan, coupon: applied || undefined } })
      .then((r) => setQuote(r.data)).catch((e) => { setQuote(null); if (applied) { setApplied(""); setStatus({ kind: "err", msg: e instanceof ClientApiError ? e.message : t("Invalid coupon", "कूपन सही नहीं है") }); } });
  }, [plan, applied]);

  async function poll(paymentId: number) {
    for (let i = 0; i < 20; i++) {
      await new Promise((r) => setTimeout(r, 3000));
      const r = await api<{ data: { status: string } }>(`billing/payments/${paymentId}`);
      if (r.data.status === "captured") { setStatus({ kind: "ok", msg: t("Payment confirmed. Your plan is active!", "भुगतान पक्का हो गया। आपका प्लान चालू है!") }); router.refresh(); return; }
      if (r.data.status === "failed") { setStatus({ kind: "err", msg: t("Payment failed. You haven't been charged, or your bank will auto-refund.", "भुगतान असफल रहा। आपसे पैसे नहीं कटे, या बैंक अपने-आप लौटा देगा।") }); return; }
    }
    setStatus({ kind: "wait", msg: t("Still confirming with the bank. We'll notify you once it's done.", "बैंक से अभी पुष्टि हो रही है। पूरा होते ही हम आपको बताएँगे।") });
  }

  async function pay() {
    setStatus({ kind: "busy" });
    try {
      const r = await api<{ data: { payment_id: number; status: string; checkout: Record<string, unknown> | null } }>("billing/checkout", {
        body: { plan_code: plan, coupon: applied || undefined, ...(sel?.scope === "listing" ? { property_id: listing } : {}) },
      });
      if (r.data.status === "captured" || !r.data.checkout) { setStatus({ kind: "ok", msg: t("Activated with your coupon!", "आपके कूपन से चालू हो गया!") }); router.refresh(); return; }
      if (!(await loadRazorpay()) || !window.Razorpay) { setStatus({ kind: "err", msg: t("Couldn't load the payment window. Check your connection.", "भुगतान विंडो नहीं खुल सकी। इंटरनेट देखें।") }); return; }
      const rzp = new window.Razorpay({
        ...r.data.checkout,
        theme: { color: "#0f766e" },
        // The server verifies the signature AND confirms capture with Razorpay before activating.
        handler: async (resp: { razorpay_order_id: string; razorpay_payment_id: string; razorpay_signature: string }) => {
          setStatus({ kind: "wait", msg: t("Confirming payment…", "भुगतान की पुष्टि हो रही है…") });
          try {
            const v = await api<{ data: { status: string; message: string } }>("billing/verify", { body: resp });
            if (v.data.status === "captured") { setStatus({ kind: "ok", msg: v.data.message }); router.refresh(); }
            else if (v.data.status === "failed") setStatus({ kind: "err", msg: v.data.message });
            else { setStatus({ kind: "wait", msg: v.data.message }); poll(r.data.payment_id); }
          } catch { poll(r.data.payment_id); }
        },
        modal: { ondismiss: () => setStatus({ kind: "idle" }) },
      });
      rzp.on("payment.failed", () => setStatus({ kind: "err", msg: t("Payment failed. Please try another method.", "भुगतान असफल रहा। कोई दूसरा तरीका आज़माएँ।") }));
      rzp.open();
    } catch (e) { setStatus({ kind: "err", msg: e instanceof ClientApiError ? e.message : t("Couldn't start payment.", "भुगतान शुरू नहीं हो सका।") }); }
  }

  return (
    <div className="grid gap-6 xl:grid-cols-[1fr_320px]">
      <div className="grid gap-3 sm:grid-cols-3">
        {paid.map((p) => (
          <button key={p.code} type="button" onClick={() => setPlan(p.code)} aria-pressed={plan === p.code}
            className={`card flex flex-col p-5 text-left ${plan === p.code ? "border-2 border-brand-600" : ""}`}>
            <p className="font-bold">{p.name}</p>
            <p className="mt-1 text-2xl font-extrabold">{inr(p.price)}<span className="text-sm font-medium text-ink-500"> / {p.duration_days} {t("days", "दिन")}</span></p>
            <p className="text-xs text-ink-500">{p.scope === "listing" ? t("For one listing", "एक प्रॉपर्टी के लिए") : p.scope === "tenant" ? (hi ? `${p.contact_credits} मालिकों के नंबर` : `${p.contact_credits} owner contacts`) : t("For your whole account", "पूरे खाते के लिए")}</p>
            <ul className="mt-3 space-y-1 text-sm text-ink-700">{(p.features ?? []).map((x) => <li key={x}>✓ {x}</li>)}</ul>
          </button>
        ))}
      </div>
      <aside className="card h-fit space-y-4 p-5">
        <h2 className="font-bold">{t("Checkout", "भुगतान")}</h2>
        {sel?.scope === "listing" && (
          listings.length ? (
            <label className="block"><span className="label">{t("Listing to upgrade", "कौन-सी प्रॉपर्टी अपग्रेड करें")}</span>
              <select className="input" value={listing} onChange={(e) => setListing(e.target.value)}>
                {listings.map((l) => <option key={l.id} value={l.id}>{l.title}{l.is_featured ? t(" (featured)", " (फ़ीचर्ड)") : l.is_premium ? t(" (premium)", " (प्रीमियम)") : ""}</option>)}
              </select>
            </label>
          ) : <p className="text-sm text-ink-700">{t("You need a live, paused or under-review listing to upgrade.", "अपग्रेड के लिए आपकी कोई लाइव, रुकी हुई या जाँच में चल रही प्रॉपर्टी होनी चाहिए।")}</p>
        )}
        <div className="flex gap-2">
          <input className="input uppercase" placeholder={t("Coupon code", "कूपन कोड")} value={coupon} onChange={(e) => setCoupon(e.target.value.toUpperCase())} aria-label={t("Coupon code", "कूपन कोड")} />
          <button type="button" className="btn-outline" onClick={() => { setStatus({ kind: "idle" }); setApplied(coupon.trim()); }} disabled={!coupon.trim()}>{t("Apply", "लगाएँ")}</button>
        </div>
        {quote && (
          <dl className="space-y-1 text-sm">
            <div className="flex justify-between"><dt>{t("Plan", "प्लान")}</dt><dd>{inr(quote.subtotal)}</dd></div>
            {quote.discount > 0 && <div className="flex justify-between text-brand-700"><dt>{t("Coupon", "कूपन")} {quote.coupon}</dt><dd>−{inr(quote.discount)}</dd></div>}
            {quote.tax > 0 && <div className="flex justify-between"><dt>GST ({quote.gst_percent}%)</dt><dd>{inr(quote.tax)}</dd></div>}
            <div className="flex justify-between border-t border-ink-100 pt-2 text-base font-bold"><dt>{t("Total", "कुल")}</dt><dd>{inr(quote.total)}</dd></div>
          </dl>
        )}
        <button type="button" className="btn-accent w-full" onClick={pay} disabled={status.kind === "busy" || status.kind === "wait" || (sel?.scope === "listing" && !listing)}>
          {status.kind === "busy" ? t("Starting…", "शुरू हो रहा है…") : `${t("Pay", "भुगतान करें")} ${quote ? inr(quote.total) : ""}`}
        </button>
        {status.msg && <p role="status" className={`text-sm ${status.kind === "err" ? "text-red-700" : status.kind === "ok" ? "text-brand-700" : "text-ink-700"}`}>{status.msg}</p>}
        {status.kind === "ok" && next && <Link href={next} className="btn-primary w-full">{t("Back to the listing", "प्रॉपर्टी पर वापस जाएँ")}</Link>}
        <p className="text-xs text-ink-500">{t("Secure payment by Razorpay (UPI, cards, net banking). Your plan activates only after the payment is confirmed. Invoice available under Payments.", "Razorpay से सुरक्षित भुगतान (UPI, कार्ड, नेट बैंकिंग)। भुगतान पक्का होने के बाद ही प्लान चालू होता है। रसीद “भुगतान” में मिलेगी।")}</p>
      </aside>
    </div>
  );
}
