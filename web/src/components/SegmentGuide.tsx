import Link from "next/link";
import { SITE_URL } from "@/lib/config";

/**
 * Evergreen help text + FAQ for the main section pages (search engines need more than a list of cards,
 * and a section with few listings would otherwise be thin). Every answer must match what the product does.
 */
type T = (en: string, hi: string) => string;
type Guide = { intro: string; points: string[]; links: [string, string][]; faqs: [string, string][] };

export const GUIDE_KINDS = ["city", "homes-and-rooms", "pg-and-hostels", "property-and-plots"] as const;
export type GuideKind = (typeof GUIDE_KINDS)[number];
export const hasGuide = (k: string): k is GuideKind => (GUIDE_KINDS as readonly string[]).includes(k);

function guide(kind: GuideKind, city: string, cityName: string, t: T): Guide {
  const contact: [string, string] = [
    t("How do I contact the owner?", "मालिक से संपर्क कैसे करें?"),
    t("Open the listing and tap Chat with owner to message them for free. Tap View contact to see the phone number and WhatsApp.", "लिस्टिंग खोलें और मुफ़्त में संदेश भेजने के लिए \"मालिक से चैट करें\" दबाएँ। फ़ोन नंबर और व्हाट्सऐप देखने के लिए \"संपर्क देखें\" दबाएँ।"),
  ];
  const safe: [string, string] = [
    t("How do I stay safe while renting?", "किराये पर लेते समय सुरक्षित कैसे रहें?"),
    t("Always visit the place first and check the owner's documents before paying any advance. Never pay just to see a place. Report a listing if anything feels wrong.", "हमेशा पहले जगह देखें और कोई भी एडवांस देने से पहले मालिक के कागज़ जाँचें। सिर्फ़ जगह दिखाने के पैसे कभी न दें। कुछ गलत लगे तो लिस्टिंग की शिकायत करें।"),
  ];
  const alerts = t("Not found what you want? Search and tap Notify me — we tell you when a matching place is listed.", "जो चाहिए वह नहीं मिला? खोजें और \"मुझे बताएँ\" दबाएँ — मिलती-जुलती जगह आते ही हम बताएँगे।");
  switch (kind) {
    case "homes-and-rooms":
      return {
        intro: t(
          `Looking for a room, flat or house on rent in ${cityName}? Here you find single rooms, 1 BHK and 2 BHK flats and full houses listed by the owners themselves. Compare rent, photos, furnishing and mohalla, and talk to the owner directly — no brokerage.`,
          `${cityName} में किराये पर कमरा, फ़्लैट या मकान ढूँढ रहे हैं? यहाँ मालिकों के ख़ुद डाले हुए सिंगल कमरे, 1 BHK और 2 BHK फ़्लैट और पूरे मकान मिलते हैं। किराया, फ़ोटो, फ़र्नीचर और मोहल्ला मिलाएँ और सीधे मालिक से बात करें — कोई दलाली नहीं।`),
        points: [
          t("Filter by rent, mohalla, BHK, furnishing and who the place is for (family, students, working people).", "किराया, मोहल्ला, BHK, फ़र्नीचर और किसके लिए (परिवार, छात्र, नौकरी वाले) — इनसे छाँटें।"),
          t("Sharing a room? Find a roommate to split the rent.", "कमरा साझा करना है? किराया बाँटने के लिए रूममेट खोजें।"),
          alerts,
        ],
        links: [["/roommates", t("Find a roommate", "रूममेट खोजें")], [`/${city}/pg-and-hostels`, t("PGs & hostels", "पीजी और हॉस्टल")], ["/owner/listings/new", t("List your room free", "अपना कमरा मुफ़्त डालें")]],
        faqs: [
          [t(`Do I pay brokerage for a room in ${cityName}?`, `क्या ${cityName} में कमरे के लिए दलाली देनी होगी?`), t("No. Homes and rooms are listed by the owners themselves, so you deal with them directly.", "नहीं। घर और कमरे मालिक ख़ुद डालते हैं, इसलिए आप सीधे उनसे बात करते हैं।")],
          contact,
          [t("I am an owner. How do I put my room on rent here?", "मैं मालिक हूँ। अपना कमरा यहाँ किराये पर कैसे डालूँ?"), t("Log in with your mobile number, tap Post property, choose the type and add details with photos. Listing is free.", "मोबाइल नंबर से लॉग इन करें, \"प्रॉपर्टी डालें\" दबाएँ, प्रकार चुनें और फ़ोटो के साथ जानकारी भरें। लिस्टिंग मुफ़्त है।")],
          safe,
        ],
      };
    case "pg-and-hostels":
      return {
        intro: t(
          `Find a PG or hostel in ${cityName} for students and working people — boys PG, girls PG and hostels. Compare rent, food, rules and photos, and talk to the PG owner directly.`,
          `${cityName} में छात्रों और नौकरी करने वालों के लिए पीजी या हॉस्टल खोजें — लड़कों का पीजी, लड़कियों का पीजी और हॉस्टल। किराया, खाना, नियम और फ़ोटो मिलाएँ और सीधे पीजी मालिक से बात करें।`),
        points: [
          t("Filter by boys or girls, rent, food and mohalla.", "लड़के या लड़कियाँ, किराया, खाना और मोहल्ले से छाँटें।"),
          t("Preparing for an exam? Find a roommate preparing for the same one.", "परीक्षा की तैयारी कर रहे हैं? उसी परीक्षा वाला रूममेट खोजें।"),
          alerts,
        ],
        links: [[`/${city}/pg-for-boys`, t("PG for boys", "लड़कों का पीजी")], [`/${city}/pg-for-girls`, t("PG for girls", "लड़कियों का पीजी")], [`/${city}/hostels`, t("Hostels", "हॉस्टल")], ["/roommates", t("Find a roommate", "रूममेट खोजें")]],
        faqs: [
          [t(`Are there separate PGs for boys and girls in ${cityName}?`, `क्या ${cityName} में लड़कों और लड़कियों के अलग पीजी हैं?`), t("Yes. Each PG and hostel says whether it is for boys or girls, and you can filter by it.", "हाँ। हर पीजी और हॉस्टल पर लिखा होता है कि वह लड़कों का है या लड़कियों का, और आप उससे छाँट सकते हैं।")],
          [t("Is there any brokerage for a PG?", "क्या पीजी के लिए कोई दलाली है?"), t("No. PGs and hostels are listed by their owners, so you deal with them directly.", "नहीं। पीजी और हॉस्टल उनके मालिक ख़ुद डालते हैं, इसलिए आप सीधे उनसे बात करते हैं।")],
          contact,
          [t("I run a PG. How do I list it?", "मेरा पीजी है। इसे कैसे डालूँ?"), t("Log in with your mobile number, tap Post property and choose PG or hostel. Add rent, food, rules and photos. Listing is free.", "मोबाइल नंबर से लॉग इन करें, \"प्रॉपर्टी डालें\" दबाएँ और पीजी या हॉस्टल चुनें। किराया, खाना, नियम और फ़ोटो डालें। लिस्टिंग मुफ़्त है।")],
        ],
      };
    case "property-and-plots":
      return {
        intro: t(
          `Plots, land, houses, shops and office space in ${cityName} — for sale or for rent — from local property dealers and owners. See price, area and photos, and talk to the seller directly.`,
          `${cityName} में प्लॉट, ज़मीन, मकान, दुकान और ऑफ़िस — बिक्री या किराये पर — स्थानीय प्रॉपर्टी डीलरों और मालिकों से। कीमत, क्षेत्रफल और फ़ोटो देखें और सीधे विक्रेता से बात करें।`),
        points: [
          t("Residential and commercial plots, agricultural land, houses, shops, offices and godowns.", "आवासीय और व्यावसायिक प्लॉट, खेती की ज़मीन, मकान, दुकान, ऑफ़िस और गोदाम।"),
          t("Check the registry, khatauni and other papers before paying any token money.", "कोई भी टोकन मनी देने से पहले रजिस्ट्री, खतौनी और बाक़ी कागज़ जाँचें।"),
          alerts,
        ],
        links: [[`/${city}/property-for-sale`, t("Property for sale", "बिकाऊ प्रॉपर्टी")], [`/${city}/homes-and-rooms`, t("Rooms & homes for rent", "किराये पर कमरे और घर")], ["/owner/listings/new", t("Post your property", "अपनी प्रॉपर्टी डालें")]],
        faqs: [
          [t("Who lists plots and property here?", "यहाँ प्लॉट और प्रॉपर्टी कौन डालता है?"), t("Local property dealers and owners. Dealers may charge their own fee; agree on it with the dealer before you start.", "स्थानीय प्रॉपर्टी डीलर और मालिक। डीलर अपनी फ़ीस ले सकते हैं; शुरू करने से पहले डीलर से तय कर लें।")],
          [t("What should I check before buying a plot?", "प्लॉट ख़रीदने से पहले क्या जाँचें?"), t("Visit the site, check the registry, khatauni, map approval and that the seller is the real owner. Pay only after checking the papers.", "जगह पर जाएँ, रजिस्ट्री, खतौनी, नक्शा पास है या नहीं और विक्रेता असली मालिक है — यह जाँचें। कागज़ देखने के बाद ही पैसे दें।")],
          contact,
          [t("I am a property dealer. Can I list here?", "मैं प्रॉपर्टी डीलर हूँ। क्या मैं यहाँ डाल सकता/सकती हूँ?"), t("Yes. Sign up as a property dealer and post plots, land and buildings for sale or rent.", "हाँ। प्रॉपर्टी डीलर के रूप में जुड़ें और बिक्री या किराये के लिए प्लॉट, ज़मीन और इमारतें डालें।")],
        ],
      };
    default:
      return {
        intro: t(
          `RentMyGhar is the place to find rooms, flats, houses, PGs, hostels and roommates in ${cityName}, Uttar Pradesh. Owners list their places themselves, so you talk to them directly — no brokerage.`,
          `RentMyGhar पर ${cityName}, उत्तर प्रदेश में कमरे, फ़्लैट, मकान, पीजी, हॉस्टल और रूममेट मिलते हैं। मालिक अपनी जगह ख़ुद डालते हैं, इसलिए आप सीधे उनसे बात करते हैं — कोई दलाली नहीं।`),
        points: [
          t("Rooms, flats and houses for families, students and working people.", "परिवार, छात्र और नौकरी करने वालों के लिए कमरे, फ़्लैट और मकान।"),
          t("Boys and girls PGs and hostels.", "लड़कों और लड़कियों के पीजी और हॉस्टल।"),
          t("Roommate matching by budget, mohalla and habits.", "बजट, मोहल्ले और आदतों से रूममेट मिलान।"),
        ],
        links: [[`/${city}/homes-and-rooms`, t("Rooms & homes", "कमरे और घर")], [`/${city}/pg-and-hostels`, t("PGs & hostels", "पीजी और हॉस्टल")], [`/${city}/property-and-plots`, t("Property & plots", "प्रॉपर्टी और प्लॉट")], ["/roommates", t("Roommates", "रूममेट")]],
        faqs: [
          [t("Is RentMyGhar free to use?", "क्या RentMyGhar मुफ़्त है?"), t("Yes. Searching, chatting with owners, finding roommates and posting a listing are free.", "हाँ। खोजना, मालिकों से चैट करना, रूममेट खोजना और लिस्टिंग डालना मुफ़्त है।")],
          [t("Is there an app?", "क्या कोई ऐप है?"), t("Yes, a free Android app. Download it from rentmyghar.com/app.", "हाँ, मुफ़्त एंड्रॉइड ऐप। इसे rentmyghar.com/app से डाउनलोड करें।")],
          safe,
        ],
      };
  }
}

