import 'package:flutter/services.dart';

/// Reads this app's own recent Android log (for reporting a failed phone login). Empty on other platforms.
class Diagnostics {
  static const _ch = MethodChannel('rentmyghar/diagnostics');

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
