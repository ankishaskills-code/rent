import 'package:intl/intl.dart';

final _inr = NumberFormat.decimalPattern('en_IN');

/// API money is in paise.
String inr(int? paise) => paise == null ? '—' : '₹${_inr.format((paise / 100).round())}';

String dateIN(String? iso, {bool time = false}) {
  if (iso == null) return '—';
  final d = DateTime.tryParse(iso)?.toLocal();
  if (d == null) return '—';
  return DateFormat(time ? 'd MMM y, h:mm a' : 'd MMM y').format(d);
}

String ago(String? iso) {
  final d = iso == null ? null : DateTime.tryParse(iso);
  if (d == null) return '';
  final s = DateTime.now().difference(d).inSeconds;
  if (s < 60) return 'just now';
  if (s < 3600) return '${s ~/ 60} min ago';
  if (s < 86400) return '${s ~/ 3600} h ago';
  if (s < 86400 * 30) return '${s ~/ 86400} d ago';
  return dateIN(iso);
}

const furnishingLabel = {'unfurnished': 'Unfurnished', 'semi': 'Semi-furnished', 'full': 'Fully furnished'};
const genderLabel = {'male': 'Boys / men', 'female': 'Girls / women', 'any': 'Anyone'};
const tenantLabel = {'family': 'Family', 'bachelor': 'Bachelors', 'any': 'Family & bachelors'};
