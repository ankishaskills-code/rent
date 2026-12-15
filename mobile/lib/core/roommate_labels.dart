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
