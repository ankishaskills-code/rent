import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api";
import { OG_IMAGE, SITE_URL } from "@/lib/config";
import { getTx } from "@/lib/tx";

type Item = { q: string; q_hi: string; a: string; a_hi: string };
type Section = { key: string; title: string; title_hi: string; items: Item[] };

const load = () => apiGetOrNull<{ data: Section[] }>("faq", { revalidate: 600 });

export async function generateMetadata(): Promise<Metadata> {
  const { hi } = await getTx();
  const title = hi ? "अक्सर पूछे जाने वाले सवाल (FAQ)" : "Frequently asked questions (FAQ)";
  const description = hi
    ? "RentMyGhar के बारे में आम सवाल: मुफ़्त क्या है, संपर्क प्लान की कीमत, लिस्टिंग कैसे डालें, रूममेट, भुगतान और रिफ़ंड।"
    : "Common questions about RentMyGhar: what is free, contact plan prices, posting a listing, roommates, payments and refunds.";
  return { title, description, alternates: { canonical: "/faq" }, openGraph: { title, description, url: "/faq", images: [OG_IMAGE] } };
}

/** FAQ in the visitor's language (Hindi or English); the answers and prices come from the API. */
export default async function FaqPage() {
  const r = await load();
  if (!r) notFound();
  const { hi, t } = await getTx();
  const q = (i: Item) => (hi ? i.q_hi : i.q);
  const a = (i: Item) => (hi ? i.a_hi : i.a);
  const sections = r.data;
  const ld = {
    "@context": "https://schema.org",
    "@type": "FAQPage",
    url: `${SITE_URL}/faq`,
    inLanguage: hi ? "hi-IN" : "en-IN",
    mainEntity: sections.flatMap((s) => s.items).map((i) => ({ "@type": "Question", name: q(i), acceptedAnswer: { "@type": "Answer", text: a(i) } })),
  };

  return (
    <div className="container-page max-w-3xl py-10">
      <nav aria-label="Breadcrumb" className="text-sm text-ink-500"><Link href="/" className="hover:text-brand-700">{t("Home", "होम")}</Link> / <span>FAQ</span></nav>
      <h1 className="mt-2 text-3xl font-bold">{t("Frequently asked questions", "अक्सर पूछे जाने वाले सवाल")}</h1>
      <p className="mt-2 text-ink-700">{t("Quick answers about renting, listing, roommates and premium plans.", "किराये, लिस्टिंग, रूममेट और प्रीमियम प्लान के बारे में जल्दी जवाब।")}</p>

      <div className="mt-5 flex flex-wrap gap-2">
        {sections.map((s) => (
          <a key={s.key} href={`#${s.key}`} className="rounded-full border border-ink-100 bg-white px-3 py-1.5 text-sm font-semibold text-ink-700 hover:border-brand-500 hover:text-brand-700">{hi ? s.title_hi : s.title}</a>
        ))}
      </div>

      {sections.map((s) => (
        <section key={s.key} id={s.key} className="mt-8 scroll-mt-20">
          <h2 className="text-xl font-bold">{hi ? s.title_hi : s.title}</h2>
          <div className="mt-3 divide-y divide-ink-100 rounded-2xl border border-ink-100 bg-white">
            {s.items.map((i) => (
              <details key={i.q} className="group p-4">
                <summary className="flex cursor-pointer list-none items-start justify-between gap-3 font-semibold text-ink-900 [&::-webkit-details-marker]:hidden">
                  {q(i)}
                  <svg viewBox="0 0 24 24" className="mt-0.5 h-5 w-5 shrink-0 text-ink-500 transition group-open:rotate-180" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true"><path d="m6 9 6 6 6-6" /></svg>
                </summary>
                <p className="mt-2 leading-relaxed text-ink-700">{a(i)}</p>
              </details>
            ))}
          </div>
        </section>
      ))}

      <div className="mt-10 rounded-2xl bg-brand-50 p-5">
        <p className="font-bold text-ink-900">{t("Still have a question?", "अब भी कोई सवाल है?")}</p>
        <p className="mt-1 text-ink-700">{t("Message us on WhatsApp or through the contact form. We reply within 1 working day.", "WhatsApp या संपर्क फ़ॉर्म से हमें संदेश भेजें। हम 1 कामकाजी दिन में जवाब देते हैं।")}</p>
        <div className="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm font-semibold">
          <Link href="/contact" className="text-brand-700 hover:underline">{t("Contact us", "संपर्क करें")}</Link>
          <Link href="/info/refund" className="text-brand-700 hover:underline">{t("Refund policy", "रिफ़ंड नीति")}</Link>
          <Link href="/info/safety" className="text-brand-700 hover:underline">{t("Safety tips", "सुरक्षा सलाह")}</Link>
        </div>
      </div>
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(ld).replace(/</g, "\\u003c") }} />
    </div>
  );
}
