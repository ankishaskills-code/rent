import type { Metadata } from "next";
import { apiGetOrNull, getMe } from "@/lib/api";
import { getSupport, prettyPhone, whatsappLink } from "@/lib/catalog";
import { Icon } from "@/components/Icon";
import { ContactForm } from "@/components/ContactForm";

export const metadata: Metadata = { title: "Contact us", description: "Get help with RentMyGhar — WhatsApp us or send a message. We reply within 1 working day." };

export default async function ContactPage() {
  const [support, topics, me] = await Promise.all([
    getSupport(),
    apiGetOrNull<{ data: { key: string; name: string }[] }>("contact/topics", { revalidate: 3600 }).then((r) => r?.data ?? []),
    getMe(),
  ]);
  return (
    <div className="container-page max-w-4xl py-10">
      <h1 className="text-3xl font-bold">Contact us</h1>
      <p className="mt-2 text-ink-700">Need help finding a room, listing your property, or with your account? We&apos;re here to help.</p>

      <div className="mt-6 grid gap-4 sm:grid-cols-2">
        {support.whatsapp && (
          <a href={whatsappLink(support.whatsapp)} target="_blank" rel="noopener noreferrer" className="card flex items-center gap-4 p-5 hover:border-brand-300">
            <span className="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-[#25D366] text-white"><Icon name="whatsapp" className="h-6 w-6" /></span>
            <span>
              <span className="block font-semibold">Chat on WhatsApp</span>
              <span className="block text-sm text-ink-700">{prettyPhone(support.whatsapp)}</span>
              <span className="block text-xs text-ink-500">Fastest way to get help · 10 am – 7 pm</span>
            </span>
          </a>
        )}
        {support.email && (
          <a href={`mailto:${support.email}`} className="card flex items-center gap-4 p-5 hover:border-brand-300">
            <span className="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-brand-50 text-brand-700"><Icon name="chat" className="h-6 w-6" /></span>
            <span><span className="block font-semibold">Email us</span><span className="block text-sm text-ink-700">{support.email}</span></span>
          </a>
        )}
      </div>

      <h2 className="mt-10 text-xl font-bold">Send us a message</h2>
      <p className="mt-1 text-sm text-ink-500">We reply within 1 working day on WhatsApp or a call.</p>
      <div className="mt-4">
        <ContactForm topics={topics} name={me?.name ?? ""} phone={me?.phone ? me.phone.replace(/^91/, "") : ""} />
      </div>

      <p className="mt-8 rounded-lg bg-accent-500/10 p-4 text-sm text-ink-700">
        <strong>Stay safe:</strong> RentMyGhar staff will never ask for your OTP or password. Don&apos;t pay any advance before seeing the place.
      </p>
    </div>
  );
}
