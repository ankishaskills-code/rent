<?php

namespace Database\Seeders;

use App\Models\Page;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

/**
 * Starting text for the legal and help pages (About, Terms, Privacy, Refund, Safety).
 * Only adds a page that does not exist yet, so edits made in the admin panel are never overwritten.
 */
class PageSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->pages() as $slug => [$title, $metaTitle, $metaDescription, $body]) {
            if (Page::where('slug', $slug)->exists()) {
                continue;
            }
            Page::create([
                'slug' => $slug, 'title' => $title, 'body' => trim($body), 'is_published' => true,
                'meta_title' => $metaTitle, 'meta_description' => $metaDescription,
            ]);
            Cache::forget("page.{$slug}");
        }
    }

    private static function hindi(string $text): string
    {
        return '<p lang="hi"><strong>सरल शब्दों में:</strong> '.$text.'</p>';
    }

    /** @return array<string, array{string, string, string, string}> */
    private function pages(): array
    {
        return [
            'about' => [
                'About RentMyGhar',
                'About RentMyGhar – Rooms, PGs, flats and plots in Lakhimpur Kheri',
                'RentMyGhar is a local rental marketplace for Lakhimpur Kheri: rooms, flats, PGs, hostels, roommates and plots, straight from owners with no brokerage.',
                self::hindi('RentMyGhar लखीमपुर खीरी का अपना किराया प्लेटफ़ॉर्म है। यहाँ कमरे, फ़्लैट, पीजी, हॉस्टल, रूममेट और प्लॉट सीधे मालिकों से मिलते हैं, बिना ब्रोकरेज के।').<<<'HTML'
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
                self::hindi('RentMyGhar सिर्फ़ किरायेदार, मालिक और डीलर को आपस में मिलाने का प्लेटफ़ॉर्म है। सही जानकारी डालें, किसी को धोखा न दें, और पैसे देने से पहले घर ख़ुद देख लें। नियम तोड़ने पर अकाउंट बंद किया जा सकता है।').<<<'HTML'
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
                self::hindi('हम आपका मोबाइल नंबर, प्रोफ़ाइल और लिस्टिंग की जानकारी सिर्फ़ सेवा चलाने के लिए रखते हैं। आपका नंबर दूसरों को तभी दिखता है जब आप ख़ुद अनुमति दें। हम आपकी जानकारी बेचते नहीं हैं। अकाउंट प्रोफ़ाइल से कभी भी डिलीट कर सकते हैं।').<<<'HTML'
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
                self::hindi('ऐप या वेबसाइट पर ख़रीदे गए प्लान का पैसा तभी वापस होगा जब पैसा कटा पर प्लान चालू नहीं हुआ, या दो बार पैसा कट गया। 7 दिन में शिकायत करें, पैसा 5–7 कामकाजी दिनों में उसी खाते में वापस आएगा। मकान मालिक को दिया किराया या एडवांस हमारे ज़रिये नहीं जाता।').<<<'HTML'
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
                self::hindi('घर देखे बिना कभी पैसा न भेजें। मालिक का पहचान पत्र और बिजली बिल देखें, लिखित एग्रीमेंट बनवाएँ, और OTP किसी को न बताएँ। कुछ गलत लगे तो Report बटन दबाएँ।').<<<'HTML'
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
}
