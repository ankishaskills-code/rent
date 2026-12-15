// Roommate profile choices (value, English, Hindi). Generated from web/src/lib/roommate-labels.ts; keep in sync.

const rmMoveIn = [
  ('now', 'Right away', 'तुरंत'),
  ('15_days', 'Within 15 days', '15 दिन में'),
  ('next_month', 'Next month', 'अगले महीने'),
  ('2_3_months', 'In 2–3 months', '2–3 महीने में'),
  ('flexible', 'Not fixed yet', 'अभी तय नहीं'),
];

const rmQualifications = [
  ('10th', '10th', '10वीं'),
  ('12th', '12th', '12वीं'),
  ('diploma', 'Diploma', 'डिप्लोमा'),
  ('iti', 'ITI', 'आईटीआई'),
  ('graduate', 'Graduate (BA, BSc, BCom…)', 'स्नातक (BA, BSc, BCom…)'),
  ('post_graduate', 'Post graduate (MA, MSc, MBA…)', 'परास्नातक (MA, MSc, MBA…)'),
  ('professional', 'Professional (B.Tech, MBBS, LLB…)', 'प्रोफ़ेशनल (B.Tech, MBBS, LLB…)'),
  ('other', 'Other', 'अन्य'),
];

const rmActivities = [
  ('studying', 'Studying in college', 'कॉलेज में पढ़ाई'),
  ('preparing', 'Preparing for a competitive exam', 'प्रतियोगी परीक्षा की तैयारी'),
  ('working', 'Working (job / business)', 'नौकरी / व्यवसाय'),
  ('job_seeking', 'Looking for a job', 'नौकरी की तलाश'),
];

const rmExams = [
  ('ssc', 'SSC', 'एसएससी'),
  ('upsc', 'UPSC', 'यूपीएससी'),
  ('state_pcs', 'State PCS', 'राज्य पीसीएस'),
  ('up_police', 'UP Police', 'यूपी पुलिस'),
  ('railway', 'Railway', 'रेलवे'),
  ('bank', 'Bank', 'बैंक'),
  ('neet', 'NEET', 'नीट'),
  ('jee', 'JEE', 'जेईई'),
  ('tet', 'TET / CTET', 'टीईटी / सीटीईटी'),
  ('army', 'Army / Agniveer', 'सेना / अग्निवीर'),
  ('other', 'Other', 'अन्य'),
];

const rmStudyHours = [
  ('morning', 'Morning', 'सुबह'),
  ('day', 'Daytime', 'दिन में'),
  ('night', 'Night', 'रात में'),
];

const rmLanguages = [
  ('hindi', 'Hindi', 'हिंदी'),
  ('awadhi', 'Awadhi', 'अवधी'),
  ('english', 'English', 'अंग्रेज़ी'),
  ('urdu', 'Urdu', 'उर्दू'),
  ('bhojpuri', 'Bhojpuri', 'भोजपुरी'),
  ('punjabi', 'Punjabi', 'पंजाबी'),
  ('bengali', 'Bengali', 'बंगाली'),
];

/// English label for a value (falls back to the value).
String rmLabel(List<(String, String, String)> list, String? v, {bool both = false}) {
  for (final o in list) {
    if (o.$1 == v) return both ? '${o.$2} / ${o.$3}' : o.$2;
  }
  return v ?? '';
}

/// Label in the chosen language only (Hindi when [hi], else English).
String rmLabelIn(List<(String, String, String)> list, String? v, bool hi) {
  for (final o in list) {
    if (o.$1 == v) return hi ? o.$3 : o.$2;
  }
  return v ?? '';
}

/// Match reasons/cautions come from the server in English; same table as the website.
final _reasonsHi = <(RegExp, String)>[
  (RegExp(r"^Budgets overlap \((.+)\)$"), r'बजट मेल खाता है ($1)'),
  (RegExp(r"^Budgets are close but don't overlap$"), 'बजट क़रीब है पर मेल नहीं खाता'),
  (RegExp(r'^Budgets are far apart$'), 'बजट में बहुत फ़र्क़ है'),
  (RegExp(r'^Open to any locality$'), 'कोई भी मोहल्ला चलेगा'),
  (RegExp(r'^Both prefer (.+)$'), r'दोनों को $1 पसंद है'),
  (RegExp(r'^Different preferred localities$'), 'पसंदीदा मोहल्ले अलग हैं'),
  (RegExp(r'^Flexible on move-in time$'), 'शिफ़्ट होने का समय तय नहीं, लचीला है'),
  (RegExp(r'^Move-in dates match$'), 'शिफ़्ट होने का समय मेल खाता है'),
  (RegExp(r'^Move-in dates within a month$'), 'शिफ़्ट होने का समय एक महीने के अंदर'),
  (RegExp(r'^Move-in dates are (\d+) months apart$'), r'शिफ़्ट होने के समय में $1 महीने का फ़र्क़'),
  (RegExp(r'^One prefers a private room, the other is fine sharing$'), 'एक को अलग कमरा चाहिए, दूसरे को साझा चलेगा'),
  (RegExp(r'^Both vegetarian$'), 'दोनों शाकाहारी'),
  (RegExp(r'^Different food habits$'), 'खान-पान अलग है'),
  (RegExp(r'^Both non-smokers$'), 'दोनों धूम्रपान नहीं करते'),
  (RegExp(r'^Smoking habits differ$'), 'धूम्रपान की आदत अलग है'),
  (RegExp(r'^Similar sleep schedule$'), 'सोने का समय मिलता-जुलता है'),
  (RegExp(r'^Different sleep schedules$'), 'सोने का समय अलग है'),
  (RegExp(r'^Different cleanliness standards$'), 'साफ़-सफ़ाई की आदत अलग है'),
  (RegExp(r'^Both preparing for (.+)$'), r'दोनों $1 की तैयारी कर रहे हैं'),
];

String rmReason(String r, bool hi) {
  if (!hi) return r;
  for (final (re, h) in _reasonsHi) {
    final m = re.firstMatch(r);
    if (m != null) return h.replaceAllMapped(RegExp(r'\$(\d)'), (x) => m.group(int.parse(x.group(1)!)) ?? '');
  }
  return r;
}
