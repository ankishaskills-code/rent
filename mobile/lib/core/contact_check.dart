/// True when text carries a phone number, email, link or @handle. Roommate requests and profiles must not:
/// numbers are shared only after both people agree. (The server checks the same and more.)
bool hasContact(String text) {
  final digitsRun = RegExp(r'\+?[0-9०-९](?:[\s.\-()]{0,3}[0-9०-९]){9,}');
  if (digitsRun.hasMatch(text)) return true;
  if (RegExp(r'[\w.%+\-]+\s*@\s*[\w\-]+\.[a-z]{2,}', caseSensitive: false).hasMatch(text)) return true;
  if (RegExp(r'(https?://|www\.|wa\.me|t\.me|instagram\.com|facebook\.com)', caseSensitive: false).hasMatch(text)) return true;
  if (RegExp(r'(^|[^\w])@[a-z0-9_.]{3,}', caseSensitive: false).hasMatch(text)) return true;
  return false;
}
