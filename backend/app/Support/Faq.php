<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Collection;

/**
 * Frequently asked questions, in English and Hindi, for the website's FAQ page and the app's Help screen.
 * Prices and limits come from the live plans and settings, so the answers stay right when an admin changes them.
 */
class Faq
{
    /** @return list<array{key: string, title: string, title_hi: string, items: list<array{q: string, q_hi: string, a: string, a_hi: string}>}> */
    public static function sections(): array
    {
        $plans = SubscriptionPlan::where('is_active', true)->orderBy('sort')->get();
        $gst = (int) Setting::get('gst_percent', 18);
        $free = (int) Setting::get('free_contact_unlocks', 3);
        $days = (int) Setting::get('listing_validity_days', 60);
        $paid = Billing::paidPlansEnabled();
        $freeListings = (int) ((new \App\Services\Listings\Entitlements)->freePlan()->max_active_listings ?? 3);
        $plus = $gst > 0 ? " + {$gst}% GST" : '';
        $plusHi = $gst > 0 ? " + {$gst}% GST" : '';
        $rs = fn ($p) => '₹'.number_format($p->price / 100, 0, '.', ',');

        $tenant = $plans->where('scope', 'tenant')->values();
        $listing = $plans->where('scope', 'listing')->values();
        $business = $plans->firstWhere('code', 'business');

        $sections = [
            ['general', 'About RentMyGhar', 'RentMyGhar के बारे में', [
                ['What is RentMyGhar?', 'RentMyGhar क्या है?',
                    'RentMyGhar is a rental website and Android app for Lakhimpur Kheri. You can find rooms, flats, homes, PGs, hostels and roommates, and see plots and property from local dealers.',
                    'RentMyGhar लखीमपुर खीरी के लिए किराये की वेबसाइट और एंड्रॉइड ऐप है। यहाँ कमरे, फ़्लैट, घर, पीजी, हॉस्टल और रूममेट मिलते हैं, और लोकल डीलरों के प्लॉट व प्रॉपर्टी भी देख सकते हैं।'],
                $paid
                    ? ['Is RentMyGhar free?', 'क्या RentMyGhar मुफ़्त है?',
                        "Yes. Searching, chatting, saving homes, finding roommates and posting up to {$freeListings} listings are free. Only some extra features are paid (see Premium below).",
                        "हाँ। खोजना, चैट करना, घर सेव करना, रूममेट ढूँढना और {$freeListings} लिस्टिंग तक डालना मुफ़्त है। सिर्फ़ कुछ अतिरिक्त सुविधाएँ पेड हैं (नीचे प्रीमियम देखें)।"]
                    : ['Is RentMyGhar free?', 'क्या RentMyGhar मुफ़्त है?',
                        "Yes, right now everything is free: searching, chatting, seeing owners' numbers, finding roommates and posting up to {$freeListings} listings.",
                        "हाँ, अभी सब कुछ मुफ़्त है: खोजना, चैट करना, मालिकों के नंबर देखना, रूममेट ढूँढना और {$freeListings} लिस्टिंग तक डालना।"],
                ['Do I pay any brokerage?', 'क्या कोई दलाली (ब्रोकरेज) देनी होगी?',
                    'No. Homes, rooms and PGs are listed by the owners themselves, so you deal with them directly. Property dealers may charge their own fee for plots and sales; agree on it with the dealer before you start.',
                    'नहीं। घर, कमरे और पीजी मालिक ख़ुद डालते हैं, इसलिए आप सीधे उनसे बात करते हैं। प्लॉट या बिक्री में प्रॉपर्टी डीलर अपनी फ़ीस ले सकते हैं; यह पहले ही डीलर से तय कर लें।'],
                ['Which cities do you cover?', 'आप किन शहरों में हैं?',
                    'We have started with Lakhimpur Kheri, Uttar Pradesh. More cities will be added soon.',
                    'हमने लखीमपुर खीरी, उत्तर प्रदेश से शुरुआत की है। जल्द ही और शहर जुड़ेंगे।'],
                ['Is there an app?', 'क्या कोई ऐप है?',
                    'Yes, the RentMyGhar app is free for Android phones (Android 7 or newer). Download it from rentmyghar.com/app. On an iPhone, please use the website.',
                    'हाँ, RentMyGhar ऐप एंड्रॉइड फ़ोन (एंड्रॉइड 7 या नया) के लिए मुफ़्त है। इसे rentmyghar.com/app से डाउनलोड करें। iPhone पर वेबसाइट इस्तेमाल करें।'],
            ]],
            ['renters', 'Finding a place', 'जगह ढूँढना', [
                ['How do I contact an owner?', 'मालिक से संपर्क कैसे करें?',
                    "Open the listing and tap Chat with owner to message them for free. To see the owner's phone number, WhatsApp and exact address, tap View contact. ".($paid ? "Your first {$free} contacts are free." : 'This is free too.'),
                    "लिस्टिंग खोलें और मुफ़्त में संदेश भेजने के लिए \"मालिक से चैट करें\" दबाएँ। मालिक का फ़ोन नंबर, WhatsApp और पूरा पता देखने के लिए \"नंबर देखें\" दबाएँ। ".($paid ? "पहले {$free} संपर्क मुफ़्त हैं।" : 'यह भी मुफ़्त है।')],
                ['Are the listings real?', 'क्या लिस्टिंग असली हैं?',
                    'Every listing is checked by our team before it goes live, and we remove listings that get valid complaints. Still, always visit the place and check the owner\'s documents before paying.',
                    'हर लिस्टिंग लाइव होने से पहले हमारी टीम जाँचती है, और सही शिकायत पर लिस्टिंग हटा दी जाती है। फिर भी, पैसे देने से पहले जगह ख़ुद देखें और मालिक के कागज़ जाँचें।'],
                ['Can I get alerts for new rooms?', 'क्या नए कमरों की सूचना मिल सकती है?',
                    'Yes. Search for what you want and tap Notify me. We will tell you when a matching place is listed.',
                    'हाँ। जो चाहिए वह खोजें और "मुझे बताएँ" दबाएँ। मिलती-जुलती जगह आते ही हम आपको बताएँगे।'],
            ]],
            ['owners', 'Owners, PGs and dealers', 'मालिक, पीजी और डीलर', [
                ['How do I post my room, PG or plot?', 'अपना कमरा, पीजी या प्लॉट कैसे डालें?',
                    'Log in with your mobile number, tap Post, choose the type and fill in the details with photos. Owners post homes and rooms, PG owners post PGs and hostels, and property dealers post plots, land and shops for sale or rent.',
                    'अपने मोबाइल नंबर से लॉग इन करें, पोस्ट दबाएँ, प्रकार चुनें और फ़ोटो के साथ जानकारी भरें। मालिक घर और कमरे, पीजी मालिक पीजी और हॉस्टल, और प्रॉपर्टी डीलर प्लॉट, ज़मीन और दुकानें (बिक्री या किराये पर) डालते हैं।'],
                ['When will my listing go live?', 'मेरी लिस्टिंग कब लाइव होगी?',
                    "Our team checks new listings, usually within a day. Once approved, it stays live for {$days} days and you can renew it from My listings. Mark it as rented when it is taken.",
                    "हमारी टीम नई लिस्टिंग जाँचती है, आमतौर पर एक दिन के अंदर। मंज़ूरी के बाद यह {$days} दिन तक लाइव रहती है और आप इसे \"मेरी लिस्टिंग\" से दोबारा चालू कर सकते हैं। किराये पर चले जाने पर \"किराये पर गया\" कर दें।"],
                ['Will my phone number be shown to everyone?', 'क्या मेरा नंबर सबको दिखेगा?',
                    'No. Your number is shown only to logged-in users who unlock your contact. Others can message you through chat. Do not write your number in the title, description or photos.',
                    'नहीं। आपका नंबर सिर्फ़ उन्हीं लॉग-इन यूज़र को दिखता है जो आपका संपर्क खोलते हैं। बाकी लोग चैट से संदेश भेज सकते हैं। टाइटल, विवरण या फ़ोटो में अपना नंबर न लिखें।'],
            ]],
            ['roommates', 'Roommates', 'रूममेट', [
                ['How does roommate matching work?', 'रूममेट मिलान कैसे होता है?',
                    'Make a roommate profile with your budget, area, habits and study or work. We show people who match you best. Send a request; when the other person accepts, you can chat and share contact details.',
                    'अपने बजट, इलाके, आदतों और पढ़ाई या काम के साथ रूममेट प्रोफ़ाइल बनाएँ। हम आपसे सबसे ज़्यादा मेल खाने वाले लोग दिखाते हैं। रिक्वेस्ट भेजें; सामने वाला मान ले तो आप चैट कर सकते हैं और संपर्क साझा कर सकते हैं।'],
                ['Why can\'t I add my number in a roommate request?', 'रूममेट रिक्वेस्ट में नंबर क्यों नहीं डाल सकते?',
                    'For safety, numbers and links are not allowed in requests and profiles. Contact details are shared only after both people agree.',
                    'सुरक्षा के लिए रिक्वेस्ट और प्रोफ़ाइल में नंबर या लिंक डालना मना है। संपर्क दोनों के राज़ी होने के बाद ही साझा होता है।'],
                ['Is roommate chat free?', 'क्या रूममेट चैट मुफ़्त है?',
                    'Yes, finding roommates and chatting after a request is accepted is free.',
                    'हाँ, रूममेट ढूँढना और रिक्वेस्ट मंज़ूर होने के बाद चैट करना मुफ़्त है।'],
            ]],
        ];

        $premium = [];
        if (! $paid) {
            $sections[] = ['premium', 'Charges', 'शुल्क', [
                ['Do I have to pay for anything?', 'क्या किसी चीज़ के पैसे देने होंगे?',
                    'No. Right now RentMyGhar is completely free for tenants, owners, PG owners, dealers and roommates. There are no hidden charges.',
                    'नहीं। अभी RentMyGhar किरायेदार, मालिक, पीजी मालिक, डीलर और रूममेट सभी के लिए पूरी तरह मुफ़्त है। कोई छिपा हुआ शुल्क नहीं है।'],
                ['Will it always be free?', 'क्या यह हमेशा मुफ़्त रहेगा?',
                    'Searching, chatting and listing will stay free. If we add optional paid features later, the price will be shown clearly before you pay, and nothing will be charged without your choice.',
                    'खोजना, चैट करना और लिस्टिंग डालना मुफ़्त रहेगा। अगर आगे कुछ वैकल्पिक पेड सुविधाएँ जुड़ती हैं, तो भुगतान से पहले कीमत साफ़ दिखाई जाएगी, और आपकी मर्ज़ी के बिना कोई पैसा नहीं लिया जाएगा।'],
                ['Someone asked me to pay RentMyGhar. What should I do?', 'किसी ने RentMyGhar के नाम पर पैसे माँगे। क्या करें?',
                    'Do not pay. RentMyGhar does not ask for any fee right now, and our staff never asks for money or your OTP on call or WhatsApp. Please report it to us through the Contact us page.',
                    'पैसे न दें। RentMyGhar अभी कोई शुल्क नहीं लेता, और हमारा कोई कर्मचारी कॉल या WhatsApp पर पैसे या OTP नहीं माँगता। कृपया "संपर्क करें" पेज से हमें इसकी जानकारी दें।'],
            ]];
        }
        if ($paid && $tenant->isNotEmpty()) {
            $en = $tenant->map(fn ($p) => "{$rs($p)} for {$p->contact_credits} contacts ({$p->duration_days} days)")->implode(', ');
            $hi = $tenant->map(fn ($p) => "{$rs($p)} में {$p->contact_credits} संपर्क ({$p->duration_days} दिन)")->implode(', ');
            $premium[] = ['What do contact plans cost?', 'संपर्क प्लान कितने का है?',
                "After your {$free} free contacts, you can buy a contact plan: {$en}{$plus}. Each contact you unlock stays open for you.",
                "{$free} मुफ़्त संपर्क के बाद आप संपर्क प्लान ले सकते हैं: {$hi}{$plusHi}। जो संपर्क आप खोलते हैं वह आपके लिए खुला रहता है।"];
        }
        if ($paid && $listing->isNotEmpty()) {
            $en = $listing->map(fn ($p) => "{$p->name} {$rs($p)} for {$p->duration_days} days")->implode(', ');
            $hi = $listing->map(fn ($p) => self::hindiName($p->code, $p->name)." {$rs($p)} ({$p->duration_days} दिन)")->implode(', ');
            $premium[] = ['How can owners get more enquiries?', 'मालिकों को ज़्यादा पूछताछ कैसे मिले?',
                "Upgrade a listing: {$en}{$plus}. Premium shows your listing higher with a badge and more photos; Featured also puts it on the home page and at the top of search.",
                "लिस्टिंग अपग्रेड करें: {$hi}{$plusHi}। प्रीमियम में लिस्टिंग ऊपर दिखती है, बैज और ज़्यादा फ़ोटो मिलते हैं; फ़ीचर्ड में होम पेज और खोज में सबसे ऊपर भी दिखती है।"];
        }
        if ($paid && $business) {
            $premium[] = ['I have many rooms or PGs. Is there a plan?', 'मेरे कई कमरे या पीजी हैं। क्या कोई प्लान है?',
                "Yes, the {$business->name} plan: up to {$business->max_active_listings} live listings, lead management and analytics for {$rs($business)}{$plus} per {$business->duration_days} days.",
                "हाँ, बिज़नेस प्लान: {$business->max_active_listings} लाइव लिस्टिंग तक, लीड मैनेजमेंट और एनालिटिक्स, {$rs($business)}{$plusHi} में {$business->duration_days} दिन के लिए।"];
        }
        if ($paid) {
            $premium[] = ['How do I pay?', 'भुगतान कैसे करें?',
                'Payments are made securely on our website through Razorpay, by UPI, card or net banking. A plan starts only after the payment is confirmed, and it works in the app right away. Plans do not renew on their own.',
                'भुगतान हमारी वेबसाइट पर Razorpay से सुरक्षित रूप से होता है: UPI, कार्ड या नेट बैंकिंग से। प्लान भुगतान पक्का होने के बाद ही शुरू होता है और तुरंत ऐप में भी चलने लगता है। प्लान अपने-आप रिन्यू नहीं होते।'];
            $premium[] = ['Can I get a refund?', 'क्या पैसा वापस मिल सकता है?',
                'Yes, if money was taken but the plan did not start, or you were charged twice. Contact us within 7 days. See our Refund policy for details.',
                'हाँ, अगर पैसा कट गया पर प्लान शुरू नहीं हुआ, या दो बार पैसा कटा। 7 दिन के अंदर हमसे संपर्क करें। पूरी जानकारी रिफ़ंड नीति में है।'];
            $sections[] = ['premium', 'Premium and payments', 'प्रीमियम और भुगतान', $premium];
        }

        $sections[] = ['account', 'Account and safety', 'खाता और सुरक्षा', [
            ['How do I log in? Is there a password?', 'लॉग इन कैसे करें? क्या पासवर्ड है?',
                'There is no password. Enter your mobile number and the one-time code (OTP) sent by SMS. Never share this code with anyone; our staff will never ask for it.',
                'कोई पासवर्ड नहीं है। अपना मोबाइल नंबर डालें और SMS से आया एक बार का कोड (OTP) भरें। यह कोड किसी को न बताएँ; हमारा कोई कर्मचारी इसे कभी नहीं माँगेगा।'],
            ['How do I report a fake listing or person?', 'नकली लिस्टिंग या व्यक्ति की शिकायत कैसे करें?',
                'Tap Report on the listing, roommate profile or chat message, or contact us. Never pay a token or advance before seeing the place.',
                'लिस्टिंग, रूममेट प्रोफ़ाइल या चैट संदेश पर "रिपोर्ट" दबाएँ, या हमसे संपर्क करें। जगह देखे बिना कोई टोकन या एडवांस न दें।'],
            ['How do I delete my account?', 'अपना खाता कैसे हटाएँ?',
                'In the app go to Profile → Settings & privacy → Delete my account; on the website go to your profile → Delete account. Your listings are hidden at once and the account is removed after 30 days. Log in before then to cancel.',
                'ऐप में प्रोफ़ाइल → सेटिंग्स और प्राइवेसी → मेरा खाता हटाएँ पर जाएँ; वेबसाइट पर अपनी प्रोफ़ाइल → खाता हटाएँ। आपकी लिस्टिंग तुरंत छिप जाती हैं और 30 दिन बाद खाता हट जाता है। उससे पहले लॉग इन करके इसे रद्द कर सकते हैं।'],
        ]];

        return array_map(fn ($s) => ['key' => $s[0], 'title' => $s[1], 'title_hi' => $s[2],
            'items' => array_map(fn ($i) => ['q' => $i[0], 'q_hi' => $i[1], 'a' => $i[2], 'a_hi' => $i[3]], $s[3])], $sections);
    }

    private static function hindiName(string $code, string $name): string
    {
        return ['premium_listing' => 'प्रीमियम', 'featured_listing' => 'फ़ीचर्ड'][$code] ?? $name;
    }
}
