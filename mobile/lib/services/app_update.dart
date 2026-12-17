import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;
import 'package:package_info_plus/package_info_plus.dart';
import 'package:url_launcher/url_launcher.dart';

import '../state/app_state.dart';
import '../core/config.dart';
import '../core/theme.dart';

/// What the website says about the latest app.
class AppUpdate {
  AppUpdate({required this.latest, required this.current, required this.required, required this.size, required this.downloadUrl});
  final String latest, current, size;
  /// This version is too old to keep using (website app.json "min_supported").
  final bool required;
  final Uri downloadUrl;
}

/// Checks rentmyghar.com/app/version when the app opens and offers the new version.
/// The app is installed from the website (not the Play Store), so nothing else would tell users about updates.
class AppUpdateChecker {
  AppUpdateChecker({http.Client? client, FlutterSecureStorage? storage, Future<String> Function()? currentVersion, DateTime Function()? now})
      : _client = client ?? http.Client(),
        _storage = storage ?? const FlutterSecureStorage(),
        _currentVersion = currentVersion ?? (() async => (await PackageInfo.fromPlatform()).version),
        _now = now ?? DateTime.now;

  final http.Client _client;
  final FlutterSecureStorage _storage;
  final Future<String> Function() _currentVersion;
  final DateTime Function() _now;

  static const _snoozeKey = 'update_snoozed';
  /// After "Later", don't ask again about the same version while the app is only switched back to
  /// for this long. Opening the app fresh, or tapping "Check for update", always asks.
  static const snooze = Duration(hours: 1);

  /// The version installed on this phone.
  Future<String> installedVersion() => _currentVersion();

  /// True when the last check could not reach the website (offline).
  bool lastFailed = false;

  /// Returns an update to offer now, or null (up to date, offline, or "Later" was tapped recently).
  /// [ignoreLater]: ask even if "Later" was tapped (fresh app open, or the user asked to check).
  Future<AppUpdate?> check({bool ignoreLater = false}) async {
    lastFailed = false;
    try {
      final current = await _currentVersion();
      final site = Uri.parse(AppConfig.siteUrl);
      // Always ask the website itself, never a saved (cached) copy of the answer.
      final res = await _client
          .get(site.replace(path: '/app/version', queryParameters: {'t': '${_now().millisecondsSinceEpoch}'}), headers: {'Cache-Control': 'no-cache'})
          .timeout(const Duration(seconds: 10));
      if (res.statusCode != 200) {
        lastFailed = true;
        return null;
      }
      final d = jsonDecode(res.body) as Map<String, dynamic>;
      final latest = d['version'] as String?;
      if (latest == null || compareVersions(latest, current) <= 0) return null;
      final min = d['min_supported'] as String?;
      final required = min != null && compareVersions(current, min) < 0;
      if (!required && !ignoreLater) {
        final snoozed = (await _storage.read(key: _snoozeKey))?.split('|');
        if (snoozed != null && snoozed.length == 2 && snoozed[0] == latest) {
          final at = DateTime.tryParse(snoozed[1]);
          if (at != null && _now().difference(at) < snooze) return null;
        }
      }
      final path = (d['download_path'] as String?) ?? '/app/download';
      return AppUpdate(latest: latest, current: current, required: required, size: (d['size'] as String?) ?? '', downloadUrl: site.replace(path: path.startsWith('/') ? path : '/app/download'));
    } catch (_) {
      lastFailed = true;
      return null; // never block the app because the check failed
    }
  }

  Future<void> later(AppUpdate u) => _storage.write(key: _snoozeKey, value: '${u.latest}|${_now().toIso8601String()}');

  /// Shows the update message. A required update can't be closed.
  static Future<void> show(BuildContext context, AppUpdate u, AppUpdateChecker checker) => showDialog<void>(
        context: context,
        barrierDismissible: !u.required,
        builder: (ctx) => PopScope(
          canPop: !u.required,
          child: AlertDialog(
            icon: const Icon(Icons.system_update, color: Brand.teal, size: 36),
            title: Text(u.required ? context.t('Please update the app', 'कृपया ऐप अपडेट करें') : context.t('New version available', 'नया वर्ज़न उपलब्ध है')),
            content: Text(context.hi
                ? '${u.required ? 'यह वर्ज़न (${u.current}) बहुत पुराना है, अब नहीं चलेगा। ' : ''}'
                    'RentMyGhar ${u.latest} तैयार है${u.size.isEmpty ? '' : ' (${u.size})'}। आपके पास ${u.current} है।\n\n'
                    '"अभी अपडेट करें" दबाएँ, डाउनलोड हुई फ़ाइल खोलें और "Update" दबाएँ। आपका लॉग इन और सेव की गई जगहें वैसी ही रहेंगी।'
                : '${u.required ? 'This version (${u.current}) is too old to keep using. ' : ''}'
                    'RentMyGhar ${u.latest} is ready${u.size.isEmpty ? '' : ' (${u.size})'}. You have ${u.current}.\n\n'
                    'Tap Update now, open the downloaded file and tap Update. Your login and saved places stay as they are.'),
            actions: [
              if (!u.required)
                TextButton(
                  onPressed: () {
                    checker.later(u);
                    Navigator.pop(ctx);
                  },
                  child: Text(context.t('Later', 'बाद में')),
                ),
              FilledButton(
                onPressed: () {
                  launchUrl(u.downloadUrl, mode: LaunchMode.externalApplication);
                  if (!u.required) Navigator.pop(ctx);
                },
                child: Text(context.t('Update now', 'अभी अपडेट करें')),
              ),
            ],
          ),
        ),
      );
}

/// Compares "1.0.10" and "1.0.9" as numbers. Returns <0, 0 or >0.
int compareVersions(String a, String b) {
  List<int> parts(String v) => v.split('+').first.split('.').map((p) => int.tryParse(p) ?? 0).toList();
  final x = parts(a), y = parts(b);
  for (var i = 0; i < 3; i++) {
    final d = (i < x.length ? x[i] : 0) - (i < y.length ? y[i] : 0);
    if (d != 0) return d;
  }
  return 0;
}
