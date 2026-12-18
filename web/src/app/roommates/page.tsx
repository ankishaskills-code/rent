import type { Metadata } from "next";
import Link from "next/link";
import { getMe } from "@/lib/api";
import { DEFAULT_CITY } from "@/lib/config";
import { Icon } from "@/components/Icon";
import { getTx } from "@/lib/tx";

export const metadata: Metadata = {
  title: "Find a compatible roommate in Lakhimpur Kheri",
  description: "Match on budget, locality, move-in time and lifestyle. See the reasons behind every compatibility score. Chat only after both agree.",
  alternates: { canonical: "/roommates" },
};

export default async function RoommatesLanding() {
  const me = await getMe();
  const { t, hi } = await getTx();
  const cta = me ? "/dashboard/roommate" : "/login?next=/dashboard/roommate";
  return (
    <div className="container-page py-10">
      <section className="grid items-center gap-8 md:grid-cols-2">
        <div>
          <h1 className="text-3xl font-extrabold sm:text-4xl">{t("Find a roommate who actually fits", "ऐसा रूममेट खोजें जो सच में आपसे मेल खाए")}</h1>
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
    </div>
  );
}
