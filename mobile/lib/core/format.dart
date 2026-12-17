import 'package:intl/intl.dart';

final _inr = NumberFormat.decimalPattern('en_IN');

/// API money is in paise.
String inr(int? paise) => paise == null ? '—' : '₹${_inr.format((paise / 100).round())}';

/// Big prices the Indian way: ₹25 lakh, ₹1.2 crore (sale listings). Smaller amounts as [inr].
String inrShort(int? paise, {bool hi = false}) {
  if (paise == null) return '—';
  final rs = paise / 100;
  String n(double v) => v == v.roundToDouble() ? v.toStringAsFixed(0) : v.toStringAsFixed(v < 10 ? 2 : 1).replaceFirst(RegExp(r'0+$'), '').replaceFirst(RegExp(r'\.$'), '');
  if (rs >= 10000000) return '₹${n(rs / 10000000)} ${hi ? 'करोड़' : 'crore'}';
  if (rs >= 100000) return '₹${n(rs / 100000)} ${hi ? 'लाख' : 'lakh'}';
  return inr(paise);
}

const _monthsHi = ['जनवरी', 'फ़रवरी', 'मार्च', 'अप्रैल', 'मई', 'जून', 'जुलाई', 'अगस्त', 'सितंबर', 'अक्टूबर', 'नवंबर', 'दिसंबर'];

String dateIN(String? iso, {bool time = false, bool hi = false}) {
  if (iso == null) return '—';
  final d = DateTime.tryParse(iso)?.toLocal();
  if (d == null) return '—';
  if (hi) {
    final t = time ? ', ${DateFormat('h:mm').format(d)} ${d.hour < 12 ? 'सुबह' : 'शाम'}' : '';
    return '${d.day} ${_monthsHi[d.month - 1]} ${d.year}$t';
  }
  return DateFormat(time ? 'd MMM y, h:mm a' : 'd MMM y').format(d);
}

String ago(String? iso, {bool hi = false}) {
  final d = iso == null ? null : DateTime.tryParse(iso);
  if (d == null) return '';
  final s = DateTime.now().difference(d).inSeconds;
  if (s < 60) return hi ? 'अभी' : 'just now';
  if (s < 3600) return hi ? '${s ~/ 60} मिनट पहले' : '${s ~/ 60} min ago';
  if (s < 86400) return hi ? '${s ~/ 3600} घंटे पहले' : '${s ~/ 3600} h ago';
  if (s < 86400 * 30) return hi ? '${s ~/ 86400} दिन पहले' : '${s ~/ 86400} d ago';
  return dateIN(iso, hi: hi);
}

const furnishingLabel = {'unfurnished': 'Unfurnished', 'semi': 'Semi-furnished', 'full': 'Fully furnished'};
const genderLabel = {'male': 'Boys / men', 'female': 'Girls / women', 'any': 'Anyone'};
const tenantLabel = {'family': 'Family', 'bachelor': 'Bachelors', 'any': 'Family & bachelors'};
const furnishingLabelHi = {'unfurnished': 'बिना फ़र्नीचर', 'semi': 'सेमी-फ़र्निश्ड', 'full': 'पूरी तरह फ़र्निश्ड'};
const genderLabelHi = {'male': 'लड़के / पुरुष', 'female': 'लड़कियाँ / महिलाएँ', 'any': 'कोई भी'};
const tenantLabelHi = {'family': 'परिवार', 'bachelor': 'बैचलर', 'any': 'परिवार और बैचलर'};

String furnishingText(String? v, bool hi) => v == null ? '' : ((hi ? furnishingLabelHi : furnishingLabel)[v] ?? v);
String genderText(String? v, bool hi) => v == null ? '' : ((hi ? genderLabelHi : genderLabel)[v] ?? v);
String tenantText(String? v, bool hi) => v == null ? '' : ((hi ? tenantLabelHi : tenantLabel)[v] ?? v);
