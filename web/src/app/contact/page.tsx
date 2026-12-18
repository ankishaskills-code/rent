import type { Metadata } from "next";
import { apiGetOrNull, getMe } from "@/lib/api";
import { getSupport, prettyPhone, whatsappLink } from "@/lib/catalog";
import { Icon } from "@/components/Icon";
import { ContactForm } from "@/components/ContactForm";
import { getTx } from "@/lib/tx";

export const metadata: Metadata = { title: "Contact us", description: "Get help with RentMyGhar — WhatsApp us or send a message. We reply within 1 working day.", alternates: { canonical: "/contact" } };

export default async function ContactPage() {
  const [support, topics, me] = await Promise.all([
    getSupport(),
    apiGetOrNull<{ data: { key: string; name: string }[] }>("contact/topics", { revalidate: 3600 }).then((r) => r?.data ?? []),
    getMe(),
  ]);
  const { t } = await getTx();
  return (
    <div className="container-page max-w-4xl py-10">
      <h1 className="text-3xl font-bold">{t("Contact us", "संपर्क करें")}</h1>
      <p className="mt-2 text-ink-700">{t("Need help finding a room, listing your property, or with your account? We're here to help.", "कमरा ढूँढने, अपनी प्रॉपर्टी डालने या अपने खाते में मदद चाहिए? हम मदद के लिए यहाँ हैं।")}</p>

      <div className="mt-6 grid gap-4 sm:grid-cols-2">
        {support.whatsapp && (
          <a href={whatsappLink(support.whatsapp)} target="_blank" rel="noopener noreferrer" className="card flex items-center gap-4 p-5 hover:border-brand-300">
            <span className="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-[#25D366] text-white"><Icon name="whatsapp" className="h-6 w-6" /></span>
            <span>
              <span className="block font-semibold">{t("Chat on WhatsApp", "व्हाट्सऐप पर बात करें")}</span>
              <span className="block text-sm text-ink-700">{prettyPhone(support.whatsapp)}</span>
              <span className="block text-xs text-ink-500">{t("Fastest way to get help · 10 am – 7 pm", "मदद पाने का सबसे तेज़ तरीका · सुबह 10 – शाम 7 बजे")}</span>
            </span>
          </a>
        )}
        {support.email && (
          <a href={`mailto:${support.email}`} className="card flex items-center gap-4 p-5 hover:border-brand-300">
            <span className="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-brand-50 text-brand-700"><Icon name="chat" className="h-6 w-6" /></span>
            <span><span className="block font-semibold">{t("Email us", "ईमेल करें")}</span><span className="block text-sm text-ink-700">{support.email}</span></span>
          </a>
        )}
      </div>

      <h2 className="mt-10 text-xl font-bold">{t("Send us a message", "हमें संदेश भेजें")}</h2>
      <p className="mt-1 text-sm text-ink-500">{t("We reply within 1 working day on WhatsApp or a call.", "हम 1 कामकाजी दिन में व्हाट्सऐप या कॉल पर जवाब देते हैं।")}</p>
      <div className="mt-4">
        <ContactForm topics={topics} name={me?.name ?? ""} phone={me?.phone ? me.phone.replace(/^91/, "") : ""} />
      </div>

      <p className="mt-8 rounded-lg bg-accent-500/10 p-4 text-sm text-ink-700">
        <strong>{t("Stay safe:", "सावधान रहें:")}</strong> {t("RentMyGhar staff will never ask for your OTP or password. Don't pay any advance before seeing the place.", "RentMyGhar की टीम कभी आपका OTP या पासवर्ड नहीं माँगेगी। जगह देखे बिना कोई एडवांस न दें।")}
      </p>
    </div>
  );
}
