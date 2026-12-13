import 'package:flutter/services.dart';

/// Reads this app's own recent Android log (for reporting a failed phone login). Empty on other platforms.
class Diagnostics {
  static const _ch = MethodChannel('rentmyghar/diagnostics');

  /// Steps reported by the in-app login page (last 60).
  static final pageLog = <String>[];
  static void addPageStep(String msg) {
    final t = DateTime.now();
    String two(int n) => n.toString().padLeft(2, '0');
    pageLog.add('${two(t.hour)}:${two(t.minute)}:${two(t.second)} page: $msg');
    if (pageLog.length > 60) pageLog.removeAt(0);
  }

  /// Text for "Copy error details", with phone numbers hidden.
  static Future<String> report(String? error) async {
    final log = [...pageLog, await recentLog()].where((l) => l.isNotEmpty).join('\n');
    final masked = log.replaceAllMapped(RegExp(r'(\+?91)?[6-9]\d{9}'), (m) => '${m[0]!.substring(0, m[0]!.length - 7)}XXXXXXX');
    return 'RentMyGhar login problem\nError: ${error ?? '(none shown)'}\n\n${masked.isEmpty ? '(no log lines)' : masked}';
  }

  static Future<String> recentLog() async {
    try {
      final log = await _ch.invokeMethod<String>('recentLog') ?? '';
      // Keep only lines that help: Firebase, Play services, reCAPTCHA, Flutter messages and errors.
      final keep = RegExp(r'FirebaseAuth|Firebase|PlayIntegrity|Integrity|Recaptcha|reCAPTCHA|GoogleApi|SafetyNet|flutter|zzaf|E/|W/', caseSensitive: false);
      final lines = log.split('\n').where((l) => keep.hasMatch(l)).toList();
      final picked = lines.length > 120 ? lines.sublist(lines.length - 120) : lines;
      return picked.join('\n');
    } on MissingPluginException {
      return '';
    } on PlatformException catch (e) {
      return 'Could not read the log: ${e.message}';
    }
  }
}