/** Search-result title and description for the main section pages (English, like the rest of the metadata). */
export function guideMeta(kind: GuideKind, c: string): { title: string; description: string } {
  switch (kind) {
    case "homes-and-rooms": return { title: `Rooms, flats & houses for rent in ${c} — no brokerage`, description: `Single rooms, 1 BHK and 2 BHK flats and houses for rent in ${c}, listed by the owners. Compare rent, photos and mohalla, and chat with the owner directly.` };
    case "pg-and-hostels": return { title: `PG & hostels in ${c} — boys and girls`, description: `Boys and girls PGs and hostels in ${c} for students and working people. Compare rent, food, rules and photos, and talk to the PG owner directly.` };
    case "property-and-plots": return { title: `Plots, land & property for sale or rent in ${c}`, description: `Residential and commercial plots, land, houses and shops in ${c} from local property dealers and owners. See price, area and photos.` };
    default: return { title: `Rooms, PGs, flats & roommates in ${c}`, description: `Rooms, flats, houses, PGs, hostels and roommates in ${c}, listed by owners. Chat with owners directly — no brokerage.` };
  }
}

export function SegmentIntro({ kind, city, cityName, t }: { kind: GuideKind; city: string; cityName: string; t: T }) {
  return <p className="mt-2 max-w-3xl text-sm text-ink-700">{guide(kind, city, cityName, t).intro}</p>;
}

