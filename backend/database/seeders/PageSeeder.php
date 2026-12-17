<?php

namespace Database\Seeders;

use App\Models\Page;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

/**
 * Starting text for the legal and help pages (About, Terms, Privacy, Refund, Safety), in English and Hindi.
 * Pages edited in the admin panel are never overwritten.
 */
class PageSeeder extends Seeder
{
    public function run(): void
    {
        $hiPages = $this->pagesHi();
        foreach ($this->pages() as $slug => [$title, $metaTitle, $metaDescription, $body]) {
            [$titleHi, $metaTitleHi, $metaDescriptionHi, $bodyHi] = $hiPages[$slug];
            $text = [
                'title' => $title, 'body' => trim($body), 'meta_title' => $metaTitle, 'meta_description' => $metaDescription,
                'title_hi' => $titleHi, 'body_hi' => trim($bodyHi), 'meta_title_hi' => $metaTitleHi, 'meta_description_hi' => $metaDescriptionHi,
            ];
            $page = Page::where('slug', $slug)->first();
            if (! $page) {
                Page::create(['slug' => $slug, 'is_published' => true] + $text);
            } elseif ($page->updated_at?->equalTo($page->created_at)) {
                // Never edited in the admin panel: bring it up to the latest text.
                $page->forceFill($text)->save();
            } elseif ($page->body_hi === null) {
                // Edited in English by an admin: keep that, only add the Hindi version.
                $page->forceFill(array_intersect_key($text, array_flip(['title_hi', 'body_hi', 'meta_title_hi', 'meta_description_hi'])))->save();
            }
            Cache::forget("page.{$slug}");
        }
    }

