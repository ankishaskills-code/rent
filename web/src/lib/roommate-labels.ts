// Roommate profile choices with English + Hindi labels. Keep in sync with mobile/lib/core/roommate_labels.dart.
type Opt = [value: string, en: string, hi: string];

export const MOVE_IN: Opt[] = [
  ["now", "Right away", "तुरंत"],
  ["15_days", "Within 15 days", "15 दिन में"],
  ["next_month", "Next month", "अगले महीने"],
  ["2_3_months", "In 2–3 months", "2–3 महीने में"],
  ["flexible", "Not fixed yet", "अभी तय नहीं"],
];

export const QUALIFICATIONS: Opt[] = [
  ["10th", "10th", "10वीं"],
  ["12th", "12th", "12वीं"],
  ["diploma", "Diploma", "डिप्लोमा"],
  ["iti", "ITI", "आईटीआई"],
  ["graduate", "Graduate (BA, BSc, BCom…)", "स्नातक (BA, BSc, BCom…)"],
  ["post_graduate", "Post graduate (MA, MSc, MBA…)", "परास्नातक (MA, MSc, MBA…)"],
  ["professional", "Professional (B.Tech, MBBS, LLB…)", "प्रोफ़ेशनल (B.Tech, MBBS, LLB…)"],
  ["other", "Other", "अन्य"],
];

export const ACTIVITIES: Opt[] = [
  ["studying", "Studying in college", "कॉलेज में पढ़ाई"],
  ["preparing", "Preparing for a competitive exam", "प्रतियोगी परीक्षा की तैयारी"],
  ["working", "Working (job / business)", "नौकरी / व्यवसाय"],
  ["job_seeking", "Looking for a job", "नौकरी की तलाश"],
];

export const EXAMS: Opt[] = [
  ["ssc", "SSC", "एसएससी"],
  ["upsc", "UPSC", "यूपीएससी"],
  ["state_pcs", "State PCS", "राज्य पीसीएस"],
  ["up_police", "UP Police", "यूपी पुलिस"],
  ["railway", "Railway", "रेलवे"],
  ["bank", "Bank", "बैंक"],
  ["neet", "NEET", "नीट"],
  ["jee", "JEE", "जेईई"],
  ["tet", "TET / CTET", "टीईटी / सीटीईटी"],
  ["army", "Army / Agniveer", "सेना / अग्निवीर"],
  ["other", "Other", "अन्य"],
];

export const STUDY_HOURS: Opt[] = [
  ["morning", "Morning", "सुबह"],
  ["day", "Daytime", "दिन में"],
  ["night", "Night", "रात में"],
];

export const LANGUAGES: Opt[] = [
  ["hindi", "Hindi", "हिंदी"],
  ["awadhi", "Awadhi", "अवधी"],
  ["english", "English", "अंग्रेज़ी"],
  ["urdu", "Urdu", "उर्दू"],
  ["bhojpuri", "Bhojpuri", "भोजपुरी"],
  ["punjabi", "Punjabi", "पंजाबी"],
  ["bengali", "Bengali", "बंगाली"],
];

export const STATES = ["Uttar Pradesh", "Uttarakhand", "Bihar", "Madhya Pradesh", "Delhi", "Haryana", "Rajasthan", "Punjab", "Jharkhand", "West Bengal"];
export const DISTRICTS = ["Lakhimpur Kheri", "Sitapur", "Hardoi", "Shahjahanpur", "Bahraich", "Pilibhit", "Lucknow", "Bareilly", "Barabanki", "Gonda",
  "Unnao", "Shravasti", "Balrampur", "Farrukhabad", "Budaun", "Kannauj", "Raebareli", "Ayodhya"];

export function label(list: Opt[], v: string | null | undefined, hi: boolean): string {
  const o = list.find((x) => x[0] === v);
  return o ? (hi ? o[2] : o[1]) : v ?? "";
}

/** Hindi for the match reasons the server writes in English. */
const REASONS_HI: [RegExp, string][] = [
  [/^Budgets overlap \((.+)\)$/, "बजट मेल खाता है ($1)"],
  [/^Budgets are close but don't overlap$/, "बजट क़रीब है पर मेल नहीं खाता"],
  [/^Budgets are far apart$/, "बजट में बहुत फ़र्क़ है"],
  [/^Open to any locality$/, "कोई भी मोहल्ला चलेगा"],
  [/^Both prefer (.+)$/, "दोनों को $1 पसंद है"],
  [/^Different preferred localities$/, "पसंदीदा मोहल्ले अलग हैं"],
  [/^Flexible on move-in time$/, "शिफ़्ट होने का समय तय नहीं, लचीला है"],
  [/^Move-in dates match$/, "शिफ़्ट होने का समय मेल खाता है"],
  [/^Move-in dates within a month$/, "शिफ़्ट होने का समय एक महीने के अंदर"],
  [/^Move-in dates are (\d+) months apart$/, "शिफ़्ट होने के समय में $1 महीने का फ़र्क़"],
  [/^One prefers a private room, the other is fine sharing$/, "एक को अलग कमरा चाहिए, दूसरे को साझा चलेगा"],
  [/^Both vegetarian$/, "दोनों शाकाहारी"],
  [/^Different food habits$/, "खान-पान अलग है"],
  [/^Both non-smokers$/, "दोनों धूम्रपान नहीं करते"],
  [/^Smoking habits differ$/, "धूम्रपान की आदत अलग है"],
  [/^Similar sleep schedule$/, "सोने का समय मिलता-जुलता है"],
  [/^Different sleep schedules$/, "सोने का समय अलग है"],
  [/^Different cleanliness standards$/, "साफ़-सफ़ाई की आदत अलग है"],
  [/^Both preparing for (.+)$/, "दोनों $1 की तैयारी कर रहे हैं"],
];
export function reasonText(r: string, hi: boolean): string {
  if (!hi) return r;
  for (const [re, h] of REASONS_HI) if (re.test(r)) return r.replace(re, h);
  return r;
}