export function SegmentGuide({ kind, city, cityName, path, t }: { kind: GuideKind; city: string; cityName: string; path: string; t: T }) {
  const g = guide(kind, city, cityName, t);
  const ld = JSON.stringify({
    "@context": "https://schema.org",
    "@type": "FAQPage",
    url: `${SITE_URL}${path}`,
    mainEntity: g.faqs.map(([q, a]) => ({ "@type": "Question", name: q, acceptedAnswer: { "@type": "Answer", text: a } })),
  }).replace(/</g, "\\u003c");
  return (
    <section className="mt-12 border-t border-ink-100 pt-8">
      <h2 className="text-xl font-bold">{t(`Good to know — ${cityName}`, `काम की बातें — ${cityName}`)}</h2>
      <ul className="mt-3 list-disc space-y-1 pl-5 text-sm text-ink-700">
        {g.points.map((p) => <li key={p}>{p}</li>)}
      </ul>
      <div className="mt-4 flex flex-wrap gap-2">
        {g.links.map(([href, label]) => <Link key={href} href={href} className="chip px-3 py-1.5 hover:bg-brand-50 hover:text-brand-700">{label}</Link>)}
      </div>
      <h2 className="mt-8 text-xl font-bold">{t("Questions", "सवाल-जवाब")}</h2>
      <div className="mt-3 space-y-3">
        {g.faqs.map(([q, a]) => (
          <details key={q} className="card p-4"><summary className="cursor-pointer font-semibold">{q}</summary><p className="mt-2 text-sm text-ink-700">{a}</p></details>
        ))}
      </div>
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: ld }} />
    </section>
  );
}
