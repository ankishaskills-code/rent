import type { Metadata } from "next";
import Link from "next/link";
import { getMe } from "@/lib/api";
import { DEFAULT_CITY, OG_IMAGE, SITE_URL } from "@/lib/config";
import { Icon } from "@/components/Icon";
import { getTx } from "@/lib/tx";

export const metadata: Metadata = {
  title: "Roommate & room partner in Lakhimpur Kheri — free matching",
  description: "Find a roommate or room partner in Lakhimpur Kheri — for students, coaching aspirants and working people. Match on budget, mohalla, move-in date and habits. Free; your number is shared only when you accept.",
  alternates: { canonical: "/roommates" },
  openGraph: { title: "Find a roommate in Lakhimpur Kheri — free", description: "Students, coaching aspirants and working people: match on budget, mohalla and habits. Number shared only when you accept.", url: "/roommates", images: [OG_IMAGE] },
};

export default async function RoommatesLanding() {
  const me = await getMe();
  const { t, hi } = await getTx();
  const cta = me ? "/dashboard/roommate" : "/login?next=/dashboard/roommate";
  const steps: [string, string][] = [
    [t("Make your profile", "अपनी प्रोफ़ाइल बनाएँ"), t("Login with your mobile number and fill in budget, preferred mohallas, move-in time, course or exam, and habits. Takes about 2 minutes.", "मोबाइल नंबर से लॉग इन करें और बजट, पसंदीदा मोहल्ले, शिफ़्ट होने का समय, कोर्स या परीक्षा और आदतें भरें। करीब 2 मिनट लगते हैं।")],
    [t("See your matches", "अपने मैच देखें"), t("We list people looking for a roommate in Lakhimpur Kheri, best match first, with the reasons behind each score.", "लखीमपुर खीरी में रूममेट ढूँढ रहे लोग दिखते हैं — सबसे अच्छा मैच पहले, हर स्कोर की वजह के साथ।")],
    [t("Send a request and talk", "अनुरोध भेजें और बात करें"), t("When the other person accepts, numbers are shared — call, WhatsApp or chat, then meet and decide.", "सामने वाला स्वीकार करे तो नंबर साझा हो जाते हैं — कॉल, व्हाट्सऐप या चैट करें, फिर मिलकर तय करें।")],
  ];
  const who: [string, string][] = [
    [t("Students preparing for exams", "प्रतियोगी परीक्षा की तैयारी करने वाले छात्र"), t("Find someone preparing for the same exam or going to the same coaching.", "उसी परीक्षा की तैयारी या उसी कोचिंग वाला साथी खोजें।")],
    [t("College students", "कॉलेज के छात्र"), t("Share a room near your college and split the rent.", "कॉलेज के पास कमरा साझा करें और किराया बाँटें।")],
    [t("Working people", "नौकरी करने वाले"), t("New in town for a job? Find a roommate with similar timings.", "नौकरी के लिए शहर में नए हैं? मिलते-जुलते समय वाला रूममेट खोजें।")],
    [t("Have a room, need a partner", "कमरा है, पार्टनर चाहिए"), t("Already have a room? Mark it in your profile and find someone to share it.", "पहले से कमरा है? प्रोफ़ाइल में बताएँ और उसे साझा करने वाला खोजें।")],
  ];
  const faqs: [string, string][] = [
    [t("Is finding a roommate on RentMyGhar free?", "क्या RentMyGhar पर रूममेट खोजना मुफ़्त है?"), t("Yes. Making a profile, seeing matches, sending requests and chatting with roommates is free.", "हाँ। प्रोफ़ाइल बनाना, मैच देखना, अनुरोध भेजना और रूममेट से चैट करना मुफ़्त है।")],
    [t("Who can see my roommate profile?", "मेरी रूममेट प्रोफ़ाइल कौन देख सकता है?"), t("Only logged-in users. They see an age band and move-in month, never your exact age or phone number. You can turn your profile off anytime.", "सिर्फ़ लॉग इन किए लोग। उन्हें उम्र का दायरा और शिफ़्ट होने का महीना दिखता है — आपकी सही उम्र या फ़ोन नंबर कभी नहीं। आप कभी भी अपनी प्रोफ़ाइल बंद कर सकते हैं।")],
    [t("When is my mobile number shared?", "मेरा मोबाइल नंबर कब साझा होता है?"), t("Only after both of you agree — when you accept someone's request, or they accept yours.", "सिर्फ़ तब, जब दोनों राज़ी हों — जब आप किसी का अनुरोध स्वीकार करें या वह आपका।")],
    [t("Can I look for only a male or only a female roommate?", "क्या मैं सिर्फ़ लड़का या सिर्फ़ लड़की रूममेट खोज सकता/सकती हूँ?"), t("Yes. In your profile choose who you are looking for: male, female or anyone.", "हाँ। प्रोफ़ाइल में चुनें कि आप किसे ढूँढ रहे हैं: लड़का, लड़की या कोई भी।")],
    [t("I already have a room. Can I find a room partner?", "मेरे पास पहले से कमरा है। क्या मैं रूम पार्टनर खोज सकता/सकती हूँ?"), t("Yes. Mark that you have a room in your profile, so people looking for a place can find you.", "हाँ। प्रोफ़ाइल में बताएँ कि आपके पास कमरा है, ताकि जगह ढूँढ रहे लोग आपको खोज सकें।")],
    [t("Can property owners or brokers use roommate matching?", "क्या मकान मालिक या ब्रोकर रूममेट मैचिंग इस्तेमाल कर सकते हैं?"), t("No. It is only for people looking for a place to stay. Owners list their property instead.", "नहीं। यह सिर्फ़ रहने की जगह ढूँढने वालों के लिए है। मालिक अपनी प्रॉपर्टी लिस्ट करते हैं।")],
  ];
  const ld = JSON.stringify({
    "@context": "https://schema.org",
    "@type": "FAQPage",
    url: `${SITE_URL}/roommates`,
    mainEntity: faqs.map(([q, a]) => ({ "@type": "Question", name: q, acceptedAnswer: { "@type": "Answer", text: a } })),
  }).replace(/</g, "\\u003c");
  return (
    <div className="container-page py-10">
      <section className="grid items-center gap-8 md:grid-cols-2">
        <div>
          <h1 className="text-3xl font-extrabold sm:text-4xl">{t("Find a roommate in Lakhimpur Kheri who actually fits", "लखीमपुर खीरी में ऐसा रूममेट खोजें जो सच में आपसे मेल खाए")}</h1>
          <p className="mt-3 text-lg text-ink-700">{t("Tell us your budget, preferred mohallas, move-in time and habits. We show who matches — and exactly why.", "अपना बजट, पसंदीदा मोहल्ले, शिफ़्ट होने का समय और आदतें बताएँ। हम दिखाएँगे कि कौन मेल खाता है — और क्यों।")}</p>
          <div className="mt-6 flex flex-wrap gap-3">
            <Link href={cta} className="btn-primary"><Icon name="user-plus" className="h-4 w-4" />{t("Create my roommate profile", "मेरी रूममेट प्रोफ़ाइल बनाएँ")}</Link>
            <Link href={`/${DEFAULT_CITY}/rooms-with-roommates`} className="btn-outline">{t("Rooms shared by roommates", "रूममेट के साथ साझा कमरे")}</Link>
          </div>
        </div>
        <div className="card p-6">
          <p className="text-sm font-semibold text-ink-500">{t("How the score works", "स्कोर कैसे बनता है")}</p>
          <ul className="mt-3 space-y-2 text-sm">
            {(hi ? [["बजट मेल", 30], ["पसंदीदा मोहल्ला", 20], ["रहन-सहन — खाना, धूम्रपान, सोने का समय, साफ़-सफ़ाई, मेहमान", 25], ["शिफ़्ट होने का समय", 15], ["कमरा शेयर करने की पसंद", 10]] : [["Budget overlap", 30], ["Preferred locality", 20], ["Lifestyle — food, smoking, sleep, cleanliness, guests", 25], ["Move-in date", 15], ["Room sharing preference", 10]]).map(([l, w]) => (
              <li key={l as string} className="flex items-center gap-3"><span className="w-10 shrink-0 text-right font-bold text-brand-700">{w}</span><span className="h-2 rounded-full bg-brand-500" style={{ width: `${(w as number) * 2}%` }} /><span>{l}</span></li>
            ))}
          </ul>
        </div>
      </section>
      <section className="mt-12 grid gap-4 sm:grid-cols-3">
        {(hi ? [["shield", "शुरू से निजी", "दूसरों को सिर्फ़ उम्र का दायरा और शिफ़्ट होने का महीना दिखता है — आपकी सही उम्र, तारीख़ या फ़ोन नंबर कभी नहीं।"], ["chat", "नंबर तभी, जब आप स्वीकार करें", "प्रोफ़ाइल सिर्फ़ लॉग इन किए लोगों को दिखती हैं। आपका मोबाइल नंबर तभी साझा होता है जब आप किसी का अनुरोध स्वीकार करते हैं — फिर आप कॉल, व्हाट्सऐप या चैट कर सकते हैं। कभी भी ब्लॉक या शिकायत करें।"], ["check", "ईमानदार मिलान", "स्कोर सिर्फ़ बताई गई पसंद की तुलना करता है। यह मेल या सुरक्षा की गारंटी नहीं है — पहली मुलाक़ात सार्वजनिक जगह पर करें।"]] : [["shield", "Private by default", "Others see an age band and move-in month — never your exact age, date or phone number."], ["chat", "Number shared only if you accept", "Profiles are visible only to logged-in users. Your mobile number is shared only when you accept a request — then you can call, WhatsApp or chat. Block or report anytime."], ["check", "Honest matching", "Scores compare stated preferences only. They don't guarantee compatibility or safety — meet in public first."]]).map(([i, h, d]) => (
          <div key={h} className="card p-5"><Icon name={i} className="h-6 w-6 text-brand-600" /><p className="mt-2 font-semibold">{h}</p><p className="mt-1 text-sm text-ink-700">{d}</p></div>
        ))}
      </section>
      <section className="mt-12">
        <h2 className="text-2xl font-bold">{t("How it works", "यह कैसे काम करता है")}</h2>
        <ol className="mt-4 grid gap-4 sm:grid-cols-3">
          {steps.map(([h, d], i) => (
            <li key={h} className="card p-5"><span className="flex h-8 w-8 items-center justify-center rounded-full bg-brand-600 font-bold text-white">{i + 1}</span><p className="mt-3 font-semibold">{h}</p><p className="mt-1 text-sm text-ink-700">{d}</p></li>
          ))}
        </ol>
      </section>
      <section className="mt-12">
        <h2 className="text-2xl font-bold">{t("Who finds roommates here", "यहाँ रूममेट कौन खोजते हैं")}</h2>
        <div className="mt-4 grid gap-4 sm:grid-cols-2">
          {who.map(([h, d]) => (
            <div key={h} className="card p-5"><p className="font-semibold">{h}</p><p className="mt-1 text-sm text-ink-700">{d}</p></div>
          ))}
        </div>
        <Link href={cta} className="btn-primary mt-6 inline-flex"><Icon name="user-plus" className="h-4 w-4" />{t("Create my roommate profile — free", "मेरी रूममेट प्रोफ़ाइल बनाएँ — मुफ़्त")}</Link>
      </section>
      <section className="mt-12">
        <h2 className="text-2xl font-bold">{t("Roommate questions", "रूममेट से जुड़े सवाल")}</h2>
        <div className="mt-4 space-y-3">
          {faqs.map(([q, a]) => (
            <details key={q} className="card p-4"><summary className="cursor-pointer font-semibold">{q}</summary><p className="mt-2 text-sm text-ink-700">{a}</p></details>
          ))}
        </div>
        <p className="mt-4 text-sm text-ink-600">{t("More answers on the", "और जवाब")} <Link href="/faq" className="text-brand-700 underline">{t("FAQ page", "सवाल-जवाब पेज")}</Link>{hi ? " पर।" : "."}</p>
      </section>
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: ld }} />
    </div>
  );
}