    /** @return array<string, array{string, string, string, string}> */
    private function pages(): array
    {
        return [
            'about' => [
                'About RentMyGhar',
                'About RentMyGhar – Rooms, PGs, flats and plots in Lakhimpur Kheri',
                'RentMyGhar is a local rental marketplace for Lakhimpur Kheri: rooms, flats, PGs, hostels, roommates and plots, straight from owners with no brokerage.',
                <<<'HTML'
<p>RentMyGhar helps people in Lakhimpur Kheri find a place to live, and helps owners find good tenants. Students, working people and families can search rooms, flats, PGs and hostels, find a compatible roommate, and look at plots and property from local dealers, all in one place.</p>
<h2>What you can do on RentMyGhar</h2>
<ul>
<li><strong>Rent a home or room:</strong> search homes, flats and rooms by locality, budget and furnishing, with real photos.</li>
<li><strong>Find a PG or hostel:</strong> compare rent, food, rooms and rules before you visit.</li>
<li><strong>Find a roommate:</strong> match by budget, habits and study or work, and chat only after both of you agree.</li>
<li><strong>Property and plots:</strong> property dealers list plots, land, shops and buildings for sale or rent.</li>
<li><strong>List for free:</strong> owners, PG owners and dealers can post a listing in a few minutes.</li>
</ul>
<h2>Why people use RentMyGhar</h2>
<ul>
<li>No brokerage on rentals listed directly by owners.</li>
<li>Your phone number stays private. You chat inside the app or website and share your number only when you choose to.</li>
<li>Listings are checked by our team before they go live, and anyone can report a wrong listing.</li>
<li>Works in Hindi and English, on the website and in the Android app.</li>
</ul>
<h2>Where we work</h2>
<p>We have started in Lakhimpur Kheri, Uttar Pradesh, and plan to add more cities.</p>
<h2>Contact us</h2>
<p>For help, feedback or business enquiries, visit our <a href="/contact">Contact us</a> page.</p>
HTML,
            ],

            'terms' => [
                'Terms of use',
                'Terms of use – RentMyGhar',
                'The rules for using RentMyGhar: accounts, listings, roommates, payments, prohibited content and how disputes are handled.',
                <<<'HTML'
<p>These terms apply when you use the RentMyGhar website (rentmyghar.com) or the RentMyGhar Android app (together, "RentMyGhar", "we", "us"). By creating an account or using RentMyGhar you agree to these terms and to our <a href="/info/privacy">Privacy policy</a>. If you do not agree, please do not use RentMyGhar.</p>
<h2>1. What RentMyGhar is</h2>
<p>RentMyGhar is an online platform that connects people looking for a place to live with owners, PG and hostel owners, property dealers and possible roommates. We are not the owner, landlord, dealer or agent for any listing. Any rent agreement, sale, deposit or payment for a property is between you and the other person. We do not guarantee that a listing is available, accurate or suitable for you.</p>
<h2>2. Who can use it</h2>
<ul>
<li>You must be at least 18 years old and able to make a contract under Indian law.</li>
<li>You log in with your own mobile number using a one-time code. Keep your phone safe; you are responsible for activity on your account.</li>
<li>Give true information about yourself. One person should use one account.</li>
</ul>
<h2>3. Listings</h2>
<ul>
<li>Post only places you own or are allowed to rent or sell. Property dealers must have the owner's permission.</li>
<li>Photos, rent, price, deposit, location and details must be true and current. Mark a listing as rented or sold when it is no longer available.</li>
<li>Do not put phone numbers, links or payment details in photos, titles or descriptions. Contact happens through RentMyGhar.</li>
<li>We review listings and may edit their category, hide them, or remove them if they break these terms, look fake or get valid complaints.</li>
<li>You give us permission to show your listing text and photos on RentMyGhar and to use them to promote the listing.</li>
</ul>
<h2>4. Roommates and chat</h2>
<ul>
<li>A roommate request is only a request. Contact details are shared only after both people accept.</li>
<li>Be respectful. Harassment, abuse, spam, or asking for money in advance through chat is not allowed.</li>
<li>Meet in a safe place first and read our <a href="/info/safety">safety tips</a>.</li>
</ul>
<h2>5. Not allowed</h2>
<ul>
<li>Fake, duplicate or misleading listings, or asking for a "token" or deposit before a visit.</li>
<li>Discrimination, hate speech, or any illegal content.</li>
<li>Copying listings or data from RentMyGhar with bots or scrapers, or trying to break or overload the service.</li>
<li>Using someone else's number or account.</li>
</ul>
<h2>6. Paid features</h2>
<p>Basic search and listing are free. Some features, such as extra contact unlocks or premium and featured listings, may be paid. The price and what you get are shown before you pay. Payments are processed by our payment partner, and a plan starts only after the payment is confirmed by the partner. Refunds follow our <a href="/info/refund">Refund policy</a>.</p>
<h2>7. Suspension and closing your account</h2>
<p>We may hide content or suspend an account that breaks these terms or the law, or that puts other users at risk. You can delete your account at any time from the app settings or your profile on the website. Deleted accounts are removed after a short grace period, as explained in the Privacy policy.</p>
<h2>8. Limits on our responsibility</h2>
<p>RentMyGhar is provided "as is". We work to keep it accurate and available, but we are not responsible for the condition of any property, the conduct of any user, or any money paid directly between users. Always see the place, check the owner's documents and sign a written agreement before paying. To the extent the law allows, our total liability to you is limited to the amount you paid us in the last three months.</p>
<h2>9. Complaints and grievances</h2>
<p>To report a listing or user, use the Report option on the listing, roommate profile or chat message. For any other complaint, contact our grievance team through the <a href="/contact">Contact us</a> page. We acknowledge complaints within 24 hours and try to resolve them within 15 days.</p>
<h2>10. Law and disputes</h2>
<p>These terms are governed by the laws of India. Courts at Lakhimpur Kheri, Uttar Pradesh have jurisdiction over any dispute about RentMyGhar.</p>
<h2>11. Changes</h2>
<p>We may update these terms. The date at the top of this page shows the last change. If you keep using RentMyGhar after a change, the new terms apply.</p>
HTML,
            ],

            'privacy' => [
                'Privacy policy',
                'Privacy policy – RentMyGhar',
                'What information RentMyGhar collects, why, who can see it, how long it is kept, and how to delete your account.',
                <<<'HTML'
<p>This policy explains how RentMyGhar ("we", "us") handles your personal information on the rentmyghar.com website and the RentMyGhar Android app. We follow the Digital Personal Data Protection Act, 2023 and other Indian law.</p>
<h2>1. Information we collect</h2>
<ul>
<li><strong>Account:</strong> your mobile number (verified with a one-time code through Google Firebase), name, and the role you choose (tenant, owner, PG owner, property dealer or roommate).</li>
<li><strong>Profile:</strong> details you add, such as your city, budget, move-in date, and for roommate profiles your age range, gender, study or work, habits and a short introduction.</li>
<li><strong>Listings:</strong> property address, locality, map location, photos, rent or price and other details you enter.</li>
<li><strong>Messages and activity:</strong> chats, roommate requests, saved homes, search alerts, contact unlocks, reports and visit requests.</li>
<li><strong>Payments:</strong> if you buy a paid plan, our payment partner (Razorpay) processes the payment. We receive the payment status and reference, not your full card, UPI PIN or bank login.</li>
<li><strong>Device:</strong> the Android app sends a protected form of your phone's Android ID so that free limits (such as free listings) are counted per phone, not per SIM. We store only a keyed hash of it, not the ID itself. The app also stores a notification token so we can send you alerts.</li>
<li><strong>Technical data:</strong> IP address, browser or app version and error logs, used for security and to fix problems.</li>
</ul>
<h2>2. Why we use it</h2>
<ul>
<li>To create your account, log you in and keep it secure.</li>
<li>To show listings and profiles, match roommates, and let you chat.</li>
<li>To send notifications you ask for, such as new messages, request updates and new listings for your search.</li>
<li>To review listings, stop fraud and spam, and handle reports and complaints.</li>
<li>To process payments and keep invoices as the law requires.</li>
<li>To improve RentMyGhar using overall, non-personal usage numbers.</li>
</ul>
<h2>3. Who can see your information</h2>
<ul>
<li><strong>Your phone number is private.</strong> It is shown to another user only when you share it or allow it, for example after a contact unlock or an accepted roommate request.</li>
<li>Listing details and photos are public. Exact contact details are not.</li>
<li>Roommate profiles show only limited details until a request is accepted.</li>
<li>Our service providers process data for us: Google Firebase (login codes and notifications), Razorpay (payments), and our hosting provider. They may use it only to provide their service.</li>
<li>We may share information when required by law, a court or government authority, or to protect users from fraud or harm.</li>
<li><strong>We do not sell your personal information.</strong></li>
</ul>
<h2>4. How long we keep it</h2>
<p>We keep your information while your account is active. When you delete your account, your listings are hidden at once and your personal information is removed or anonymised after 30 days (you can log in during that time to cancel). Payment and invoice records are kept as long as tax law requires. Security logs are kept for a limited time.</p>
<h2>5. Your choices and rights</h2>
<ul>
<li>See and correct your details from your profile.</li>
<li>Turn app notifications off at any time in your phone's settings.</li>
<li>Delete your account yourself (in the app: Settings → Delete my account; on the website: your profile → Delete account), or ask us through the <a href="/contact">Contact us</a> page.</li>
<li>Ask what information we hold about you, or withdraw consent, by contacting us.</li>
</ul>
<h2>6. Security</h2>
<p>We use encrypted connections (HTTPS), store login tokens securely on your phone, and limit staff access to personal data. No system is fully secure, so please never share your login code with anyone. RentMyGhar staff will never ask for it.</p>
<h2>7. Children</h2>
<p>RentMyGhar is meant for people aged 18 and above. We do not knowingly collect information from children.</p>
<h2>8. Grievance officer</h2>
<p>For any privacy question or complaint, contact our grievance officer through the <a href="/contact">Contact us</a> page. We acknowledge complaints within 24 hours and try to resolve them within 15 days.</p>
<h2>9. Changes</h2>
<p>We may update this policy. The date at the top shows the last change. Important changes will also be shown in the app or on the website.</p>
HTML,
            ],

            'refund' => [
                'Cancellation and refund policy',
                'Cancellation and refund policy – RentMyGhar',
                'When RentMyGhar refunds payments for plans and paid listings, how to ask for a refund, and how long it takes.',
                <<<'HTML'
<p>This policy covers payments made to RentMyGhar for paid features, such as contact unlock plans and premium or featured listings. Rent, deposits, advance, token money or sale payments between tenants, owners and dealers are not paid to RentMyGhar and are not covered; please settle those directly with the other person.</p>
<h2>1. When you get a refund</h2>
<ul>
<li>Money was taken but the plan or feature was not activated on your account.</li>
<li>You were charged twice for the same purchase.</li>
<li>A paid listing was rejected by our review team before it went live.</li>
</ul>
<h2>2. When a refund is not given</h2>
<ul>
<li>The plan was activated and you have used it, for example contacts were unlocked or the listing was shown as premium or featured.</li>
<li>Your listing was removed for breaking our <a href="/info/terms">Terms of use</a>.</li>
<li>You changed your mind after the plan started.</li>
</ul>
<h2>3. Cancelling</h2>
<p>Plans are one-time purchases for a fixed period and do not renew on their own, so there is nothing to cancel. The plan simply ends on its end date.</p>
<h2>4. How to ask for a refund</h2>
<p>Contact us within 7 days of payment through the <a href="/contact">Contact us</a> page. Share your registered mobile number, the payment date and amount, and the payment reference if you have it. We reply within 2 working days.</p>
<h2>5. How long it takes</h2>
<p>Approved refunds are sent to the same account or card you paid from within 5 to 7 working days. Your bank may take a few more days to show it.</p>
HTML,
            ],

            'safety' => [
                'Safety tips',
                'Safety tips for renting a room, PG or flat – RentMyGhar',
                'How to rent safely: visit before paying, check documents, avoid token-money scams, and meet roommates safely.',
                <<<'HTML'
<p>Most people on RentMyGhar are genuine, but a few simple steps keep you safe while renting, buying or finding a roommate.</p>
<h2>Before you pay</h2>
<ul>
<li><strong>Never pay before you visit.</strong> Do not send a "token" or "booking amount" for a place you have not seen.</li>
<li>Check the owner's ID and a proof of ownership, such as an electricity bill or property tax receipt, in the owner's name.</li>
<li>Sign a written rent agreement that states the rent, deposit, notice period and what is included.</li>
<li>Pay rent and deposit by bank transfer or UPI to the owner's own name, and keep receipts.</li>
</ul>
<h2>Visiting a place</h2>
<ul>
<li>Visit in daylight and take a friend or family member along.</li>
<li>Check water, electricity, locks, and the road to the house at night.</li>
<li>For a PG or hostel, ask about food timings, rules, and who else lives there.</li>
</ul>
<h2>Buying a plot or property</h2>
<ul>
<li>Check the land records (khatauni), registry papers and approval of the layout before paying anything.</li>
<li>Take help from a lawyer and pay only through traceable bank payments.</li>
</ul>
<h2>Roommates</h2>
<ul>
<li>Chat on RentMyGhar first and share your number only after you are comfortable.</li>
<li>Meet the first time in a public place.</li>
<li>Agree on rent sharing, bills and house rules in writing.</li>
</ul>
<h2>Protect your account</h2>
<ul>
<li>Never share your login code (OTP) with anyone. RentMyGhar staff will never ask for it.</li>
<li>Be careful of anyone who pushes you to pay quickly or move the chat elsewhere.</li>
</ul>
<h2>Report a problem</h2>
<p>If a listing or person looks fake or unsafe, tap Report on the listing or profile, or tell us through the <a href="/contact">Contact us</a> page. In an emergency, call 112.</p>
HTML,
            ],
        ];
    }

    /** Hindi versions: [title, SEO title, SEO description, body]. */
    private function pagesHi(): array
    {
        return [
            'about' => [
                'RentMyGhar के बारे में',
                'RentMyGhar के बारे में – लखीमपुर खीरी में कमरे, पीजी, फ़्लैट और प्लॉट',
                'RentMyGhar लखीमपुर खीरी का अपना किराया प्लेटफ़ॉर्म है: कमरे, फ़्लैट, पीजी, हॉस्टल, रूममेट और प्लॉट, सीधे मालिकों से, बिना दलाली के।',
                <<<'HTML'
<p>RentMyGhar लखीमपुर खीरी में लोगों को रहने की जगह ढूँढने में, और मालिकों को अच्छे किरायेदार ढूँढने में मदद करता है। छात्र, नौकरी करने वाले और परिवार यहाँ कमरे, फ़्लैट, पीजी और हॉस्टल खोज सकते हैं, सही रूममेट ढूँढ सकते हैं, और लोकल डीलरों के प्लॉट व प्रॉपर्टी देख सकते हैं, सब एक ही जगह।</p>
<h2>RentMyGhar पर आप क्या कर सकते हैं</h2>
<ul>
<li><strong>घर या कमरा किराये पर लें:</strong> इलाका, बजट और फ़र्निशिंग के हिसाब से घर, फ़्लैट और कमरे खोजें, असली फ़ोटो के साथ।</li>
<li><strong>पीजी या हॉस्टल ढूँढें:</strong> जाने से पहले किराया, खाना, कमरे और नियम आपस में मिलाकर देखें।</li>
<li><strong>रूममेट ढूँढें:</strong> बजट, आदतों और पढ़ाई या काम के हिसाब से मिलान करें, और दोनों के राज़ी होने के बाद ही चैट करें।</li>
<li><strong>प्रॉपर्टी और प्लॉट:</strong> प्रॉपर्टी डीलर प्लॉट, ज़मीन, दुकानें और मकान बिक्री या किराये के लिए डालते हैं।</li>
<li><strong>मुफ़्त लिस्टिंग:</strong> मालिक, पीजी मालिक और डीलर कुछ ही मिनट में लिस्टिंग डाल सकते हैं।</li>
</ul>
<h2>लोग RentMyGhar क्यों चुनते हैं</h2>
<ul>
<li>मालिकों की सीधी डाली गई किराये की लिस्टिंग पर कोई दलाली नहीं।</li>
<li>आपका फ़ोन नंबर प्राइवेट रहता है। बात ऐप या वेबसाइट की चैट में होती है, और नंबर आप तभी देते हैं जब आप चाहें।</li>
<li>हर लिस्टिंग लाइव होने से पहले हमारी टीम जाँचती है, और कोई भी गलत लिस्टिंग की शिकायत कर सकता है।</li>
<li>वेबसाइट और एंड्रॉइड ऐप, दोनों हिंदी और अंग्रेज़ी में।</li>
</ul>
<h2>हम कहाँ हैं</h2>
<p>हमने लखीमपुर खीरी, उत्तर प्रदेश से शुरुआत की है और आगे और शहर जोड़ेंगे।</p>
<h2>संपर्क करें</h2>
<p>मदद, सुझाव या व्यापार से जुड़े सवालों के लिए हमारा <a href="/contact">संपर्क करें</a> पेज देखें।</p>
HTML,
            ],

            'terms' => [
                'उपयोग की शर्तें',
                'उपयोग की शर्तें – RentMyGhar',
                'RentMyGhar इस्तेमाल करने के नियम: खाता, लिस्टिंग, रूममेट, भुगतान, मना की गई चीज़ें और विवाद का निपटारा।',
                <<<'HTML'
<p>ये शर्तें RentMyGhar वेबसाइट (rentmyghar.com) और RentMyGhar एंड्रॉइड ऐप (दोनों मिलाकर "RentMyGhar", "हम") के इस्तेमाल पर लागू होती हैं। खाता बनाकर या RentMyGhar इस्तेमाल करके आप इन शर्तों और हमारी <a href="/info/privacy">गोपनीयता नीति</a> को मानते हैं। अगर आप सहमत नहीं हैं, तो कृपया RentMyGhar इस्तेमाल न करें।</p>
<h2>1. RentMyGhar क्या है</h2>
<p>RentMyGhar एक ऑनलाइन प्लेटफ़ॉर्म है जो रहने की जगह ढूँढने वालों को मालिकों, पीजी और हॉस्टल मालिकों, प्रॉपर्टी डीलरों और संभावित रूममेट से जोड़ता है। हम किसी भी लिस्टिंग के मालिक, मकान मालिक, डीलर या एजेंट नहीं हैं। किसी प्रॉपर्टी का किराया एग्रीमेंट, बिक्री, जमा राशि या भुगतान आपके और दूसरे व्यक्ति के बीच होता है। हम यह गारंटी नहीं देते कि कोई लिस्टिंग उपलब्ध, सही या आपके लिए उपयुक्त है।</p>
<h2>2. कौन इस्तेमाल कर सकता है</h2>
<ul>
<li>आपकी उम्र कम से कम 18 साल होनी चाहिए और आप भारतीय कानून के तहत अनुबंध करने में सक्षम हों।</li>
<li>आप अपने ही मोबाइल नंबर और एक बार के कोड (OTP) से लॉग इन करते हैं। अपना फ़ोन सुरक्षित रखें; आपके खाते की हर गतिविधि की ज़िम्मेदारी आपकी है।</li>
<li>अपने बारे में सही जानकारी दें। एक व्यक्ति एक ही खाता इस्तेमाल करे।</li>
</ul>
<h2>3. लिस्टिंग</h2>
<ul>
<li>सिर्फ़ वही जगह डालें जिसके आप मालिक हैं या जिसे किराये पर देने या बेचने का आपको अधिकार है। प्रॉपर्टी डीलर के पास मालिक की अनुमति होनी चाहिए।</li>
<li>फ़ोटो, किराया, कीमत, जमा राशि, जगह और जानकारी सही और ताज़ा होनी चाहिए। जगह किराये पर चली जाए या बिक जाए तो लिस्टिंग में यह बदल दें।</li>
<li>फ़ोटो, टाइटल या विवरण में फ़ोन नंबर, लिंक या भुगतान की जानकारी न डालें। संपर्क RentMyGhar के ज़रिये ही होता है।</li>
<li>हम लिस्टिंग की जाँच करते हैं, और नियम तोड़ने, नकली लगने या सही शिकायत मिलने पर उसकी श्रेणी बदल सकते हैं, उसे छिपा या हटा सकते हैं।</li>
<li>आप हमें अपनी लिस्टिंग का टेक्स्ट और फ़ोटो RentMyGhar पर दिखाने और लिस्टिंग के प्रचार में इस्तेमाल करने की अनुमति देते हैं।</li>
</ul>
<h2>4. रूममेट और चैट</h2>
<ul>
<li>रूममेट रिक्वेस्ट सिर्फ़ एक अनुरोध है। संपर्क जानकारी दोनों के स्वीकार करने के बाद ही साझा होती है।</li>
<li>सम्मान से बात करें। परेशान करना, गाली-गलौज, स्पैम, या चैट में पहले से पैसे माँगना मना है।</li>
<li>पहली बार किसी सुरक्षित जगह पर मिलें और हमारी <a href="/info/safety">सुरक्षा सलाह</a> पढ़ें।</li>
</ul>
<h2>5. क्या मना है</h2>
<ul>
<li>नकली, दोहराई गई या गुमराह करने वाली लिस्टिंग, या जगह दिखाने से पहले "टोकन" या एडवांस माँगना।</li>
<li>भेदभाव, नफ़रत फैलाने वाली बातें, या कोई भी गैरकानूनी सामग्री।</li>
<li>बॉट या स्क्रेपर से RentMyGhar की लिस्टिंग या डेटा कॉपी करना, या सेवा को बिगाड़ने या उस पर ज़्यादा बोझ डालने की कोशिश करना।</li>
<li>किसी और का नंबर या खाता इस्तेमाल करना।</li>
</ul>
<h2>6. पेड सुविधाएँ</h2>
<p>खोजना और लिस्टिंग डालना मुफ़्त है। कुछ सुविधाएँ, जैसे अतिरिक्त संपर्क खोलना या प्रीमियम और फ़ीचर्ड लिस्टिंग, पेड हो सकती हैं। भुगतान से पहले कीमत और मिलने वाली सुविधा दिखाई जाती है। भुगतान हमारे पेमेंट पार्टनर के ज़रिये होता है, और प्लान तभी शुरू होता है जब पार्टनर भुगतान पक्का कर दे। पैसे वापसी हमारी <a href="/info/refund">रिफ़ंड नीति</a> के अनुसार होती है।</p>
<h2>7. खाता रोकना और बंद करना</h2>
<p>जो खाता इन शर्तों या कानून को तोड़े, या दूसरे यूज़र के लिए ख़तरा बने, उसकी सामग्री हम छिपा सकते हैं या खाता निलंबित कर सकते हैं। आप कभी भी ऐप की सेटिंग्स या वेबसाइट पर अपनी प्रोफ़ाइल से अपना खाता हटा सकते हैं। हटाया गया खाता थोड़े समय बाद पूरी तरह मिटा दिया जाता है, जैसा गोपनीयता नीति में बताया गया है।</p>
<h2>8. हमारी ज़िम्मेदारी की सीमा</h2>
<p>RentMyGhar "जैसा है" के आधार पर दिया जाता है। हम इसे सही और चालू रखने की पूरी कोशिश करते हैं, लेकिन किसी प्रॉपर्टी की हालत, किसी यूज़र के व्यवहार, या यूज़र के बीच सीधे दिए गए पैसे के लिए हम ज़िम्मेदार नहीं हैं। पैसे देने से पहले हमेशा जगह देखें, मालिक के कागज़ जाँचें और लिखित एग्रीमेंट करें। कानून जहाँ तक अनुमति देता है, आपके प्रति हमारी कुल ज़िम्मेदारी पिछले तीन महीनों में आपके द्वारा हमें दी गई राशि तक सीमित है।</p>
<h2>9. शिकायत और समाधान</h2>
<p>किसी लिस्टिंग या यूज़र की शिकायत के लिए लिस्टिंग, रूममेट प्रोफ़ाइल या चैट संदेश पर "रिपोर्ट" का विकल्प इस्तेमाल करें। किसी और शिकायत के लिए <a href="/contact">संपर्क करें</a> पेज से हमारी शिकायत टीम से बात करें। हम 24 घंटे में शिकायत मिलने की पुष्टि करते हैं और 15 दिन में उसे सुलझाने की कोशिश करते हैं।</p>
<h2>10. कानून और विवाद</h2>
<p>ये शर्तें भारत के कानूनों के तहत हैं। RentMyGhar से जुड़े किसी भी विवाद पर लखीमपुर खीरी, उत्तर प्रदेश की अदालतों का अधिकार क्षेत्र होगा।</p>
<h2>11. बदलाव</h2>
<p>हम इन शर्तों को बदल सकते हैं। इस पेज पर ऊपर दी गई तारीख़ आख़िरी बदलाव की है। बदलाव के बाद भी RentMyGhar इस्तेमाल करते रहने पर नई शर्तें लागू होंगी।</p>
HTML,
            ],

            'privacy' => [
                'गोपनीयता नीति',
                'गोपनीयता नीति – RentMyGhar',
                'RentMyGhar कौन सी जानकारी लेता है, क्यों, किसे दिखती है, कितने समय रखी जाती है, और अपना खाता कैसे हटाएँ।',
                <<<'HTML'
<p>यह नीति बताती है कि RentMyGhar ("हम") rentmyghar.com वेबसाइट और RentMyGhar एंड्रॉइड ऐप पर आपकी निजी जानकारी कैसे संभालता है। हम डिजिटल व्यक्तिगत डेटा संरक्षण अधिनियम, 2023 और भारत के अन्य कानूनों का पालन करते हैं।</p>
<h2>1. हम कौन सी जानकारी लेते हैं</h2>
<ul>
<li><strong>खाता:</strong> आपका मोबाइल नंबर (Google Firebase के ज़रिये एक बार के कोड से सत्यापित), नाम, और आपकी चुनी भूमिका (किरायेदार, मालिक, पीजी मालिक, प्रॉपर्टी डीलर या रूममेट)।</li>
<li><strong>प्रोफ़ाइल:</strong> आपकी डाली गई जानकारी, जैसे शहर, बजट, शिफ़्ट होने की तारीख़, और रूममेट प्रोफ़ाइल में उम्र, लिंग, पढ़ाई या काम, आदतें और छोटा परिचय।</li>
<li><strong>लिस्टिंग:</strong> प्रॉपर्टी का पता, इलाका, नक्शे पर जगह, फ़ोटो, किराया या कीमत और आपकी भरी हुई बाकी जानकारी।</li>
<li><strong>संदेश और गतिविधि:</strong> चैट, रूममेट रिक्वेस्ट, सेव किए घर, खोज अलर्ट, खोले गए संपर्क, शिकायतें और विज़िट अनुरोध।</li>
<li><strong>भुगतान:</strong> पेड प्लान लेने पर भुगतान हमारा पेमेंट पार्टनर (Razorpay) करता है। हमें सिर्फ़ भुगतान की स्थिति और रेफ़रेंस मिलता है, आपका पूरा कार्ड नंबर, UPI पिन या बैंक लॉगिन नहीं।</li>
<li><strong>डिवाइस:</strong> एंड्रॉइड ऐप आपके फ़ोन के Android ID का सुरक्षित रूप भेजता है, ताकि मुफ़्त सीमाएँ (जैसे मुफ़्त लिस्टिंग) सिम के बजाय फ़ोन के हिसाब से गिनी जाएँ। हम ID ख़ुद नहीं, सिर्फ़ उसका एन्क्रिप्टेड रूप (keyed hash) रखते हैं। सूचनाएँ भेजने के लिए ऐप एक नोटिफ़िकेशन टोकन भी रखता है।</li>
<li><strong>तकनीकी जानकारी:</strong> IP पता, ब्राउज़र या ऐप का वर्ज़न और एरर लॉग, जो सुरक्षा और गड़बड़ी ठीक करने के लिए इस्तेमाल होते हैं।</li>
</ul>
<h2>2. हम इसका इस्तेमाल क्यों करते हैं</h2>
<ul>
<li>आपका खाता बनाने, लॉग इन कराने और उसे सुरक्षित रखने के लिए।</li>
<li>लिस्टिंग और प्रोफ़ाइल दिखाने, रूममेट मिलाने और चैट कराने के लिए।</li>
<li>आपकी चाही गई सूचनाएँ भेजने के लिए, जैसे नए संदेश, रिक्वेस्ट की स्थिति और आपकी खोज से मिलती नई लिस्टिंग।</li>
<li>लिस्टिंग की जाँच करने, धोखाधड़ी और स्पैम रोकने, और शिकायतें निपटाने के लिए।</li>
<li>भुगतान करने और कानून के अनुसार इनवॉइस रखने के लिए।</li>
<li>कुल मिलाकर, बिना किसी की पहचान वाले इस्तेमाल के आँकड़ों से RentMyGhar को बेहतर बनाने के लिए।</li>
</ul>
<h2>3. आपकी जानकारी कौन देख सकता है</h2>
<ul>
<li><strong>आपका फ़ोन नंबर प्राइवेट है।</strong> यह किसी दूसरे यूज़र को तभी दिखता है जब आप ख़ुद साझा करें या अनुमति दें, जैसे संपर्क खोलने या रूममेट रिक्वेस्ट मंज़ूर होने के बाद।</li>
<li>लिस्टिंग की जानकारी और फ़ोटो सबको दिखते हैं, संपर्क की पूरी जानकारी नहीं।</li>
<li>रिक्वेस्ट मंज़ूर होने तक रूममेट प्रोफ़ाइल की सीमित जानकारी ही दिखती है।</li>
<li>हमारे सेवा देने वाले साथी हमारे लिए डेटा संभालते हैं: Google Firebase (लॉगिन कोड और सूचनाएँ), Razorpay (भुगतान) और हमारा होस्टिंग प्रदाता। वे इसे सिर्फ़ अपनी सेवा देने के लिए इस्तेमाल कर सकते हैं।</li>
<li>कानून, अदालत या सरकारी संस्था के कहने पर, या यूज़र को धोखाधड़ी या नुकसान से बचाने के लिए, हम जानकारी साझा कर सकते हैं।</li>
<li><strong>हम आपकी निजी जानकारी नहीं बेचते।</strong></li>
</ul>
<h2>4. हम जानकारी कितने समय रखते हैं</h2>
<p>जब तक आपका खाता चालू है, हम आपकी जानकारी रखते हैं। खाता हटाने पर आपकी लिस्टिंग तुरंत छिप जाती हैं और 30 दिन बाद आपकी निजी जानकारी मिटा दी जाती है या पहचान-रहित कर दी जाती है (इस बीच लॉग इन करके आप इसे रद्द कर सकते हैं)। भुगतान और इनवॉइस का रिकॉर्ड टैक्स कानून के अनुसार ज़रूरी समय तक रखा जाता है। सुरक्षा लॉग सीमित समय तक रखे जाते हैं।</p>
<h2>5. आपके विकल्प और अधिकार</h2>
<ul>
<li>अपनी प्रोफ़ाइल से अपनी जानकारी देखें और सुधारें।</li>
<li>ऐप की सूचनाएँ कभी भी अपने फ़ोन की सेटिंग्स से बंद करें।</li>
<li>अपना खाता ख़ुद हटाएँ (ऐप में: प्रोफ़ाइल → सेटिंग्स और प्राइवेसी → मेरा खाता हटाएँ; वेबसाइट पर: प्रोफ़ाइल → खाता हटाएँ), या <a href="/contact">संपर्क करें</a> पेज से हमसे कहें।</li>
<li>हमसे संपर्क करके पूछें कि हमारे पास आपकी कौन सी जानकारी है, या अपनी सहमति वापस लें।</li>
</ul>
<h2>6. सुरक्षा</h2>
<p>हम एन्क्रिप्टेड कनेक्शन (HTTPS) इस्तेमाल करते हैं, लॉगिन टोकन आपके फ़ोन में सुरक्षित रखते हैं, और कर्मचारियों की निजी डेटा तक पहुँच सीमित रखते हैं। कोई भी सिस्टम पूरी तरह सुरक्षित नहीं होता, इसलिए अपना लॉगिन कोड कभी किसी को न बताएँ। RentMyGhar का कोई कर्मचारी इसे कभी नहीं माँगेगा।</p>
<h2>7. बच्चे</h2>
<p>RentMyGhar 18 साल और उससे ऊपर के लोगों के लिए है। हम जानबूझकर बच्चों की जानकारी नहीं लेते।</p>
<h2>8. शिकायत अधिकारी</h2>
<p>गोपनीयता से जुड़े किसी भी सवाल या शिकायत के लिए <a href="/contact">संपर्क करें</a> पेज से हमारे शिकायत अधिकारी से संपर्क करें। हम 24 घंटे में शिकायत मिलने की पुष्टि करते हैं और 15 दिन में उसे सुलझाने की कोशिश करते हैं।</p>
<h2>9. बदलाव</h2>
<p>हम इस नीति को बदल सकते हैं। ऊपर दी गई तारीख़ आख़िरी बदलाव की है। ज़रूरी बदलाव ऐप या वेबसाइट पर भी दिखाए जाएँगे।</p>
HTML,
            ],

            'refund' => [
                'रद्द करने और पैसे वापसी (रिफ़ंड) की नीति',
                'रिफ़ंड नीति – RentMyGhar',
                'RentMyGhar प्लान और पेड लिस्टिंग का पैसा कब वापस करता है, रिफ़ंड कैसे माँगें और इसमें कितना समय लगता है।',
                <<<'HTML'
<p>यह नीति RentMyGhar को पेड सुविधाओं के लिए किए गए भुगतान पर लागू होती है, जैसे संपर्क प्लान और प्रीमियम या फ़ीचर्ड लिस्टिंग। किरायेदार, मालिक और डीलर के बीच दिया गया किराया, जमा राशि, एडवांस, टोकन मनी या बिक्री का पैसा RentMyGhar को नहीं दिया जाता, इसलिए वह इस नीति में शामिल नहीं है; उसे सीधे दूसरे व्यक्ति के साथ निपटाएँ।</p>
<h2>1. पैसा कब वापस मिलेगा</h2>
<ul>
<li>पैसा कट गया लेकिन आपके खाते पर प्लान या सुविधा चालू नहीं हुई।</li>
<li>एक ही ख़रीद के लिए दो बार पैसा कट गया।</li>
<li>पेड लिस्टिंग लाइव होने से पहले ही हमारी जाँच टीम ने उसे अस्वीकार कर दिया।</li>
</ul>
<h2>2. पैसा कब वापस नहीं मिलेगा</h2>
<ul>
<li>प्लान चालू हो गया और आपने उसका इस्तेमाल किया, जैसे संपर्क खोले गए या लिस्टिंग प्रीमियम या फ़ीचर्ड के रूप में दिखी।</li>
<li>हमारी <a href="/info/terms">उपयोग की शर्तें</a> तोड़ने के कारण आपकी लिस्टिंग हटाई गई।</li>
<li>प्लान शुरू होने के बाद आपने अपना मन बदल लिया।</li>
</ul>
<h2>3. रद्द करना</h2>
<p>प्लान एक तय समय के लिए एक बार की ख़रीद होते हैं और अपने-आप रिन्यू नहीं होते, इसलिए कुछ रद्द करने की ज़रूरत नहीं है। प्लान अपनी आख़िरी तारीख़ पर अपने-आप ख़त्म हो जाता है।</p>
<h2>4. रिफ़ंड कैसे माँगें</h2>
<p>भुगतान के 7 दिन के अंदर <a href="/contact">संपर्क करें</a> पेज से हमें बताएँ। अपना रजिस्टर्ड मोबाइल नंबर, भुगतान की तारीख़ और राशि, और अगर हो तो भुगतान का रेफ़रेंस नंबर भेजें। हम 2 कामकाजी दिनों में जवाब देते हैं।</p>
<h2>5. कितना समय लगता है</h2>
<p>मंज़ूर रिफ़ंड 5 से 7 कामकाजी दिनों में उसी खाते या कार्ड में भेजा जाता है जिससे आपने भुगतान किया था। आपके बैंक को इसे दिखाने में कुछ दिन और लग सकते हैं।</p>
HTML,
            ],

            'safety' => [
                'सुरक्षा सलाह',
                'कमरा, पीजी या फ़्लैट किराये पर लेते समय सुरक्षा सलाह – RentMyGhar',
                'सुरक्षित तरीके से किराये पर लें: पैसे देने से पहले जगह देखें, कागज़ जाँचें, टोकन मनी के धोखे से बचें, और रूममेट से सुरक्षित मिलें।',
                <<<'HTML'
<p>RentMyGhar पर ज़्यादातर लोग सच्चे हैं, लेकिन कुछ आसान कदम किराये पर लेते, ख़रीदते या रूममेट ढूँढते समय आपको सुरक्षित रखते हैं।</p>
<h2>पैसे देने से पहले</h2>
<ul>
<li><strong>जगह देखे बिना कभी पैसे न दें।</strong> बिना देखी जगह के लिए "टोकन" या "बुकिंग अमाउंट" न भेजें।</li>
<li>मालिक का पहचान पत्र और मालिकाना हक़ का सबूत देखें, जैसे मालिक के नाम का बिजली बिल या हाउस टैक्स की रसीद।</li>
<li>लिखित किराया एग्रीमेंट करें जिसमें किराया, जमा राशि, नोटिस पीरियड और शामिल सुविधाएँ लिखी हों।</li>
<li>किराया और जमा राशि बैंक ट्रांसफ़र या UPI से मालिक के अपने नाम पर ही दें, और रसीद रखें।</li>
</ul>
<h2>जगह देखने जाते समय</h2>
<ul>
<li>दिन के उजाले में जाएँ और किसी दोस्त या परिवार वाले को साथ ले जाएँ।</li>
<li>पानी, बिजली, ताले, और रात में घर तक के रास्ते की हालत जाँचें।</li>
<li>पीजी या हॉस्टल में खाने का समय, नियम और वहाँ और कौन रहता है, यह पूछें।</li>
</ul>
<h2>प्लॉट या प्रॉपर्टी ख़रीदते समय</h2>
<ul>
<li>कोई भी पैसा देने से पहले ज़मीन के रिकॉर्ड (खतौनी), रजिस्ट्री के कागज़ और लेआउट की मंज़ूरी जाँचें।</li>
<li>वकील की मदद लें और भुगतान सिर्फ़ ऐसे बैंक माध्यम से करें जिसका रिकॉर्ड रहे।</li>
</ul>
<h2>रूममेट</h2>
<ul>
<li>पहले RentMyGhar पर चैट करें और भरोसा होने पर ही अपना नंबर दें।</li>
<li>पहली मुलाक़ात किसी सार्वजनिक जगह पर करें।</li>
<li>किराये का बँटवारा, बिल और घर के नियम लिखित में तय करें।</li>
</ul>
<h2>अपना खाता सुरक्षित रखें</h2>
<ul>
<li>अपना लॉगिन कोड (OTP) कभी किसी को न बताएँ। RentMyGhar का कोई कर्मचारी इसे कभी नहीं माँगेगा।</li>
<li>जो जल्दी पैसे देने का दबाव डाले या चैट कहीं और ले जाने को कहे, उससे सावधान रहें।</li>
</ul>
<h2>शिकायत करें</h2>
<p>अगर कोई लिस्टिंग या व्यक्ति नकली या असुरक्षित लगे, तो लिस्टिंग या प्रोफ़ाइल पर "रिपोर्ट" दबाएँ, या <a href="/contact">संपर्क करें</a> पेज से हमें बताएँ। आपात स्थिति में 112 पर कॉल करें।</p>
HTML,
            ],
        ];
    }
}
